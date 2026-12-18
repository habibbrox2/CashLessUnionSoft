<?php
/**
 * SQL Migration Helpers - MVP Integrated
 * Utility functions for database migrations
 * Part of CashLessUnionSoft MVP - No additional config required
 * 
 * Author: Hr Habib
 * Updated: 2026-12-18
 */

declare(strict_types=1);

/**
 * Initialize migration model
 * Uses existing DB configuration from .env
 */
if (!function_exists('getMigrationModel')) {
    function getMigrationModel(mysqli $mysqli): SqlMigrationModel
    {
        return new SqlMigrationModel($mysqli);
    }
}

/**
 * List all backups with details (uses existing storage/db_backups/)
 */
if (!function_exists('listAllBackups')) {
    function listAllBackups(): array
    {
        $backupDir = __DIR__ . '/../../storage/db_backups/';
        $backups = [];

        if (!is_dir($backupDir)) {
            return $backups;
        }

        $files = scandir($backupDir);
        foreach (array_reverse($files) as $file) {
            if ($file !== '.' && $file !== '..' && str_ends_with($file, '.sql')) {
                $filePath = $backupDir . $file;
                $backups[] = [
                    'name' => $file,
                    'path' => $filePath,
                    'size' => filesize($filePath),
                    'size_formatted' => formatBackupSize(filesize($filePath)),
                    'date' => filemtime($filePath),
                    'formatted_date' => date('d M Y H:i:s', filemtime($filePath))
                ];
            }
        }

        // Sort by date, newest first
        usort($backups, fn($a, $b) => $b['date'] - $a['date']);
        
        return $backups;
    }
}

/**
 * Format file size
 */
if (!function_exists('formatBackupSize')) {
    function formatBackupSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));

        return round($bytes, 2) . ' ' . $units[$pow];
    }
}

/**
 * Clean old backups (older than specified days)
 * Uses existing retention from .env BACKUP_RETENTION (default 30)
 */
if (!function_exists('cleanOldBackups')) {
    function cleanOldBackups(int $daysToKeep = null): int
    {
        $backupDir = __DIR__ . '/../../storage/db_backups/';
        $deletedCount = 0;

        if (!is_dir($backupDir)) {
            return 0;
        }

        // Use .env BACKUP_RETENTION if not specified
        if ($daysToKeep === null) {
            $daysToKeep = isset($_ENV['BACKUP_RETENTION']) ? (int)$_ENV['BACKUP_RETENTION'] : 30;
        }

        $cutoffTime = strtotime("-{$daysToKeep} days");
        $files = scandir($backupDir);

        foreach ($files as $file) {
            if ($file !== '.' && $file !== '..' && str_ends_with($file, '.sql')) {
                $filePath = $backupDir . $file;
                $fileTime = filemtime($filePath);

                if ($fileTime && $fileTime < $cutoffTime) {
                    if (unlink($filePath)) {
                        error_log("Deleted old backup: {$file}");
                        $deletedCount++;
                    }
                }
            }
        }

        return $deletedCount;
    }
}

/**
 * Get migration execution log from storage/logs/migrations.log
 */
if (!function_exists('getMigrationLog')) {
    function getMigrationLog(int $limit = 100): array
    {
        $logFile = __DIR__ . '/../../storage/logs/migrations.log';
        $logs = [];

        if (!file_exists($logFile)) {
            return $logs;
        }

        $lines = file($logFile, FILE_IGNORE_NEW_LINES);
        // Reverse so oldest first, then show latest $limit
        $lines = array_reverse($lines);

        $count = 0;
        foreach ($lines as $line) {
            if ($count >= $limit) break;
            if (!empty(trim($line))) {
                // Try to decode as JSON, fallback to text
                $decoded = json_decode($line, true);
                if ($decoded !== null && is_array($decoded)) {
                    $logs[] = $decoded;
                } else {
                    $logs[] = ['text' => $line, 'raw' => true];
                }
                $count++;
            }
        }

        return $logs;
    }
}

/**
 * Export migration log as JSON
 */
