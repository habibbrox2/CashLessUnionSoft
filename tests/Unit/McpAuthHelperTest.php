<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../app/Helpers/mcp_auth.php';

final class McpAuthHelperTest extends TestCase
{
    public function testIsMcpApiRequestMatchesOnlyMcpPaths(): void
    {
        $this->assertTrue(isMcpApiRequest('/mcp'));
        $this->assertTrue(isMcpApiRequest('/mcp?foo=bar'));
        $this->assertTrue(isMcpApiRequest('/api/mcp/health'));
        $this->assertTrue(isMcpApiRequest('/api/mcp/applications/nagorik/apply?foo=bar'));
        $this->assertTrue(isMcpApiRequest('/api/mcp'));
        $this->assertTrue(isMcpApiRequest('/oauth/register'));
        $this->assertTrue(isMcpApiRequest('/oauth/token'));

        $this->assertFalse(isMcpApiRequest('/applications/nagorik/apply'));
        $this->assertFalse(isMcpApiRequest('/api/v2/applications/search'));
        $this->assertFalse(isMcpApiRequest('/api/mcpx/health'));
    }

    public function testExtractBearerTokenAndVerifyMcpToken(): void
    {
        $this->assertSame('secret-token-123', extractBearerToken('Bearer secret-token-123'));
        $this->assertSame('secret-token-123', extractBearerToken('  bearer   secret-token-123  '));
        $this->assertSame('', extractBearerToken('Basic abc123'));
        $this->assertSame('', extractBearerToken(''));

        $this->assertTrue(verifyMcpToken('my-secret', 'my-secret'));
        $this->assertFalse(verifyMcpToken('wrong-secret', 'my-secret'));
        $this->assertFalse(verifyMcpToken('', 'my-secret'));
        $this->assertFalse(verifyMcpToken('my-secret', ''));
    }

    public function testIsMcpSessionSuperadmin(): void
    {
        $hadSession = isset($_SESSION);
        $original = $_SESSION ?? null;

        $_SESSION = [];
        $this->assertFalse(isMcpSessionSuperadmin());

        // Administrator (role_id 2) is allowed for MCP OAuth/session access (policy updated by user request).
        $_SESSION = ['logged_in' => true, 'role_id' => 2];
        $this->assertTrue(isMcpSessionSuperadmin());

        $_SESSION = ['logged_in' => true, 'role_id' => '1'];
        $this->assertTrue(isMcpSessionSuperadmin());

        // Non-admin role must not be allowed.
        $_SESSION = ['logged_in' => true, 'role_id' => 3];
        $this->assertFalse(isMcpSessionSuperadmin());

        $_SESSION = ['role_id' => 1];
        $this->assertFalse(isMcpSessionSuperadmin());

        if ($hadSession) {
            $_SESSION = $original;
        } else {
            unset($_SESSION);
        }
    }

    public function testSignedCertificateTokenVerificationAndUrlGeneration(): void
    {
        $secret = 'unit-test-signing-secret';
        $now = 1700000000;
        $expiresAt = $now + 900;

        $sig = generateSignedCertificateToken('nagorik', 'SN-2026-001', 'bangla', $expiresAt, $secret);
        $this->assertNotSame('', $sig);

        $this->assertTrue(verifySignedCertificateToken('nagorik', 'SN-2026-001', 'bangla', $expiresAt, $sig, $secret, $now));
        $this->assertFalse(verifySignedCertificateToken('nagorik', 'SN-2026-002', 'bangla', $expiresAt, $sig, $secret, $now));
        $this->assertFalse(verifySignedCertificateToken('trade', 'SN-2026-001', 'bangla', $expiresAt, $sig, $secret, $now));
        $this->assertFalse(verifySignedCertificateToken('nagorik', 'SN-2026-001', 'english', $expiresAt, $sig, $secret, $now));
        $this->assertFalse(verifySignedCertificateToken('nagorik', 'SN-2026-001', 'bangla', $expiresAt, $sig, $secret, $expiresAt + 1));

        $url = buildSignedCertificateUrl('https://example.com/', 'nagorik', 'SN-2026-001', 'english', 900, $secret, $now);
        $this->assertStringStartsWith('https://example.com/api/mcp/certificates/download/nagorik/english/SN-2026-001?', $url);
        $this->assertStringContainsString('expires=' . $expiresAt, $url);
        $this->assertStringContainsString('token=', $url);
    }

