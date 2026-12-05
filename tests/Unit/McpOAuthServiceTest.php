<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../app/Helpers/mcp_auth.php';
require_once __DIR__ . '/../../app/Services/McpOAuthService.php';

final class InMemoryMcpOAuthStore implements McpOAuthStore
{
    public array $clients = [];
    public array $codes = [];
    public array $refreshTokens = [];

    public function registerClient(string $clientId, string $name, array $redirectUris): void
    {
        $this->clients[$clientId] = ['client_id' => $clientId, 'client_name' => $name, 'redirect_uris' => $redirectUris];
    }

    public function findClient(string $clientId): ?array
    {
        return $this->clients[$clientId] ?? null;
    }

    public function saveAuthorizationCode(string $hash, array $record): void
    {
        $this->codes[$hash] = $record;
    }

    public function consumeAuthorizationCode(string $hash): ?array
    {
        $record = $this->codes[$hash] ?? null;
        if ($record === null || $record['expires_at'] < time()) return null;
        unset($this->codes[$hash]);
        return $record;
    }

    public function saveRefreshToken(string $hash, array $record): void
    {
        $this->refreshTokens[$hash] = $record;
    }

    public function rotateRefreshToken(string $oldHash, string $newHash, string $clientId, int $newExpiresAt, int $now): ?array
    {
        $record = $this->refreshTokens[$oldHash] ?? null;
        if ($record === null || $record['expires_at'] < $now || !hash_equals($record['client_id'], $clientId)) return null;
        unset($this->refreshTokens[$oldHash]);
        $this->refreshTokens[$newHash] = [
            'client_id' => $clientId,
            'scope' => $record['scope'],
            'expires_at' => $newExpiresAt,
        ];
        return $record;
    }
}

final class McpOAuthServiceTest extends TestCase
{
    private InMemoryMcpOAuthStore $store;
    private McpOAuthService $service;
    private string $clientId;
    private string $redirectUri = 'https://client.example/callback';
    private string $verifier = 'dBjftJeZ4CVP-mB92K27uhbUJU1p1r_wW1gFWFOEjXk';
    private string $challenge;

    protected function setUp(): void
    {
        $this->store = new InMemoryMcpOAuthStore();
        $this->service = new McpOAuthService($this->store, 'unit-test-oauth-signing-secret');
        $this->challenge = mcpBase64UrlEncode(hash('sha256', $this->verifier, true));
        $client = $this->service->registerClient('Test MCP Client', [$this->redirectUri]);
        $this->clientId = $client['client_id'];
    }

    public function testRedirectUriValidationRejectsInsecureAndMalformedUris(): void
    {
        $this->assertTrue(McpOAuthService::isValidRedirectUri('https://client.example/callback'));
        $this->assertTrue(McpOAuthService::isValidRedirectUri('http://127.0.0.1:3456/callback'));
        $this->assertFalse(McpOAuthService::isValidRedirectUri('http://client.example/callback'));
        $this->assertFalse(McpOAuthService::isValidRedirectUri('https://client.example/callback#fragment'));
        $this->assertFalse(McpOAuthService::isValidRedirectUri('https://user:pass@client.example/callback'));
        $this->assertFalse(McpOAuthService::isValidRedirectUri('javascript:alert(1)'));
    }

    public function testRegistrationRequiresSafeRedirectUris(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->registerClient('Unsafe client', ['http://attacker.example/callback']);
    }

    public function testAuthorizationRequiresRegisteredRedirectAndPkceS256(): void
    {
        try {
            $this->service->issueAuthorizationCode($this->clientId, 'https://attacker.example/cb', $this->challenge, 'S256', 'mcp:tools');
            $this->fail('Unregistered redirect URI must be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('redirect_uri', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->service->issueAuthorizationCode($this->clientId, $this->redirectUri, '', 'plain', 'mcp:tools');
    }

    public function testAuthorizationCodeIsBoundToClientRedirectAndPkceAndSingleUse(): void
    {
        $code = $this->service->issueAuthorizationCode($this->clientId, $this->redirectUri, $this->challenge, 'S256', 'mcp:tools');
        $tokens = $this->service->exchangeAuthorizationCode($code, $this->clientId, $this->redirectUri, $this->verifier);
        $this->assertSame('Bearer', $tokens['token_type']);
        $claims = verifySignedMcpPayload($tokens['access_token'], 'access', 'unit-test-oauth-signing-secret');
        $this->assertSame($this->clientId, $claims['cid'] ?? null);

        $this->expectException(InvalidArgumentException::class);
        $this->service->exchangeAuthorizationCode($code, $this->clientId, $this->redirectUri, $this->verifier);
    }

    public function testWrongVerifierConsumesAndRejectsAuthorizationCode(): void
    {
        $code = $this->service->issueAuthorizationCode($this->clientId, $this->redirectUri, $this->challenge, 'S256', 'mcp:tools');
        try {
            $this->service->exchangeAuthorizationCode($code, $this->clientId, $this->redirectUri, 'incorrect-verifier');
            $this->fail('Invalid verifier must be rejected.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('PKCE', $e->getMessage());
        }
        $this->expectException(InvalidArgumentException::class);
        $this->service->exchangeAuthorizationCode($code, $this->clientId, $this->redirectUri, $this->verifier);
    }

    public function testRefreshTokenRotationRejectsReplay(): void
    {
        $code = $this->service->issueAuthorizationCode($this->clientId, $this->redirectUri, $this->challenge, 'S256', 'mcp:tools');
        $tokens = $this->service->exchangeAuthorizationCode($code, $this->clientId, $this->redirectUri, $this->verifier);
        $rotated = $this->service->refresh($tokens['refresh_token'], $this->clientId);
        $this->assertNotSame($tokens['refresh_token'], $rotated['refresh_token']);
        $this->assertNotEmpty(verifySignedMcpPayload($rotated['access_token'], 'access', 'unit-test-oauth-signing-secret'));

        $this->expectException(InvalidArgumentException::class);
        $this->service->refresh($tokens['refresh_token'], $this->clientId);
    }

    public function testRefreshTokenCannotBeUsedByAnotherClient(): void
    {
        $code = $this->service->issueAuthorizationCode($this->clientId, $this->redirectUri, $this->challenge, 'S256', 'mcp:tools');
        $tokens = $this->service->exchangeAuthorizationCode($code, $this->clientId, $this->redirectUri, $this->verifier);
        $this->expectException(InvalidArgumentException::class);
        $this->service->refresh($tokens['refresh_token'], 'another-client');
    }
}
