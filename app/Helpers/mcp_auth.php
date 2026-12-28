<?php
/**
 * app/Helpers/mcp_auth.php
 *
 * Authentication and signed-URL helpers for /api/mcp/* endpoints.
 */

if (!function_exists('getMcpEnvValue')) {
    /**
     * Read an MCP configuration value from $_ENV, $_SERVER, or getenv().
     */
    function getMcpEnvValue(string $key, string $default = ''): string
    {
        if (isset($_ENV[$key]) && is_scalar($_ENV[$key]) && (string)$_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }
        if (isset($_SERVER[$key]) && is_scalar($_SERVER[$key]) && (string)$_SERVER[$key] !== '') {
            return (string)$_SERVER[$key];
        }
        $val = getenv($key);
        return ($val !== false && is_scalar($val) && (string)$val !== '') ? (string)$val : $default;
    }
}

if (!function_exists('isMcpApiRequest')) {
    /**
     * Determine whether the current request targets an /api/mcp/* endpoint.
     */
    function isMcpApiRequest(?string $requestUri = null): bool
    {
        $uri = $requestUri ?? ($_SERVER['REQUEST_URI'] ?? '/');
        $path = strtok($uri, '?');
        if ($path === false) {
            $path = '/';
        }
        $normalized = '/' . ltrim($path, '/');

        return $normalized === '/mcp'
            || strpos($normalized, '/mcp/') === 0
            || $normalized === '/api/mcp'
            || strpos($normalized, '/api/mcp/') === 0
            || $normalized === '/oauth/register'
            || $normalized === '/oauth/token';
    }
}

if (!function_exists('mcpBase64UrlEncode')) {
    function mcpBase64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}

if (!function_exists('mcpBase64UrlDecode')) {
    function mcpBase64UrlDecode(string $data): ?string
    {
        $remainder = strlen($data) % 4;
        if ($remainder > 0) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        $decoded = base64_decode(strtr($data, '-_', '+/'), true);
        return $decoded === false ? null : $decoded;
    }
}

if (!function_exists('createSignedMcpPayload')) {
    /**
     * Create a stateless HMAC-SHA256 signed token (for OAuth auth codes, access tokens, refresh tokens).
     */
    function createSignedMcpPayload(array $claims, ?string $secret = null): string
    {
        $key = getMcpSigningSecret($secret);
        if ($key === '') {
            return '';
        }

        $json = json_encode($claims, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return '';
        }

        $payloadB64 = mcpBase64UrlEncode($json);
        $sigB64 = mcpBase64UrlEncode(hash_hmac('sha256', $payloadB64, $key, true));

        return $payloadB64 . '.' . $sigB64;
    }
}

if (!function_exists('verifySignedMcpPayload')) {
    /**
     * Verify a stateless HMAC-SHA256 signed token and return its claims if valid and unexpired.
     */
    function verifySignedMcpPayload(string $token, string $expectedType, ?string $secret = null, ?int $now = null): ?array
    {
        $key = getMcpSigningSecret($secret);
        if ($key === '' || strpos($token, '.') === false) {
            return null;
        }

        $parts = explode('.', $token, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$payloadB64, $sigB64] = $parts;
        $expectedSig = mcpBase64UrlEncode(hash_hmac('sha256', $payloadB64, $key, true));
        if (!hash_equals($expectedSig, $sigB64)) {
            return null;
        }

        $json = mcpBase64UrlDecode($payloadB64);
        if ($json === null) {
            return null;
        }

        $claims = json_decode($json, true);
        if (!is_array($claims)) {
            return null;
        }

        if (($claims['typ'] ?? '') !== $expectedType) {
            return null;
        }

        $currentTime = $now ?? time();
        if (!isset($claims['exp']) || (int)$claims['exp'] < $currentTime) {
            return null;
        }

        return $claims;
    }
}

if (!function_exists('verifyPkceS256')) {
    /**
     * Verify OAuth 2.1 PKCE S256 code_verifier against code_challenge.
     */
    function verifyPkceS256(string $codeVerifier, string $codeChallenge): bool
    {
        if (!preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $codeVerifier)
            || !preg_match('/^[A-Za-z0-9_-]{43}$/', $codeChallenge)) {
            return false;
        }

        $computed = mcpBase64UrlEncode(hash('sha256', $codeVerifier, true));
        return hash_equals($codeChallenge, $computed);
    }
}

if (!function_exists('extractBearerToken')) {
    /**
     * Extract a Bearer token from the Authorization header.
     */
    function extractBearerToken(?string $authHeader = null): string
    {
        $header = $authHeader
            ?? $_SERVER['HTTP_AUTHORIZATION']
            ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
            ?? '';

        if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $header, $matches)) {
            return trim($matches[1]);
        }

        return '';
    }
}

