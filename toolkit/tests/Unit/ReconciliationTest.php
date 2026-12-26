<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Unit;

use Mcmt\Toolkit\Analyzer\Database\SqlQueryRunnerInterface;
use Mcmt\Toolkit\Model\DatabaseSnapshot;
use Mcmt\Toolkit\Reconciliation\SnapshotCapturer;
use Mcmt\Toolkit\Reconciliation\SnapshotDiffer;
use PHPUnit\Framework\TestCase;

final class ReconciliationTest extends TestCase
{
    public function testCapturesDeterministicSnapshotsWithoutExposingPlaintextPii(): void
    {
        $sourceDb = $this->createFakeDb(qtyForSku1: 45.0, includeSku2: true);
        $targetDb = $this->createFakeDb(qtyForSku1: 45.0, includeSku2: true);

        $sourceSnap = (new SnapshotCapturer($sourceDb, 'magento'))->capture();
        $targetSnap = (new SnapshotCapturer($targetDb, 'magento_target'))->capture();

        // Ensure PII email does not appear verbatim in serialized snapshot JSON.
        $serialized = json_encode($sourceSnap->toArray(), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('elena.vance@example.test', $serialized);

        // Round-trip through JSON serialization and verify 100% parity.
        /** @var array<string, mixed> $decodedSource */
        $decodedSource = json_decode($serialized, true, 512, JSON_THROW_ON_ERROR);
        $diff = (new SnapshotDiffer())->diff(DatabaseSnapshot::fromArray($decodedSource), $targetSnap);

        self::assertTrue($diff->isParityAchieved());
    }

    public function testDetectsInventoryQuantityDriftAndMissingProduct(): void
    {
        $sourceDb = $this->createFakeDb(qtyForSku1: 45.0, includeSku2: true);
        $targetDb = $this->createFakeDb(qtyForSku1: 42.0, includeSku2: false);

        $sourceSnap = (new SnapshotCapturer($sourceDb, 'magento'))->capture();
        $targetSnap = (new SnapshotCapturer($targetDb, 'magento_target'))->capture();

        $diff = (new SnapshotDiffer())->diff($sourceSnap, $targetSnap);
        self::assertFalse($diff->isParityAchieved());

        $byEntity = [];
        foreach ($diff->entityDiffs as $e) {
            $byEntity[$e->entity] = $e;
        }

        self::assertSame(['MCMT-002'], $byEntity['products']->missingInTarget);
        self::assertSame(['MCMT-001#stock:1'], $byEntity['inventory']->mismatchedKeys);
        self::assertArrayHasKey('total_qty', $byEntity['inventory']->aggregateMismatches);
        self::assertTrue($byEntity['customers']->isMatch());
        self::assertTrue($byEntity['orders']->isMatch());
    }

    private function createFakeDb(float $qtyForSku1, bool $includeSku2): SqlQueryRunnerInterface
    {
        return new class ($qtyForSku1, $includeSku2) implements SqlQueryRunnerInterface {
            public function __construct(
                private readonly float $qtyForSku1,
                private readonly bool $includeSku2,
            ) {
            }

            public function fetchAll(string $sql, array $params = []): array
            {
                if (str_contains($sql, 'FROM catalog_product_entity')) {
                    $rows = [
                        ['entity_id' => 1, 'sku' => 'MCMT-001', 'type_id' => 'simple', 'attribute_set_id' => 4],
                    ];
                    if ($this->includeSku2) {
                        $rows[] = ['entity_id' => 2, 'sku' => 'MCMT-002', 'type_id' => 'simple', 'attribute_set_id' => 4];
                    }
                    return $rows;
                }

                if (str_contains($sql, 'FROM cataloginventory_stock_item')) {
                    $rows = [
                        ['sku' => 'MCMT-001', 'stock_id' => 1, 'qty' => $this->qtyForSku1, 'is_in_stock' => 1, 'manage_stock' => 1],
                    ];
                    if ($this->includeSku2) {
                        $rows[] = ['sku' => 'MCMT-002', 'stock_id' => 1, 'qty' => 82.0, 'is_in_stock' => 1, 'manage_stock' => 1];
                    }
                    return $rows;
                }

                if (str_contains($sql, 'FROM customer_entity')) {
                    return [
                        [
                            'entity_id' => 1,
                            'website_id' => 1,
                            'email' => 'elena.vance@example.test',
                            'firstname' => 'Elena',
                            'lastname' => 'Vance',
                            'group_id' => 1,
                            'is_active' => 1,
                        ],
                    ];
                }

                if (str_contains($sql, 'FROM sales_order')) {
                    return [
                        [
                            'entity_id' => 1,
                            'increment_id' => '000000001',
                            'state' => 'new',
                            'status' => 'pending',
                            'grand_total' => 190.00,
                            'subtotal' => 185.00,
                            'total_item_count' => 2,
                            'customer_email' => 'elena.vance@example.test',
                        ],
                    ];
                }

                return [];
            }
        };
    }
}
