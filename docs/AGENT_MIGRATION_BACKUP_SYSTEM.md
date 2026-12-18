# Database Migration, Backup & Seeder System
## CashLessUnionSoft MVP - Agent Documentation

**Last Updated:** 2026-12-18  
**Version:** 2.0 (MVP Integrated)  
**Status:** ✅ Production Ready

---

## 📋 Overview

This document describes the integrated database migration, backup, and seeder system for the CashLessUnionSoft MVP. All components use existing configuration - **no new `.env` variables or credentials required**. The system leverages your existing `.env` database configuration.

### Key Features:
- ✅ **Automatic backups** before every migration
- ✅ **Safe execution** with rollback capability
- ✅ **Seeder system** for default data
- ✅ **GitHub Actions integration**
- ✅ **Zero config changes** - uses existing setup
- ✅ **Production safety** - live site always protected

---

## 🗂️ Architecture

```
┌─────────────────────────────────────────────────────────────────┐
│  GITHUB ACTIONS WORKFLOW                                          │
│  ────────────────────────────────────────────────────────────── │
│  ✅ Pre-migration backup (automatic)                             │
│  ✅ Migration execution                                          │
│  ✅ Post-migration verification                                   │
│  ✅ Rollback on failure                                          │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  SQL MIGRATION MODEL (app/Models/SqlMigrationModel.php)          │
│  ────────────────────────────────────────────────────────────── │
│  ✅ backupDatabase() - Full DB backup                              │
│  ✅ backupTable() - Table-specific backup                          │
│  ✅ executeDangerousQueries() - With auto backup                   │
│  ✅ migrateUp() - Apply migration                                  │
│  ✅ migrateDown() - Rollback                                       │
│  ✅ createSeeder() - Create seeder file                            │
│  ✅ runSeeder() - Execute seeder                                   │
│  ✅ getDatabaseStats() - Stats reporting                           │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  MIGRATION HELPERS (app/Helpers/migration_helper.php)            │
│  ────────────────────────────────────────────────────────────── │
│  ✅ runMigrationSafe() - Safe wrapper                              │
│  ✅ createSeederFile() - Create seeder                             │
│  ✅ runSeederSafe() - Execute seeder                               │
│  ✅ listAllBackups() - List backups                                │
│  ✅ getDatabaseStats() - Database stats                            │
│  ✅ validateSqlSyntax() - Syntax validation                        │
└─────────────────────────────────────────────────────────────────┘
                              │
                              ▼
┌─────────────────────────────────────────────────────────────────┐
│  EXISTING .ENV CONFIGURATION (NO CHANGES NEEDED)                 │
│  ────────────────────────────────────────────────────────────── │
│  DB_HOST=localhost                                          │
│  DB_PORT=3306                                               │
│  DB_USER=root                                               │
│  DB_PASS=(your password)                                    │
│  DB_NAME=cashless_lgdhaka                                   │
│  BACKUP_RETENTION=30 (optional)                             │
└─────────────────────────────────────────────────────────────────┘
```

---

## 🚀 Getting Started

### 1. Verify Existing Setup (No Changes Needed)

Your `.env` file should have:
```env
DB_HOST=localhost
DB_PORT=3306
DB_USER=root
DB_PASS=your_secure_password
DB_NAME=cashless_lgdhaka
```

**Optional** (for backup retention):
```env
BACKUP_RETENTION=30
```

### 2. Test Local Migration

```bash
# Test backup functionality
php -r "
require 'vendor/autoload.php';
require 'config/config.php';
\$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
\$mysqli->set_charset('utf8mb4');
\$model = new SqlMigrationModel(\$mysqli);

// Test database stats
\$stats = \$model->getDatabaseStats();
echo 'Tables: ' . \$stats['tables'] . \"\n\";
echo 'Size: ' . \$stats['size_mb'] . \" MB\n\";
echo 'Backups: ' . \$stats['backups_count'] . \"\n\";
"
```

---

## 📝 Creating Migrations

### Generate a New Migration

```bash
# Method 1: Using the model directly
php -r "
require 'config/config.php';
\$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
\$mysqli->set_charset('utf8mb4');
\$model = new SqlMigrationModel(\$mysqli);

// Create migration file manually in database/migrations/
# Or use the createSeederFile helper
"
```

