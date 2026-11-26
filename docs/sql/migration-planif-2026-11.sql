-- MyBudgetWay : migrations « planification » de novembre 2026, en un seul fichier SQL.
--
-- À utiliser quand la mise en ligne automatique n'a pas pu lancer « migrate --force » (par ex. /api/deploy bloqué).
-- cPanel > phpMyAdmin > choisir la base du site > onglet SQL > coller tout ce fichier > Exécuter.
--
-- Contenu (dans l'ordre) :
--   2026_01_01_001600_create_debts_tables      Dettes (tables debts et debt_payments), si elles ne sont pas déjà en ligne
--   2026_11_26_000100_create_net_worth_tables  Patrimoine : assets, asset_values
--   2026_11_26_000200_create_reconciliations   Rapprochement bancaire : reconciliations
--   2026_11_26_000300_household_split_tables   Partage du foyer : workspaces.split_mode, split_shares, transactions.paid_by, household_settlements
--   2026_11_26_000400_debt_plans               Dettes : debts.kind / interest_rate / minimum_payment, debt_schedules, debt_payments.interest / debt_schedule_id / scheduled_on
--   2026_11_26_000500_workspace_manual_rate    Taux de change manuel : workspaces.manual_rate / manual_rate_currency / manual_rate_on
--   2026_11_26_000600_allowance_rate_precision Taux du montant personnel avec 10 décimales : allowance_links.exchange_rate
--
-- Sans danger si on l'exécute deux fois : chaque table et chaque colonne n'est ajoutée que si elle manque, aucune donnée n'est modifiée.
-- Compatible MySQL 5.7+ / 8+ et MariaDB 10.3+. Les lignes ajoutées dans la table `migrations` évitent que Laravel les rejoue.

SET NAMES utf8mb4;

-- 1. Dettes (2026_01_01_001600)
CREATE TABLE IF NOT EXISTS `debts` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(26) NOT NULL,
  `workspace_id` bigint(20) unsigned NOT NULL,
  `direction` varchar(12) NOT NULL,
  `person_name` varchar(120) NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `started_on` date NOT NULL,
  `due_date` date DEFAULT NULL,
  `affects_balance` tinyint(1) NOT NULL DEFAULT 1,
  `status` varchar(10) NOT NULL DEFAULT 'open',
  `settled_at` timestamp NULL DEFAULT NULL,
  `note` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `debts_public_id_unique` (`public_id`),
  KEY `debts_created_by_foreign` (`created_by`),
  KEY `debts_workspace_id_status_index` (`workspace_id`,`status`),
  KEY `debts_workspace_id_started_on_index` (`workspace_id`,`started_on`),
  CONSTRAINT `debts_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `debts_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `debt_payments` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(26) NOT NULL,
  `debt_id` bigint(20) unsigned NOT NULL,
  `workspace_id` bigint(20) unsigned NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `paid_on` date NOT NULL,
  `note` text DEFAULT NULL,
  `created_by` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `debt_payments_public_id_unique` (`public_id`),
  KEY `debt_payments_debt_id_foreign` (`debt_id`),
  KEY `debt_payments_created_by_foreign` (`created_by`),
  KEY `debt_payments_workspace_id_paid_on_index` (`workspace_id`,`paid_on`),
  CONSTRAINT `debt_payments_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `debt_payments_debt_id_foreign` FOREIGN KEY (`debt_id`) REFERENCES `debts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `debt_payments_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_01_01_001600_create_debts_tables', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_01_01_001600_create_debts_tables');

-- 2. Patrimoine (2026_11_26_000100)

CREATE TABLE IF NOT EXISTS `assets` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(26) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workspace_id` bigint unsigned NOT NULL,
  `name` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `archived_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `assets_public_id_unique` (`public_id`),
  KEY `assets_created_by_foreign` (`created_by`),
  KEY `assets_workspace_id_archived_at_index` (`workspace_id`,`archived_at`),
  CONSTRAINT `assets_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `assets_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `asset_values` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `asset_id` bigint unsigned NOT NULL,
  `workspace_id` bigint unsigned NOT NULL,
  `month` date NOT NULL,
  `value` decimal(15,2) NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `asset_values_asset_id_month_unique` (`asset_id`,`month`),
  KEY `asset_values_created_by_foreign` (`created_by`),
  KEY `asset_values_workspace_id_month_index` (`workspace_id`,`month`),
  CONSTRAINT `asset_values_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE CASCADE,
  CONSTRAINT `asset_values_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `asset_values_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_000100_create_net_worth_tables', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_000100_create_net_worth_tables');

