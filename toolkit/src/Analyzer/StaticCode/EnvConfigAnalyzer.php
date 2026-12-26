<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\StaticCode;

use Mcmt\Toolkit\Analyzer\AnalyzerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;

final readonly class EnvConfigAnalyzer implements AnalyzerInterface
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
        $findings = [];
        $envPath = rtrim($this->storePath, '/') . '/app/etc/env.php';
        $configPath = rtrim($this->storePath, '/') . '/app/etc/config.php';

        // 1. Check app/etc/config.php for split configuration (required for DB-less Cloud build SCD)
        if (!is_file($configPath)) {
            $findings[] = new Finding(
                id: 'CFG-001',
                category: 'Configuration',
                title: 'Split configuration (app/etc/config.php)',
                severity: Severity::FAIL,
                summary: 'app/etc/config.php is missing.',
                remediation: 'Run `bin/magento app:config:dump` and commit app/etc/config.php so static content deployment can execute during the Cloud build phase without database access.',
            );
        } else {
            $config = $this->loadPhpArrayFile($configPath);
            if ($config === null) {
                $findings[] = new Finding(
                    id: 'CFG-001',
                    category: 'Configuration',
                    title: 'Split configuration (app/etc/config.php)',
                    severity: Severity::FAIL,
                    summary: 'app/etc/config.php did not return a valid PHP array.',
                    remediation: 'Regenerate app/etc/config.php with `bin/magento app:config:dump`.',
                );
            } elseif (!isset($config['scopes']) && !isset($config['system'])) {
                $findings[] = new Finding(
                    id: 'CFG-001',
                    category: 'Configuration',
                    title: 'Split configuration (app/etc/config.php)',
                    severity: Severity::WARN,
                    summary: 'app/etc/config.php contains module states only (no exported scopes/system config).',
                    remediation: 'Run `bin/magento app:config:dump` to export shared store/theme/locale configuration for build-phase static content deployment.',
                );
            } else {
                $findings[] = new Finding(
                    id: 'CFG-001',
                    category: 'Configuration',
                    title: 'Split configuration (app/etc/config.php)',
                    severity: Severity::PASS,
                    summary: 'app/etc/config.php contains exported scopes/system configuration for Cloud build-phase SCD.',
                );
            }
        }

        // 2. Inspect app/etc/env.php
        if (!is_file($envPath)) {
            $findings[] = new Finding(
                id: 'CFG-002',
                category: 'Configuration',
                title: 'app/etc/env.php inspection',
                severity: Severity::FAIL,
                summary: "app/etc/env.php not found at {$envPath}.",
                remediation: 'Ensure the self-hosted Magento instance is installed before running environment configuration checks.',
            );

            return $findings;
        }

        $env = $this->loadPhpArrayFile($envPath);
        if ($env === null) {
            $findings[] = new Finding(
                id: 'CFG-002',
                category: 'Configuration',
                title: 'app/etc/env.php inspection',
                severity: Severity::FAIL,
                summary: 'app/etc/env.php did not return a valid PHP array.',
                remediation: 'Check app/etc/env.php syntax.',
            );

            return $findings;
        }

        // 3. Session storage must be offloaded to Redis (never local filesystem on multi-node Cloud)
        $session = is_array($env['session'] ?? null) ? $env['session'] : [];
        $sessionSave = is_string($session['save'] ?? null) ? $session['save'] : 'files';
        if ($sessionSave !== 'redis') {
            $findings[] = new Finding(
                id: 'CFG-003',
                category: 'Configuration',
                title: 'Session storage offloaded to Redis',
                severity: Severity::FAIL,
                summary: "Session save handler is '{$sessionSave}' instead of 'redis'.",
                remediation: 'Configure Redis session storage (`session.save = redis`). Local filesystem sessions fail on multi-node Adobe Commerce Cloud clusters, and DB sessions create write contention.',
                evidence: ["session.save = {$sessionSave}"],
            );
        } else {
            $findings[] = new Finding(
                id: 'CFG-003',
                category: 'Configuration',
                title: 'Session storage offloaded to Redis',
                severity: Severity::PASS,
                summary: 'Sessions are offloaded to Redis.',
            );
        }

        // 4. Default cache and Full Page Cache must be offloaded to Redis with distinct DBs
        $cache = is_array($env['cache'] ?? null) ? $env['cache'] : [];
        $frontend = is_array($cache['frontend'] ?? null) ? $cache['frontend'] : [];
        $defaultCache = is_array($frontend['default'] ?? null) ? $frontend['default'] : [];
        $pageCache = is_array($frontend['page_cache'] ?? null) ? $frontend['page_cache'] : [];

        $defaultBackend = is_string($defaultCache['backend'] ?? null) ? $defaultCache['backend'] : '';
        $pageBackend = is_string($pageCache['backend'] ?? null) ? $pageCache['backend'] : '';
        $isDefaultRedis = stripos($defaultBackend, 'Redis') !== false;
        $isPageRedis = stripos($pageBackend, 'Redis') !== false;

        if (!$isDefaultRedis || !$isPageRedis) {
            $findings[] = new Finding(
                id: 'CFG-004',
                category: 'Configuration',
                title: 'Default cache & Full Page Cache backed by Redis',
                severity: Severity::FAIL,
                summary: sprintf(
                    'Redis cache backend incomplete (default: %s, page_cache: %s).',
                    $defaultBackend !== '' ? $defaultBackend : 'filesystem/default',
                    $pageBackend !== '' ? $pageBackend : 'filesystem/default',
                ),
                remediation: 'Offload both default cache and page_cache to Redis (using separate logical DB numbers or instances) before migrating to Cloud.',
            );
        } else {
            $defaultDb = $this->extractRedisDb($defaultCache);
            $pageDb = $this->extractRedisDb($pageCache);
            $sessionRedis = is_array($session['redis'] ?? null) ? $session['redis'] : [];
            $sessionDb = isset($sessionRedis['database']) ? (string) $sessionRedis['database'] : null;

            $dbs = array_filter([$defaultDb, $pageDb, $sessionDb], static fn (?string $v): bool => $v !== null);
            if (count($dbs) !== count(array_unique($dbs))) {
                $findings[] = new Finding(
                    id: 'CFG-004',
                    category: 'Configuration',
                    title: 'Redis logical database separation',
                    severity: Severity::WARN,
                    summary: 'Redis default cache, page cache, and/or sessions share the same Redis database index.',
                    remediation: 'Assign distinct Redis database indices (e.g., DB 0 default cache, DB 1 page cache, DB 2 sessions) so cache flushes do not evict active shopper sessions.',
                    evidence: [
                        'default_cache_db=' . ($defaultDb ?? 'unset'),
                        'page_cache_db=' . ($pageDb ?? 'unset'),
                        'session_db=' . ($sessionDb ?? 'unset'),
                    ],
                );
            } else {
                $findings[] = new Finding(
                    id: 'CFG-004',
                    category: 'Configuration',
                    title: 'Default cache & Full Page Cache backed by Redis',
                    severity: Severity::PASS,
                    summary: 'Default cache, Full Page Cache, and sessions are separated across distinct Redis databases.',
                );
            }
        }

        // 5. Check for hardcoded localhost DB/Redis hosts in env.php (informational/warn reminder for Cloud env mapping)
        $db = is_array($env['db'] ?? null) ? $env['db'] : [];
        $connection = is_array($db['connection'] ?? null) ? $db['connection'] : [];
        $defaultConn = is_array($connection['default'] ?? null) ? $connection['default'] : [];
        $dbHost = is_string($defaultConn['host'] ?? null) ? $defaultConn['host'] : '';
        if ($dbHost === 'localhost' || $dbHost === '127.0.0.1') {
            $findings[] = new Finding(
                id: 'CFG-005',
                category: 'Configuration',
                title: 'Externalized service hostnames',
                severity: Severity::WARN,
                summary: "Database host is hardcoded to '{$dbHost}' in app/etc/env.php.",
                remediation: 'On Adobe Commerce Cloud, service endpoints are injected via platform relationships and `.magento.env.yaml`; do not commit static localhost bindings from self-hosted env.php.',
            );
        } else {
            $findings[] = new Finding(
                id: 'CFG-005',
                category: 'Configuration',
                title: 'Externalized service hostnames',
                severity: Severity::PASS,
                summary: "Database host uses a dedicated service hostname ('{$dbHost}').",
            );
        }

        return $findings;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function loadPhpArrayFile(string $path): ?array
    {
        try {
            $result = (static function (string $file): mixed {
                return require $file;
            })($path);

            return is_array($result) ? $result : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param array<string, mixed> $cacheConfig
     */
    private function extractRedisDb(array $cacheConfig): ?string
    {
        $options = is_array($cacheConfig['backend_options'] ?? null) ? $cacheConfig['backend_options'] : [];

        return isset($options['database']) ? (string) $options['database'] : null;
    }
}
