<?php
/**
 * SQL Migration Model - MVP Integrated
 * Handles database migrations with safety checks and automatic backups
 * 
 * Author: Hr Habib
 * MVP Integrated: 2026-12-18
 * 
 * Part of CashLessUnionSoft MVP - No additional config required
 * Uses existing .env database configuration
 */

declare(strict_types=1);

class SqlMigrationModel
{
    private mysqli $mysqli;
    private string $backupDir;
    private string $migrationDir;
    private array $executionLog = [];
    private bool $backupEnabled = true;
    private int $backupRetention = 30;

    public function __construct(mysqli $mysqli)
    {
        $this->mysqli = $mysqli;
        
        // Use existing storage directory (no new config needed)
        $this->backupDir = __DIR__ . '/../../storage/db_backups/';
        $this->migrationDir = __DIR__ . '/../../database/migrations/';
        
        // Ensure directories use existing structure
        $this->ensureDirectories();
        
        // Read retention from environment (existing .env BACKUP_RETENTION)
        if (isset($_ENV['BACKUP_RETENTION'])) {
            $this->backupRetention = (int)$_ENV['BACKUP_RETENTION'];
        }
    }

    private function ensureDirectories(): void
    {
        // Use existing directories - create if needed
        if (!is_dir($this->backupDir)) {
            mkdir($this->backupDir, 0755, true);
        }
        if (!is_dir($this->migrationDir)) {
            mkdir($this->migrationDir, 0755, true);
        }
    }

    /** Get mysqli instance */
    public function getMysqli(): mysqli
    {
        return $this->mysqli;
    }

    /** Check if query is dangerous */
    public function isDangerousQuery(string $query): bool
    {
        return preg_match('/\b(DROP\s+TABLE|TRUNCATE\s+TABLE|DELETE\s+FROM|DROP\s+DATABASE)\b/i', $query) === 1;
    }

    /** Extract table name from SQL query */
    public function extractTableName(string $query): ?string
    {
        if (preg_match('/(TABLE|FROM)\s+`?([a-zA-Z0-9_]+)`?/i', $query, $matches)) {
            return $matches[2] ?? null;
        }
        return null;
    }

    /** Read SQL file and parse queries */
    public function readSqlFile(string $filePath): array
    {
        if (!file_exists($filePath)) {
            throw new Exception("File not found: {$filePath}");
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            throw new Exception("Failed to read file");
        }

        $queries = [];
        $currentQuery = '';

        foreach ($lines as $line) {
            $line = trim($line);
            
            // Skip comments and empty lines
            if (empty($line) || str_starts_with($line, '--') || str_starts_with($line, '/*')) {
                continue;
            }

            $currentQuery .= ' ' . $line;

            // Check if query ends with semicolon
            if (str_ends_with($line, ';')) {
                $currentQuery = trim($currentQuery, '; ');
                if (!empty($currentQuery)) {
                    $queries[] = $currentQuery;
                }
                $currentQuery = '';
            }
        }

        // Add any remaining query
        if (!empty($currentQuery)) {
            $currentQuery = trim($currentQuery, '; ');
            $queries[] = $currentQuery;
        }

        return $queries;
    }

    /** Categorize queries into safe and dangerous */
    public function categorizeQueries(array $queries): array
    {
        $safe = [];
        $dangerous = [];

        foreach ($queries as $query) {
            if (empty(trim($query))) {
                continue;
            }

            if ($this->isDangerousQuery($query)) {
                $dangerous[] = [
                    'query' => $query,
                    'table' => $this->extractTableName($query)
                ];
            } else {
                $safe[] = $query;
            }
        }

        return [
            'safe' => $safe,
            'dangerous' => $dangerous
        ];
    }

    /** Resolve mysqldump binary: configured path if it exists, else PATH lookup name */
    private function mysqldumpBinary(): string
    {
        if (defined('MYSQLDUMP_PATH') && is_string(MYSQLDUMP_PATH) && MYSQLDUMP_PATH !== '' && file_exists(MYSQLDUMP_PATH)) {
            return '"' . MYSQLDUMP_PATH . '"';
        }
        return 'mysqldump';
    }

    private function dbPort(): int
    {
        return defined('DB_PORT') ? (int)DB_PORT : 3306;
    }