if (!function_exists('verifyMcpToken')) {
    /**
     * Verify a Bearer token against MCP_API_TOKEN using constant-time comparison.
     */
    function verifyMcpToken(?string $token = null, ?string $expectedToken = null, ?string $signingSecret = null): bool
    {
        $expected = $expectedToken ?? getMcpEnvValue('MCP_API_TOKEN');
        $provided = $token ?? extractBearerToken();

        if ($expected === '' || $provided === '') {
            return false;
        }

        if (hash_equals($expected, $provided)) {
            return true;
        }

        // Also accept stateless OAuth 2.1 access tokens issued by /oauth/token
        return verifySignedMcpPayload($provided, 'access', $signingSecret) !== null;
    }
}

if (!function_exists('isMcpSessionSuperadmin')) {
    /**
     * Whether the current PHP session belongs to a logged-in superadmin/admin.
     * Allows Superadmin (role_id 1) and Administrator (role_id 2) for MCP OAuth/session access.
     */
    function isMcpSessionSuperadmin(): bool
    {
        return !empty($_SESSION['logged_in'])
            && isset($_SESSION['role_id'])
            && (int)$_SESSION['role_id'] <= 2;
    }
}

if (!function_exists('mcp_rate_limit_check')) {
    /**
     * Simple file-based per-IP rate limiter for MCP routes.
     * Fails open (allows the request) when the storage directory is not
     * writable, so shared-hosting permissions never take the API down.
     *
     * @return array{allowed: bool, retry_after: int}
     */
    function mcp_rate_limit_check(int $maxRequests = 120, int $windowSeconds = 60, ?string $storageDir = null): array
    {
        $storageDir = $storageDir ?? (dirname(__DIR__, 2) . '/storage/mcp-rate');
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? 'cli');
        $key = hash('sha256', 'mcp-rate|' . $ip);
        $dir = $storageDir . '/' . substr($key, 0, 2);
        $file = $dir . '/' . $key . '.cnt';

        if (!@is_dir($dir) && !@mkdir($dir, 0775, true) && !@is_dir($dir)) {
            return ['allowed' => true, 'retry_after' => 0]; // fail open
        }

        $now = time();
        $fh = @fopen($file, 'c+');
        if ($fh === false) {
            return ['allowed' => true, 'retry_after' => 0];
        }
        flock($fh, LOCK_EX);
        $raw = stream_get_contents($fh);
        $state = (is_string($raw) && $raw !== '') ? json_decode($raw, true) : null;
        if (!is_array($state) || !isset($state['count'], $state['window_start'])) {
            $state = ['count' => 0, 'window_start' => $now];
        }
        if ($now - (int)$state['window_start'] >= $windowSeconds) {
            $state = ['count' => 0, 'window_start' => $now];
        }
        $state['count']++;
        $allowed = $state['count'] <= $maxRequests;
        $retryAfter = $allowed ? 0 : max(1, (int)$state['window_start'] + $windowSeconds - $now);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($state));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);

        // Opportunistic cleanup of long-expired buckets (~2% of calls).
        if (random_int(1, 50) === 1) {
            foreach (glob($dir . '/*.cnt') ?: [] as $old) {
                $mtime = @filemtime($old);
                if ($mtime !== false && $now - $mtime > $windowSeconds * 10) {
                    @unlink($old);
                }
            }
        }

        return ['allowed' => $allowed, 'retry_after' => $retryAfter];
    }
}

if (!function_exists('requireMcpAuth')) {
    /**
     * Enforce Bearer token authentication for /mcp and /api/mcp/* routes.
     *
     * MCP access is restricted to Superadmin/Administrator sessions.
     * MCP_API_TOKEN is a deployment-level shared secret provisioned by operators
     * and is treated as a privileged credential (including OAuth access tokens
     * minted through that consent flow). Session-based MCP tokens are accepted
     * for logged-in Superadmin (role_id 1) or Administrator (role_id 2) sessions.
     */
    function requireMcpAuth(?string $resourceMetadataUrl = null, bool $requireSuperadmin = false): void
    {
        $rate = mcp_rate_limit_check();
        if (!$rate['allowed']) {
            header('Retry-After: ' . $rate['retry_after']);
            respondError('Too many MCP requests. Please retry shortly.', 429);
        }

        $expected = getMcpEnvValue('MCP_API_TOKEN');
        if ($expected !== '') {
            // Trusted deployment-level exception: the operator-provisioned env token
            // (and OAuth access tokens derived from it) grants superadmin-equivalent MCP access.
            if (!verifyMcpToken(null, $expected)) {
                if ($resourceMetadataUrl !== null && $resourceMetadataUrl !== '') {
                    header('WWW-Authenticate: Bearer resource_metadata="' . $resourceMetadataUrl . '"');
                } else {
                    header('WWW-Authenticate: Bearer');
                }
                respondError('Unauthorized: Invalid or missing MCP API token.', 401);
            }
            return;
        }

        // No env token — try session-based token
        $sessionToken = $_SESSION['mcp_access_token'] ?? '';
        if ($sessionToken !== '' && verifyMcpToken($sessionToken, null, getMcpSigningSecret())) {
            if ($requireSuperadmin && !isMcpSessionSuperadmin()) {
                respondError('Administrator or Superadmin privilege required.', 403);
                exit;
            }
            return;
        }

        respondError('Unauthorized: Invalid or missing MCP API token.', 401);
    }
}

