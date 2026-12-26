<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Unit;

use Mcmt\Toolkit\Analyzer\StaticCode\EnvConfigAnalyzer;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;
use PHPUnit\Framework\TestCase;

final class EnvConfigAnalyzerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/mcmt_env_' . bin2hex(random_bytes(6));
        mkdir($this->tempDir . '/app/etc', 0775, true);
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->tempDir);
    }

    public function testPassesCloudReadySplitConfigAndSeparatedRedis(): void
    {
        file_put_contents($this->tempDir . '/app/etc/config.php', "<?php return ['modules' => [], 'scopes' => ['websites' => []]];\n");
        file_put_contents($this->tempDir . '/app/etc/env.php', <<<'PHP'
<?php
return [
    'db' => ['connection' => ['default' => ['host' => 'mysql']]],
    'session' => ['save' => 'redis', 'redis' => ['host' => 'redis', 'database' => '2']],
    'cache' => [
        'frontend' => [
            'default' => ['backend' => 'Magento\\Framework\\Cache\\Backend\\Redis', 'backend_options' => ['database' => '0']],
            'page_cache' => ['backend' => 'Magento\\Framework\\Cache\\Backend\\Redis', 'backend_options' => ['database' => '1']],
        ],
    ],
];
PHP);

        $findings = (new EnvConfigAnalyzer($this->tempDir))->analyze();
        foreach ($findings as $finding) {
            self::assertSame(Severity::PASS, $finding->severity, "Expected {$finding->id} to pass: {$finding->summary}");
        }
    }

    public function testFlagsFileSessionsMissingRedisCacheAndLocalhostDb(): void
    {
        file_put_contents($this->tempDir . '/app/etc/env.php', <<<'PHP'
<?php
return [
    'db' => ['connection' => ['default' => ['host' => '127.0.0.1']]],
    'session' => ['save' => 'files'],
    'cache' => ['frontend' => []],
];
PHP);

        $findings = (new EnvConfigAnalyzer($this->tempDir))->analyze();
        $byId = $this->indexById($findings);

        self::assertSame(Severity::FAIL, $byId['CFG-001']->severity);
        self::assertSame(Severity::FAIL, $byId['CFG-003']->severity);
        self::assertSame(Severity::FAIL, $byId['CFG-004']->severity);
        self::assertSame(Severity::WARN, $byId['CFG-005']->severity);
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
