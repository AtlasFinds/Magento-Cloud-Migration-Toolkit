<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\Services;

use GuzzleHttp\ClientInterface;
use Mcmt\Toolkit\Analyzer\AnalyzerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;

final readonly class OpenSearchReadinessAnalyzer implements AnalyzerInterface
{
    public function __construct(
        private ClientInterface $httpClient,
        private string $baseUrl,
        private string $expectedIndexPrefix = 'magento2',
    ) {
    }

    /**
     * @return list<Finding>
     */
    public function analyze(): array
    {
        $base = rtrim($this->baseUrl, '/');
        $findings = [];

        try {
            $healthRes = $this->httpClient->request('GET', $base . '/_cluster/health', ['timeout' => 5]);
            /** @var array<string, mixed> $health */
            $health = json_decode((string) $healthRes->getBody(), true, 512, JSON_THROW_ON_ERROR);
            $status = (string) ($health['status'] ?? 'unknown');

            $severity = match ($status) {
                'green', 'yellow' => Severity::PASS,
                default => Severity::FAIL,
            };

            $findings[] = new Finding(
                id: 'OS-001',
                category: 'OpenSearch',
                title: 'OpenSearch cluster health',
                severity: $severity,
                summary: sprintf('OpenSearch cluster status is "%s" (nodes: %d).', $status, (int) ($health['number_of_nodes'] ?? 0)),
                remediation: $severity === Severity::FAIL ? 'Investigate unassigned shards or OpenSearch node memory pressure before cutover.' : '',
            );
        } catch (\Throwable $e) {
            return [
                new Finding(
                    id: 'OS-001',
                    category: 'OpenSearch',
                    title: 'OpenSearch cluster health',
                    severity: Severity::FAIL,
                    summary: 'Failed to reach OpenSearch cluster: ' . $e->getMessage(),
                    remediation: 'Verify OpenSearch is running and configured as Magento\'s catalog search engine.',
                ),
            ];
        }

        try {
            $indicesRes = $this->httpClient->request('GET', $base . '/_cat/indices?format=json', ['timeout' => 5]);
            /** @var list<array<string, mixed>> $indices */
            $indices = json_decode((string) $indicesRes->getBody(), true, 512, JSON_THROW_ON_ERROR);

            $matching = [];
            foreach ($indices as $index) {
                $name = (string) ($index['index'] ?? '');
                if ($name !== '' && str_starts_with($name, $this->expectedIndexPrefix)) {
                    $docs = (string) ($index['docs.count'] ?? '0');
                    $matching[] = "{$name} (docs={$docs})";
                }
            }

            if ($matching === []) {
                $findings[] = new Finding(
                    id: 'OS-002',
                    category: 'OpenSearch',
                    title: 'Magento catalog search indices populated',
                    severity: Severity::WARN,
                    summary: "No OpenSearch indices found matching prefix '{$this->expectedIndexPrefix}'.",
                    remediation: 'Run `bin/magento indexer:reindex catalogsearch_fulltext` after configuring OpenSearch.',
                );
            } else {
                $findings[] = new Finding(
                    id: 'OS-002',
                    category: 'OpenSearch',
                    title: 'Magento catalog search indices populated',
                    severity: Severity::PASS,
                    summary: sprintf('Found %d Magento OpenSearch index/indices.', count($matching)),
                    evidence: $matching,
                );
            }
        } catch (\Throwable $e) {
            $findings[] = new Finding(
                id: 'OS-002',
                category: 'OpenSearch',
                title: 'Magento catalog search indices populated',
                severity: Severity::WARN,
                summary: 'Unable to list OpenSearch indices: ' . $e->getMessage(),
                remediation: 'Check OpenSearch index API permissions and run `bin/magento indexer:reindex`.',
            );
        }

        return $findings;
    }
}
