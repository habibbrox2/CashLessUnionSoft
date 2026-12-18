<?php
/* ==============================================================
 * scripts/run_migrations.php
 * CLI-only database backup / migration / seeder runner.
 *
 * Part of CashLessUnionSoft MVP. Uses the existing .env database
 * configuration — no extra secrets or config required.
 *
 * Usage:
 *   php scripts/run_migrations.php backup
 *   php scripts/run_migrations.php status
 *   php scripts/run_migrations.php migrate [--dry-run]
 *   php scripts/run_migrations.php baseline
 *   php scripts/run_migrations.php seed [table ...]
 *
 * Safety:
 *   - `migrate` and `baseline` create ONE full backup and verify it
 *     BEFORE touching the schema. If the backup fails, they abort.
 *   - Applied migrations are recorded in `schema_migrations`, so
 *     re-runs are idempotent (only pending files execute).
 *   - First-time adoption on a live DB: run `baseline` once (records
 *     files that were applied manually), afterwards `migrate` only
 *     applies NEW files.
 * ============================================================== */

$isCli = PHP_SAPI === 'cli' || PHP_SAPI === 'phpdbg';
if (!$isCli) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    echo '403 Forbidden: this tool runs from the command line only.';
    exit(1);
}

// ---- Load .env (same pattern as scripts/db_backup_tool.php) ----
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') {
            continue;
        }
        if (strpos($line, '=') !== false) {
            [$key, $value] = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value, " \t\n\r\x00\x0B\"'");
            if (!isset($_ENV[$key]) && !getenv($key)) {
                $_ENV[$key] = $value;
            }
        }
    }
}

foreach ([
    'DB_HOST' => 'localhost',
    'DB_PORT' => 3306,
    'DB_USER' => '',
    'DB_PASS' => '',
    'DB_NAME' => '',
    'DB_CHARSET' => 'utf8mb4',
] as $const => $default) {
    if (!defined($const)) {
        define($const, $_ENV[$const] ?? getenv($const) ?: $default);
    }
}

if (empty(DB_USER) || empty(DB_NAME)) {
    fwrite(STDERR, "Database credentials not configured in .env (DB_USER/DB_NAME empty).\n");
    exit(1);
}

require_once __DIR__ . '/../app/Models/SqlMigrationModel.php';

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_time_limit(0);

function cliMysqli(): mysqli
{
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, (int)DB_PORT);
    $db->set_charset('utf8mb4');
    return $db;
}

function migrationFiles(): array
{
    $dir = __DIR__ . '/../database/migrations/';
    $files = [];
    foreach (['*.sql', '*.php'] as $pattern) {
        foreach (glob($dir . $pattern) ?: [] as $f) {
            // Skip editor/backup copies
            if (str_contains($f, '.bak') || str_contains(basename($f), '.pre-')) {
                continue;
            }
            $files[] = basename($f);
        }
    }
    sort($files);
    return $files;
}

function ensureTrackingTable(mysqli $db): void
{
    $db->query(
        "CREATE TABLE IF NOT EXISTS schema_migrations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(255) UNIQUE NOT NULL,
            executed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
    );
}

/** Columns of schema_migrations if the table exists, else null. (Queried
 *  fresh each call: the table may be created between calls.) */
function trackingColumns(mysqli $db): ?array
{
    $exists = $db->query("SHOW TABLES LIKE 'schema_migrations'")->num_rows > 0;
    if (!$exists) {
        return null;
    }
    $res = $db->query('SHOW COLUMNS FROM schema_migrations');
    return array_column($res->fetch_all(MYSQLI_ASSOC), 'Field');
}

/** Name column: `migration` (this runner) or legacy `migration_name`. */
function trackingNameColumn(mysqli $db): ?string
{
    $cols = trackingColumns($db);
    if ($cols === null) {
        return null;
    }
    if (in_array('migration', $cols, true)) {
        return 'migration';
    }
    if (in_array('migration_name', $cols, true)) {
        return 'migration_name';
    }
    return null;
}

function appliedMigrations(mysqli $db): array
{
    $col = trackingNameColumn($db);
    if ($col === null) {
        return [];
    }
    $res = $db->query("SELECT `$col` AS migration FROM schema_migrations ORDER BY id");
    $rows = $res->fetch_all(MYSQLI_ASSOC);
    return array_column($rows, 'migration');
}

