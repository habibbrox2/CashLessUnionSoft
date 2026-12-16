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

        $_SESSION = ['logged_in' => true, 'role_id' => 2];
        $this->assertFalse(isMcpSessionSuperadmin());

        $_SESSION = ['logged_in' => true, 'role_id' => '1'];
        $this->assertTrue(isMcpSessionSuperadmin());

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
}
