<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\StaticCode;

use Mcmt\Toolkit\Analyzer\AnalyzerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;

final readonly class CustomCodeReadinessAnalyzer implements AnalyzerInterface
{
    public function __construct(
        private string $storePath,
    ) {
    }

    /**
     * @return list<Finding>
     */
    public function analyze(): array
    {
        $appCodeDir = rtrim($this->storePath, '/') . '/app/code';
        if (!is_dir($appCodeDir)) {
            return [
                new Finding(
                    id: 'CODE-001',
                    category: 'Custom Code',
                    title: 'Custom app/code/ module scan',
                    severity: Severity::PASS,
                    summary: 'No unmanaged modules found under app/code/.',
                ),
            ];
        }

        $findings = [];
        $modules = $this->discoverModules($appCodeDir);
        $fsViolations = [];
        $hardcodedPathViolations = [];
        $directDbViolations = [];

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($appCodeDir, \FilesystemIterator::SKIP_DOTS)
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'php') {
                continue;
            }

            $fullPath = $file->getPathname();
            $relativePath = ltrim(str_replace($this->storePath, '', $fullPath), '/');
            $lines = @file($fullPath, FILE_IGNORE_NEW_LINES);
            if ($lines === false) {
                continue;
            }

            foreach ($lines as $idx => $line) {
                $lineNo = $idx + 1;

                // 1. Detect writes targeting read-only Cloud directories (app/, vendor/, pub/static/)
                if (preg_match('/\b(file_put_contents|fopen|mkdir|unlink|rename|move_uploaded_file)\s*\(/i', $line) === 1) {
                    if (
                        preg_match('/(app\/|vendor\/|pub\/static|__DIR__|BP\s*\.\s*[\'"]\/app)/i', $line) === 1
                        || $this->fileContainsNearbyPath($lines, $idx, '/(app\/code|vendor\/|pub\/static|\/var\/www\/)/i')
                    ) {
                        $fsViolations[] = "{$relativePath}:{$lineNo}: " . trim($line);
                    }
                }

                // 2. Detect hardcoded self-hosted webroot paths
                if (preg_match('/[\'"]\/var\/www\/[^\'"]+[\'"]/', $line) === 1) {
                    $hardcodedPathViolations[] = "{$relativePath}:{$lineNo}: " . trim($line);
                }

                // 3. Detect direct DB connections bypassing Magento ResourceConnection
                if (preg_match('/\b(mysqli_connect|mysql_connect|new\s+\\\\?PDO\s*\(|new\s+\\\\?mysqli\s*\()/i', $line) === 1) {
                    $directDbViolations[] = "{$relativePath}:{$lineNo}: " . trim($line);
                }
            }
        }

        if ($modules !== []) {
            $findings[] = new Finding(
                id: 'CODE-001',
                category: 'Custom Code',
                title: 'Custom modules inventory (app/code/)',
                severity: Severity::WARN,
                summary: sprintf('Discovered %d custom module(s) in app/code/ requiring Cloud review.', count($modules)),
                remediation: 'Review each custom module for Cloud compatibility and migrate third-party vendor modules from app/code/ to Composer packages where possible.',
                evidence: $modules,
            );
        }

        if ($fsViolations !== []) {
            $findings[] = new Finding(
                id: 'CODE-002',
                category: 'Custom Code',
                title: 'Read-only filesystem write violations',
                severity: Severity::FAIL,
                summary: sprintf('Found %d filesystem write call(s) targeting paths that are read-only on Adobe Commerce Cloud.', count($fsViolations)),
                remediation: 'Refactor file writes to use Magento\Framework\Filesystem\DirectoryList (VAR_DIR or MEDIA) or external object storage; app/, vendor/, and pub/static/ are read-only after build on Cloud.',
                evidence: $fsViolations,
            );
        } else {
            $findings[] = new Finding(
                id: 'CODE-002',
                category: 'Custom Code',
                title: 'Read-only filesystem write violations',
                severity: Severity::PASS,
                summary: 'No read-only filesystem write patterns detected in app/code/.',
            );
        }

        if ($hardcodedPathViolations !== []) {
            $findings[] = new Finding(
                id: 'CODE-003',
                category: 'Custom Code',
                title: 'Hardcoded self-hosted filesystem paths',
                severity: Severity::FAIL,
                summary: sprintf('Found %d hardcoded /var/www/ path reference(s).', count($hardcodedPathViolations)),
                remediation: 'Replace hardcoded server paths with Magento DirectoryList constants so code runs portably across Cloud container paths.',
                evidence: $hardcodedPathViolations,
            );
        } else {
            $findings[] = new Finding(
                id: 'CODE-003',
                category: 'Custom Code',
                title: 'Hardcoded self-hosted filesystem paths',
                severity: Severity::PASS,
                summary: 'No hardcoded /var/www/ paths detected in app/code/.',
            );
        }

        if ($directDbViolations !== []) {
            $findings[] = new Finding(
                id: 'CODE-004',
                category: 'Custom Code',
                title: 'Direct database connection calls',
                severity: Severity::FAIL,
                summary: sprintf('Found %d direct DB connection call(s) bypassing Magento ResourceConnection.', count($directDbViolations)),
                remediation: 'Use Magento\Framework\App\ResourceConnection or repositories/service contracts so queries automatically use Cloud-managed DB credentials and read/write routing.',
                evidence: $directDbViolations,
            );
        } else {
            $findings[] = new Finding(
                id: 'CODE-004',
                category: 'Custom Code',
                title: 'Direct database connection calls',
                severity: Severity::PASS,
                summary: 'No direct mysqli/PDO connections detected in app/code/.',
            );
        }

        return $findings;
    }

    /**
     * @return list<string>
     */
    private function discoverModules(string $appCodeDir): array
    {
        $modules = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($appCodeDir, \FilesystemIterator::SKIP_DOTS)
        );

        /** @var \SplFileInfo $file */
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getFilename() === 'registration.php') {
                $content = @file_get_contents($file->getPathname());
                if ($content !== false && preg_match('/[\'"]([A-Za-z0-9]+_[A-Za-z0-9]+)[\'"]/', $content, $matches) === 1) {
                    $modules[] = $matches[1];
                }
            }
        }

        sort($modules);

        return array_values(array_unique($modules));
    }

    /**
     * @param list<string> $lines
     */
    private function fileContainsNearbyPath(array $lines, int $currentIndex, string $pattern): bool
    {
        $start = max(0, $currentIndex - 5);
        for ($i = $start; $i <= $currentIndex; $i++) {
            if (preg_match($pattern, $lines[$i]) === 1) {
                return true;
            }
        }

        return false;
    }
}