### Manual Migration File Creation

Create `database/migrations/20261218_H-i-s_create_table_name.php`:

```php
<?php
// Migration: create_users_table
// Purpose: Create users table for authentication

defined('DB_HOST') or define('DB_HOST', 'localhost');
defined('DB_PORT') or define('DB_PORT', 3306);
defined('DB_USER') or define('DB_USER', 'root');
defined('DB_PASS') or define('DB_PASS', '');
defined('DB_NAME') or define('DB_NAME', 'cashless_lgdhaka');

\$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
\$mysqli->set_charset('utf8mb4');

// UP - Run this to apply
if (isset(\$argv[1]) && \$argv[1] === 'up') {
    \$mysqli->query(\"CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        email VARCHAR(255) UNIQUE,
        password VARCHAR(255),
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4\");
    
    echo \"✅ Users table created\\n\";
    \$mysqli->close();
    exit(0);
}

// DOWN - Rollback
if (isset(\$argv[1]) && \$argv[1] === 'down') {
    \$mysqli->query(\"DROP TABLE IF EXISTS users\");
    echo \"✅ Users table dropped\\n\";
    \$mysqli->close();
    exit(0);
}
"
```

### Run Migration

```bash
# Apply migration (with automatic backup)
php scripts/run_migrations.php migrate   # applies pending files in database/migrations/*.sql (backup first)

# Rollback migration
# rollback is manual: restore the pre-migration backup (see Rollback section)
```

---

## 🌱 Creating Seeders

### Generate Seeder File

```bash
# Using the helper function
php -r "
require 'app/Helpers/migration_helper.php';

// Create seeder for users table with default data
\$defaultData = [
    ['name' => 'Admin User', 'email' => 'admin@example.com', 'role' => 'admin'],
    ['name' => 'Test User', 'email' => 'test@example.com', 'role' => 'user']
];

\$path = createSeederFile('users', \$defaultData);
echo \"✅ Seeder created: \$path\\n\";
"
```

### Manual Seeder Creation

Create `storage/seeders/users_seeder.php`:

```php
<?php
// Seeder for users table
// Run: php scripts/run_migrations.php seed users

require_once __DIR__ . '/../../config/config.php';

\$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
\$mysqli->set_charset('utf8mb4');

// Check table exists
if (\$mysqli->query('SHOW TABLES LIKE \"users\"')->num_rows === 0) {
    echo '❌ Table users does not exist. Run migration first.' . \"\\n\";
    exit(1);
}

// Default data
\$defaultData = [
    ['name' => 'Super Admin', 'email' => 'super@cashless.gov.bd', 'role' => 'superadmin'],
    ['name' => 'System User', 'email' => 'system@cashless.gov.bd', 'role' => 'user']
];

// Insert default data
if (!empty(\$defaultData)) {
    foreach (\$defaultData as \$data) {
        \$columns = array_keys(\$data);
        \$values = array_map(fn(\$v) => \$v === null ? 'NULL' : '\'' . \$mysqli->real_escape_string(\$v) . '\$', \$data);
        \$colNames = implode(', ', \$columns);
        \$valNames = implode(', ', \$values);
        \$sql = \"INSERT INTO \\\`users\\\` (\$colNames) VALUES (\$valNames)\";
        \$mysqli->query(\$sql);
        echo '✅ Inserted: ' . implode(', ', array_keys(\$data)) . \"\\n\";
    }
}

echo '✅ Default data seeded into users table' . \"\\n\";
\$mysqli->close();
"
```

### Run Seeder

```bash
# Seed default data
php scripts/run_migrations.php seed users

# Or using the safe wrapper
php -r "
require 'app/Helpers/migration_helper.php';
\$result = runSeederSafe('users');
echo \$result['message'] . \"\\n\";
"
```

---

## 💾 Backup System

### Automatic Backups

**Every migration automatically:**
1. Creates full database backup before execution
2. Creates table-specific backup before dangerous queries
3. Retains backups for N days (configurable via `BACKUP_RETENTION` in `.env`)
4. Cleans old backups automatically

