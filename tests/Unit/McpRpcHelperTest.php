<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../app/Helpers/mcp_rpc.php';

final class McpRpcHelperTest extends TestCase
{
    public function testInitializeAndNotifications(): void
    {
        $noop = static fn () => [];

        $init = handleMcpJsonRpcRequest([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => 'initialize',
            'params' => ['protocolVersion' => '2025-03-26'],
        ], $noop);

        $this->assertSame(200, $init['httpStatus']);
        $this->assertSame('2025-03-26', $init['body']['result']['protocolVersion']);
        $this->assertSame('cashless-union-php-mcp', $init['body']['result']['serverInfo']['name']);

        $notif = handleMcpJsonRpcRequest([
            'jsonrpc' => '2.0',
            'method' => 'notifications/initialized',
        ], $noop);

        $this->assertSame(202, $notif['httpStatus']);
        $this->assertNull($notif['body']);
    }

    public function testToolsListAndToolsCall(): void
    {
        $executor = static function (string $name, array $args): array {
            if ($name === 'get_certificate_types') {
                return ['count' => 1, 'union_id' => $args['union_id'] ?? null];
            }
            throw new \RuntimeException('Simulated failure');
        };

        $list = handleMcpJsonRpcRequest([
            'jsonrpc' => '2.0',
            'id' => 2,
            'method' => 'tools/list',
        ], $executor);

        $this->assertSame(200, $list['httpStatus']);
        $toolNames = array_column($list['body']['result']['tools'], 'name');
        $this->assertSame([
            'mcp_health_status',
            'list_unions_with_addresses',
            'get_geo_addresses',
            'list_addresses',
            'get_fee_info',
            'list_birth_records',
            'get_birth_record',
            'get_birth_pdf_download_link',
            'get_birth_office_address_options',
            'create_birth_record',
            'update_birth_record',
            'delete_birth_record',
            'get_certificate_types',
            'submit_certificate_application',
            'check_application_status',
            'get_application_pdf_link',
            'get_certificate_download_link',
            'list_unions',
            'resolve_union_from_address',
            'submit_warish_application',
            'submit_warish_applications_bulk',
            'submit_trade_license_application',
            'get_application_details',
            'list_applications_by_phone_or_nid',
            'list_applications_by_identifier',
            'list_chairman_members',
            'get_union_contacts',
            'get_union_details',
            'list_applications',
            'get_dashboard_stats',
            'review_application',
            'approve_application',
            'reject_application',
            'submit_family_certificate_application',
            'submit_character_certificate_application',
            'validate_application_payload',
            'bulk_application_status_check',
            'update_application_draft',
            'set_sonod_number',
            'regenerate_certificate_pdf',
            'bulk_warish_member_import_preview',
            'list_business_types',
            'list_ownership_types',
            'suggest_union_and_ward_from_village',
        ], $toolNames);

        $callOk = handleMcpJsonRpcRequest([
            'jsonrpc' => '2.0',
            'id' => 3,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_certificate_types',
                'arguments' => ['union_id' => 5],
            ],
        ], $executor);

        $this->assertFalse($callOk['body']['result']['isError']);
        $this->assertStringContainsString('"union_id": 5', $callOk['body']['result']['content'][0]['text']);

        $callErr = handleMcpJsonRpcRequest([
            'jsonrpc' => '2.0',
            'id' => 4,
            'method' => 'tools/call',
            'params' => [
                'name' => 'check_application_status',
                'arguments' => [],
            ],
        ], $executor);

        $this->assertTrue($callErr['body']['result']['isError']);
        $this->assertStringContainsString('Tool execution failed', $callErr['body']['result']['content'][0]['text']);
        $this->assertSame('tool_execution_failed', $callErr['body']['result']['error']['code'] ?? null);

        // Authored validation errors surface as actionable hints with a stable code.
        $invalidExecutor = static function (string $name, array $args): array {
            throw new \InvalidArgumentException('Provide union_id or union_code.');
        };
        $callInvalid = handleMcpJsonRpcRequest([
            'jsonrpc' => '2.0',
            'id' => 5,
            'method' => 'tools/call',
            'params' => [
                'name' => 'get_union_details',
                'arguments' => [],
            ],
        ], $invalidExecutor);

        $this->assertTrue($callInvalid['body']['result']['isError']);
        $this->assertStringContainsString('Invalid arguments: Provide union_id or union_code.', $callInvalid['body']['result']['content'][0]['text']);
        $this->assertSame('invalid_arguments', $callInvalid['body']['result']['error']['code'] ?? null);
    }
}
