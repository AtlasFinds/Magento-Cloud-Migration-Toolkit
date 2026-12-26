<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Mcmt\Toolkit\Analyzer\Services\OpenSearchReadinessAnalyzer;
use Mcmt\Toolkit\Analyzer\Services\RedisProbeInterface;
use Mcmt\Toolkit\Analyzer\Services\RedisReadinessAnalyzer;
use Mcmt\Toolkit\Model\Severity;
use PHPUnit\Framework\TestCase;

final class ServicesReadinessAnalyzerTest extends TestCase
{
    public function testRedisAnalyzerPassesHealthyBoundedInstance(): void
    {
        $probe = new class () implements RedisProbeInterface {
            public function ping(): bool
            {
                return true;
            }

            public function info(): array
            {
                return [
                    'redis_version' => '7.2.4',
                    'maxmemory' => '268435456',
                    'maxmemory_policy' => 'allkeys-lru',
                ];
            }
        };

        $findings = (new RedisReadinessAnalyzer($probe))->analyze();
        self::assertCount(2, $findings);
        self::assertSame(Severity::PASS, $findings[0]->severity);
        self::assertSame(Severity::PASS, $findings[1]->severity);
    }

    public function testRedisAnalyzerFailsWhenUnreachable(): void
    {
        $probe = new class () implements RedisProbeInterface {
            public function ping(): bool
            {
                return false;
            }

            public function info(): array
            {
                return [];
            }
        };

        $findings = (new RedisReadinessAnalyzer($probe))->analyze();
        self::assertCount(1, $findings);
        self::assertSame(Severity::FAIL, $findings[0]->severity);
    }

    public function testOpenSearchAnalyzerPassesHealthyClusterWithMagentoIndices(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode(['status' => 'green', 'number_of_nodes' => 1], JSON_THROW_ON_ERROR)),
            new Response(200, [], json_encode([
                ['index' => 'magento2_product_1_v1', 'docs.count' => '10'],
            ], JSON_THROW_ON_ERROR)),
        ]);
        $client = new Client(['handler' => HandlerStack::create($mock)]);

        $findings = (new OpenSearchReadinessAnalyzer($client, 'http://opensearch:9200', 'magento2'))->analyze();
        self::assertCount(2, $findings);
        self::assertSame(Severity::PASS, $findings[0]->severity);
        self::assertSame(Severity::PASS, $findings[1]->severity);
    }

    public function testOpenSearchAnalyzerFailsOnRedCluster(): void
    {
        $mock = new MockHandler([
            new Response(200, [], json_encode(['status' => 'red', 'number_of_nodes' => 1], JSON_THROW_ON_ERROR)),
            new Response(200, [], '[]'),
        ]);
        $client = new Client(['handler' => HandlerStack::create($mock)]);

        $findings = (new OpenSearchReadinessAnalyzer($client, 'http://opensearch:9200', 'magento2'))->analyze();
        self::assertSame(Severity::FAIL, $findings[0]->severity);
        self::assertSame(Severity::WARN, $findings[1]->severity);
    }
}
