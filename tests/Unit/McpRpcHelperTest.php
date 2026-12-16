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
            'list_unions_with_addresses',
            'get_geo_addresses',
            'list_addresses',
            'get_certificate_types',
            'submit_certificate_application',
            'check_application_status',
            'get_certificate_download_link',
            'list_unions',
            'resolve_union_from_address',
            'submit_warish_application',
            'get_application_details',
            'list_applications_by_identifier',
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
    }
}
