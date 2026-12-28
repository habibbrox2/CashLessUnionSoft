<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../app/Services/AuthService.php';

final class McpControllerCompatibilityTest extends TestCase
{
    public function testMcpAdminControllerUsesExistingAuthServiceApi(): void
    {
        $this->assertTrue(method_exists(AuthService::class, 'requireLogin'));
        $this->assertTrue(method_exists(AuthService::class, 'getUserData'));
        $this->assertFalse(method_exists(AuthService::class, 'checkSessionValidity'));
        $this->assertFalse(method_exists(AuthService::class, 'getSessionUserData'));

        $source = file_get_contents(__DIR__ . '/../../app/Http/Controllers/McpAdminController.php');
        $this->assertIsString($source);
        $this->assertStringContainsString('->requireLogin()', $source);
        $this->assertStringContainsString('->getUserData(false)', $source);
        $this->assertStringNotContainsString('->checkSessionValidity()', $source);
        $this->assertStringNotContainsString('->getSessionUserData()', $source);
    }

    public function testRegenerateCertificatePdfUsesTheExistingSignedUrlHelper(): void
    {
        $source = file_get_contents(__DIR__ . '/../../app/Http/Controllers/McpApiController.php');
        $helper = file_get_contents(__DIR__ . '/../../app/Helpers/mcp_auth.php');

        $this->assertIsString($source);
        $this->assertIsString($helper);
        $this->assertStringContainsString('buildSignedCertificateUrl(', $source);
        $this->assertStringNotContainsString('mcpDownloadSignature(', $source);
        $this->assertStringContainsString('function buildSignedCertificateUrl(', $helper);
        $this->assertStringContainsString('function verifySignedCertificateToken(', $helper);
    }
}
