<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Reporter;

use Mcmt\Toolkit\Model\AuditReport;
use Mcmt\Toolkit\Model\DiffResult;
use Mcmt\Toolkit\Model\Severity;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class ConsoleReporter
{
    public function renderAudit(AuditReport $report, SymfonyStyle $io): void
    {
        $io->title($report->title);

        $rows = [];
        foreach ($report->findings as $finding) {
            $badge = match ($finding->severity) {
                Severity::PASS => '<info>PASS</info>',
                Severity::WARN => '<comment>WARN</comment>',
                Severity::FAIL => '<error>FAIL</error>',
            };

            $rows[] = [
                $finding->id,
                $finding->category,
                $badge,
                $finding->title,
                $finding->summary,
            ];
        }

        $io->table(['ID', 'Category', 'Status', 'Check', 'Summary'], $rows);

        foreach ($report->findings as $finding) {
            if ($finding->severity === Severity::PASS) {
                continue;
            }
            $io->writeln(sprintf('<options=bold>[%s] %s - %s</>', $finding->severity->value, $finding->id, $finding->title));
            if ($finding->remediation !== '') {
                $io->writeln('  Remediation: ' . $finding->remediation);
            }
            foreach ($finding->evidence as $item) {
                $io->writeln('  - ' . $item);
            }
            $io->newLine();
        }

        $summary = sprintf(
            'PASS: %d | WARN: %d | FAIL: %d',
            $report->countBySeverity(Severity::PASS),
            $report->countBySeverity(Severity::WARN),
            $report->countBySeverity(Severity::FAIL),
        );

        if ($report->hasFailures()) {
            $io->error("Migration Readiness Gate FAILED ({$summary})");
        } else {
            $io->success("Migration Readiness Gate PASSED ({$summary})");
        }
    }

    public function renderDiff(DiffResult $diff, SymfonyStyle $io): void
    {
        $io->title("Data Reconciliation: {$diff->sourceDatabase} -> {$diff->targetDatabase}");

        $rows = [];
        foreach ($diff->entityDiffs as $e) {
            $rows[] = [
                $e->entity,
                (string) $e->sourceCount,
                (string) $e->targetCount,
                $e->checksumMatched ? 'Yes' : 'No',
                (string) count($e->missingInTarget),
                (string) count($e->extraInTarget),
                (string) count($e->mismatchedKeys),
                $e->isMatch() ? '<info>PASS</info>' : '<error>FAIL</error>',
            ];
        }

        $io->table(
            ['Entity', 'Source', 'Target', 'Checksum', 'Missing', 'Extra', 'Mutated', 'Status'],
            $rows
        );

        if ($diff->isParityAchieved()) {
            $io->success('100% data parity verified across all captured entities.');
        } else {
            $io->error('Data parity drift detected between source and target snapshots.');
        }
    }
}
