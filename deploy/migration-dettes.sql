-- MyBudgetWay : migration « Dettes » (2026_01_01_001600_create_debts_tables) en SQL, à n'utiliser QUE si la mise en ligne automatique
-- n'a pas pu lancer migrate --force (par ex. /api/deploy bloqué). cPanel > phpMyAdmin > base du site > onglet SQL > coller > Exécuter.
-- Sans effet si les tables existent déjà.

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
;
INSERT INTO `migrations` (`migration`, `batch`)
SELECT '2026_01_01_001600_create_debts_tables', t.next_batch
FROM (SELECT COALESCE(MAX(`batch`), 0) + 1 AS next_batch FROM `migrations`) AS t
WHERE NOT EXISTS (SELECT 1 FROM `migrations` WHERE `migration` = '2026_01_01_001600_create_debts_tables');
