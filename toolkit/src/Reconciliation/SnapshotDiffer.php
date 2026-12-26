<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Reconciliation;

use Mcmt\Toolkit\Model\DatabaseSnapshot;
use Mcmt\Toolkit\Model\DiffResult;
use Mcmt\Toolkit\Model\EntityDiff;

final readonly class SnapshotDiffer
{
    public function diff(DatabaseSnapshot $source, DatabaseSnapshot $target): DiffResult
    {
        $entityNames = array_values(array_unique(array_merge(
            array_keys($source->entities),
            array_keys($target->entities)
        )));
        sort($entityNames);

        $diffs = [];
        foreach ($entityNames as $entity) {
            $src = $source->entities[$entity] ?? null;
            $tgt = $target->entities[$entity] ?? null;

            $srcDigests = $src !== null ? $src->recordDigests : [];
            $tgtDigests = $tgt !== null ? $tgt->recordDigests : [];

            $missingInTarget = [];
            $mismatchedKeys = [];
            foreach ($srcDigests as $key => $srcHash) {
                if (!array_key_exists($key, $tgtDigests)) {
                    $missingInTarget[] = $key;
                } elseif ($tgtDigests[$key] !== $srcHash) {
                    $mismatchedKeys[] = $key;
                }
            }

            $extraInTarget = [];
            foreach ($tgtDigests as $key => $tgtHash) {
                if (!array_key_exists($key, $srcDigests)) {
                    $extraInTarget[] = $key;
                }
            }

            sort($missingInTarget);
            sort($extraInTarget);
            sort($mismatchedKeys);

            $aggregateMismatches = [];
            $srcAgg = $src !== null ? $src->aggregates : [];
            $tgtAgg = $tgt !== null ? $tgt->aggregates : [];
            $aggKeys = array_values(array_unique(array_merge(array_keys($srcAgg), array_keys($tgtAgg))));
            foreach ($aggKeys as $aggKey) {
                $sVal = $srcAgg[$aggKey] ?? null;
                $tVal = $tgtAgg[$aggKey] ?? null;
                if ($sVal !== $tVal) {
                    $aggregateMismatches[$aggKey] = [
                        'source' => $sVal,
                        'target' => $tVal,
                    ];
                }
            }

            $diffs[] = new EntityDiff(
                entity: $entity,
                sourceCount: $src !== null ? $src->count : 0,
                targetCount: $tgt !== null ? $tgt->count : 0,
                checksumMatched: $src !== null && $tgt !== null && $src->overallChecksum === $tgt->overallChecksum,
                missingInTarget: $missingInTarget,
                extraInTarget: $extraInTarget,
                mismatchedKeys: $mismatchedKeys,
                aggregateMismatches: $aggregateMismatches,
            );
        }

        return new DiffResult(
            sourceDatabase: $source->database,
            targetDatabase: $target->database,
            comparedAt: gmdate('c'),
            entityDiffs: $diffs,
        );
    }
}
