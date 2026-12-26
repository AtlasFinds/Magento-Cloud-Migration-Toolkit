<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Reconciliation;

use Mcmt\Toolkit\Analyzer\Database\SqlQueryRunnerInterface;
use Mcmt\Toolkit\Model\DatabaseSnapshot;
use Mcmt\Toolkit\Model\EntitySnapshot;

final readonly class SnapshotCapturer
{
    public function __construct(
        private SqlQueryRunnerInterface $db,
        private string $databaseName,
    ) {
    }

    public function capture(): DatabaseSnapshot
    {
        return new DatabaseSnapshot(
            database: $this->databaseName,
            capturedAt: gmdate('c'),
            entities: [
                'products' => $this->captureProducts(),
                'inventory' => $this->captureInventory(),
                'customers' => $this->captureCustomers(),
                'orders' => $this->captureOrders(),
            ],
        );
    }

    private function captureProducts(): EntitySnapshot
    {
        $rows = $this->db->fetchAll(
            'SELECT entity_id, sku, type_id, attribute_set_id
             FROM catalog_product_entity
             ORDER BY sku ASC, entity_id ASC'
        );

        $digests = [];
        foreach ($rows as $row) {
            $sku = (string) ($row['sku'] ?? ('id:' . (string) ($row['entity_id'] ?? '')));
            $canonical = implode('|', [
                (string) ($row['entity_id'] ?? ''),
                $sku,
                (string) ($row['type_id'] ?? ''),
                (string) ($row['attribute_set_id'] ?? ''),
            ]);
            $digests[$sku] = hash('sha256', $canonical);
        }

        return new EntitySnapshot(
            entity: 'products',
            count: count($digests),
            overallChecksum: $this->computeOverallChecksum($digests),
            recordDigests: $digests,
        );
    }

    private function captureInventory(): EntitySnapshot
    {
        $rows = $this->db->fetchAll(
            'SELECT p.sku, s.stock_id, s.qty, s.is_in_stock, s.manage_stock
             FROM cataloginventory_stock_item s
             INNER JOIN catalog_product_entity p ON p.entity_id = s.product_id
             ORDER BY p.sku ASC, s.stock_id ASC'
        );

        $digests = [];
        $totalQty = 0.0;

        foreach ($rows as $row) {
            $sku = (string) ($row['sku'] ?? '');
            $stockId = (string) ($row['stock_id'] ?? '1');
            $qty = (float) ($row['qty'] ?? 0.0);
            $totalQty += $qty;

            $key = "{$sku}#stock:{$stockId}";
            $canonical = implode('|', [
                $sku,
                $stockId,
                number_format($qty, 4, '.', ''),
                (string) ((int) ($row['is_in_stock'] ?? 0)),
                (string) ((int) ($row['manage_stock'] ?? 0)),
            ]);
            $digests[$key] = hash('sha256', $canonical);
        }

        return new EntitySnapshot(
            entity: 'inventory',
            count: count($digests),
            overallChecksum: $this->computeOverallChecksum($digests),
            recordDigests: $digests,
            aggregates: [
                'total_qty' => number_format($totalQty, 4, '.', ''),
            ],
        );
    }

    private function captureCustomers(): EntitySnapshot
    {
        $rows = $this->db->fetchAll(
            'SELECT entity_id, website_id, email, firstname, lastname, group_id, is_active
             FROM customer_entity
             ORDER BY entity_id ASC'
        );

        $digests = [];
        foreach ($rows as $row) {
            $emailNormalized = strtolower(trim((string) ($row['email'] ?? '')));
            // Hash customer identifier to avoid persisting raw PII in snapshot artifacts.
            $key = 'cust_' . substr(hash('sha256', $emailNormalized . '|' . (string) ($row['website_id'] ?? '')), 0, 16);
            $canonical = implode('|', [
                (string) ($row['entity_id'] ?? ''),
                (string) ($row['website_id'] ?? ''),
                $emailNormalized,
                trim((string) ($row['firstname'] ?? '')),
                trim((string) ($row['lastname'] ?? '')),
                (string) ($row['group_id'] ?? ''),
                (string) ($row['is_active'] ?? ''),
            ]);
            $digests[$key] = hash('sha256', $canonical);
        }

        ksort($digests);

        return new EntitySnapshot(
            entity: 'customers',
            count: count($digests),
            overallChecksum: $this->computeOverallChecksum($digests),
            recordDigests: $digests,
        );
    }

    private function captureOrders(): EntitySnapshot
    {
        $rows = $this->db->fetchAll(
            'SELECT entity_id, increment_id, state, status, grand_total, subtotal, total_item_count, customer_email
             FROM sales_order
             ORDER BY increment_id ASC'
        );

        $digests = [];
        $totalGrandTotal = 0.0;

        foreach ($rows as $row) {
            $incrementId = (string) ($row['increment_id'] ?? ('order:' . (string) ($row['entity_id'] ?? '')));
            $grandTotal = (float) ($row['grand_total'] ?? 0.0);
            $totalGrandTotal += $grandTotal;

            $canonical = implode('|', [
                $incrementId,
                (string) ($row['state'] ?? ''),
                (string) ($row['status'] ?? ''),
                number_format($grandTotal, 4, '.', ''),
                number_format((float) ($row['subtotal'] ?? 0.0), 4, '.', ''),
                (string) ((int) ($row['total_item_count'] ?? 0)),
                strtolower(trim((string) ($row['customer_email'] ?? ''))),
            ]);
            $digests[$incrementId] = hash('sha256', $canonical);
        }

        return new EntitySnapshot(
            entity: 'orders',
            count: count($digests),
            overallChecksum: $this->computeOverallChecksum($digests),
            recordDigests: $digests,
            aggregates: [
                'sum_grand_total' => number_format($totalGrandTotal, 4, '.', ''),
            ],
        );
    }

    /**
     * @param array<string, string> $digests
     */
    private function computeOverallChecksum(array $digests): string
    {
        ksort($digests);
        $buffer = '';
        foreach ($digests as $key => $digest) {
            $buffer .= $key . ':' . $digest . "\n";
        }

        return hash('sha256', $buffer);
    }
}