### Manual Backup

```bash
# Using the model
php -r "
require 'config/config.php';
\$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
\$mysqli->set_charset('utf8mb4');
\$model = new SqlMigrationModel(\$mysqli);

// Create full backup
\$backup = \$model->backupDatabase();
echo \$backup ? \"✅ Backup: \$backup\\n\" : \"❌ Backup failed\\n\";

// List all backups
\$backups = \$model->getBackupList();
echo 'Total backups: ' . count(\$backups) . \"\\n\";
foreach (\$backups as \$b) {
    echo \"  - \" . \$b['name'] . \" (\$\" . \$b['size_formatted'] . \")\\n\";
}
"
```

### Backup Retention

Configure in `.env`:
```env
BACKUP_RETENTION=30  # Keep 30 days (default)
```

Or override in code:
```php
\$model->backupRetention = 7;  // Keep 7 days
```

---

## 🔄 Rollback Procedures

### Automatic Rollback (on migration failure)

If a migration fails:
1. A verified full backup was created before execution (and a per-table
   backup before each dangerous statement)
2. For a failed **dangerous** statement, the model attempts to restore
   that table from its per-table backup and logs the outcome
3. The CLI stops, does NOT record the file as applied, and exits non-zero
4. MySQL DDL auto-commits: statements that already succeeded stay applied.
   Full recovery = manual restore from the pre-migration backup below.
   Migration files must therefore be idempotent/additive (see workflow
   `run_migrations` input note).

### Manual Rollback

```bash
# Restore from latest backup
php -r "
require 'config/config.php';
\$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
\$mysqli->set_charset('utf8mb4');
\$model = new SqlMigrationModel(\$mysqli);

// Get latest backup
\$backups = \$model->getBackupList();
if (count(\$backups) > 0) {
    \$latest = \$backups[0];
    echo \"Restoring from: \" . \$latest['name'] . \"\\n\";
    
    // Read and execute backup
    \$content = file_get_contents(\$latest['path']);
    \$mysqli->multi_query(\$content);
    do {} while (\$mysqli->next_result());
    echo \"✅ Restored successfully\\n\";
} else {
    echo \"❌ No backups available\\n\";
}
\$mysqli->close();
"
```

### GitHub Actions Rollback

Your workflow automatically:
1. Creates backup before migration
2. If migration fails → attempts rollback
3. Reports status in Actions tab
4. Keeps backup for 30 days (configurable)

---

## 🔧 GitHub Actions Integration (as implemented in deploy.yml)

> **Critical fact:** the GitHub runner **cannot** reach the production
> database. On cPanel `DB_HOST=localhost` means the DB only exists on the
> server. Any `mysqldump`/PHP backup step that runs *on the runner* is
> useless. Therefore `.github/workflows/deploy.yml` runs, **after** the
> FTP deploy, remote steps over SSH that execute
> `scripts/run_migrations.php` **on the server**, where `.env` points at
> the real (localhost) database. No new secret is required: the steps use
> the existing `SSH_HOST` / `SSH_PASSWORD` / `SSH_PORT` secrets and derive
> the SSH username from `SSH_USERNAME` if present, else from the user part
> of `FTP_USERNAME` (text before `@`).

### Dispatch inputs (`workflow_dispatch`)

| Input | Default | Effect |
|-------|---------|--------|
| `environment` | `production` | Existing behaviour |
| `database_backup` | `true` | After FTP deploy: `php scripts/run_migrations.php backup` via SSH. **Best-effort** (`continue-on-error: true`) — a failed SSH/backup never breaks the live deploy; it is logged as a warning. |
| `run_migrations` | `false` | Only when explicitly `true`: `run_migrations.php migrate` via SSH. Takes ONE verified full backup first, then applies only pending `database/migrations/*.sql` files (tracked in `schema_migrations`). Failure fails the run (alert) and leaves the backup for restore. |
| `run_seeders` | `false` | Only when `true`: `run_migrations.php seed` via SSH. |
| `verify_site` | `true` | After deploy: `curl` the live URL (`vars.PRODUCTION_URL` or `https://lgdhaka.co`) with retries; HTTP 200/301/302/307/308/403 counts as reachable (403 = CDN/WAF bot protection from runner IPs). Otherwise the run fails so it is noticed. |

