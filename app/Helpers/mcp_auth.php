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
            || strpos($normalized, '/api/mcp/') === 0;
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
    function verifyMcpToken(?string $token = null, ?string $expectedToken = null): bool
    {
        $expected = $expectedToken ?? getMcpEnvValue('MCP_API_TOKEN');
        $provided = $token ?? extractBearerToken();

        if ($expected === '' || $provided === '') {
            return false;
        }

        return hash_equals($expected, $provided);
    }
}

if (!function_exists('requireMcpAuth')) {
    /**
     * Enforce Bearer token authentication for /api/mcp/* routes.
     */
    function requireMcpAuth(): void
    {
        $expected = getMcpEnvValue('MCP_API_TOKEN');
        if ($expected === '') {
            respondError('MCP API token is not configured on the server.', 503);
        }

        if (!verifyMcpToken(null, $expected)) {
            respondError('Unauthorized: Invalid or missing MCP API token.', 401);
        }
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

        return getMcpEnvValue('MCP_API_TOKEN');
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