function recordMigration(mysqli $db, string $file): void
{
    $col = trackingNameColumn($db);
    if ($col === null) {
        return;
    }
    $cols = trackingColumns($db) ?? [];
    // Legacy schema has status/completed_at — mark completed explicitly.
    if ($col === 'migration_name' && in_array('status', $cols, true)) {
        $extra = in_array('completed_at', $cols, true) ? ", `status`, `completed_at`) VALUES (?, 'completed', NOW()" : ", `status`) VALUES (?, 'completed'";
        $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (`migration_name`{$extra})");
    } else {
        $stmt = $db->prepare("INSERT IGNORE INTO schema_migrations (`{$col}`) VALUES (?)");
    }
    $stmt->bind_param('s', $file);
    $stmt->execute();
    $stmt->close();
}

function pruneBackups(int $retentionDays): int
{
    $dir = __DIR__ . '/../storage/db_backups/';
    if (!is_dir($dir)) {
        return 0;
    }
    $cutoff = time() - max(1, $retentionDays) * 86400;
    $deleted = 0;
    foreach (glob($dir . '*.sql') ?: [] as $f) {
        if (filemtime($f) !== false && filemtime($f) < $cutoff && @unlink($f)) {
            $deleted++;
        }
    }
    return $deleted;
}

function retentionDays(): int
{
    $v = $_ENV['BACKUP_RETENTION'] ?? getenv('BACKUP_RETENTION') ?: 30;
    return max(1, (int)$v);
}

function doBackup(SqlMigrationModel $model): string
{
    $file = $model->backupDatabase();
    if ($file === null || !file_exists($file) || filesize($file) === 0) {
        throw new RuntimeException('Full database backup failed - aborting');
    }
    $pruned = pruneBackups(retentionDays());
    printf("Backup OK: %s (%.2f MB)%s\n", $file, filesize($file) / 1048576, $pruned ? " [pruned {$pruned} old]" : '');
    return $file;
}

function cmdStatus(mysqli $db): int
{
    $files = migrationFiles();
    $applied = array_flip(appliedMigrations($db));
    printf("%-55s %s\n", 'MIGRATION', 'STATUS');
    foreach ($files as $f) {
        printf("%-55s %s\n", $f, isset($applied[$f]) ? 'applied' : 'PENDING');
    }
    printf("\n%d file(s), %d applied\n", count($files), count($applied));
    return 0;
}

function cmdMigrate(SqlMigrationModel $model, mysqli $db, bool $dryRun): int
{
    $files = migrationFiles();
    $applied = array_flip(appliedMigrations($db));
    $pending = array_values(array_filter($files, fn($f) => !isset($applied[$f])));

    if (!$pending) {
        echo "No pending migrations.\n";
        return 0;
    }

    echo "Pending migrations:\n";
    foreach ($pending as $f) {
        echo "  - {$f}\n";
    }

    if ($dryRun) {
        echo "Dry-run: no backup taken, nothing executed.\n";
        return 0;
    }

    // ONE verified full backup before ANY schema change.
    doBackup($model);
    ensureTrackingTable($db);
    if (trackingNameColumn($db) === null) {
        // A pre-existing schema_migrations with an unrecognized shape must
        // never silently re-run everything: abort before executing.
        throw new RuntimeException(
            'schema_migrations exists but has no recognized name column (migration/migration_name) - aborting. Inspect SHOW CREATE TABLE schema_migrations.'
        );
    }

    $migrationDir = __DIR__ . '/../database/migrations/';
    foreach ($pending as $f) {
        $path = $migrationDir . $f;
        echo "Applying {$f} ...\n";

        if (str_ends_with($f, '.php')) {
            // PHP migrations are executed as scripts (up direction).
            $out = [];
            $code = 0;
            exec('php ' . escapeshellarg($path) . ' up 2>&1', $out, $code);
            if ($code !== 0) {
                fwrite(STDERR, "Migration failed: {$f}\n" . implode("\n", $out) . "\n");
                fwrite(STDERR, "Restore from the backup printed above if needed.\n");
                return 1;
            }
            recordMigration($db, $f);
            echo "  OK\n";
            continue;
        }

        $queries = $model->readSqlFile($path);

        // FILE ORDER execution (never safe-before-dangerous reordering).
        // Note: MySQL DDL auto-commits, so a mid-file failure leaves earlier
        // statements applied but the file unrecorded; migration files must
        // therefore be written idempotently (IF NOT EXISTS, INSERT IGNORE...).
        $failed = false;
        foreach ($model->executeQueriesInOrder($queries) as $r) {
            if ($r['status'] !== 'success') {
                fwrite(STDERR, "  ERROR ({$r['status']}): {$r['message']}\n");
                $failed = true;
            }
        }

        if ($failed) {
            fwrite(STDERR, "Migration failed, NOT recorded as applied: {$f}\n");
            fwrite(STDERR, "A per-table backup and the full pre-migration backup exist under storage/db_backups/.\n");
            return 1;
        }

        recordMigration($db, $f);
        echo "  OK\n";
    }

    echo "All pending migrations applied.\n";
    return 0;
}

