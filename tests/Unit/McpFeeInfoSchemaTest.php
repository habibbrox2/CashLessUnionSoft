<?php

use PHPUnit\Framework\TestCase;

final class McpFeeInfoSchemaTest extends TestCase
{
    public function testGetFeeInfoSelectsOnlyColumnsPresentInFeeManageSchema(): void
    {
        $root = dirname(__DIR__, 2);
        $schemaSql = file_get_contents(__DIR__ . '/../fixtures/fee_manage_schema.sql');
        $controller = file_get_contents($root . '/app/Http/Controllers/McpApiController.php');

        self::assertIsString($schemaSql);
        self::assertIsString($controller);

        self::assertSame(
            1,
            preg_match(
                '/CREATE TABLE `fee_manage` \((.*?)\) ENGINE=/s',
                $schemaSql,
                $tableMatch
            ),
            'The fee_manage schema fixture must define fee_manage.'
        );

        preg_match_all('/^\s*`([^`]+)`/m', $tableMatch[1], $columnMatches);
        $schemaColumns = $columnMatches[1];

        $this->assertSame(['fee_id', 'fee_name', 'fee_value'], $schemaColumns);

        self::assertSame(
            1,
            preg_match(
                "/case 'get_fee_info':(.*?)case 'get_certificate_types':/s",
                $controller,
                $toolMatch
            ),
            'The MCP get_fee_info executor must exist.'
        );

        $this->assertStringNotContainsString('fee_description', $toolMatch[1]);
        preg_match_all('/SELECT\s+([a-z_, \t]+)\s+FROM\s+fee_manage/i', $toolMatch[1], $selectMatches);
        $this->assertCount(2, $selectMatches[1], 'Both single-fee and all-fees queries must be covered.');

        foreach ($selectMatches[1] as $selectedColumns) {
            $selected = array_map('trim', explode(',', $selectedColumns));
            foreach ($selected as $column) {
                $this->assertContains($column, $schemaColumns, "Unknown fee_manage column selected: {$column}");
            }
        }
    }
}
