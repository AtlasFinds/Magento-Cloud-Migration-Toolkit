-- Remediates intentional self-hosted database hazards for Adobe Commerce Cloud readiness.
DROP VIEW IF EXISTS `acme_legacy_order_summary`;

ALTER TABLE `acme_legacy_export_log`
  ENGINE=InnoDB,
  ADD COLUMN `log_id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST;
