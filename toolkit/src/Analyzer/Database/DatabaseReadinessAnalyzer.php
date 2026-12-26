<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\Database;

use Mcmt\Toolkit\Analyzer\AnalyzerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;

final readonly class DatabaseReadinessAnalyzer implements AnalyzerInterface
{
    private const array BLOAT_CANDIDATE_TABLES = [
        'quote',
        'cron_schedule',
        'report_event',
        'customer_log',
        'adminnotification_inbox',
        'sales_bestsellers_aggregated_daily',
    ];

    public function __construct(
        private SqlQueryRunnerInterface $db,
        private string $databaseName,
        private int $bloatRowThreshold = 50000,
    ) {
    }

    /**
     * @return list<Finding>
     */
    public function analyze(): array
    {
        return [
            $this->checkStorageEngines(),
            $this->checkPrimaryKeys(),
            $this->checkDefinerObjects(),
            $this->checkOperationalTableBloat(),
            $this->checkIndexerModes(),
        ];
    }

    private function checkStorageEngines(): Finding
    {
        $rows = $this->db->fetchAll(
            "SELECT TABLE_NAME, ENGINE
             FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = :schema
               AND TABLE_TYPE = 'BASE TABLE'
               AND (ENGINE IS NULL OR ENGINE <> 'InnoDB')
             ORDER BY TABLE_NAME",
            ['schema' => $this->databaseName]
        );

        if ($rows === []) {
            return new Finding(
                id: 'DB-001',
                category: 'Database',
                title: 'InnoDB storage engine compliance (Galera Cluster)',
                severity: Severity::PASS,
                summary: 'All base tables use the InnoDB storage engine.',
            );
        }

        $evidence = array_map(
            static fn (array $r): string => sprintf('%s (ENGINE=%s)', (string) ($r['TABLE_NAME'] ?? ''), (string) ($r['ENGINE'] ?? 'UNKNOWN')),
            $rows
        );

        return new Finding(
            id: 'DB-001',
            category: 'Database',
            title: 'InnoDB storage engine compliance (Galera Cluster)',
            severity: Severity::FAIL,
            summary: sprintf('Found %d table(s) not using InnoDB (incompatible with Galera replication on Adobe Commerce Cloud).', count($rows)),
            remediation: 'Convert all non-InnoDB tables using `ALTER TABLE <table_name> ENGINE=InnoDB;` before migrating the database.',
            evidence: $evidence,
        );
    }

    /**
     * Known stock Magento core table(s) that ship without an explicit primary key.
     * Surfaced as WARN rather than FAIL so custom keyless tables remain strict blockers.
     */
    private const array KNOWN_CORE_KEYLESS_TABLES = [
        'queue_poison_pill',
    ];

    private function checkPrimaryKeys(): Finding
    {
        $rows = $this->db->fetchAll(
            "SELECT t.TABLE_NAME
             FROM information_schema.TABLES t
             LEFT JOIN information_schema.TABLE_CONSTRAINTS tc
               ON t.TABLE_SCHEMA = tc.TABLE_SCHEMA
              AND t.TABLE_NAME = tc.TABLE_NAME
              AND tc.CONSTRAINT_TYPE = 'PRIMARY KEY'
             WHERE t.TABLE_SCHEMA = :schema
               AND t.TABLE_TYPE = 'BASE TABLE'
               AND tc.CONSTRAINT_NAME IS NULL
             ORDER BY t.TABLE_NAME",
            ['schema' => $this->databaseName]
        );

        if ($rows === []) {
            return new Finding(
                id: 'DB-002',
                category: 'Database',
                title: 'Primary key presence on all tables (Galera Cluster)',
                severity: Severity::PASS,
                summary: 'Every base table defines a Primary Key.',
            );
        }

        $tables = array_map(
            static fn (array $r): string => (string) ($r['TABLE_NAME'] ?? ''),
            $rows
        );

        $blockingTables = array_values(array_filter(
            $tables,
            static fn (string $table): bool => !in_array($table, self::KNOWN_CORE_KEYLESS_TABLES, true)
        ));

        if ($blockingTables === []) {
            return new Finding(
                id: 'DB-002',
                category: 'Database',
                title: 'Primary key presence on all tables (Galera Cluster)',
                severity: Severity::WARN,
                summary: sprintf('Only known stock Magento core keyless table(s) found (%d); no custom tables lack a Primary Key.', count($tables)),
                remediation: 'Review stock core keyless tables (such as queue_poison_pill) against your target Adobe Commerce Cloud MariaDB/Galera release notes.',
                evidence: $tables,
            );
        }

        return new Finding(
            id: 'DB-002',
            category: 'Database',
            title: 'Primary key presence on all tables (Galera Cluster)',
            severity: Severity::FAIL,
            summary: sprintf('Found %d custom/non-allowlisted table(s) missing a Primary Key.', count($blockingTables)),
            remediation: 'Add an explicit Primary Key to every custom table. MariaDB Galera Cluster on Adobe Commerce Cloud requires primary keys for reliable row replication and delete handling.',
            evidence: $tables,
        );
    }

    private function checkDefinerObjects(): Finding
    {
        $evidence = [];

        $views = $this->db->fetchAll(
            "SELECT TABLE_NAME AS OBJECT_NAME, DEFINER
             FROM information_schema.VIEWS
             WHERE TABLE_SCHEMA = :schema
             ORDER BY TABLE_NAME",
            ['schema' => $this->databaseName]
        );
        foreach ($views as $view) {
            $evidence[] = sprintf('VIEW %s (DEFINER=%s)', (string) ($view['OBJECT_NAME'] ?? ''), (string) ($view['DEFINER'] ?? ''));
        }

        $triggers = $this->db->fetchAll(
            "SELECT TRIGGER_NAME AS OBJECT_NAME, DEFINER
             FROM information_schema.TRIGGERS
             WHERE TRIGGER_SCHEMA = :schema
             ORDER BY TRIGGER_NAME",
            ['schema' => $this->databaseName]
        );
        foreach ($triggers as $trigger) {
            $evidence[] = sprintf('TRIGGER %s (DEFINER=%s)', (string) ($trigger['OBJECT_NAME'] ?? ''), (string) ($trigger['DEFINER'] ?? ''));
        }

        $routines = $this->db->fetchAll(
            "SELECT ROUTINE_NAME AS OBJECT_NAME, DEFINER
             FROM information_schema.ROUTINES
             WHERE ROUTINE_SCHEMA = :schema
             ORDER BY ROUTINE_NAME",
            ['schema' => $this->databaseName]
        );
        foreach ($routines as $routine) {
            $evidence[] = sprintf('ROUTINE %s (DEFINER=%s)', (string) ($routine['OBJECT_NAME'] ?? ''), (string) ($routine['DEFINER'] ?? ''));
        }

        if ($evidence === []) {
            return new Finding(
                id: 'DB-003',
                category: 'Database',
                title: 'Explicit DEFINER clauses on views, triggers, and routines',
                severity: Severity::PASS,
                summary: 'No views, triggers, or routines with hardcoded DEFINER users were found.',
            );
        }

        return new Finding(
            id: 'DB-003',
            category: 'Database',
            title: 'Explicit DEFINER clauses on views, triggers, and routines',
            severity: Severity::WARN,
            summary: sprintf('Found %d database object(s) with explicit DEFINER metadata.', count($evidence)),
            remediation: 'Strip or rewrite `DEFINER=...` clauses during `mysqldump` (e.g., to `CURRENT_USER`) before importing into Adobe Commerce Cloud, as self-hosted DB users do not exist on managed Cloud DBs.',
            evidence: $evidence,
        );
    }

    private function checkOperationalTableBloat(): Finding
    {
        $placeholders = [];
        $params = ['schema' => $this->databaseName];
        foreach (self::BLOAT_CANDIDATE_TABLES as $i => $table) {
            $key = 't' . $i;
            $placeholders[] = ':' . $key;
            $params[$key] = $table;
        }

        $rows = $this->db->fetchAll(
            sprintf(
                "SELECT TABLE_NAME, TABLE_ROWS, ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) AS SIZE_MB
                 FROM information_schema.TABLES
                 WHERE TABLE_SCHEMA = :schema
                   AND TABLE_NAME IN (%s)
                 ORDER BY TABLE_ROWS DESC",
                implode(', ', $placeholders)
            ),
            $params
        );

        $bloated = [];
        foreach ($rows as $row) {
            $rowCount = (int) ($row['TABLE_ROWS'] ?? 0);
            if ($rowCount >= $this->bloatRowThreshold) {
                $bloated[] = sprintf(
                    '%s: ~%d rows (%s MB)',
                    (string) ($row['TABLE_NAME'] ?? ''),
                    $rowCount,
                    (string) ($row['SIZE_MB'] ?? '0')
                );
            }
        }

        if ($bloated === []) {
            return new Finding(
                id: 'DB-004',
                category: 'Database',
                title: 'Operational log/quote table bloat check',
                severity: Severity::PASS,
                summary: sprintf('No monitored operational tables exceed %d estimated rows.', $this->bloatRowThreshold),
            );
        }

        return new Finding(
            id: 'DB-004',
            category: 'Database',
            title: 'Operational log/quote table bloat check',
            severity: Severity::WARN,
            summary: sprintf('Found %d bloated operational table(s) that will slow down cutover dump/import.', count($bloated)),
            remediation: 'Archive or prune stale quotes, cron history, and report logs before cutover to minimize migration downtime.',
            evidence: $bloated,
        );
    }

    private function checkIndexerModes(): Finding
    {
        try {
            $rows = $this->db->fetchAll(
                "SELECT view_id, mode, status
                 FROM mview_state
                 WHERE mode <> 'enabled'
                 ORDER BY view_id"
            );
        } catch (\Throwable $e) {
            return new Finding(
                id: 'DB-005',
                category: 'Database',
                title: 'Magento indexer mode (Update by Schedule)',
                severity: Severity::WARN,
                summary: 'Could not query mview_state table: ' . $e->getMessage(),
                remediation: 'Verify Magento schema installation and run `bin/magento indexer:show-mode`.',
            );
        }

        if ($rows === []) {
            return new Finding(
                id: 'DB-005',
                category: 'Database',
                title: 'Magento indexer mode (Update by Schedule)',
                severity: Severity::PASS,
                summary: 'All Magento indexers are set to Update by Schedule (mview enabled).',
            );
        }

        $evidence = array_map(
            static fn (array $r): string => sprintf('%s (mode=%s, status=%s)', (string) ($r['view_id'] ?? ''), (string) ($r['mode'] ?? ''), (string) ($r['status'] ?? '')),
            $rows
        );

        return new Finding(
            id: 'DB-005',
            category: 'Database',
            title: 'Magento indexer mode (Update by Schedule)',
            severity: Severity::WARN,
            summary: sprintf('Found %d indexer(s) running in Update on Save (realtime) mode.', count($rows)),
            remediation: 'Switch indexers to Update by Schedule (`bin/magento indexer:set-mode schedule`) to avoid database lock contention and admin timeouts on Adobe Commerce Cloud.',
            evidence: $evidence,
        );
    }
}
