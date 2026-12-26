<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Command;

use GuzzleHttp\Client;
use Mcmt\Toolkit\Analyzer\Database\DatabaseReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\Database\PdoQueryRunner;
use Mcmt\Toolkit\Analyzer\Services\OpenSearchReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\Services\RedisReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\Services\SocketRedisProbe;
use Mcmt\Toolkit\Analyzer\StaticCode\ComposerReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\StaticCode\CustomCodeReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\StaticCode\EnvConfigAnalyzer;
use Mcmt\Toolkit\Model\AuditReport;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'audit:all',
    description: 'Run the complete Cloud migration readiness assessment (code, config, DB, Redis, OpenSearch).',
)]
final class AuditAllCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('store-path', null, InputOption::VALUE_REQUIRED, 'Path to the Magento root directory', ReportOutputHelper::env('MCMT_STORE_PATH', '/workspace/store'))
            ->addOption('db-host', null, InputOption::VALUE_REQUIRED, 'MySQL host', ReportOutputHelper::env('MCMT_MYSQL_HOST', 'mysql'))
            ->addOption('db-port', null, InputOption::VALUE_REQUIRED, 'MySQL port', ReportOutputHelper::env('MCMT_MYSQL_PORT', '3306'))
            ->addOption('database', null, InputOption::VALUE_REQUIRED, 'MySQL database name', ReportOutputHelper::env('MCMT_MYSQL_DATABASE', 'magento'))
            ->addOption('db-user', null, InputOption::VALUE_REQUIRED, 'MySQL user', ReportOutputHelper::env('MCMT_MYSQL_USER', 'migration_auditor'))
            ->addOption('db-password', null, InputOption::VALUE_REQUIRED, 'MySQL password', ReportOutputHelper::env('MCMT_MYSQL_PASSWORD', 'auditor_local_dev'))
            ->addOption('redis-host', null, InputOption::VALUE_REQUIRED, 'Redis host', ReportOutputHelper::env('MCMT_REDIS_HOST', 'redis'))
            ->addOption('redis-port', null, InputOption::VALUE_REQUIRED, 'Redis port', ReportOutputHelper::env('MCMT_REDIS_PORT', '6379'))
            ->addOption('opensearch-url', null, InputOption::VALUE_REQUIRED, 'OpenSearch base URL', ReportOutputHelper::env('MCMT_OPENSEARCH_URL', 'http://opensearch:9200'))
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'Output format: console, json, or markdown', 'console')
            ->addOption('json', null, InputOption::VALUE_REQUIRED, 'Optional file path to save JSON report')
            ->addOption('markdown', null, InputOption::VALUE_REQUIRED, 'Optional file path to save Markdown report');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $storePath = (string) $input->getOption('store-path');
        $dbName = (string) $input->getOption('database');

        $findings = array_merge(
            (new ComposerReadinessAnalyzer($storePath))->analyze(),
            (new EnvConfigAnalyzer($storePath))->analyze(),
            (new CustomCodeReadinessAnalyzer($storePath))->analyze(),
        );

        try {
            $runner = PdoQueryRunner::connect(
                host: (string) $input->getOption('db-host'),
                port: (int) $input->getOption('db-port'),
                database: $dbName,
                user: (string) $input->getOption('db-user'),
                password: (string) $input->getOption('db-password'),
            );
            $findings = array_merge($findings, (new DatabaseReadinessAnalyzer($runner, $dbName))->analyze());
        } catch (\Throwable $e) {
            $findings[] = new Finding(
                id: 'DB-000',
                category: 'Database',
                title: 'MySQL connection',
                severity: Severity::FAIL,
                summary: 'Failed to connect to MySQL: ' . $e->getMessage(),
                remediation: 'Verify MySQL service health and read-only auditor credentials.',
            );
        }

        $redisProbe = new SocketRedisProbe(
            host: (string) $input->getOption('redis-host'),
            port: (int) $input->getOption('redis-port'),
        );
        $findings = array_merge($findings, (new RedisReadinessAnalyzer($redisProbe))->analyze());

        $openSearch = new OpenSearchReadinessAnalyzer(
            httpClient: new Client(),
            baseUrl: (string) $input->getOption('opensearch-url'),
        );
        $findings = array_merge($findings, $openSearch->analyze());

        $report = new AuditReport(
            title: 'Magento Cloud Migration Readiness Assessment',
            generatedAt: gmdate('c'),
            findings: $findings,
        );

        return (new ReportOutputHelper())->emitAuditReport($report, $input, $output);
    }
}
