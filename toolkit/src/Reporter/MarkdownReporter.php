<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Reporter;

use Mcmt\Toolkit\Model\AuditReport;
use Mcmt\Toolkit\Model\DiffResult;
use Mcmt\Toolkit\Model\Severity;

final readonly class MarkdownReporter
{
    public function renderAudit(AuditReport $report): string
    {
        $lines = [
            "# {$report->title}",
            '',
            "- **Generated:** `{$report->generatedAt}`",
            sprintf(
                '- **Summary:** %d PASS | %d WARN | %d FAIL (Total: %d)',
                $report->countBySeverity(Severity::PASS),
                $report->countBySeverity(Severity::WARN),
                $report->countBySeverity(Severity::FAIL),
                count($report->findings),
            ),
            '- **Cloud Readiness Gate:** ' . ($report->hasFailures() ? '**BLOCKED (FAIL)**' : '**READY (PASS)**'),
            '',
            '| ID | Category | Severity | Check | Summary |',
            '| :--- | :--- | :--- | :--- | :--- |',
        ];

        foreach ($report->findings as $finding) {
            $lines[] = sprintf(
                '| `%s` | %s | **%s** | %s | %s |',
                $finding->id,
                $finding->category,
                $finding->severity->value,
                $this->escapeCell($finding->title),
                $this->escapeCell($finding->summary),
            );
        }

        $actionable = array_values(array_filter(
            $report->findings,
            static fn ($f): bool => $f->severity !== Severity::PASS
        ));

        if ($actionable !== []) {
            $lines[] = '';
            $lines[] = '## Actionable Findings & Remediation';
            $lines[] = '';
            foreach ($actionable as $finding) {
                $lines[] = "### [{$finding->severity->value}] {$finding->id}: {$finding->title}";
                $lines[] = '';
                $lines[] = $finding->summary;
                if ($finding->remediation !== '') {
                    $lines[] = '';
                    $lines[] = "**Remediation:** {$finding->remediation}";
                }
                if ($finding->evidence !== []) {
                    $lines[] = '';
                    $lines[] = '**Evidence:**';
                    foreach ($finding->evidence as $item) {
                        $lines[] = "- `{$item}`";
                    }
                }
                $lines[] = '';
            }
        }

        return implode("\n", $lines) . "\n";
    }

    public function renderDiff(DiffResult $diff): string
    {
        $status = $diff->isParityAchieved() ? '**PARITY VERIFIED (PASS)**' : '**DRIFT DETECTED (FAIL)**';
        $lines = [
            '# Data Reconciliation Report',
            '',
            "- **Source Database:** `{$diff->sourceDatabase}`",
            "- **Target Database:** `{$diff->targetDatabase}`",
            "- **Compared At:** `{$diff->comparedAt}`",
            "- **Result:** {$status}",
            '',
            '| Entity | Source Count | Target Count | Checksum Match | Missing | Extra | Mutated | Status |',
            '| :--- | ---: | ---: | :---: | ---: | ---: | ---: | :---: |',
        ];

        foreach ($diff->entityDiffs as $e) {
            $lines[] = sprintf(
                '| `%s` | %d | %d | %s | %d | %d | %d | **%s** |',
                $e->entity,
                $e->sourceCount,
                $e->targetCount,
                $e->checksumMatched ? 'Yes' : 'No',
                count($e->missingInTarget),
                count($e->extraInTarget),
                count($e->mismatchedKeys),
                $e->isMatch() ? 'PASS' : 'FAIL',
            );
        }

        foreach ($diff->entityDiffs as $e) {
            if ($e->isMatch()) {
                continue;
            }
            $lines[] = '';
            $lines[] = "### Drift Details: `{$e->entity}`";
            if ($e->missingInTarget !== []) {
                $lines[] = '- **Missing in target:** `' . implode('`, `', $e->missingInTarget) . '`';
            }
            if ($e->extraInTarget !== []) {
                $lines[] = '- **Extra in target:** `' . implode('`, `', $e->extraInTarget) . '`';
            }
            if ($e->mismatchedKeys !== []) {
                $lines[] = '- **Mismatched record digests:** `' . implode('`, `', $e->mismatchedKeys) . '`';
            }
            foreach ($e->aggregateMismatches as $aggName => $pair) {
                $lines[] = sprintf(
                    '- **Aggregate `%s` mismatch:** source=`%s`, target=`%s`',
                    $aggName,
                    (string) ($pair['source'] ?? 'null'),
                    (string) ($pair['target'] ?? 'null'),
                );
            }
        }

        return implode("\n", $lines) . "\n";
    }

    private function escapeCell(string $text): string
    {
        return str_replace(['|', "\n", "\r"], ['\|', ' ', ' '], $text);
    }
}
