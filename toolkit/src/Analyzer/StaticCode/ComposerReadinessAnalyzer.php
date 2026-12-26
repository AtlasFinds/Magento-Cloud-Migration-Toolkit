<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\StaticCode;

use Mcmt\Toolkit\Analyzer\AnalyzerInterface;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;

final readonly class ComposerReadinessAnalyzer implements AnalyzerInterface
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
        $composerJsonPath = rtrim($this->storePath, '/') . '/composer.json';
        $composerLockPath = rtrim($this->storePath, '/') . '/composer.lock';

        if (!is_file($composerJsonPath)) {
            return [
                new Finding(
                    id: 'COMP-001',
                    category: 'Composer',
                    title: 'composer.json existence',
                    severity: Severity::FAIL,
                    summary: "composer.json not found at {$composerJsonPath}.",
                    remediation: 'Adobe Commerce Cloud requires a Composer-managed project root with both composer.json and composer.lock committed to Git.',
                ),
            ];
        }

        $rawJson = file_get_contents($composerJsonPath);
        if ($rawJson === false) {
            return [
                new Finding(
                    id: 'COMP-001',
                    category: 'Composer',
                    title: 'composer.json readability',
                    severity: Severity::FAIL,
                    summary: "Unable to read {$composerJsonPath}.",
                    remediation: 'Verify file permissions on the Magento root directory.',
                ),
            ];
        }

        try {
            /** @var array<string, mixed> $composer */
            $composer = json_decode($rawJson, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            return [
                new Finding(
                    id: 'COMP-001',
                    category: 'Composer',
                    title: 'composer.json valid JSON',
                    severity: Severity::FAIL,
                    summary: 'composer.json contains invalid JSON: ' . $e->getMessage(),
                    remediation: 'Fix syntax errors in composer.json and run `composer validate`.',
                ),
            ];
        }

        // 1. Check composer.lock presence (mandatory for reproducible Cloud builds)
        if (!is_file($composerLockPath)) {
            $findings[] = new Finding(
                id: 'COMP-002',
                category: 'Composer',
                title: 'composer.lock committed for reproducible builds',
                severity: Severity::FAIL,
                summary: 'composer.lock is missing from the Magento root.',
                remediation: 'Run `composer update --lock` or `composer install` and commit composer.lock so Adobe Commerce Cloud builds install deterministic versions.',
            );
        } else {
            $findings[] = new Finding(
                id: 'COMP-002',
                category: 'Composer',
                title: 'composer.lock committed for reproducible builds',
                severity: Severity::PASS,
                summary: 'composer.lock is present for deterministic Cloud builds.',
            );
        }

        /** @var array<string, mixed> $require */
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];

        // 2. Check PHP constraint
        $phpConstraint = $require['php'] ?? null;
        if (!is_string($phpConstraint) || $phpConstraint === '') {
            $findings[] = new Finding(
                id: 'COMP-003',
                category: 'Composer',
                title: 'PHP version constraint declared',
                severity: Severity::WARN,
                summary: 'No explicit PHP version constraint found in composer.json require.',
                remediation: 'Pin a supported PHP 8.2 or 8.3 constraint matching your target Adobe Commerce Cloud runtime (`.magento.app.yaml`).',
            );
        } elseif (preg_match('/(7\.|8\.0)/', $phpConstraint) === 1 && !str_contains($phpConstraint, '8.2') && !str_contains($phpConstraint, '8.3')) {
            $findings[] = new Finding(
                id: 'COMP-003',
                category: 'Composer',
                title: 'PHP version constraint compatibility',
                severity: Severity::FAIL,
                summary: "PHP constraint '{$phpConstraint}' targets an unsupported/EOL PHP runtime.",
                remediation: 'Upgrade dependencies to support PHP 8.2 or 8.3 before migrating to Adobe Commerce Cloud.',
                evidence: ["require.php = {$phpConstraint}"],
            );
        } else {
            $findings[] = new Finding(
                id: 'COMP-003',
                category: 'Composer',
                title: 'PHP version constraint compatibility',
                severity: Severity::PASS,
                summary: "PHP constraint '{$phpConstraint}' is compatible with modern Magento 2.4.7+ runtimes.",
            );
        }

        // 3. Flag unstable/unpinned dependency constraints
        $unpinned = [];
        foreach ($require as $package => $version) {
            if (!is_string($version)) {
                continue;
            }
            if ($version === '*' || str_starts_with($version, 'dev-') || str_contains($version, '@dev')) {
                $unpinned[] = "{$package}: {$version}";
            }
        }

        if ($unpinned !== []) {
            $findings[] = new Finding(
                id: 'COMP-004',
                category: 'Composer',
                title: 'Pinned package version constraints',
                severity: Severity::WARN,
                summary: sprintf('Found %d unpinned or dev-branch Composer constraints.', count($unpinned)),
                remediation: 'Replace wildcard (*) and dev-branch constraints with tagged semantic versions before Cloud deployment.',
                evidence: $unpinned,
            );
        } else {
            $findings[] = new Finding(
                id: 'COMP-004',
                category: 'Composer',
                title: 'Pinned package version constraints',
                severity: Severity::PASS,
                summary: 'All required Composer dependencies use explicit version constraints.',
            );
        }

        // 4. Identify Magento metapackage (Open Source vs Commerce)
        $communityVersion = is_string($require['magento/product-community-edition'] ?? null) ? $require['magento/product-community-edition'] : null;
        $enterpriseVersion = is_string($require['magento/product-enterprise-edition'] ?? null) ? $require['magento/product-enterprise-edition'] : null;
        if ($communityVersion !== null && $enterpriseVersion === null) {
            $findings[] = new Finding(
                id: 'COMP-005',
                category: 'Composer',
                title: 'Edition metapackage inventory',
                severity: Severity::WARN,
                summary: "Store currently requires magento/product-community-edition ({$communityVersion}).",
                remediation: 'When moving to licensed Adobe Commerce Cloud, plan the edition upgrade path and review third-party module compatibility with Adobe Commerce.',
            );
        } elseif ($enterpriseVersion !== null) {
            $findings[] = new Finding(
                id: 'COMP-005',
                category: 'Composer',
                title: 'Edition metapackage inventory',
                severity: Severity::PASS,
                summary: "Store requires magento/product-enterprise-edition ({$enterpriseVersion}).",
            );
        }

        return $findings;
    }
}
