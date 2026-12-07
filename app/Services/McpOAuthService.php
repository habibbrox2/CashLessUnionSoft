<?php
declare(strict_types=1);

/**
 * Persistent OAuth 2.1 primitives for the PHP MCP endpoint.
 * Authorization codes and refresh tokens are opaque, hashed at rest and single-use.
 */

interface McpOAuthStore
{
    public function registerClient(string $clientId, string $name, array $redirectUris): void;
    public function findClient(string $clientId): ?array;
    public function saveAuthorizationCode(string $hash, array $record): void;
    public function consumeAuthorizationCode(string $hash): ?array;
    public function saveRefreshToken(string $hash, array $record): void;
    public function rotateRefreshToken(string $oldHash, string $newHash, string $clientId, int $newExpiresAt, int $now): ?array;
}

final class McpMysqliOAuthStore implements McpOAuthStore
{
    private bool $schemaEnsured = false;

    public function __construct(private mysqli $db)
    {
        // All DATETIME expiry values are stored and compared in UTC.
        $this->db->query("SET time_zone = '+00:00'");
    }

    /**
     * Ensure OAuth tables exist (idempotent). Protects production from missing-migration errors.
     */
    private function ensureSchema(): void
    {
        if ($this->schemaEnsured) {
            return;
        }

        $statements = [
            "CREATE TABLE IF NOT EXISTS mcp_oauth_clients (
                client_id VARCHAR(64) NOT NULL,
                client_name VARCHAR(100) NOT NULL,
                redirect_uris JSON NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (client_id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS mcp_oauth_codes (
                code_hash CHAR(64) NOT NULL,
                client_id VARCHAR(64) NOT NULL,
                redirect_uri VARCHAR(2048) NOT NULL,
                code_challenge CHAR(43) NOT NULL,
                scope VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (code_hash),
                KEY idx_mcp_oauth_codes_expiry (expires_at),
                CONSTRAINT fk_mcp_oauth_codes_client
                    FOREIGN KEY (client_id) REFERENCES mcp_oauth_clients (client_id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            "CREATE TABLE IF NOT EXISTS mcp_oauth_refresh_tokens (
                token_hash CHAR(64) NOT NULL,
                client_id VARCHAR(64) NOT NULL,
                scope VARCHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY (token_hash),
                KEY idx_mcp_oauth_refresh_expiry (expires_at),
                CONSTRAINT fk_mcp_oauth_refresh_client
                    FOREIGN KEY (client_id) REFERENCES mcp_oauth_clients (client_id)
                    ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
        ];

        foreach ($statements as $sql) {
            $ok = $this->db->query($sql);
            if ($ok === false) {
                throw new RuntimeException('MCP OAuth schema ensure failed: ' . $this->db->error);
            }
        }

        $this->schemaEnsured = true;
    }

    /**
     * Run a DB action; on missing-table error, create schema once and retry.
     * @template T
     * @param callable():T $fn
     * @return T
     */
    private function withSchema(callable $fn)
    {
        $this->ensureSchema();
        try {
            return $fn();
        } catch (mysqli_sql_exception $e) {
            // If tables were dropped/missing despite flag (e.g. fresh DB), retry once.
            if (!$this->isMissingTableError($e)) {
                throw $e;
            }
            $this->schemaEnsured = false;
            $this->ensureSchema();
            return $fn();
        }
    }

    private function isMissingTableError(mysqli_sql_exception $e): bool
    {
        // MySQL/MariaDB: 1146 = table doesn't exist; also match message defensively.
        return $e->getCode() === 1146 || stripos($e->getMessage(), "doesn't exist") !== false;
    }

    public function registerClient(string $clientId, string $name, array $redirectUris): void
    {
        $this->withSchema(function () use ($clientId, $name, $redirectUris): void {
            $json = json_encode(array_values($redirectUris), JSON_THROW_ON_ERROR);
            $stmt = $this->db->prepare('INSERT INTO mcp_oauth_clients (client_id, client_name, redirect_uris, created_at) VALUES (?, ?, ?, UTC_TIMESTAMP())');
            $stmt->bind_param('sss', $clientId, $name, $json);
            $stmt->execute();
            $stmt->close();
        });
    }

    public function findClient(string $clientId): ?array
    {
        return $this->withSchema(function () use ($clientId): ?array {
            $stmt = $this->db->prepare('SELECT client_id, client_name, redirect_uris FROM mcp_oauth_clients WHERE client_id = ? LIMIT 1');
            $stmt->bind_param('s', $clientId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc() ?: null;
            $stmt->close();
            if ($row === null) return null;
            $uris = json_decode((string)$row['redirect_uris'], true);
            $row['redirect_uris'] = is_array($uris) ? $uris : [];
            return $row;
        });
    }

    public function saveAuthorizationCode(string $hash, array $record): void
    {
        $this->withSchema(function () use ($hash, $record): void {
            $stmt = $this->db->prepare('INSERT INTO mcp_oauth_codes (code_hash, client_id, redirect_uri, code_challenge, scope, expires_at, created_at) VALUES (?, ?, ?, ?, ?, FROM_UNIXTIME(?), UTC_TIMESTAMP())');
            $stmt->bind_param('sssssi', $hash, $record['client_id'], $record['redirect_uri'], $record['code_challenge'], $record['scope'], $record['expires_at']);
            $stmt->execute();
            $stmt->close();
        });
    }

    public function consumeAuthorizationCode(string $hash): ?array
    {
        return $this->withSchema(function () use ($hash): ?array {
            $this->db->begin_transaction();
            try {
                $stmt = $this->db->prepare('SELECT client_id, redirect_uri, code_challenge, scope, UNIX_TIMESTAMP(expires_at) AS expires_at FROM mcp_oauth_codes WHERE code_hash = ? AND expires_at >= UTC_TIMESTAMP() LIMIT 1 FOR UPDATE');
                $stmt->bind_param('s', $hash);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc() ?: null;
                $stmt->close();
                if ($row === null) {
                    $this->db->rollback();
                    return null;
                }
                $delete = $this->db->prepare('DELETE FROM mcp_oauth_codes WHERE code_hash = ?');
                $delete->bind_param('s', $hash);
                $delete->execute();
                $deleted = $delete->affected_rows;
                $delete->close();
                $this->db->commit();
                return $deleted === 1 ? $row : null;
            } catch (Throwable $e) {
                $this->db->rollback();
                throw $e;
            }
        });
    }

    public function saveRefreshToken(string $hash, array $record): void
    {
        $this->withSchema(function () use ($hash, $record): void {
            $stmt = $this->db->prepare('INSERT INTO mcp_oauth_refresh_tokens (token_hash, client_id, scope, expires_at, created_at) VALUES (?, ?, ?, FROM_UNIXTIME(?), UTC_TIMESTAMP())');
            $stmt->bind_param('sssi', $hash, $record['client_id'], $record['scope'], $record['expires_at']);
            $stmt->execute();
            $stmt->close();
        });
    }

    public function rotateRefreshToken(string $oldHash, string $newHash, string $clientId, int $newExpiresAt, int $now): ?array
    {
        return $this->withSchema(function () use ($oldHash, $newHash, $clientId, $newExpiresAt, $now): ?array {
            $this->db->begin_transaction();
            try {
                $stmt = $this->db->prepare('SELECT client_id, scope, UNIX_TIMESTAMP(expires_at) AS expires_at FROM mcp_oauth_refresh_tokens WHERE token_hash = ? AND client_id = ? AND expires_at >= FROM_UNIXTIME(?) LIMIT 1 FOR UPDATE');
                $stmt->bind_param('ssi', $oldHash, $clientId, $now);
                $stmt->execute();
                $row = $stmt->get_result()->fetch_assoc() ?: null;
                $stmt->close();
                if ($row === null) {
                    $this->db->rollback();
                    return null;
                }
                $delete = $this->db->prepare('DELETE FROM mcp_oauth_refresh_tokens WHERE token_hash = ?');
                $delete->bind_param('s', $oldHash);
                $delete->execute();
                $deleted = $delete->affected_rows;
                $delete->close();
                if ($deleted !== 1) {
                    $this->db->rollback();
                    return null;
                }
                $insert = $this->db->prepare('INSERT INTO mcp_oauth_refresh_tokens (token_hash, client_id, scope, expires_at, created_at) VALUES (?, ?, ?, FROM_UNIXTIME(?), UTC_TIMESTAMP())');
                $insert->bind_param('sssi', $newHash, $row['client_id'], $row['scope'], $newExpiresAt);
                $insert->execute();
                $insert->close();
                $this->db->commit();
                return $row;
            } catch (Throwable $e) {
                $this->db->rollback();
                throw $e;
            }
        });
    }
}

final class McpOAuthService
{
    private const CODE_TTL = 300;
    private const ACCESS_TTL = 3600;
    private const REFRESH_TTL = 2592000;

    public function __construct(private McpOAuthStore $store, private string $signingSecret) {}

    public static function isValidRedirectUri(string $uri): bool
    {
        if ($uri === '' || strlen($uri) > 2048 || preg_match('/[\x00-\x20\x7f]/', $uri)) return false;
        $parts = parse_url($uri);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return false;
        if (isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) return false;
        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);
        return $scheme === 'https' || ($scheme === 'http' && in_array($host, ['localhost', '127.0.0.1', '[::1]', '::1'], true));
    }

    public function registerClient(string $name, array $redirectUris): array
    {
        if ($redirectUris === [] || count($redirectUris) > 10) throw new InvalidArgumentException('redirect_uris must contain between 1 and 10 URIs.');
        foreach ($redirectUris as $uri) {
            if (!is_string($uri) || !self::isValidRedirectUri($uri)) throw new InvalidArgumentException('Every redirect URI must be HTTPS, except loopback HTTP, and contain no fragment or userinfo.');
        }
        $clientId = 'mcp_client_' . bin2hex(random_bytes(16));
        $clientName = mb_substr(trim($name) ?: 'MCP Client', 0, 100);
        $uris = array_values(array_unique($redirectUris));
        $this->store->registerClient($clientId, $clientName, $uris);
        return ['client_id' => $clientId, 'client_name' => $clientName, 'redirect_uris' => $uris];
    }

    public function isRegisteredRedirect(string $clientId, string $redirectUri): bool
    {
        $client = $this->store->findClient($clientId);
        return $client !== null && in_array($redirectUri, $client['redirect_uris'], true);
    }

    public function issueAuthorizationCode(string $clientId, string $redirectUri, string $challenge, string $method, string $scope): string
    {
        $client = $this->store->findClient($clientId);
        if ($client === null || !in_array($redirectUri, $client['redirect_uris'], true)) throw new InvalidArgumentException('Unregistered client or redirect_uri mismatch.');
        if ($method !== 'S256' || !preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge)) throw new InvalidArgumentException('PKCE S256 code_challenge is required.');
        if ($scope !== 'mcp:tools') throw new InvalidArgumentException('Unsupported scope.');
        $code = mcpBase64UrlEncode(random_bytes(32));
        $this->store->saveAuthorizationCode(hash('sha256', $code), [
            'client_id' => $clientId, 'redirect_uri' => $redirectUri,
            'code_challenge' => $challenge, 'scope' => $scope, 'expires_at' => time() + self::CODE_TTL,
        ]);
        return $code;
    }

    public function exchangeAuthorizationCode(string $code, string $clientId, string $redirectUri, string $verifier): array
    {
        $this->assertSigningSecret();
        if ($code === '' || strlen($code) > 256 || $clientId === '' || $redirectUri === '') throw new InvalidArgumentException('code, client_id and redirect_uri are required.');
        $record = $this->store->consumeAuthorizationCode(hash('sha256', $code));
        if ($record === null) throw new InvalidArgumentException('Invalid, expired, or already-used authorization code.');
        if (!hash_equals((string)$record['client_id'], $clientId) || !hash_equals((string)$record['redirect_uri'], $redirectUri)) throw new InvalidArgumentException('client_id or redirect_uri mismatch.');
        if (!verifyPkceS256($verifier, (string)$record['code_challenge'])) throw new InvalidArgumentException('PKCE verification failed.');
        return $this->issueTokens($clientId, (string)$record['scope']);
    }

    public function refresh(string $refreshToken, string $clientId): array
    {
        $this->assertSigningSecret();
        if ($refreshToken === '' || strlen($refreshToken) > 256 || $clientId === '') throw new InvalidArgumentException('refresh_token and client_id are required.');
        $newRefresh = mcpBase64UrlEncode(random_bytes(32));
        $record = $this->store->rotateRefreshToken(hash('sha256', $refreshToken), hash('sha256', $newRefresh), $clientId, time() + self::REFRESH_TTL, time());
        if ($record === null) throw new InvalidArgumentException('Invalid, expired, or replayed refresh token.');
        return $this->tokenResponse($clientId, (string)$record['scope'], $newRefresh);
    }

    private function issueTokens(string $clientId, string $scope): array
    {
        $refresh = mcpBase64UrlEncode(random_bytes(32));
        $this->store->saveRefreshToken(hash('sha256', $refresh), [
            'client_id' => $clientId, 'scope' => $scope, 'expires_at' => time() + self::REFRESH_TTL,
        ]);
        return $this->tokenResponse($clientId, $scope, $refresh);
    }

    private function assertSigningSecret(): void
    {
        if ($this->signingSecret === '') throw new RuntimeException('MCP OAuth signing secret is not configured.');
    }

    private function tokenResponse(string $clientId, string $scope, string $refresh): array
    {
        $this->assertSigningSecret();
        $now = time();
        $access = createSignedMcpPayload(['typ' => 'access', 'cid' => $clientId, 'scp' => $scope, 'iat' => $now, 'exp' => $now + self::ACCESS_TTL], $this->signingSecret);
        if ($access === '') throw new RuntimeException('MCP signing secret is not configured.');
        return ['access_token' => $access, 'token_type' => 'Bearer', 'expires_in' => self::ACCESS_TTL, 'refresh_token' => $refresh, 'scope' => $scope];
    }
}
