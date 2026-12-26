<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Command;

use GuzzleHttp\Client;
use Mcmt\Toolkit\Model\AuditReport;
use Mcmt\Toolkit\Smoke\SmokeValidator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'validate:smoke',
    description: 'Run post-migration HTTP storefront, OpenSearch catalog search, and REST API smoke checks.',
)]
final class ValidateSmokeCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('base-url', null, InputOption::VALUE_REQUIRED, 'Storefront base URL', ReportOutputHelper::env('MCMT_STOREFRONT_URL', 'http://nginx'))
            ->addOption('host-header', null, InputOption::VALUE_REQUIRED, 'Optional HTTP Host header (useful when probing behind a reverse proxy or Docker network)', ReportOutputHelper::env('MCMT_STOREFRONT_HOST_HEADER', ''))
            ->addOption('search-query', null, InputOption::VALUE_REQUIRED, 'Catalog search term to validate', 'Nimbus')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: console, json, or markdown', 'console')
            ->addOption('json', null, InputOption::VALUE_REQUIRED, 'Optional file path to save JSON report')
            ->addOption('markdown', null, InputOption::VALUE_REQUIRED, 'Optional file path to save Markdown report');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $hostHeader = (string) $input->getOption('host-header');
        $validator = new SmokeValidator(
            httpClient: new Client(),
            storefrontBaseUrl: (string) $input->getOption('base-url'),
            searchQuery: (string) $input->getOption('search-query'),
            hostHeader: $hostHeader !== '' ? $hostHeader : null,
        );

        $report = new AuditReport(
            title: 'Post-Migration Storefront & API Smoke Validation',
            generatedAt: gmdate('c'),
            findings: $validator->analyze(),
        );

        return (new ReportOutputHelper())->emitAuditReport($report, $input, $output);
    }
}
