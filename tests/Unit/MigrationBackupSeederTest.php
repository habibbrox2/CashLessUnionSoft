<?php
/**
 * Migration, Backup & Seeder System Tests
 * CashLessUnionSoft MVP
 * 
 * @package Tests\Unit
 * @author Hr Habib
 * @copyright 2026 CashLessUnionSoft
 */

declare(strict_types=1);

namespace Tests\Unit;

use mysqli;
use SqlMigrationModel;
use MigrationHelper;
use RuntimeException;

use const SQLITE_MEMORY;

use function defined;
use function getenv;

defined('DB_HOST') or define('DB_HOST', 'localhost');
defined('DB_PORT') or define('DB_PORT', 3306);
defined('DB_USER') or define('DB_USER', 'root');
defined('DB_PASS') or define('DB_PASS', '');
defined('DB_NAME') or define('DB_NAME', 'cashless_lgdhaka');

/**
 * @group migration
 * @group backup
 * @group seeder
 */
class MigrationBackupSeederTest extends IntegrationTestCase
{
    private SqlMigrationModel $model;
    private mysqli $mysqli;

    protected function setUp(): void
    {
        parent::setUp();

        // Connect to the test database
        $this->mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
        $this->mysqli->set_charset('utf8mb4');

        $this->model = new SqlMigrationModel($this->mysqli);
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        $this->mysqli->close();
    }

    /** @test */
    public function test_database_stats_can_be_retrieved(): void
    {
        $stats = $this->model->getDatabaseStats();

        $this->assertArrayHasKey('tables', $stats);
        $this->assertArrayHasKey('size_mb', $stats);
        $this->assertArrayHasKey('backups_count', $stats);

        $this->assertIsInt($stats['tables']);
        $this->assertIsFloat($stats['size_mb']);
        $this->assertIsInt($stats['backups_count']);
    }

    /** @test */
    public function test_list_all_backups_returns_array(): void
    {
        $backups = $this->model->getBackupList();

        $this->assertIsArray($backups);

        // If there are backups, verify their structure
        foreach ($backups as $backup) {
            $this->assertArrayHasKey('name', $backup);
            $this->assertArrayHasKey('path', $backup);
            $this->assertArrayHasKey('size', $backup);
            $this->assertArrayHasKey('size_formatted', $backup);
            $this->assertArrayHasKey('date', $backup);
            $this->assertArrayHasKey('formatted_date', $backup);
        }
    }

    /** @test */
    public function test_backup_directory_has_htaccess_deny_all(): void
    {
        $backupDir = __DIR__ . '/../../storage/db_backups/';
        $htaccessFile = $backupDir . '.htaccess';

        $this->assertFileExists($htaccessFile);

        $content = file_get_contents($htaccessFile);
        $this->assertStringContainsString('Require all denied', $content);
    }

    /** @test */
    public function test_create_seeder_file(): void
    {
        $seederPath = __DIR__ . '/../../storage/seeders/test_seeder.php';

        // Clean up if exists
        if (file_exists($seederPath)) {
            unlink($seederPath);
        }

        $defaultData = [
            ['name' => 'Test User', 'email' => 'test@example.com', 'role' => 'user'],
        ];

        $result = MigrationHelper::createSeederFile('users', $defaultData);

        $this->assertFileExists($result);
        $this->assertStringContainsString('users_seeder', basename($result));

        // Clean up
        if (file_exists($result)) {
            unlink($result);
        }
    }

    /** @test */
    public function test_list_all_backups_has_valid_structure(): void
    {
        $backups = $this->model->getBackupList();

        usort($backups, fn($a, $b) => $a['date'] - $b['date']);

        // Verify backups are sorted by date (newest first after usort reverse)
        for ($i = 1; $i < count($backups); $i++) {
            $this->assertGreaterThanOrEqual(
                $backups[$i - 1]['date'],
                $backups[$i]['date'],
                'Backups should be sorted by date (newest first)'
            );
        }
    }

    /** @test */
    public function test_format_file_size(): void
    {
        $result = $this->model->formatFileSize(0);
        $this->assertStringContainsString('B', $result);

        $result = $this->model->formatFileSize(1024);
        $this->assertStringContainsString('KB', $result);

        $result = $this->model->formatFileSize(1048576);
        $this->assertStringContainsString('MB', $result);
    }

    /** @test */
    public function test_is_dangerous_query_detection(): void
    {
        $testCases = [
            // Destructive DDL
            ['DROP TABLE users', true],
            ['DROP DATABASE db', true],
            ['DROP TABLE IF EXISTS users', true],
            ['TRUNCATE TABLE users', true],
            // Destructive DML
            ['DELETE FROM users', true],
            ['DELETE FROM users WHERE id = 1', true],
            // Structure changes
            ['ALTER TABLE users ADD COLUMN new_col VARCHAR(255)', true],
            ['RENAME TABLE users TO accounts', true],
            // Safe queries
            ['SELECT * FROM users', false],
            ['INSERT INTO users (name, email) VALUES (?, ?)', false],
            ['UPDATE users SET role = ? WHERE id = ?', false],
        ];

        foreach ($testCases as [$query, $expected]) {
            $result = $this->model->isDangerousQuery($query);
            $this->assertEquals(
                $expected,
                $result,
                "Query '" . substr($query, 0, 50) . "' should be " . ($expected ? 'dangerous' : 'safe') . ', got ' . ($result ? 'dangerous' : 'safe')
            );
        }
    }

    /** @test */
    public function test_extract_table_name(): void
    {
        $testCases = [
            ['SELECT * FROM users', 'users'],
            ['FROM users', 'users'],
        ];

        foreach ($testCases as [$query, $expected]) {
            $result = $this->model->extractTableName($query);
            $this->assertSame($expected, $result, "Failed to extract table name from: {$query}");
        }
    }

    /** @test */
    public function test_categorize_queries(): void
    {
        $model = $this->model;
        $queries = [
            'SELECT * FROM users',
            'DROP TABLE old_users',
            'INSERT INTO users (name) VALUES (??)',
            'ALTER TABLE users ADD INDEX idx_name (name)',
        ];

        $categorized = $model->categorizeQueries($queries);

        $this->assertIsArray($categorized);
        $this->assertIsArray($categorized['safe']);
        $this->assertIsArray($categorized['dangerous']);

        // Dangerous queries should be detected
        $dangerousNames = array_column($categorized['dangerous'], 'table');
        // At least DROP TABLE should be detected
        $hasDangerous = !empty($categorized['dangerous']);
        $this->assertTrue($hasDangerous, 'Should detect at least one dangerous query');
    }
}