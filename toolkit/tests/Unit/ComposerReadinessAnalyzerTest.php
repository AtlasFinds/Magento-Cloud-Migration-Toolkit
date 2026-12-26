<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Unit;

use Mcmt\Toolkit\Analyzer\StaticCode\ComposerReadinessAnalyzer;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;
use PHPUnit\Framework\TestCase;

final class ComposerReadinessAnalyzerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/mcmt_comp_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir, 0775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
    }

    public function testDetectsMissingLockAndLegacyPhpConstraint(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => [
                'php' => '^7.4',
                'vendor/unpinned' => '*',
                'magento/product-community-edition' => '2.4.7-p3',
            ],
        ], JSON_THROW_ON_ERROR));

        $findings = (new ComposerReadinessAnalyzer($this->tempDir))->analyze();
        $byId = $this->indexById($findings);

        self::assertSame(Severity::FAIL, $byId['COMP-002']->severity);
        self::assertSame(Severity::FAIL, $byId['COMP-003']->severity);
        self::assertSame(Severity::WARN, $byId['COMP-004']->severity);
        self::assertSame(Severity::WARN, $byId['COMP-005']->severity);
    }

    public function testPassesCleanModernComposerProject(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => [
                'php' => '~8.3.0',
                'magento/product-enterprise-edition' => '2.4.7-p3',
            ],
        ], JSON_THROW_ON_ERROR));
        file_put_contents($this->tempDir . '/composer.lock', '{}');

        $findings = (new ComposerReadinessAnalyzer($this->tempDir))->analyze();
        foreach ($findings as $finding) {
            self::assertSame(Severity::PASS, $finding->severity, "Expected {$finding->id} to pass");
        }
    }

    /**
     * @param list<Finding> $findings
     * @return array<string, Finding>
     */
    private function indexById(array $findings): array
    {
        $map = [];
        foreach ($findings as $finding) {
            $map[$finding->id] = $finding;
        }
        return $map;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->removeDir($path) : unlink($path);
        }
        rmdir($dir);
    }
}
