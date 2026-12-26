-- Provision simulated post-migration target database and a least-privilege read-only auditor user.
CREATE DATABASE IF NOT EXISTS `magento_target`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

CREATE USER IF NOT EXISTS 'migration_auditor'@'%' IDENTIFIED BY 'auditor_local_dev';

GRANT SELECT, SHOW VIEW, TRIGGER ON `magento`.* TO 'migration_auditor'@'%';
GRANT SELECT, SHOW VIEW, TRIGGER ON `magento_target`.* TO 'migration_auditor'@'%';
GRANT PROCESS ON *.* TO 'migration_auditor'@'%';
GRANT ALL PRIVILEGES ON `magento_target`.* TO 'magento'@'%';

FLUSH PRIVILEGES;
