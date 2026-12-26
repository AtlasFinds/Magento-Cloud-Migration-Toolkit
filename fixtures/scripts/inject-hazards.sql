-- Intentional self-hosted database anti-patterns for migration assessment demos.
-- 1. Non-InnoDB table (MyISAM) without a Primary Key (incompatible with MariaDB Galera Cluster on Adobe Commerce Cloud).
CREATE TABLE IF NOT EXISTS `acme_legacy_export_log` (
  `sku` VARCHAR(64) NOT NULL,
  `exported_at` DATETIME NOT NULL,
  `payload` TEXT NULL
) ENGINE=MyISAM DEFAULT CHARSET=utf8mb4;

INSERT INTO `acme_legacy_export_log` (`sku`, `exported_at`, `payload`)
VALUES ('MCMT-001', NOW(), '{"status":"exported"}');

-- 2. View with an explicit self-hosted DEFINER (breaks managed Cloud DB imports if not sanitized).
CREATE OR REPLACE DEFINER=`magento`@`%` SQL SECURITY DEFINER
VIEW `acme_legacy_order_summary` AS
SELECT entity_id, increment_id, grand_total, created_at
FROM sales_order;
