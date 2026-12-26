<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Integration;

use GuzzleHttp\Client;
use Mcmt\Toolkit\Analyzer\Services\OpenSearchReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\Services\RedisReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\Services\SocketRedisProbe;
use Mcmt\Toolkit\Command\ReportOutputHelper;
use Mcmt\Toolkit\Model\Severity;
use PHPUnit\Framework\TestCase;

final class LiveInfrastructureIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        if (getenv('MCMT_RUN_INTEGRATION') !== '1') {
            self::markTestSkipped('Set MCMT_RUN_INTEGRATION=1 inside Docker to execute live infrastructure integration tests.');
        }
    }

    public function testLiveRedisAndOpenSearchAreHealthy(): void
    {
        $redisProbe = new SocketRedisProbe(
            host: ReportOutputHelper::env('MCMT_REDIS_HOST', 'redis'),
            port: (int) ReportOutputHelper::env('MCMT_REDIS_PORT', '6379'),
        );
        $redisFindings = (new RedisReadinessAnalyzer($redisProbe))->analyze();
        self::assertSame(Severity::PASS, $redisFindings[0]->severity);

        $osAnalyzer = new OpenSearchReadinessAnalyzer(
            httpClient: new Client(),
            baseUrl: ReportOutputHelper::env('MCMT_OPENSEARCH_URL', 'http://opensearch:9200'),
        );
        $osFindings = $osAnalyzer->analyze();
        self::assertSame(Severity::PASS, $osFindings[0]->severity);
    }
}
