USE u841082722_cmbop_db;

-- Hostinger phpMyAdmin / mysql client. Safe to re-run (INSERT IGNORE).
-- Adds missing catalog/marketplace countries for publisher site assignment
-- and advertiser country filters. Does not change existing rows, prices, or currencies.
-- Equivalent: php artisan migrate --force
--   (2026_12_04_180000_add_catalog_marketplace_countries)
-- Do not add Israel (il).

SET NAMES utf8mb4;

INSERT IGNORE INTO `countries` (`code`, `name`, `region`, `created_at`, `updated_at`) VALUES
('tr', 'Turkey', 'Europe', NOW(), NOW()),
('in', 'India', 'South Asia', NOW(), NOW()),
('pk', 'Pakistan', 'South Asia', NOW(), NOW()),
('bd', 'Bangladesh', 'South Asia', NOW(), NOW()),
('ng', 'Nigeria', 'Africa', NOW(), NOW()),
('ke', 'Kenya', 'Africa', NOW(), NOW()),
('my', 'Malaysia', 'Southeast Asia', NOW(), NOW()),
('th', 'Thailand', 'Southeast Asia', NOW(), NOW()),
('id', 'Indonesia', 'Southeast Asia', NOW(), NOW()),
('ph', 'Philippines', 'Southeast Asia', NOW(), NOW()),
('vn', 'Vietnam', 'Southeast Asia', NOW(), NOW()),
('jp', 'Japan', 'East Asia', NOW(), NOW()),
('kr', 'South Korea', 'East Asia', NOW(), NOW()),
('eg', 'Egypt', 'Middle East', NOW(), NOW()),
('ma', 'Morocco', 'Africa', NOW(), NOW());

-- English-primary markets (existing `en` language row).
INSERT IGNORE INTO `country_language` (`country_id`, `language_id`, `is_primary`, `created_at`, `updated_at`)
SELECT c.id, l.id, 1, NOW(), NOW()
FROM `countries` c
INNER JOIN `languages` l ON l.code = 'en'
WHERE c.code IN ('tr', 'in', 'my', 'th', 'id', 'ph', 'vn', 'jp', 'kr', 'pk', 'bd', 'ng', 'ke');

-- Egypt: Arabic primary, English secondary.
INSERT IGNORE INTO `country_language` (`country_id`, `language_id`, `is_primary`, `created_at`, `updated_at`)
SELECT c.id, l.id, 1, NOW(), NOW()
FROM `countries` c
INNER JOIN `languages` l ON l.code = 'ar'
WHERE c.code = 'eg';

INSERT IGNORE INTO `country_language` (`country_id`, `language_id`, `is_primary`, `created_at`, `updated_at`)
SELECT c.id, l.id, 0, NOW(), NOW()
FROM `countries` c
INNER JOIN `languages` l ON l.code = 'en'
WHERE c.code = 'eg';

-- Morocco: Arabic primary, French secondary.
INSERT IGNORE INTO `country_language` (`country_id`, `language_id`, `is_primary`, `created_at`, `updated_at`)
SELECT c.id, l.id, 1, NOW(), NOW()
FROM `countries` c
INNER JOIN `languages` l ON l.code = 'ar'
WHERE c.code = 'ma';

INSERT IGNORE INTO `country_language` (`country_id`, `language_id`, `is_primary`, `created_at`, `updated_at`)
SELECT c.id, l.id, 0, NOW(), NOW()
FROM `countries` c
INNER JOIN `languages` l ON l.code = 'fr'
WHERE c.code = 'ma';