-- 3. Rapprochement bancaire (2026_11_26_000200)

CREATE TABLE IF NOT EXISTS `reconciliations` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(26) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workspace_id` bigint unsigned NOT NULL,
  `month` date NOT NULL,
  `reconciled_on` date NOT NULL,
  `statement_balance` decimal(15,2) NOT NULL,
  `app_balance` decimal(15,2) NOT NULL,
  `difference` decimal(15,2) NOT NULL,
  `balance_adjustment_id` bigint unsigned DEFAULT NULL,
  `asset_id` bigint unsigned DEFAULT NULL,
  `note` text COLLATE utf8mb4_unicode_ci,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `reconciliations_public_id_unique` (`public_id`),
  KEY `reconciliations_balance_adjustment_id_foreign` (`balance_adjustment_id`),
  KEY `reconciliations_asset_id_foreign` (`asset_id`),
  KEY `reconciliations_created_by_foreign` (`created_by`),
  KEY `reconciliations_workspace_id_month_index` (`workspace_id`,`month`),
  CONSTRAINT `reconciliations_asset_id_foreign` FOREIGN KEY (`asset_id`) REFERENCES `assets` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reconciliations_balance_adjustment_id_foreign` FOREIGN KEY (`balance_adjustment_id`) REFERENCES `balance_adjustments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reconciliations_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `reconciliations_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_000200_create_reconciliations_table', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_000200_create_reconciliations_table');

-- 4. Partage du foyer (2026_11_26_000300)

SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `workspaces` ADD COLUMN `split_mode` varchar(10) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `members_can_edit_plan`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workspaces' AND COLUMN_NAME = 'split_mode');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS `split_shares` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `workspace_id` bigint unsigned NOT NULL,
  `user_id` bigint unsigned NOT NULL,
  `from_month` date NOT NULL,
  `mode` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `value` decimal(15,2) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `split_shares_workspace_id_user_id_from_month_unique` (`workspace_id`,`user_id`,`from_month`),
  KEY `split_shares_user_id_foreign` (`user_id`),
  CONSTRAINT `split_shares_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `split_shares_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `transactions` ADD COLUMN `paid_by` bigint unsigned DEFAULT NULL AFTER `member_id`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND COLUMN_NAME = 'paid_by');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `transactions` ADD CONSTRAINT `transactions_paid_by_foreign` FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`) ON DELETE SET NULL', 'SELECT 1') FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'transactions' AND CONSTRAINT_NAME = 'transactions_paid_by_foreign');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS `household_settlements` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(26) COLLATE utf8mb4_unicode_ci NOT NULL,
  `workspace_id` bigint unsigned NOT NULL,
  `month` date NOT NULL,
  `from_user_id` bigint unsigned NOT NULL,
  `to_user_id` bigint unsigned NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `settled_on` date NOT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `household_settlements_public_id_unique` (`public_id`),
  KEY `household_settlements_from_user_id_foreign` (`from_user_id`),
  KEY `household_settlements_to_user_id_foreign` (`to_user_id`),
  KEY `household_settlements_created_by_foreign` (`created_by`),
  KEY `household_settlements_workspace_id_month_index` (`workspace_id`,`month`),
  CONSTRAINT `household_settlements_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `household_settlements_from_user_id_foreign` FOREIGN KEY (`from_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `household_settlements_to_user_id_foreign` FOREIGN KEY (`to_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `household_settlements_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_000300_household_split_tables', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_000300_household_split_tables');

-- 5. Dettes : types, taux, minimums, remboursements planifiés (2026_11_26_000400)

SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `debts` ADD COLUMN `kind` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''personal'' AFTER `direction`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'debts' AND COLUMN_NAME = 'kind');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `debts` ADD COLUMN `interest_rate` decimal(7,4) DEFAULT NULL AFTER `amount`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'debts' AND COLUMN_NAME = 'interest_rate');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `debts` ADD COLUMN `minimum_payment` decimal(15,2) DEFAULT NULL AFTER `interest_rate`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'debts' AND COLUMN_NAME = 'minimum_payment');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS `debt_schedules` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `public_id` char(26) COLLATE utf8mb4_unicode_ci NOT NULL,
  `debt_id` bigint unsigned NOT NULL,
  `workspace_id` bigint unsigned NOT NULL,
  `amount` decimal(15,2) NOT NULL,
  `frequency` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `day` tinyint unsigned DEFAULT NULL,
  `starts_on` date NOT NULL,
  `ends_on` date DEFAULT NULL,
  `paused_at` timestamp NULL DEFAULT NULL,
  `created_by` bigint unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `debt_schedules_public_id_unique` (`public_id`),
  KEY `debt_schedules_debt_id_foreign` (`debt_id`),
  KEY `debt_schedules_created_by_foreign` (`created_by`),
  KEY `debt_schedules_workspace_id_debt_id_index` (`workspace_id`,`debt_id`),
  CONSTRAINT `debt_schedules_created_by_foreign` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `debt_schedules_debt_id_foreign` FOREIGN KEY (`debt_id`) REFERENCES `debts` (`id`) ON DELETE CASCADE,
  CONSTRAINT `debt_schedules_workspace_id_foreign` FOREIGN KEY (`workspace_id`) REFERENCES `workspaces` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `debt_payments` ADD COLUMN `interest` decimal(15,2) NOT NULL DEFAULT ''0.00'' AFTER `amount`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'debt_payments' AND COLUMN_NAME = 'interest');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `debt_payments` ADD COLUMN `debt_schedule_id` bigint unsigned DEFAULT NULL AFTER `debt_id`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'debt_payments' AND COLUMN_NAME = 'debt_schedule_id');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `debt_payments` ADD COLUMN `scheduled_on` date DEFAULT NULL AFTER `paid_on`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'debt_payments' AND COLUMN_NAME = 'scheduled_on');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `debt_payments` ADD CONSTRAINT `debt_payments_debt_schedule_id_foreign` FOREIGN KEY (`debt_schedule_id`) REFERENCES `debt_schedules` (`id`) ON DELETE SET NULL', 'SELECT 1') FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'debt_payments' AND CONSTRAINT_NAME = 'debt_payments_debt_schedule_id_foreign');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_000400_debt_plans', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_000400_debt_plans');

-- 6. Taux de change manuel (2026_11_26_000500)

SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `workspaces` ADD COLUMN `manual_rate` decimal(18,6) DEFAULT NULL AFTER `currency`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workspaces' AND COLUMN_NAME = 'manual_rate');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `workspaces` ADD COLUMN `manual_rate_currency` char(3) COLLATE utf8mb4_unicode_ci DEFAULT NULL AFTER `manual_rate`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workspaces' AND COLUMN_NAME = 'manual_rate_currency');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;
SET @q = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE `workspaces` ADD COLUMN `manual_rate_on` date DEFAULT NULL AFTER `manual_rate_currency`', 'SELECT 1') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workspaces' AND COLUMN_NAME = 'manual_rate_on');
PREPARE st FROM @q; EXECUTE st; DEALLOCATE PREPARE st;

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_000500_workspace_manual_rate', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_000500_workspace_manual_rate');

-- 7. Taux de change du montant personnel avec 10 décimales (2026_11_26_000600)

ALTER TABLE `allowance_links` MODIFY `exchange_rate` decimal(20,10) NOT NULL DEFAULT '1.0000000000';

INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_11_26_000600_allowance_rate_precision', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_11_26_000600_allowance_rate_precision');
