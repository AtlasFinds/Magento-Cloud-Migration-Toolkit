<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Model;

final readonly class DiffResult
{
    /**
     * @param list<EntityDiff> $entityDiffs
     */
    public function __construct(
        public string $sourceDatabase,
        public string $targetDatabase,
        public string $comparedAt,
        public array $entityDiffs,
    ) {
    }

    public function isParityAchieved(): bool
    {
        foreach ($this->entityDiffs as $diff) {
            if (!$diff->isMatch()) {
                return false;
            }
        }

        return $this->entityDiffs !== [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'source_database' => $this->sourceDatabase,
            'target_database' => $this->targetDatabase,
            'compared_at' => $this->comparedAt,
            'parity_achieved' => $this->isParityAchieved(),
            'entities' => array_map(
                static fn (EntityDiff $diff): array => $diff->toArray(),
                $this->entityDiffs
            ),
        ];
    }
}
