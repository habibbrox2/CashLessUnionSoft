# Agent Handoff — DB Backup / Migration / Seeder (2026-12-18)

Environment: ALIF-HOME (local dev machine), project
`F:\Development\Projects\CashLessUnionSoft`. Production: cPanel,
https://lgdhaka.co (live, HTTP 200 verified after every deploy below).

## Objective (user-approved flow)
GitHub Actions (`workflow_dispatch`) deploy to cPanel with: server-side
full DB backup before migrations, opt-in pending-only migrations +
seeders, live-site verification, **no new secrets**, live site stays up.

## Completed & merged
- PR #35 (merged): `scripts/run_migrations.php` (backup/status/migrate/
  baseline/seed, existing `.env` only), workflow inputs
  `database_backup` (default true, best-effort SSH), `run_migrations`
  (default false), `run_seeders` (false), `verify_site` (true);
  `storage/db_backups/**` + `database/backups/**` excluded from FTP.
- PR #36 (merged): independent-review fixes — Critical rollback restore
  (`tryRollbackFromBackup` dead `is_resource` guard removed, payload-
  verified `multi_query` restore, FK `finally`), dangerous queries
  skipped without verified backup, strict `phpDump`, file-order
  execution, deny-all `.htaccess` + 0700/0600 in `storage/db_backups/`,
  mysqldump `--single-transaction` + options before DB name, unknown
  `schema_migrations` shape aborts, seeder backup+subprocess, SSH
  diagnostic `REMOTE_CMD` (candidate dirs, `pwd; id; test -f`, rc capture).
- Docs: `docs/AGENT_MIGRATION_BACKUP_SYSTEM.md`.
- Checkpoint before edits:
  `C:\Users\hrhab\AppData\Local\Temp\opencode\cashless-checkpoint-20261218_135201`
  (deploy.yml + SqlMigrationModel.php + migration_helper.php copies).

## Verified (exact results)
- `php -l` clean: SqlMigrationModel, migration_helper, run_migrations.
- PHPUnit Unit (local, XAMPP php): OK, 40 tests / 107 assertions /
  5 skipped (DB-dependent), exit 0. PowerShell initially misreported
  exit 1 from stderr noise; cmd re-run confirmed EXITCODE=0.
- Local integration test (throwaway `__review_*` tables on LOCAL DB only):
  failed dangerous DELETE rolled back intact; in-order DELETE+INSERT OK;
  `.htaccess` deny created — ALL PASS.
- Local `run_migrations.php backup`: PHP-fallback dump 7.80 MB created
  (mysqldump not in Windows PATH), test file removed afterwards.
- CI: PR #35 and PR #36 Test & Lint pass; deploy runs 50252350245 and
  50253678034 SUCCESS (Test & Lint + FTP + verify). Live site HTTP 200
  after each; `https://lgdhaka.co/storage/db_backups/` → 404.
- Independent review #1: completed; Critical + High findings addressed.
- Re-review of fixes (2026-12-18, after reviewer agent model was changed
  to free model `opencode/muse-ember-1.1-free` in
  `~/.config/opencode/agents/reviewer.md`, backup:
  `C:\Users\hrhab\AppData\Local\Temp\opencode\reviewer-md-backup-20261218_142821.md`;
  OpenCode reload via `POST /api/location/reload` exit 0): COMPLETED.
  Verdict: prior Critical resolved on main path; no remaining
  Critical/High verified defects for current production config
  (`run_migrations=false`, current 3 migration files additive).
  Remaining MEDIUMs to address before enabling `run_migrations=true`:
  (1) rollback outcome always reported `rolled_back`, restore
  completeness not verified before DROP; (2) execution continues in a
  file after a failed/skipped statement; (3) phpDump fallback not
  snapshot-consistent (no transaction/ORDER BY pagination);
  (4) dangerous-classification/table-extraction gaps (e.g.
  `DROP TABLE IF EXISTS` captures `IF`, multi-table destructive,
  unclassified RENAME/bulk UPDATE); (5) DB password in mysqldump argv;
  (6) legacy seeder APIs (`runSeeder`/`runSeederSafe`) still in-process
  without backup; (7) first `migrate` without `baseline` re-runs all
  historical files; (8) no automated tests for this system in CI.
  Plus Q1: server `.htaccess` deny file only created on first successful
  server-side backup run — verify after SSH fix.

## BLOCKER (needs user action, no secret values in this file)
Remote backup SSH step fails before executing the remote command:
deploy run 50253678034 log: connect OK (host key/PQ warning), then
`Remote backup via SSH failed rc=5` after ~4s, no `REMOTE_PWD` output.
Derived SSH user = `tdhuedhn` (prefix of existing `FTP_USERNAME`;
`SSH_USERNAME` secret does not exist). Existing `SSH_PASSWORD` secret
does not authenticate that user (or SSH access is disabled for it).
Consequence: **no server backup has been created yet**; deploys without
migrations are unaffected (best-effort step, site stayed live).

## Exact next safe actions (pick one, then redispatch)
1. In cPanel: confirm SSH Access enabled for the account and the correct
   SSH password; update ONLY the existing `SSH_PASSWORD` secret if it
   changed (no new secret), or add `SSH_USERNAME` if the SSH user differs
   from the FTP user prefix. Then:
   `gh workflow run deploy.yml --ref main -f environment=production -f database_backup=true -f run_migrations=false -f run_seeders=false -f verify_site=true`
   and confirm log shows `REMOTE_PWD:...` + `Backup OK: ...`.
2. Or secret-free alternative: cPanel Cron Job (daily)
   `php ~/public_html/scripts/run_migrations.php backup`.
3. After first successful server backup: on server run
   `php scripts/run_migrations.php baseline` ONCE (records manually
   applied `database/migrations/*.sql` without executing; backup first),
   verify `status`, only then dispatch future deploys with
   `-f run_migrations=true` (additive-only migration files).

## Approvals still required
- Any change to GitHub secrets (user must do it; agents must never print
  secret values). SSH diagnostic re-dispatch after credential fix.
- Enabling `run_migrations=true` on production (after baseline above).
- No commit/push/merge/deploy beyond the approved PR #35/#36 flow
  without fresh explicit approval.
