<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../app/Helpers/mcp_auth.php';
require_once __DIR__ . '/../../app/Services/McpOAuthService.php';

final class McpOAuthRepositoryIntegrationTest extends TestCase
{
    private ?mysqli $db = null;
    private ?McpOAuthService $service = null;
    private ?string $clientId = null;

    protected function setUp(): void
    {
        $host = getenv('MCP_TEST_DB_HOST');
        if (!$host) $this->markTestSkipped('MCP_TEST_DB_HOST is not configured; MySQL integration tests run in CI.');
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $this->db = new mysqli(
            $host,
            (string)getenv('MCP_TEST_DB_USER'),
            (string)getenv('MCP_TEST_DB_PASSWORD'),
            (string)getenv('MCP_TEST_DB_NAME'),
            (int)(getenv('MCP_TEST_DB_PORT') ?: 3306)
        );
        $this->db->set_charset('utf8mb4');
        $this->service = new McpOAuthService(new McpMysqliOAuthStore($this->db), 'integration-test-signing-secret-32chars');
    }

    protected function tearDown(): void
    {
        if ($this->db instanceof mysqli && $this->clientId !== null) {
            $stmt = $this->db->prepare('DELETE FROM mcp_oauth_clients WHERE client_id = ?');
            $stmt->bind_param('s', $this->clientId);
            $stmt->execute();
            $stmt->close();
        }
        if ($this->db instanceof mysqli) $this->db->close();
    }

    public function testMysqlAuthorizationCodeIsConsumedExactlyOnce(): void
    {
        $redirect = 'https://integration.example/callback';
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $challenge = mcpBase64UrlEncode(hash('sha256', $verifier, true));
        $client = $this->service->registerClient('PHPUnit integration', [$redirect]);
        $this->clientId = $client['client_id'];

        $code = $this->service->issueAuthorizationCode($this->clientId, $redirect, $challenge, 'S256', 'mcp:tools');
        $tokens = $this->service->exchangeAuthorizationCode($code, $this->clientId, $redirect, $verifier);
        $this->assertNotEmpty($tokens['access_token']);

        $this->expectException(InvalidArgumentException::class);
        $this->service->exchangeAuthorizationCode($code, $this->clientId, $redirect, $verifier);
    }

    public function testMysqlRefreshTokenRotationRejectsReplay(): void
    {
        $redirect = 'https://integration.example/refresh';
        $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
        $challenge = mcpBase64UrlEncode(hash('sha256', $verifier, true));
        $client = $this->service->registerClient('PHPUnit refresh integration', [$redirect]);
        $this->clientId = $client['client_id'];

        $code = $this->service->issueAuthorizationCode($this->clientId, $redirect, $challenge, 'S256', 'mcp:tools');
        $tokens = $this->service->exchangeAuthorizationCode($code, $this->clientId, $redirect, $verifier);
        $rotated = $this->service->refresh($tokens['refresh_token'], $this->clientId);
        $this->assertNotSame($tokens['refresh_token'], $rotated['refresh_token']);

        $this->expectException(InvalidArgumentException::class);
        $this->service->refresh($tokens['refresh_token'], $this->clientId);
    }
}
