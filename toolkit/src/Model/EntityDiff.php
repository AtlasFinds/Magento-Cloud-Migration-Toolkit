<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Model;

final readonly class EntityDiff
{
    /**
     * @param list<string> $missingInTarget
     * @param list<string> $extraInTarget
     * @param list<string> $mismatchedKeys
     * @param array<string, array{source: string|int|float|null, target: string|int|float|null}> $aggregateMismatches
     */
    public function __construct(
        public string $entity,
        public int $sourceCount,
        public int $targetCount,
        public bool $checksumMatched,
        public array $missingInTarget,
        public array $extraInTarget,
        public array $mismatchedKeys,
        public array $aggregateMismatches = [],
    ) {
    }

    public function isMatch(): bool
    {
        return $this->sourceCount === $this->targetCount
            && $this->checksumMatched
            && $this->missingInTarget === []
            && $this->extraInTarget === []
            && $this->mismatchedKeys === []
            && $this->aggregateMismatches === [];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'entity' => $this->entity,
            'parity_matched' => $this->isMatch(),
            'source_count' => $this->sourceCount,
            'target_count' => $this->targetCount,
            'checksum_matched' => $this->checksumMatched,
            'missing_in_target' => $this->missingInTarget,
            'extra_in_target' => $this->extraInTarget,
            'mismatched_keys' => $this->mismatchedKeys,
            'aggregate_mismatches' => $this->aggregateMismatches,
        ];
    }
}