if (!function_exists('exportMigrationLog')) {
    function exportMigrationLog(): string
    {
        $logs = getMigrationLog(PHP_INT_MAX);
        return json_encode($logs, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }
}

/**
 * Validate SQL query syntax (basic checks)
 */
if (!function_exists('validateSqlSyntax')) {
    function validateSqlSyntax(string $query, mysqli $mysqli): array
    {
        $errors = [];

        // Check for potentially dangerous keywords in raw form
        $dangerous = ['DROP', 'TRUNCATE', 'DELETE'];
        $upperQuery = strtoupper($query);
        
        foreach ($dangerous as $kw) {
            if (preg_match('/\b' . $kw . '\b/i', $query)) {
                $errors[] = "Query contains {$kw} - ensure backup exists";
            }
        }

        // Check parentheses balance
        if (substr_count($query, '(') !== substr_count($query, ')')) {
            $errors[] = 'Unbalanced parentheses';
        }

        // Try to parse with mysqli (basic check)
        if (@$mysqli->query("EXPLAIN " . $query) === false) {
            // Basic warning only, don't block
            $errors[] = "Query may have syntax issues - verify on test database first";
        }

        return $errors;
    }
}

/**
 * Get database statistics using existing model
 */
if (!function_exists('getDatabaseStats')) {
    function getDatabaseStats(mysqli $mysqli): array
    {
        $stats = [
            'tables' => 0,
            'size' => 0,
            'backups' => count(listAllBackups())
        ];

        $result = $mysqli->query("SELECT COUNT(*) as count FROM information_schema.TABLES WHERE TABLE_SCHEMA = '" . DB_NAME . "'");
        if ($result) {
            $row = $result->fetch_assoc();
            $stats['tables'] = $row['count'] ?? 0;
        }

        $result = $mysqli->query("SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) AS size 
                                  FROM information_schema.TABLES 
                                  WHERE TABLE_SCHEMA = '" . DB_NAME . "'");
        if ($result) {
            $row = $result->fetch_assoc();
            $stats['size'] = $row['size'] ?? 0;
        }

        return $stats;
    }
}

/**
 * Generate migration report (uses existing system)
 */
if (!function_exists('generateMigrationReport')) {
    function generateMigrationReport(mysqli $mysqli): array
    {
        $logs = getMigrationLog();
        $stats = getDatabaseStats($mysqli);
        $backups = listAllBackups();

        $result = [
            'generated_at' => date('Y-m-d H:i:s'),
            'database_stats' => $stats,
            'recent_migrations' => count($logs),
            'total_backups' => count($backups),
            'backup_size_total' => array_sum(array_column($backups, 'size')),
            'recent_activity' => array_slice($logs, 0, 10),
            'migration_tool' => 'SqlMigrationModel (MVP Integrated)'
        ];

        return $result;
    }
}

/**
 * Setup SQL Migration permissions in RBAC (existing function)
 */
if (!function_exists('setupMigrationPermissions')) {
    function setupMigrationPermissions(mysqli $mysqli): void
    {
        require_once __DIR__ . '/../Models/PermissionsManager.php';
        
        $permManager = new PermissionsManager($mysqli);
        
        // Check if permissions already exist
        $stmt = $mysqli->prepare("SELECT COUNT(*) as count FROM permissions WHERE name LIKE 'manage_database_%'");
        $stmt->execute();
        $result = $stmt->get_result();
        $row = $result->fetch_assoc();
        $stmt->close();
        
        if ($row['count'] > 0) {
            return; // Permissions already exist
        }
        
        // Create permissions
        $permissions = [
            [
                'name' => 'manage_database_migrations',
                'module' => 'database',
                'description' => 'Database migration management'
            ],
            [
                'name' => 'view_database_migrations',
                'module' => 'database',
                'description' => 'View database migrations'
            ],
            [
                'name' => 'execute_database_migrations',
                'module' => 'database',
                'description' => 'Execute database migrations'
            ],
            [
                'name' => 'manage_database_backups',
                'module' => 'database',
                'description' => 'Database backup management'
            ]
        ];
        
        foreach ($permissions as $perm) {
            $permManager->createPermission($perm['name'], $perm['module'], $perm['description']);
        }
    }
}

/**
 * Safe migration execution wrapper (MVP integrated)
 * 
 * @param string $migrationFile Migration file name (without .php extension)
 * @param string $direction 'up' or 'down'
 * @return array Migration result with backup info
 */
if (!function_exists('runMigrationSafe')) {
    function runMigrationSafe(string $migrationFile, string $direction = 'up'): array
    {
        // Get mysqli connection (using existing bootstrap)
        require_once __DIR__ . '/../../bootstrap/autoload.php';
        
        // Get DB connection from existing config
        global $mysqli;
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
            // Try to create connection
            $host = DB_HOST ?? 'localhost';
            $port = DB_PORT ?? 3306;
            $user = DB_USER ?? 'root';
            $pass = DB_PASS ?? '';
            $db = DB_NAME ?? 'cashless_lgdhaka';
            
            $mysqli = new mysqli($host, $user, $pass, $db);
            $mysqli->set_charset('utf8mb4');
        }
        
        $model = new SqlMigrationModel($mysqli);
        
        $result = match($direction) {
            'up' => $model->migrateUp($migrationFile),
            'down' => $model->migrateDown($migrationFile),
            default => [
                'success' => false,
                'error' => "Invalid direction: {$direction}. Use 'up' or 'down'"
            ]
        };
        
        // Always log
        error_log("Migration [{$direction}]{$migrationFile}: " . ($result['success'] ? 'SUCCESS' : 'FAILED'));
        
        return $result;
    }
}

/**
 * Create seeder for table (MVP integrated)
 * 
 * @param string $tableName Table name
 * @param array $defaultData Associative array of default data
 * @return string Path to created seeder file
 */
if (!function_exists('createSeederFile')) {
    function createSeederFile(string $tableName, array $defaultData): string
    {
        $seederFile = __DIR__ . '/../../storage/seeders/' . strtolower($tableName) . '_seeder.php';
        
        // Ensure seeders directory exists
        $seedersDir = dirname($seederFile);
        if (!is_dir($seedersDir)) {
            mkdir($seedersDir, 0755, true);
        }

        $content = "<?php\n";
        $content .= "/**\n";
        $content .= " * Database Seeder for {$tableName} table\n";
        $content .= " * Purpose: Seed default data for MVP\n";
        $content .= " * Run: php scripts/run_seeder.php {$tableName}\n";
        $content .= " * Part of CashLessUnionSoft MVP system\n";
        $content .= " */\n";
        $content .= "\n";
        $content .= "// Load configuration and environment\n";
        $content .= "require_once __DIR__ . '/../../config/config.php';\n";
        $content .= "\n";
        $content .= "// Get database connection from existing config\n";
        $content .= "$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);\n";
        $content .= "$mysqli->set_charset('utf8mb4');\n";
        $content .= "\n";
        $content .= "// Verify table exists\n";
        $content .= 'if ($mysqli->query("SHOW TABLES LIKE \'' . $tableName . '\'")->num_rows === 0) {' . "\n";
        $content .= "    echo '❌ Table {$tableName} does not exist. Run migration first.\\n';\n";
        $content .= "    exit(1);\n";
        $content .= "}\n";
        $content .= "\n";
        $content .= "// Default data configuration\n";
        $content .= "// Customize this array with your default data for " . $tableName . "\n";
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
        $content .= "        echo '✅ Inserted: ' . implode(', ', array_keys(\$data)) . \"\\n\";\n";
        $content .= "    }\n";
    $content .= "    echo '✅ Default data seeded into {$tableName} table\\n';\n";
        $content .= "}\n";
        $content .= "\n";
        $content .= "// Close connection and output summary\n";
        $content .= "$mysqli->close();\n";
        $content .= "\n";
        $content .= "// End of seeder - do not modify past this point unless adding new default fields\\n";

        file_put_contents($seederFile, $content);
        return $seederFile;
    }
}

/**
 * Run seeder (MVP integrated)
 * 
 * @param string $tableName Table name to seed
 * @return array Seeding result
 */
if (!function_exists('runSeederSafe')) {
    function runSeederSafe(string $tableName): array
    {
        require_once __DIR__ . '/../../bootstrap/autoload.php';
        
        global $mysqli;
        if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
            $host = DB_HOST ?? 'localhost';
            $user = DB_USER ?? 'root';
            $pass = DB_PASS ?? '';
            $db = DB_NAME ?? 'cashless_lgdhaka';
            $mysqli = new mysqli($host, $user, $pass, $db);
            $mysqli->set_charset('utf8mb4');
        }
        
        $seederFile = __DIR__ . '/../../storage/seeders/' . strtolower($tableName) . '_seeder.php';
        
        $result = [
            'success' => false,
            'table' => $tableName,
            'message' => ''
        ];
        
        if (!file_exists($seederFile)) {
            $result['message'] = "❌ Seeder file not found: {$seederFile}\n";
            $result['message'] .="   Available seeders:\n";
            $seedersDir = __DIR__ . '/../../storage/seeders/';
            if (is_dir($seedersDir)) {
                foreach (glob($seedersDir . '*.php') as $file) {
                    $result['message'] .="   - " . basename($file, '.php') . "\n";
                }
            }
            return $result;
        }
        
        require_once $seederFile;
        
        // Check if $mysqli is available from included file
        if (isset($mysqli) && $mysqli instanceof mysqli) {
            $mysqli->close();
        }
        
        $result['success'] = true;
        $result['message'] = "✅ Seeder executed successfully for: {$tableName}\n";
        $result['message'] .="   Table: {$tableName}\n";
        $result['message'] .="   Seeder file: " . basename($seederFile);
        
        return $result;
    }
}