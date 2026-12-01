USE u841082722_cmbop_db;

-- Hostinger phpMyAdmin / mysql client. Safe to re-run.
-- Admin-only extra commission on top of the standard advertiser list price.
-- Equivalent migration: 2026_12_01_120000_add_extra_commission_percent_to_sites
--
-- Extra commission is a % of the publisher listed EUR, added after the
-- standard tiered platform fee (or partner retail). Blank / 0 = no change.

SET NAMES utf8mb4;

SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'sites' AND COLUMN_NAME = 'extra_commission_percent'
);
SET @sql := IF(@col_exists = 0,
  'ALTER TABLE `sites` ADD COLUMN `extra_commission_percent` DECIMAL(8,2) NULL DEFAULT NULL',
  'SELECT ''sites.extra_commission_percent already exists'' AS info');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
