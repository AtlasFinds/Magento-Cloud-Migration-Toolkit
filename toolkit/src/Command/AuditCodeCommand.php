<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Command;

use Mcmt\Toolkit\Analyzer\StaticCode\ComposerReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\StaticCode\CustomCodeReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\StaticCode\EnvConfigAnalyzer;
use Mcmt\Toolkit\Model\AuditReport;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'audit:code',
    description: 'Run offline static code, Composer, and Magento configuration readiness checks.',
)]
final class AuditCodeCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('store-path', null, InputOption::VALUE_REQUIRED, 'Path to the Magento root directory', ReportOutputHelper::env('MCMT_STORE_PATH', '/workspace/store'))
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: console, json, or markdown', 'console')
            ->addOption('json', null, InputOption::VALUE_REQUIRED, 'Optional file path to save JSON report')
            ->addOption('markdown', null, InputOption::VALUE_REQUIRED, 'Optional file path to save Markdown report');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $storePath = (string) $input->getOption('store-path');

        $findings = array_merge(
            (new ComposerReadinessAnalyzer($storePath))->analyze(),
            (new EnvConfigAnalyzer($storePath))->analyze(),
            (new CustomCodeReadinessAnalyzer($storePath))->analyze(),
        );

        $report = new AuditReport(
            title: 'Magento Cloud Static Code & Configuration Audit',
            generatedAt: gmdate('c'),
            findings: $findings,
        );

        return (new ReportOutputHelper())->emitAuditReport($report, $input, $output);
    }
}
