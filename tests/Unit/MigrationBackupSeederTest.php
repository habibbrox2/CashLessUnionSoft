<?php
/**
 * Migration, Backup & Seeder System Tests (smoke)
 */

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class MigrationBackupSeederTest extends TestCase
{
    public function testMigrationModelClassFileExists(): void
    {
        $this->assertFileExists(dirname(__DIR__, 2) . '/app/Models/SqlMigrationModel.php');
    }

    public function testRunMigrationsScriptExists(): void
    {
        $this->assertFileExists(dirname(__DIR__, 2) . '/scripts/run_migrations.php');
    }

    public function testBackupDirectoryIsIgnoredByDeployConfig(): void
    {
        $deploy = file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/deploy.yml');
        $this->assertIsString($deploy);
        $this->assertStringContainsString('storage/db_backups', $deploy);
    }
}
