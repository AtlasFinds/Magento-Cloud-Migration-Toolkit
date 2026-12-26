<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Command;

use Mcmt\Toolkit\Analyzer\Database\PdoQueryRunner;
use Mcmt\Toolkit\Reconciliation\SnapshotCapturer;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'snapshot:capture',
    description: 'Capture deterministic entity counts and SHA-256 record digests (catalog, inventory, customers, orders).',
)]
final class SnapshotCaptureCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('db-host', null, InputOption::VALUE_REQUIRED, 'MySQL host', ReportOutputHelper::env('MCMT_MYSQL_HOST', 'mysql'))
            ->addOption('db-port', null, InputOption::VALUE_REQUIRED, 'MySQL port', ReportOutputHelper::env('MCMT_MYSQL_PORT', '3306'))
            ->addOption('database', null, InputOption::VALUE_REQUIRED, 'MySQL database name', ReportOutputHelper::env('MCMT_MYSQL_DATABASE', 'magento'))
            ->addOption('db-user', null, InputOption::VALUE_REQUIRED, 'MySQL user', ReportOutputHelper::env('MCMT_MYSQL_USER', 'migration_auditor'))
            ->addOption('db-password', null, InputOption::VALUE_REQUIRED, 'MySQL password', ReportOutputHelper::env('MCMT_MYSQL_PASSWORD', 'auditor_local_dev'))
            ->addOption('output', 'o', InputOption::VALUE_REQUIRED, 'Destination JSON file path', '/workspace/reports/snapshot.json');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dbName = (string) $input->getOption('database');
        $outPath = (string) $input->getOption('output');

        $runner = PdoQueryRunner::connect(
            host: (string) $input->getOption('db-host'),
            port: (int) $input->getOption('db-port'),
            database: $dbName,
            user: (string) $input->getOption('db-user'),
            password: (string) $input->getOption('db-password'),
        );

        $snapshot = (new SnapshotCapturer($runner, $dbName))->capture();
        $json = json_encode($snapshot->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";

        (new ReportOutputHelper())->writeFile($outPath, $json);

        $rows = [];
        foreach ($snapshot->entities as $entity) {
            $rows[] = [$entity->entity, (string) $entity->count, substr($entity->overallChecksum, 0, 16) . '...'];
        }

        $io->title("Captured Snapshot: {$dbName}");
        $io->table(['Entity', 'Records', 'Overall SHA-256'], $rows);
        $io->success("Snapshot written to {$outPath}");

        return Command::SUCCESS;
    }
}
