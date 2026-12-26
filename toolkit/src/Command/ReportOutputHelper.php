<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Command;

use Mcmt\Toolkit\Model\AuditReport;
use Mcmt\Toolkit\Reporter\ConsoleReporter;
use Mcmt\Toolkit\Reporter\JsonReporter;
use Mcmt\Toolkit\Reporter\MarkdownReporter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

final readonly class ReportOutputHelper
{
    public function emitAuditReport(AuditReport $report, InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $format = (string) ($input->getOption('format') ?? 'console');

        $jsonReporter = new JsonReporter();
        $mdReporter = new MarkdownReporter();

        if ($format === 'json') {
            $output->write($jsonReporter->renderAudit($report));
        } elseif ($format === 'markdown') {
            $output->write($mdReporter->renderAudit($report));
        } else {
            (new ConsoleReporter())->renderAudit($report, $io);
        }

        $jsonPath = $input->getOption('json');
        if (is_string($jsonPath) && $jsonPath !== '') {
            $this->writeFile($jsonPath, $jsonReporter->renderAudit($report));
            if ($format === 'console') {
                $io->note("JSON report written to {$jsonPath}");
            }
        }

        $mdPath = $input->getOption('markdown');
        if (is_string($mdPath) && $mdPath !== '') {
            $this->writeFile($mdPath, $mdReporter->renderAudit($report));
            if ($format === 'console') {
                $io->note("Markdown report written to {$mdPath}");
            }
        }

        return $report->exitCode();
    }

    public function writeFile(string $path, string $contents): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        file_put_contents($path, $contents);
    }

    public static function env(string $name, string $default = ''): string
    {
        $val = getenv($name);

        return ($val === false || $val === '') ? $default : $val;
    }
}
