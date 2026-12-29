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

    public function testBirthOfficeAddressOptionsRouteUsesFrontendGeoAndAddressSources(): void
    {
        $source = file_get_contents(__DIR__ . '/../../app/Http/Controllers/McpApiController.php');

        $this->assertIsString($source);
        $this->assertStringContainsString("'/api/mcp/births/office-address-options'", $source);
        $this->assertStringContainsString("case 'get_birth_office_address_options'", $source);
        $this->assertStringContainsString('new GeoService($mysqli)', $source);
        $this->assertStringContainsString('->getGeoData(', $source);
        $this->assertStringContainsString('->searchAddresses(', $source);
        $this->assertStringContainsString('বাংলাদেশ', $source);
        $this->assertStringContainsString('ভারত', $source);
        $this->assertStringContainsString('parent_geo_id is required for geo_order 2 and 3', $source);
    }

    public function testUpdateApplicationDraftSupportsAddressAndWardFields(): void
    {
        $source = file_get_contents(__DIR__ . '/../../app/Http/Controllers/McpApiController.php');
        $rpc = file_get_contents(__DIR__ . '/../../app/Helpers/mcp_rpc.php');

        $this->assertIsString($source);
        $this->assertIsString($rpc);
        // Address column allowlist must include ward/union/postoffice fields.
        $this->assertStringContainsString("'ward_no'", $source);
        $this->assertStringContainsString("'union_en','union_bn'", $source);
        $this->assertStringContainsString("'postoffice_en','postoffice_bn'", $source);
        // Address updates persist through the existing address helper for both prefixes.
        $this->assertStringContainsString('sonod_address(', $source);
        $this->assertStringContainsString("['present', 'permanent']", $source);
        // post_office_* aliases and union_id direct column supported.
        $this->assertStringContainsString("'post_office_en'=>'postoffice_en'", $source);
        $this->assertStringContainsString("'union_id'", $source);
        // Tool definition documents address/ward field names.
        $this->assertStringContainsString('permanent_ward_no', $rpc);
    }
}