function cmdBaseline(SqlMigrationModel $model, mysqli $db): int
{
    $files = migrationFiles();
    if (!$files) {
        echo "No migration files found.\n";
        return 0;
    }
    doBackup($model);
    ensureTrackingTable($db);
    if (trackingNameColumn($db) === null) {
        throw new RuntimeException(
            'schema_migrations exists but has no recognized name column (migration/migration_name) - aborting baseline.'
        );
    }
    foreach ($files as $f) {
        recordMigration($db, $f);
        echo "Recorded (already applied manually): {$f}\n";
    }
    echo "Baseline complete. Future `migrate` runs will only apply NEW files.\n";
    return 0;
}

function cmdSeed(array $tables, SqlMigrationModel $model): int
{
    $dirs = [__DIR__ . '/../storage/seeders/', __DIR__ . '/../database/seeders/'];
    $files = [];
    foreach ($dirs as $dir) {
        foreach (glob($dir . '*_seeder.php') ?: [] as $f) {
            $files[basename($f, '_seeder.php')] = $f;
        }
    }

    if ($tables) {
        $targets = [];
        foreach ($tables as $t) {
            $key = strtolower($t);
            if (!isset($files[$key])) {
                fwrite(STDERR, "Seeder not found for table: {$t}\n");
                return 1;
            }
            $targets[$key] = $files[$key];
        }
    } else {
        $targets = $files;
    }

    if (!$targets) {
        echo "No seeders found in storage/seeders/ or database/seeders/.\n";
        return 0;
    }

    // Seeders write data: take a verified full backup first.
    doBackup($model);

    foreach ($targets as $name => $file) {
        echo "Seeding {$name} ({$file}) ...\n";
        // Subprocess isolation: a seeder calling exit() cannot kill the
        // remaining seeders or this runner.
        $out = [];
        $code = 0;
        exec('php ' . escapeshellarg($file) . ' 2>&1', $out, $code);
        foreach ($out as $line) {
            echo "  {$line}\n";
        }
        if ($code !== 0) {
            fwrite(STDERR, "Seeder failed (exit {$code}): {$name}\n");
            return 1;
        }
    }
    echo "Seeders done.\n";
    return 0;
}

function usage(): int
{
    echo <<<'TXT'
Database backup / migration / seeder runner (CLI-only, uses .env)

Usage:
  php scripts/run_migrations.php backup
  php scripts/run_migrations.php status
  php scripts/run_migrations.php migrate [--dry-run]
  php scripts/run_migrations.php baseline
  php scripts/run_migrations.php seed [table ...]

backup    Full DB backup to storage/db_backups/ ( retention via BACKUP_RETENTION, default 30d )
status    List migration files vs schema_migrations
migrate   Backup first, then apply pending database/migrations/*.sql (idempotent)
baseline  Backup first, then record existing files as applied WITHOUT executing
seed      Run seeders from storage/seeders/ (all, or named tables)

TXT;
    return 0;
}

// ---- Main ----
$cmd = $argv[1] ?? 'help';
$args = array_slice($argv, 2);

try {
    switch ($cmd) {
        case 'help':
            exit(usage());
        case 'backup':
            $db = cliMysqli();
            doBackup(new SqlMigrationModel($db));
            $db->close();
            exit(0);
        case 'status':
            $db = cliMysqli();
            $code = cmdStatus($db);
            $db->close();
            exit($code);
        case 'migrate':
            $db = cliMysqli();
            $code = cmdMigrate(new SqlMigrationModel($db), $db, in_array('--dry-run', $args, true));
            $db->close();
            exit($code);
        case 'baseline':
            $db = cliMysqli();
            $code = cmdBaseline(new SqlMigrationModel($db), $db);
            $db->close();
            exit($code);
        case 'seed':
            $tables = array_values(array_filter($args, fn($a) => !str_starts_with($a, '--')));
            $db = cliMysqli();
            $code = cmdSeed($tables, new SqlMigrationModel($db));
            $db->close();
            exit($code);
        default:
            fwrite(STDERR, "Unknown command: {$cmd}\n");
            exit(usage() ? 2 : 2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