    public function testSignedBirthPdfTokenVerificationAndUrlGeneration(): void
    {
        $secret = 'unit-test-signing-secret';
        $now = 1700000000;
        $expiresAt = $now + 900;
        $sig = generateSignedBirthPdfToken(42, $expiresAt, $secret);

        $this->assertNotSame('', $sig);
        $this->assertTrue(verifySignedBirthPdfToken(42, $expiresAt, $sig, $secret, $now));
        $this->assertFalse(verifySignedBirthPdfToken(43, $expiresAt, $sig, $secret, $now));
        $this->assertFalse(verifySignedBirthPdfToken(42, $expiresAt + 1, $sig, $secret, $now));
        $this->assertFalse(verifySignedBirthPdfToken(42, $expiresAt, 'invalid', $secret, $now));
        $this->assertFalse(verifySignedBirthPdfToken(42, $expiresAt, $sig, $secret, $expiresAt + 1));

        $url = buildSignedBirthPdfUrl('https://example.com/', 42, 900, $secret, $now);
        $this->assertStringStartsWith('https://example.com/api/mcp/births/pdf/42?', $url);
        $this->assertStringContainsString('expires=' . $expiresAt, $url);
        $this->assertStringContainsString('token=', $url);
        $this->assertSame('', buildSignedBirthPdfUrl('https://example.com', 0, 900, $secret, $now));
    }

    public function testOAuthSignedTokensAndPkceS256(): void
    {
        $secret = 'oauth-test-secret';
        $now = time();
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $challenge = mcpBase64UrlEncode(hash('sha256', $verifier, true));

        $this->assertTrue(verifyPkceS256($verifier, $challenge));
        $this->assertFalse(verifyPkceS256('wrong-verifier', $challenge));
        $this->assertFalse(verifyPkceS256('short', $challenge));
        $this->assertFalse(verifyPkceS256($verifier, 'not-a-valid-challenge'));

        $access = createSignedMcpPayload([
            'typ' => 'access',
            'cid' => 'mcp_client_123',
            'scp' => 'mcp:tools',
            'exp' => $now + 3600,
        ], $secret);

        $this->assertNotSame('', $access);
        $claims = verifySignedMcpPayload($access, 'access', $secret, $now);
        $this->assertSame('mcp_client_123', $claims['cid'] ?? null);
        $this->assertNull(verifySignedMcpPayload($access, 'refresh', $secret, $now));
        $this->assertNull(verifySignedMcpPayload($access, 'access', $secret, $now + 4000));

        // verifyMcpToken should accept OAuth access tokens signed with signingSecret
        $this->assertTrue(verifyMcpToken($access, 'static-token', $secret));
    }

    public function testMcpRateLimitCheckEnforcesWindowAndFailsOpen(): void
    {
        $dir = sys_get_temp_dir() . '/mcp-rate-test-' . bin2hex(random_bytes(6));
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        $first = mcp_rate_limit_check(2, 60, $dir);
        $this->assertTrue($first['allowed']);
        $second = mcp_rate_limit_check(2, 60, $dir);
        $this->assertTrue($second['allowed']);
        $third = mcp_rate_limit_check(2, 60, $dir);
        $this->assertFalse($third['allowed']);
        $this->assertGreaterThanOrEqual(1, $third['retry_after']);

        // A different IP is not affected by the first IP's bucket.
        $_SERVER['REMOTE_ADDR'] = '203.0.113.8';
        $other = mcp_rate_limit_check(2, 60, $dir);
        $this->assertTrue($other['allowed']);

        // Unwritable storage (a file where a directory is needed) fails open.
        $blocker = tempnam(sys_get_temp_dir(), 'mcp-blocker');
        $failOpen = mcp_rate_limit_check(1, 60, $blocker . '/nested');
        $this->assertTrue($failOpen['allowed']);
        @unlink($blocker);

        // Cleanup bucket files.
        foreach (glob($dir . '/*/*.cnt') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir . '/' . substr(hash('sha256', 'mcp-rate|203.0.113.7'), 0, 2));
        @rmdir($dir . '/' . substr(hash('sha256', 'mcp-rate|203.0.113.8'), 0, 2));
        @rmdir($dir);
    }
}
