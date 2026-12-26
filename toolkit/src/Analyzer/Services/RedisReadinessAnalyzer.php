<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\Services;

use Mcmt\Toolkit\Analyzer\AnalyzerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;

final readonly class RedisReadinessAnalyzer implements AnalyzerInterface
{
    public function __construct(
        private RedisProbeInterface $probe,
    ) {
    }

    /**
     * @return list<Finding>
     */
    public function analyze(): array
    {
        if (!$this->probe->ping()) {
            return [
                new Finding(
                    id: 'REDIS-001',
                    category: 'Redis',
                    title: 'Redis service connectivity',
                    severity: Severity::FAIL,
                    summary: 'Unable to reach Redis server via PING.',
                    remediation: 'Verify Redis container/service health and network configuration.',
                ),
            ];
        }

        $info = $this->probe->info();
        $version = $info['redis_version'] ?? 'unknown';
        $maxmemory = (int) ($info['maxmemory'] ?? 0);
        $policy = $info['maxmemory_policy'] ?? 'unknown';

        $findings = [
            new Finding(
                id: 'REDIS-001',
                category: 'Redis',
                title: 'Redis service connectivity',
                severity: Severity::PASS,
                summary: "Redis is reachable (version {$version}).",
            ),
        ];

        if ($maxmemory <= 0) {
            $findings[] = new Finding(
                id: 'REDIS-002',
                category: 'Redis',
                title: 'Redis memory limit & eviction policy',
                severity: Severity::WARN,
                summary: "Redis maxmemory is unbounded (0) with policy '{$policy}'.",
                remediation: 'Set explicit maxmemory bounds and an LRU/LFU eviction policy for cache instances (and avoid evicting sessions by isolating session Redis or using noeviction on a dedicated session instance).',
            );
        } else {
            $findings[] = new Finding(
                id: 'REDIS-002',
                category: 'Redis',
                title: 'Redis memory limit & eviction policy',
                severity: Severity::PASS,
                summary: sprintf('Redis maxmemory is configured (%d MB, policy: %s).', (int) round($maxmemory / 1024 / 1024), $policy),
            );
        }

        return $findings;
    }
}