if (!function_exists('getMcpSigningSecret')) {
    /**
     * Return the HMAC signing secret for temporary certificate download URLs.
     */
    function getMcpSigningSecret(?string $overrideSecret = null): string
    {
        if ($overrideSecret !== null && $overrideSecret !== '') {
            return $overrideSecret;
        }

        $secret = getMcpEnvValue('MCP_SIGNING_SECRET');
        if ($secret !== '') {
            return $secret;
        }

        $fallback = getMcpEnvValue('MCP_API_TOKEN');
        if ($fallback !== '' && strlen($fallback) >= 32) {
            return $fallback;
        }

        // Fallback disabled: short or missing signing secret weakens HMAC.
        return '';
    }
}

if (!function_exists('generateSignedCertificateToken')) {
    /**
     * Generate an HMAC-SHA256 signature for a certificate download URL.
     */
    function generateSignedCertificateToken(
        string $certificateType,
        string $sonodNumber,
        string $lang,
        int $expiresAt,
        ?string $secret = null
    ): string {
        $signingKey = getMcpSigningSecret($secret);
        if ($signingKey === '') {
            return '';
        }

        $payload = "{$certificateType}|{$sonodNumber}|{$lang}|{$expiresAt}";
        return hash_hmac('sha256', $payload, $signingKey);
    }
}

if (!function_exists('verifySignedCertificateToken')) {
    /**
     * Validate an HMAC-SHA256 signature and expiration timestamp.
     */
    function verifySignedCertificateToken(
        string $certificateType,
        string $sonodNumber,
        string $lang,
        int $expiresAt,
        string $signature,
        ?string $secret = null,
        ?int $now = null
    ): bool {
        $currentTime = $now ?? time();
        if ($expiresAt < $currentTime || $signature === '') {
            return false;
        }

        $expected = generateSignedCertificateToken($certificateType, $sonodNumber, $lang, $expiresAt, $secret);
        if ($expected === '') {
            return false;
        }

        return hash_equals($expected, $signature);
    }
}

if (!function_exists('generateSignedBirthPdfToken')) {
    /**
     * Generate an HMAC-SHA256 token bound to one local birth record and expiry.
     */
    function generateSignedBirthPdfToken(int $birthId, int $expiresAt, ?string $secret = null): string
    {
        if ($birthId <= 0 || $expiresAt <= 0) {
            return '';
        }
        $signingKey = getMcpSigningSecret($secret);
        if ($signingKey === '') {
            return '';
        }
        return hash_hmac('sha256', "birth_pdf|{$birthId}|{$expiresAt}", $signingKey);
    }
}

if (!function_exists('verifySignedBirthPdfToken')) {
    /**
     * Validate a birth PDF HMAC token and its expiry.
     */
    function verifySignedBirthPdfToken(
        int $birthId,
        int $expiresAt,
        string $signature,
        ?string $secret = null,
        ?int $now = null
    ): bool {
        $currentTime = $now ?? time();
        if ($birthId <= 0 || $expiresAt < $currentTime || $signature === '') {
            return false;
        }
        $expected = generateSignedBirthPdfToken($birthId, $expiresAt, $secret);
        return $expected !== '' && hash_equals($expected, $signature);
    }
}

if (!function_exists('buildSignedBirthPdfUrl')) {
    /**
     * Build a short-lived signed URL for one local birth registration PDF.
     */
    function buildSignedBirthPdfUrl(
        string $baseUrl,
        int $birthId,
        int $ttlSeconds = 900,
        ?string $secret = null,
        ?int $now = null
    ): string {
        if ($birthId <= 0) {
            return '';
        }
        $ttl = max(60, min(3600, $ttlSeconds));
        $expiresAt = ($now ?? time()) + $ttl;
        $token = generateSignedBirthPdfToken($birthId, $expiresAt, $secret);
        if ($token === '') {
            return '';
        }
        $path = '/api/mcp/births/pdf/' . $birthId;
        return rtrim($baseUrl, '/') . $path . '?' . http_build_query(
            ['expires' => $expiresAt, 'token' => $token],
            '',
            '&',
            PHP_QUERY_RFC3986
        );
    }
}

if (!function_exists('buildSignedCertificateUrl')) {
    /**
     * Build a signed certificate download URL for MCP clients.
     */
    function buildSignedCertificateUrl(
        string $baseUrl,
        string $certificateType,
        string $sonodNumber,
        string $lang = 'bangla',
        int $ttlSeconds = 900,
        ?string $secret = null,
        ?int $now = null
    ): string {
        $expiresAt = ($now ?? time()) + max(60, $ttlSeconds);
        $token = generateSignedCertificateToken($certificateType, $sonodNumber, $lang, $expiresAt, $secret);
        $cleanBase = rtrim($baseUrl, '/');
        $path = sprintf(
            '/api/mcp/certificates/download/%s/%s/%s',
            rawurlencode($certificateType),
            rawurlencode($lang),
            rawurlencode($sonodNumber)
        );

        return sprintf('%s%s?expires=%d&token=%s', $cleanBase, $path, $expiresAt, rawurlencode($token));
    }
}