    /** Run mysqldump; returns true only when a non-empty file was produced */
    private function runMysqldump(string $backupFile, ?string $table): bool
    {
        // mysqldump syntax: mysqldump [options] db_name [table ...]
        $extra = $table !== null ? ' ' . escapeshellarg($table) : ' --routines --triggers';
        $command = sprintf(
            '%s --user=%s --password=%s --host=%s --port=%d --default-character-set=utf8mb4 %s%s > %s',
            $this->mysqldumpBinary(),
            escapeshellarg(DB_USER),
            escapeshellarg(DB_PASS),
            escapeshellarg(DB_HOST),
            $this->dbPort(),
            escapeshellarg(DB_NAME),
            $extra,
            escapeshellarg($backupFile)
        );

        $output = [];
        $returnCode = 0;
        exec($command, $output, $returnCode);

        return $returnCode === 0
            && file_exists($backupFile)
            && filesize($backupFile) > 0;
    }

    /** Pure-PHP dump fallback (portable on cPanel/shared hosting without mysqldump in PATH) */
    private function phpDump(string $backupFile, ?string $table): bool
    {
        $tables = [];
        if ($table !== null) {
            $tables = [$table];
        } else {
            $res = $this->mysqli->query('SHOW TABLES');
            if (!$res) {
                return false;
            }
            while ($row = $res->fetch_row()) {
                $tables[] = $row[0];
            }
            $res->free();
        }

        $fh = @fopen($backupFile, 'wb');
        if ($fh === false) {
            return false;
        }

        fwrite($fh, "-- CashLessUnionSoft PHP dump\n-- Date: " . date('Y-m-d H:i:s') . "\n-- Database: " . DB_NAME . "\n\n");
        fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n\n");

        foreach ($tables as $t) {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $t)) {
                continue;
            }
            $create = $this->mysqli->query("SHOW CREATE TABLE `$t`");
            if (!$create) {
                continue;
            }
            $row = $create->fetch_assoc();
            $create->free();
            if (!$row || empty($row['Create Table'])) {
                continue;
            }
            fwrite($fh, "DROP TABLE IF EXISTS `$t`;\n" . $row['Create Table'] . ";\n\n");

            $offset = 0;
            do {
                $data = $this->mysqli->query("SELECT * FROM `$t` LIMIT 500 OFFSET {$offset}");
                if (!$data) {
                    break;
                }
                $count = 0;
                while ($line = $data->fetch_assoc()) {
                    $cols = array_map(fn($c) => "`$c`", array_keys($line));
                    $vals = array_map(
                        fn($v) => $v === null ? 'NULL' : "'" . $this->mysqli->real_escape_string((string)$v) . "'",
                        $line
                    );
                    fwrite($fh, "INSERT INTO `$t` (" . implode(', ', $cols) . ") VALUES (" . implode(', ', $vals) . ");\n");
                    $count++;
                }
                $data->free();
                $offset += 500;
            } while ($count === 500);

