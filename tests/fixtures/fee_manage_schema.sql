-- Test fixture mirroring the fee_manage table schema used by MCP get_fee_info.
-- Kept in sync with the production schema; do not add unrelated tables/data.
-- Source: CREATE TABLE fee_manage in the local tdhuedhn_lgdhaka.sql dump
-- (tracked dump intentionally excluded from Git).
CREATE TABLE `fee_manage` (
  `fee_id` int(11) NOT NULL,
  `fee_name` varchar(255) NOT NULL,
  `fee_value` varchar(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
