<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Model;

final readonly class AuditReport
{
    /**
     * @param list<Finding> $findings
     */
    public function __construct(
        public string $title,
        public string $generatedAt,
        public array $findings,
    ) {
    }

    public function countBySeverity(Severity $severity): int
    {
        $count = 0;
        foreach ($this->findings as $finding) {
            if ($finding->severity === $severity) {
                $count++;
            }
        }

        return $count;
    }

    public function hasFailures(): bool
    {
        return $this->countBySeverity(Severity::FAIL) > 0;
    }

    public function exitCode(): int
    {
        return $this->hasFailures() ? 1 : 0;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'generated_at' => $this->generatedAt,
            'summary' => [
                'total' => count($this->findings),
                'pass' => $this->countBySeverity(Severity::PASS),
                'warn' => $this->countBySeverity(Severity::WARN),
                'fail' => $this->countBySeverity(Severity::FAIL),
                'ready_for_cloud' => !$this->hasFailures(),
            ],
            'findings' => array_map(
                static fn (Finding $finding): array => $finding->toArray(),
                $this->findings
            ),
        ];
    }
}
