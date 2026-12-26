<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Model;

final readonly class DatabaseSnapshot
{
    /**
     * @param array<string, EntitySnapshot> $entities Map of entity name => EntitySnapshot
     */
    public function __construct(
        public string $database,
        public string $capturedAt,
        public array $entities,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $serialized = [];
        foreach ($this->entities as $name => $snapshot) {
            $serialized[$name] = $snapshot->toArray();
        }

        return [
            'database' => $this->database,
            'captured_at' => $this->capturedAt,
            'entities' => $serialized,
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    public static function fromArray(array $data): self
    {
        $entities = [];
        $rawEntities = is_array($data['entities'] ?? null) ? $data['entities'] : [];
        foreach ($rawEntities as $name => $entityData) {
            if (is_array($entityData)) {
                $entities[(string) $name] = EntitySnapshot::fromArray($entityData);
            }
        }

        return new self(
            database: (string) ($data['database'] ?? ''),
            capturedAt: (string) ($data['captured_at'] ?? ''),
            entities: $entities,
        );
    }
}
