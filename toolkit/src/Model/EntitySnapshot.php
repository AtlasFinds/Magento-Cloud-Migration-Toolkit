<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Model;

final readonly class EntitySnapshot
{
    /**
     * @param array<string, string> $recordDigests Map of deterministic business key => SHA-256 record digest
     * @param array<string, string|int|float> $aggregates Optional scalar aggregates (e.g., total order revenue)
     */
    public function __construct(
        public string $entity,
        public int $count,
        public string $overallChecksum,
        public array $recordDigests,
        public array $aggregates = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'entity' => $this->entity,
            'count' => $this->count,
            'overall_checksum' => $this->overallChecksum,
            'aggregates' => $this->aggregates,
            'record_digests' => $this->recordDigests,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        /** @var array<string, string> $digests */
        $digests = is_array($data['record_digests'] ?? null) ? $data['record_digests'] : [];
        /** @var array<string, string|int|float> $aggregates */
        $aggregates = is_array($data['aggregates'] ?? null) ? $data['aggregates'] : [];

        return new self(
            entity: (string) ($data['entity'] ?? ''),
            count: (int) ($data['count'] ?? 0),
            overallChecksum: (string) ($data['overall_checksum'] ?? ''),
            recordDigests: $digests,
            aggregates: $aggregates,
        );
    }
}
