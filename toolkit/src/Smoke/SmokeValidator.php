<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Smoke;

use GuzzleHttp\ClientInterface;
use Mcmt\Toolkit\Analyzer\AnalyzerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;

final readonly class SmokeValidator implements AnalyzerInterface
{
    public function __construct(
        private ClientInterface $httpClient,
        private string $storefrontBaseUrl,
        private string $searchQuery = 'Nimbus',
        private ?string $hostHeader = null,
    ) {
    }

    /**
     * @param array<string, string> $extraHeaders
     * @return array<string, string>
     */
    private function buildHeaders(array $extraHeaders = []): array
    {
        if ($this->hostHeader !== null && $this->hostHeader !== '') {
            $extraHeaders['Host'] = $this->hostHeader;
        }

        return $extraHeaders;
    }

    /**
     * @return list<Finding>
     */
    public function analyze(): array
    {
        $base = rtrim($this->storefrontBaseUrl, '/');

        return [
            $this->checkHealthEndpoint($base),
            $this->checkHomepage($base),
            $this->checkCatalogSearch($base),
            $this->checkPublicRestApi($base),
        ];
    }

    private function checkHealthEndpoint(string $base): Finding
    {
        try {
            $res = $this->httpClient->request('GET', $base . '/health_check.php', [
                'http_errors' => false,
                'timeout' => 10,
                'headers' => $this->buildHeaders(),
            ]);
            $code = $res->getStatusCode();

            if ($code === 200) {
                return new Finding(
                    id: 'SMOKE-001',
                    category: 'Smoke',
                    title: 'Magento /health_check.php (DB & Redis probe)',
                    severity: Severity::PASS,
                    summary: 'GET /health_check.php returned HTTP 200.',
                );
            }

            return new Finding(
                id: 'SMOKE-001',
                category: 'Smoke',
                title: 'Magento /health_check.php (DB & Redis probe)',
                severity: Severity::FAIL,
                summary: "GET /health_check.php returned HTTP {$code}.",
                remediation: 'Verify Magento DB and Redis connectivity from PHP-FPM and check Nginx routing for /health_check.php.',
            );
        } catch (\Throwable $e) {
            return new Finding(
                id: 'SMOKE-001',
                category: 'Smoke',
                title: 'Magento /health_check.php (DB & Redis probe)',
                severity: Severity::FAIL,
                summary: 'Failed to request /health_check.php: ' . $e->getMessage(),
                remediation: 'Confirm the Nginx and PHP-FPM containers are running and reachable.',
            );
        }
    }

    private function checkHomepage(string $base): Finding
    {
        try {
            $res = $this->httpClient->request('GET', $base . '/', [
                'http_errors' => false,
                'timeout' => 15,
                'headers' => $this->buildHeaders(),
            ]);
            $code = $res->getStatusCode();
            $body = (string) $res->getBody();

            if ($code !== 200) {
                return new Finding(
                    id: 'SMOKE-002',
                    category: 'Smoke',
                    title: 'Storefront homepage rendering',
                    severity: Severity::FAIL,
                    summary: "GET / returned HTTP {$code}.",
                    remediation: 'Check Magento var/log/exception.log and Nginx error logs.',
                );
            }

            if (str_contains($body, 'Exception printing is disabled by default') || trim($body) === '') {
                return new Finding(
                    id: 'SMOKE-002',
                    category: 'Smoke',
                    title: 'Storefront homepage rendering',
                    severity: Severity::FAIL,
                    summary: 'Homepage returned HTTP 200 but contains an exception page or empty body.',
                    remediation: 'Inspect var/report/ and var/log/system.log to resolve storefront boot errors.',
                );
            }

            return new Finding(
                id: 'SMOKE-002',
                category: 'Smoke',
                title: 'Storefront homepage rendering',
                severity: Severity::PASS,
                summary: sprintf('GET / returned HTTP 200 (%d bytes).', strlen($body)),
            );
        } catch (\Throwable $e) {
            return new Finding(
                id: 'SMOKE-002',
                category: 'Smoke',
                title: 'Storefront homepage rendering',
                severity: Severity::FAIL,
                summary: 'Failed to request homepage: ' . $e->getMessage(),
                remediation: 'Confirm storefront URL and container network.',
            );
        }
    }

    private function checkCatalogSearch(string $base): Finding
    {
        $url = $base . '/catalogsearch/result/?q=' . rawurlencode($this->searchQuery);
        try {
            $res = $this->httpClient->request('GET', $url, [
                'http_errors' => false,
                'timeout' => 15,
                'headers' => $this->buildHeaders(),
            ]);
            $code = $res->getStatusCode();
            $body = (string) $res->getBody();

            if ($code === 200 && !str_contains($body, 'Exception printing is disabled by default')) {
                return new Finding(
                    id: 'SMOKE-003',
                    category: 'Smoke',
                    title: 'Catalog search end-to-end (OpenSearch)',
                    severity: Severity::PASS,
                    summary: "Catalog search for '{$this->searchQuery}' returned HTTP 200.",
                );
            }

            return new Finding(
                id: 'SMOKE-003',
                category: 'Smoke',
                title: 'Catalog search end-to-end (OpenSearch)',
                severity: Severity::FAIL,
                summary: "Catalog search returned HTTP {$code} or an application error.",
                remediation: 'Verify OpenSearch configuration and run `bin/magento indexer:reindex catalogsearch_fulltext`.',
            );
        } catch (\Throwable $e) {
            return new Finding(
                id: 'SMOKE-003',
                category: 'Smoke',
                title: 'Catalog search end-to-end (OpenSearch)',
                severity: Severity::FAIL,
                summary: 'Catalog search request failed: ' . $e->getMessage(),
                remediation: 'Verify storefront and OpenSearch connectivity.',
            );
        }
    }

    private function checkPublicRestApi(string $base): Finding
    {
        $url = $base . '/rest/V1/directory/countries';
        try {
            $res = $this->httpClient->request('GET', $url, [
                'http_errors' => false,
                'timeout' => 10,
                'headers' => $this->buildHeaders(['Accept' => 'application/json']),
            ]);
            $code = $res->getStatusCode();
            if ($code !== 200) {
                return new Finding(
                    id: 'SMOKE-004',
                    category: 'Smoke',
                    title: 'Magento REST API responsiveness',
                    severity: Severity::FAIL,
                    summary: "GET /rest/V1/directory/countries returned HTTP {$code}.",
                    remediation: 'Verify Nginx rewrite rules and Magento Web API routing.',
                );
            }

            $decoded = json_decode((string) $res->getBody(), true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($decoded) || $decoded === []) {
                return new Finding(
                    id: 'SMOKE-004',
                    category: 'Smoke',
                    title: 'Magento REST API responsiveness',
                    severity: Severity::FAIL,
                    summary: 'REST API returned empty or non-array JSON payload.',
                    remediation: 'Inspect Magento Web API logs.',
                );
            }

            return new Finding(
                id: 'SMOKE-004',
                category: 'Smoke',
                title: 'Magento REST API responsiveness',
                severity: Severity::PASS,
                summary: sprintf('GET /rest/V1/directory/countries returned HTTP 200 (%d records).', count($decoded)),
            );
        } catch (\Throwable $e) {
            return new Finding(
                id: 'SMOKE-004',
                category: 'Smoke',
                title: 'Magento REST API responsiveness',
                severity: Severity::FAIL,
                summary: 'REST API check failed: ' . $e->getMessage(),
                remediation: 'Verify REST API endpoint availability.',
            );
        }
    }
}