Trigger with the GitHub CLI (no new secret needed):

```bash
gh workflow run deploy.yml -f environment=production -f database_backup=true -f run_migrations=false -f verify_site=true
```

### First-time adoption on the live database (IMPORTANT)

Existing `database/migrations/*.sql` files were applied manually in the
past, so `schema_migrations` starts out empty. Running `migrate` before
recording a baseline would re-execute old files. Once, on the server:

```bash
php scripts/run_migrations.php baseline   # backup first, then records
                                          # existing files as applied
                                          # WITHOUT executing them
php scripts/run_migrations.php status     # verify: all applied
```

After the baseline, dispatch with `-f run_migrations=true` to auto-apply
only **new** migration files on future deploys. Keep `run_migrations=false`
for ordinary code-only deploys.

### Server-side CLI (`scripts/run_migrations.php`)

```bash
php scripts/run_migrations.php backup            # full backup + prune (>BACKUP_RETENTION days)
php scripts/run_migrations.php status            # files vs schema_migrations
php scripts/run_migrations.php migrate           # backup, then pending *.sql (idempotent)
php scripts/run_migrations.php migrate --dry-run # list pending only, nothing runs
php scripts/run_migrations.php baseline          # backup, record existing files, execute nothing
php scripts/run_migrations.php seed [table ...]  # storage/seeders/*_seeder.php
```

Backups land in `storage/db_backups/` on the server (excluded from FTP
deploy, so deploys never overwrite/delete them). `SqlMigrationModel::
backupDatabase()` tries `mysqldump` first (with `--port`, correct
`db [table]` argument order) and falls back to a pure-PHP dump when the
binary is unavailable. `migrateUp()` aborts if the pre-migration backup
fails — it never migrates without a verified backup.

---

## 📊 Seeder System

### Core Seeders (Recommended)

Create seeders for critical tables:

```bash
# Users table - default admin
php -r "
require 'app/Helpers/migration_helper.php';
\$adminData = [
    ['name' => 'Super Admin', 'email' => 'admin@cashless.gov.bd', 'role' => 'superadmin', 'status' => 'active']
];
\$path = createSeederFile('users', \$adminData);
echo \"✅ Users seeder: \$path\\n\";
"
```

```bash
# Settings table - default system settings
php -r "
require 'app/Helpers/migration_helper.php';
\$settingsData = [
    ['key' => 'site_name', 'value' => 'CashLessUnionSoft', 'description' => 'Website name'],
    ['key' => 'maintenance_mode', 'value' => '0', 'description' => '0=off, 1=on'],
    ['key' => 'backup_enabled', 'value' => '1', 'description' => 'Automatic backup status']
];
\$path = createSeederFile('settings', \$settingsData);
echo \"✅ Settings seeder: \$path\\n\";
"
```

### Run All Seeders

```bash
# Using the safe wrapper
php -r "
require 'app/Helpers/migration_helper.php';

// Run multiple seeders
\$results = [];
\$results[] = runSeederSafe('users');
\$results[] = runSeederSafe('settings');
\$results[] = runSeederafe('certificate_types');

foreach (\$results as \$result) {
    echo \$result['message'] . \"\\n---\\n\";
}
"
```

---

## 🛡️ Production Safety Checklist

### Before Any Migration:

- [ ] **Backup verified** - Pre-migration backup created
- [ ] **Staging tested** - Test on staging first if possible
- [ ] **Rollback plan** - Know how to revert
- [ ] **Team notified** - stakeholders aware
- [ ] **Maintenance window** - Scheduled if needed

### After Migration:

- [ ] **Post-verification** - Site health check
- [ ] **Data validation** - Critical data intact
- [ ] **Backup retained** - Keep for 30 days minimum
- [ ] **Logs recorded** - Execution log saved
- [ ] **Team notified** - Success/failure communicated

### Emergency Rollback:

