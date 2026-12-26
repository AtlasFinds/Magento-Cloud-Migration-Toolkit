<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Unit;

use Mcmt\Toolkit\Analyzer\StaticCode\CustomCodeReadinessAnalyzer;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;
use PHPUnit\Framework\TestCase;

final class CustomCodeReadinessAnalyzerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/mcmt_code_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir . '/app/code/Acme/LegacyExport/Model', 0775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
    }

    public function testDetectsReadOnlyWritesHardcodedPathsAndDirectDbConnections(): void
    {
        file_put_contents(
            $this->tempDir . '/app/code/Acme/LegacyExport/registration.php',
            "<?php \\Magento\\Framework\\Component\\ComponentRegistrar::register('module', 'Acme_LegacyExport', __DIR__);\n"
        );
        file_put_contents(
            $this->tempDir . '/app/code/Acme/LegacyExport/Model/Exporter.php',
            <<<'PHP'
<?php
namespace Acme\LegacyExport\Model;
class Exporter {
    public function run(): void {
        file_put_contents(BP . '/app/code/Acme/LegacyExport/out.csv', 'a,b');
        $dir = '/var/www/html/pub/exports';
        $db = mysqli_connect('127.0.0.1', 'root', '', 'magento');
    }
}
PHP
        );

        $findings = (new CustomCodeReadinessAnalyzer($this->tempDir))->analyze();
        $byId = $this->indexById($findings);

        self::assertSame(Severity::WARN, $byId['CODE-001']->severity);
        self::assertContains('Acme_LegacyExport', $byId['CODE-001']->evidence);
        self::assertSame(Severity::FAIL, $byId['CODE-002']->severity);
        self::assertSame(Severity::FAIL, $byId['CODE-003']->severity);
        self::assertSame(Severity::FAIL, $byId['CODE-004']->severity);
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
