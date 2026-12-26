<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Command;

use Mcmt\Toolkit\Model\DatabaseSnapshot;
use Mcmt\Toolkit\Reconciliation\SnapshotDiffer;
use Mcmt\Toolkit\Reporter\ConsoleReporter;
use Mcmt\Toolkit\Reporter\JsonReporter;
use Mcmt\Toolkit\Reporter\MarkdownReporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'snapshot:diff',
    description: 'Reconcile source and target database snapshots and detect any record-level drift.',
)]
final class SnapshotDiffCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('source', InputArgument::REQUIRED, 'Path to source snapshot JSON file')
            ->addArgument('target', InputArgument::REQUIRED, 'Path to target snapshot JSON file')
            ->addOption('json', null, InputOption::VALUE_REQUIRED, 'Optional file path to save JSON diff report')
            ->addOption('markdown', null, InputOption::VALUE_REQUIRED, 'Optional file path to save Markdown diff report');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $sourcePath = (string) $input->getArgument('source');
        $targetPath = (string) $input->getArgument('target');

        if (!is_file($sourcePath) || !is_file($targetPath)) {
            $io->error('Both source and target snapshot files must exist.');
            return Command::FAILURE;
        }

        /** @var array<string, mixed> $sourceData */
        $sourceData = json_decode((string) file_get_contents($sourcePath), true, 512, JSON_THROW_ON_ERROR);
        /** @var array<string, mixed> $targetData */
        $targetData = json_decode((string) file_get_contents($targetPath), true, 512, JSON_THROW_ON_ERROR);

        $diff = (new SnapshotDiffer())->diff(
            DatabaseSnapshot::fromArray($sourceData),
            DatabaseSnapshot::fromArray($targetData),
        );

        (new ConsoleReporter())->renderDiff($diff, $io);

        $helper = new ReportOutputHelper();
        $jsonPath = $input->getOption('json');
        if (is_string($jsonPath) && $jsonPath !== '') {
            $helper->writeFile($jsonPath, (new JsonReporter())->renderDiff($diff));
            $io->note("JSON diff report written to {$jsonPath}");
        }

        $mdPath = $input->getOption('markdown');
        if (is_string($mdPath) && $mdPath !== '') {
            $helper->writeFile($mdPath, (new MarkdownReporter())->renderDiff($diff));
            $io->note("Markdown diff report written to {$mdPath}");
        }

        return $diff->isParityAchieved() ? Command::SUCCESS : Command::FAILURE;
    }
}
