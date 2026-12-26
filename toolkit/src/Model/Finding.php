<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Model;

final readonly class Finding
{
    /**
     * @param list<string> $evidence
     */
    public function __construct(
        public string $id,
        public string $category,
        public string $title,
        public Severity $severity,
        public string $summary,
        public string $remediation = '',
        public array $evidence = [],
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'category' => $this->category,
            'title' => $this->title,
            'severity' => $this->severity->value,
            'summary' => $this->summary,
            'remediation' => $this->remediation,
            'evidence' => $this->evidence,
        ];
    }
}
