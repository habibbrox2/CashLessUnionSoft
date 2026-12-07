-- ============================================================================
-- Database Upgrade: Applications Indexes (tmpdir / filesort fix)
-- Date: 2026-12-08
-- Description: The application list/search/dashboard queries filter and sort
--              applications by union_id, certificate_type, status, apply_date,
--              issue_date and sonod_number, but the table only had indexes on
--              id, application_id and the two address FKs. MySQL therefore
--              filesorts through an on-disk temp table, which fails on
--              shared hosting where the MySQL tmpdir (/tmp) is read-only
--              (Errcode: 30 "Read-only file system").
--
-- BEFORE RUNNING:
--   1. Take and verify a full database backup.
--   2. Run in a low-traffic window (index builds lock writes briefly).
--   3. Safe to run multiple times on MariaDB (IF NOT EXISTS guards).
--
-- AFTER RUNNING, VERIFY:
--   SHOW INDEX FROM applications;
--   EXPLAIN SELECT a.id FROM applications a
--     WHERE a.union_id = 1 AND a.certificate_type = 'nagorik'
--     ORDER BY a.apply_date DESC LIMIT 10;
--   Expected: index on union_id/certificate_type/apply_date, no "Using filesort".
-- ============================================================================

ALTER TABLE `applications`
    ADD INDEX IF NOT EXISTS `idx_app_union_cert_status_date` (`union_id`, `certificate_type`, `status`, `apply_date`),
    ADD INDEX IF NOT EXISTS `idx_app_cert_date` (`certificate_type`, `apply_date`),
    ADD INDEX IF NOT EXISTS `idx_app_sonod_number` (`sonod_number`),
    ADD INDEX IF NOT EXISTS `idx_app_issue_date` (`issue_date`),
    ADD INDEX IF NOT EXISTS `idx_app_applicant_id` (`applicant_id`);
