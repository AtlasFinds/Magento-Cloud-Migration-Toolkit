<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Unit;

use Mcmt\Toolkit\Analyzer\Database\DatabaseReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\Database\SqlQueryRunnerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;
use PHPUnit\Framework\TestCase;

final class DatabaseReadinessAnalyzerTest extends TestCase
{
    public function testFlagsNonInnoDbMissingPkDefinerBloatAndRealtimeIndexer(): void
    {
        $fakeDb = new class () implements SqlQueryRunnerInterface {
            public function fetchAll(string $sql, array $params = []): array
            {
                if (str_contains($sql, "ENGINE <> 'InnoDB'")) {
                    return [['TABLE_NAME' => 'acme_legacy_export_log', 'ENGINE' => 'MyISAM']];
                }
                if (str_contains($sql, "CONSTRAINT_TYPE = 'PRIMARY KEY'")) {
                    return [['TABLE_NAME' => 'acme_legacy_export_log']];
                }
                if (str_contains($sql, 'information_schema.VIEWS')) {
                    return [['OBJECT_NAME' => 'acme_legacy_order_summary', 'DEFINER' => 'magento@%']];
                }
                if (str_contains($sql, 'information_schema.TRIGGERS') || str_contains($sql, 'information_schema.ROUTINES')) {
                    return [];
                }
                if (str_contains($sql, 'DATA_LENGTH + INDEX_LENGTH')) {
                    return [['TABLE_NAME' => 'quote', 'TABLE_ROWS' => 125000, 'SIZE_MB' => '412.50']];
                }
                if (str_contains($sql, 'FROM mview_state')) {
                    return [['view_id' => 'cataloginventory_stock', 'mode' => 'disabled', 'status' => 'idle']];
                }

                return [];
            }
        };

        $findings = (new DatabaseReadinessAnalyzer($fakeDb, 'magento', 50000))->analyze();
        $byId = $this->indexById($findings);

        self::assertSame(Severity::FAIL, $byId['DB-001']->severity);
        self::assertSame(Severity::FAIL, $byId['DB-002']->severity);
        self::assertSame(Severity::WARN, $byId['DB-003']->severity);
        self::assertSame(Severity::WARN, $byId['DB-004']->severity);
        self::assertSame(Severity::WARN, $byId['DB-005']->severity);
    }

    public function testPassesCleanCloudReadyDatabase(): void
    {
        $fakeDb = new class () implements SqlQueryRunnerInterface {
            public function fetchAll(string $sql, array $params = []): array
            {
                return [];
            }
        };

        $findings = (new DatabaseReadinessAnalyzer($fakeDb, 'magento'))->analyze();
        foreach ($findings as $finding) {
            self::assertSame(Severity::PASS, $finding->severity, "Expected {$finding->id} to pass");
        }
    }

    public function testTreatsKnownCoreKeylessTableAsWarnNotFail(): void
    {
        $fakeDb = new class () implements SqlQueryRunnerInterface {
            public function fetchAll(string $sql, array $params = []): array
            {
                if (str_contains($sql, "CONSTRAINT_TYPE = 'PRIMARY KEY'")) {
                    return [['TABLE_NAME' => 'queue_poison_pill']];
                }
                return [];
            }
        };

        $findings = (new DatabaseReadinessAnalyzer($fakeDb, 'magento'))->analyze();
        $byId = $this->indexById($findings);
        self::assertSame(Severity::WARN, $byId['DB-002']->severity);
        self::assertContains('queue_poison_pill', $byId['DB-002']->evidence);
    }

    /**
     * @param list<Finding> $findings
     * @return array<string, Finding>
     */
    private function indexById(array $findings): array
    {
        $map = [];
        foreach ($findings as $finding) {
            $map[$finding->id] = $finding;
        }
        return $map;
    }
}