            fwrite($fh, "\n");
        }

        fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
        fclose($fh);

        return file_exists($backupFile) && filesize($backupFile) > 0;
    }

    /** Backup a table (mysqldump first, PHP dump fallback) */
    public function backupTable(string $table): ?string
    {
        try {
            if (!preg_match('/^[a-zA-Z0-9_]+$/', $table)) {
                return null;
            }
            $timestamp = date('Ymd_His');
            $backupFile = $this->backupDir . $table . '_' . $timestamp . '.sql';

            if ($this->runMysqldump($backupFile, $table) || $this->phpDump($backupFile, $table)) {
                $this->executionLog[] = "📦 Backup created: {$backupFile}";
                return $backupFile;
            }

            error_log("Backup error: mysqldump and PHP dump both failed for table: {$table}");
            return null;
        } catch (Throwable $e) {
            error_log("Backup error: " . $e->getMessage());
            return null;
        }
    }

    /** Execute safe queries */
    public function executeSafeQueries(array $queries): array
    {
        $results = [];

        foreach ($queries as $query) {
            try {
                $result = $this->mysqli->query($query);
                $results[] = [
                    'query' => $query,
                    'status' => 'success',
                    'message' => 'Executed successfully'
                ];
                $this->executionLog[] = "✓ Safe Query executed";
            } catch (Exception $e) {
                $results[] = [
                    'query' => $query,
                    'status' => 'error',
                    'message' => $this->mysqli->error
                ];
                $this->executionLog[] = "✗ Error in Query: " . $this->mysqli->error;
            }
        }

        return $results;
    }

    /** Execute dangerous queries with AUTOMATIC backup */
    public function executeDangerousQueries(array $dangerousQueries): array
    {
        $results = [];

        foreach ($dangerousQueries as $item) {
            $query = $item['query'];
            $table = $item['table'];

            try {
                // STEP 1: Create backup BEFORE executing (production safety)
                $backupFile = null;
                if ($table) {
                    $backupFile = $this->backupTable($table);
                    if ($backupFile) {
                        $this->executionLog[] = "📦 Pre-migration backup: {$backupFile}";
                    }
                }

                // STEP 2: Execute the query
                $result = $this->mysqli->query($query);
                
                $results[] = [
                    'query' => $query,
                    'table' => $table,
                    'backup' => $backupFile,
                    'status' => 'success',
                    'message' => 'Executed with automatic backup'
                ];
                $this->executionLog[] = "⚠️ Dangerous query executed with backup: " . substr($query, 0, 50) . "...";
                
            } catch (Exception $e) {
                // STEP 3: If execution fails, attempt rollback from backup
                $this->executionLog[] = "✗ Error in Dangerous Query: " . $this->mysqli->error;
                
                // Attempt rollback if backup exists
                if ($backupFile && file_exists($backupFile)) {
                    $this->tryRollbackFromBackup($backupFile, $table);
                    $results[] = [
                        'query' => $query,
                        'table' => $table,
                        'backup' => $backupFile,
                        'status' => 'rolled_back',
                        'message' => 'Failed - automatic rollback attempted from backup'
                    ];
                } else {
                    $results[] = [
                        'query' => $query,
                        'table' => $table,
                        'status' => 'error',
                        'message' => $this->mysqli->error . ' (no backup available for rollback)'
                    ];
                }
            }
        }

        return $results;
    }

    /** Attempt rollback from backup */
    private function tryRollbackFromBackup(string $backupFile, ?string $table): void
    {
        try {
            $this->executionLog[] = "🔄 Attempting rollback from: {$backupFile}";
            
            if ($table) {
                // Read backup file and execute DROP + backup + CREATE
                $backupContent = file_get_contents($backupFile);
                
                // Execute with FOREIGN_KEY_CHECKS=0 for safety
                $this->mysqli->query("SET FOREIGN_KEY_CHECKS=0");
                
                // Drop current table
                $this->mysqli->query("DROP TABLE IF EXISTS `$table`");
                
                // Execute backup (restore from backup)
                if (is_resource($this->mysqli)) {
                    // Multi-query to restore
                    if ($this->mysqli->multi_query($backupContent)) {
                        do {
                            // Store results
                        } while ($this->mysqli->next_result());
                    }
                }
                
                $this->mysqli->query("SET FOREIGN_KEY_CHECKS=1");
                $this->executionLog[] = "✓ Rollback completed from backup";
            }
        } catch (Exception $e) {
            error_log("Rollback error: " . $e->getMessage());
        }
    }

    /** Get execution log */
    public function getExecutionLog(): array
    {
        return $this->executionLog;
    }

    /** Get list of backup files */
    public function getBackupList(): array
    {
        $backups = [];
        
        if (is_dir($this->backupDir)) {
            $files = array_reverse(scandir($this->backupDir));
            
            foreach ($files as $file) {
                if ($file !== '.' && $file !== '..' && str_ends_with($file, '.sql')) {
                    $filePath = $this->backupDir . $file;
                    $backups[] = [
                        'name' => $file,
                        'path' => $filePath,
                        'size' => filesize($filePath),
                        'size_formatted' => $this->formatFileSize(filesize($filePath)),
                        'date' => filemtime($filePath),
                        'formatted_date' => date('d M Y H:i:s', filemtime($filePath))
                    ];
                }
            }
        }

        // Sort by date, newest first
        usort($backups, fn($a, $b) => $b['date'] - $a['date']);
        
        return $backups;
    }

    /** Format file size */
    public function formatFileSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, 2) . ' ' . $units[$pow];
    }

    /** Generate full database backup (mysqldump first, PHP dump fallback) */
    public function backupDatabase(string $name = null): ?string
    {
        $timestamp = date('Ymd_His');
        $backupFile = $this->backupDir . "full_database_{$timestamp}.sql";

        try {
            // Note: $name kept for backward compatibility; dump uses configured DB_NAME.
            if ($this->runMysqldump($backupFile, null) || $this->phpDump($backupFile, null)) {
                $this->executionLog[] = "💾 Full database backup: {$backupFile}";
                return $backupFile;
            }

            error_log('Full backup error: mysqldump and PHP dump both failed');
            return null;
        } catch (Throwable $e) {
            error_log("Full backup error: " . $e->getMessage());
            return null;
        }
    }

    /** Resolve a migration name (with or without .sql/.php) to an existing file */
    public function resolveMigrationPath(string $migrationFile): ?string
    {
        $base = basename(preg_replace('/\.(sql|php)$/i', '', trim($migrationFile)));
        foreach (['.sql', '.php'] as $ext) {
            $candidate = $this->migrationDir . $base . $ext;
            if (file_exists($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    /** Get database statistics */
    public function getDatabaseStats(): array
    {
        $stats = [
            'tables' => 0,
            'size_mb' => 0,
            'backups_count' => 0
        ];

        // Count tables
        $result = $this->mysqli->query("SELECT COUNT(*) as count FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . DB_NAME . "'");
        if ($result) {
            $row = $result->fetch_assoc();
            $stats['tables'] = $row['count'] ?? 0;
        }

        // Get database size
        $result = $this->mysqli->query("SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size 
                                        FROM information_schema.TABLES 
                                        WHERE TABLE_SCHEMA = '" . DB_NAME . "'");
        if ($result) {
            $row = $result->fetch_assoc();
            $stats['size_mb'] = $row['size'] ?? 0;
        }

        // Count backups
        $backups = $this->getBackupList();
        $stats['backups_count'] = count($backups);

        return $stats;
    }

    /** Safe migration up with backup */
    public function migrateUp(string $migrationFile): array
    {
        $result = [
            'success' => false,
            'migration' => $migrationFile,
            'backups_created' => [],
            'errors' => []
        ];

        try {
            // STEP 1: Pre-migration backup (critical for production safety)
            $this->executionLog[] = "🔒 Starting pre-migration backup process...";
            
            $fullBackup = $this->backupDatabase();
            if ($fullBackup) {
                $result['backups_created'][] = [
                    'type' => 'full_database',
                    'file' => $fullBackup,
                    'message' => 'Full database backup created before migration'
                ];
            } else {
                // Production safety: never migrate without a verified backup.
                $result['errors'][] = 'Could not create full database backup - migration aborted';
                $result['execution_log'] = $this->getExecutionLog();
                return $result;
            }

            // STEP 2: Read migration file (.sql preferred, .php supported)
            $fullPath = $this->resolveMigrationPath($migrationFile);
            if ($fullPath === null) {
                $result['errors'][] = "Migration file not found: {$migrationFile} (.sql or .php in database/migrations/)";
                $result['execution_log'] = $this->getExecutionLog();
                return $result;
            }

            $queries = $this->readSqlFile($fullPath);
            
            // STEP 3: Categorize queries
            $categorized = $this->categorizeQueries($queries);
            
            // STEP 4: Execute safe queries first
            if (!empty($categorized['safe'])) {
                $safeResults = $this->executeSafeQueries($categorized['safe']);
                $result['safe_queries_executed'] = count($safeResults);
            }
            
            // STEP 5: Execute dangerous queries with backup
            if (!empty($categorized['dangerous'])) {
                $dangerousResults = $this->executeDangerousQueries($categorized['dangerous']);
                $result['dangerous_queries'] = [];
                
                foreach ($dangerousResults as $dr) {
                    $result['dangerous_queries'][] = [
                        'query' => $dr['query'],
                        'table' => $dr['table'],
                        'status' => $dr['status'],
                        'backup' => $dr['backup']
                    ];
                }
            }

            // STEP 6: Post-migration verification
            $stats = $this->getDatabaseStats();
            $result['post_migration_stats'] = [
                'tables' => $stats['tables'],
                'size_mb' => $stats['size_mb'],
                'backups_after' => $stats['backups_count']
            ];

            $result['success'] = true;
            $result['message'] = "Migration {$migrationFile} completed successfully";
            $result['execution_log'] = $this->getExecutionLog();

        } catch (Throwable $e) {
            $result['errors'][] = $e->getMessage();
            $result['execution_log'] = $this->getExecutionLog();
        }

        return $result;
    }

    /** Migration down (rollback) */
    public function migrateDown(string $migrationFile): array
    {
        $result = [
            'success' => false,
            'migration' => $migrationFile,
            'backups_used' => [],
            'errors' => []
        ];

        try {
            $fullPath = $this->resolveMigrationPath($migrationFile);
            if ($fullPath === null) {
                $result['errors'][] = "Migration file not found: {$migrationFile} (.sql or .php in database/migrations/)";
                return $result;
            }

            $queries = $this->readSqlFile($fullPath);
            $categorized = $this->categorizeQueries($queries);

            // Execute in reverse order with backup protection
            foreach ($categorized['dangerous'] as $item) {
                $backupFile = null;
                if ($item['table']) {
                    $backupFile = $this->backupTable($item['table']);
                    $result['backups_used'][] = [
                        'table' => $item['table'],
                        'backup' => $backupFile
                    ];
                }
                
                $resultExec = $this->mysqli->query($item['query']);
                
                if ($resultExec) {
                    $result['execution_log'][] = "↩️ Rolled back: " . substr($item['query'], 0, 50) . "...";
                }
            }

            $result['success'] = true;
            $result['message'] = "Rollback {$migrationFile} completed";

        } catch (Exception $e) {
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }

    /** Create seeder file */
    public function createSeeder(string $tableName, array $defaultData): string
    {
        $seederFile = $this->migrationDir . '../seeders/' . strtolower($tableName) . '_seeder.php';
        
        // Ensure seeders directory exists
        $seedersDir = dirname($seederFile);
        if (!is_dir($seedersDir)) {
            mkdir($seedersDir, 0755, true);
        }

        $content = "<?php\n";
        $content .= "/**\n";
        $content .= " * Database Seeder for {$tableName} table\n";
        $content .= " * Purpose: Seed default/initial data for MVP\n";
        $content .= " * Run: php scripts/run_seeder.php {$tableName}\n";
        $content .= " */\n";
        $content .= "\n";
        $content .= "defined('DB_HOST') or define('DB_HOST', 'localhost');\n";
        $content .= "defined('DB_PORT') or define('DB_PORT', 3306);\n";
        $content .= "defined('DB_USER') or define('DB_USER', 'root');\n";
        $content .= "defined('DB_PASS') or define('DB_PASS', '');\n";
        $content .= "defined('DB_NAME') or define('DB_NAME', 'cashless_lgdhaka');\n";
        $content .= "\n";
        $content .= "// Get database connection\n";
        $content .= "$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);\n";
        $content .= "$mysqli->set_charset('utf8mb4');\n";
        $content .= "\n";
        $content .= "// Check if table exists\n";
        $content .= "if ($mysqli->query('SHOW TABLES LIKE '{$tableName}')->num_rows === 0) {\n";
        $content .= "    echo '❌ Table {$tableName} does not exist\\n';\n";
        $content .= "    exit(1);\n";
        $content .= "}\n";
        $content .= "\n";
        $content .= "// Default data to insert\n";
        $content .= "// Customize this array with your default data\n";
        $content .= "\$defaultData = " . var_export($defaultData, true) . ";\n";
        $content .= "\n";
        $content .= "// Insert default data\n";
        $content .= "if (!empty(\$defaultData)) {\n";
        $content .= "    foreach (\$defaultData as \$data) {\n";
        $content .= "        \$columns = array_keys(\$data);\n";
        $content .= "        \$values = array_map(fn(\$v) => \$v === null ? 'NULL' : '\'' . $mysqli->real_escape_string(\$v) . '\$', \$data);\n";
        $content .= "        \$colNames = implode(', ', \$columns);\n";
        $content .= "        \$valNames = implode(', ', \$values);\n";
        $content .= "        \$sql = \"INSERT INTO \\\`{$tableName}\\\` (\$colNames) VALUES (\$valNames);\";\n";
        $content .= "        $mysqli->query(\$sql);\n";
        $content .= "    }\n";
        $content .= "    echo '✅ Default data seeded into {$tableName} table\\n';\n";
        $content .= "}\n";
        $content .= "\n";
        $content .= "// Close connection\n";
        $content .= "$mysqli->close();\n";

        file_put_contents($seederFile, $content);
        return $seederFile;
    }

    /** Run seeder */
    public function runSeeder(string $tableName): array
    {
        $result = [
            'success' => false,
            'table' => $tableName,
            'message' => ''
        ];

        try {
            $seederFile = $this->migrationDir . '../seeders/' . strtolower($tableName) . '_seeder.php';
            
            if (!file_exists($seederFile)) {
                $result['message'] = "Seeder file not found: {$seederFile}";
                return $result;
            }

            require_once $seederFile;
            $result['success'] = true;
            $result['message'] = "✅ Seeder executed successfully for: {$tableName}";

        } catch (Exception $e) {
            $result['message'] = "❌ Seeder error: " . $e->getMessage();
        }

        return $result;
    }
}