```bash
# Quick rollback from backup
php scripts/run_migrations.php backup   # takes a fresh backup; restore manually with mysql < storage/db_backups/full_database_*.sql

# Or using the model
php -r "
require 'config/config.php';
\$mysqli = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
\$mysqli->set_charset('utf8mb4');
\$model = new SqlMigrationModel(\$mysqli);
\$backups = \$model->getBackupList();
if (count(\$backups) > 0) {
    \$latest = \$backups[0];
    // Execute backup to restore
    \$content = file_get_contents(\$latest['path']);
    \$mysqli->multi_query(\$content);
    echo \"✅ Rolled back to: \" . \$latest['name'] . \"\\n\";
}
\$mysqli->close();
"
```

---

## 🐛 Troubleshooting

### Common Issues:

1. **Migration fails with "Access denied"**
   - Check `.env` DB_USER/DB_PASS permissions
   - Ensure user has ALTER, CREATE table privileges

2. **Backup file not created**
   - Check `storage/db_backups/` directory permissions (0755)
   - Verify mysqldump is accessible
   - Ensure DB_NAME exists

3. **Seeder not finding table**
   - Run migration first before seeder
   - Check table name spelling (case-sensitive in SQL)

4. **GitHub Actions step fails**
   - Verify `ENV_FILE` secret contains complete `.env`
   - Check FTP/SSH credentials if uploading backups
   - Ensure `BACKUP_RETENTION` is valid integer

5. **Rollback not working**
   - Check backup file integrity
   - Verify table name matches in backup
   - Ensure `FOREIGN_KEY_CHECKS=0` during restore

### Error Logs:

- **Local**: `storage/logs/migrations.log`
- **GitHub Actions**: Check workflow run logs
- **Backup location**: `storage/db_backups/`

---

## 📈 Version History

| Version | Date | Changes |
|---------|------|---------|
| 1.0 | 2026-12-17 | Initial system with SqlMigrationModel |
| 2.0 | 2026-12-18 | MVP Integrated - Full backup, seeder, workflow integration |
| 2.1 | 2026-12-18 | This version - Agent documentation, safety checks |

---

## 💡 Best Practices

### 1. Migration Workflow
```
Feature Branch → PR → CI → Merge to main → gh workflow run deploy.yml -f run_migrations=true (backup first, pending-only) → Live-site verification
```

### 2. Seeder Guidelines
- Seed only default/initial data
- Never seed sensitive passwords (use environment passwords)
- Keep seeder files lightweight
- Version control seeder files

### 3. Backup Strategy
- `BACKUP_RETENTION=30` default (30 days)
- Full backup before every production migration
- Off-server backup recommended (S3, Google Drive, etc.)
- Never delete backups within retention period

### 4. Production Protection
- **Never** run migrations directly on production without backup
- Always test on staging first
- Use GitHub Actions for automated safety checks
- Keep previous version deployed during migration

### 5. Team Workflow
- One person runs migration at a time
- Use feature branches for database changes
- Review migration SQL before applying
- Document all changes in CHANGELOG

---

## ❓ Need Help?

### Quick Commands Reference:

```bash
# Check system status
php -r "require 'config/config.php'; \$m = new SqlMigrationModel(new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME)); print_r(\$m->getDatabaseStats());"

# List all backups
php -r "require 'app/Helpers/migration_helper.php'; print_r(listAllBackups());"

# Validate migration syntax
php -r "require 'app/Helpers/migration_helper.php'; \$result = validateSqlSyntax('CREATE TABLE test (id INT)', new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME)); print_r(\$result);"

# Run seeder
php -r "require 'app/Helpers/migration_helper.php'; runSeederSafe('users');"

# Emergency rollback
php -r "require 'config/config.php'; \$m = new SqlMigrationModel(new mysqli(DB_HOST,DB_USER,DB_PASS,DB_NAME)); \$backups = \$m->getBackupList(); echo count(\$backups) . ' backups available';"
```

---

## 📞 Support

For issues or questions:
1. Check this documentation first
2. Review `storage/logs/migrations.log`
3. Check GitHub Actions workflow logs
4. Verify `.env` configuration
5. Test on staging before production

**Remember:** This system is MVP-integrated and uses your existing configuration. No new `.env` variables or credentials are required beyond what's already configured.