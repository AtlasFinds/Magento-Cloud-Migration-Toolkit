<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Tests\Unit;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use Mcmt\Toolkit\Model\AuditReport;
use Mcmt\Toolkit\Model\Finding;
use Mcmt\Toolkit\Model\Severity;
use Mcmt\Toolkit\Reporter\JsonReporter;
use Mcmt\Toolkit\Reporter\MarkdownReporter;
use Mcmt\Toolkit\Smoke\SmokeValidator;
use PHPUnit\Framework\TestCase;

final class SmokeAndReporterTest extends TestCase
{
    public function testSmokeValidatorPassesHealthyStorefrontAndRestApi(): void
    {
        $mock = new MockHandler([
            new Response(200, [], ''),
            new Response(200, [], '<html><title>Home Page</title></html>'),
            new Response(200, [], '<html>Search results for Nimbus</html>'),
            new Response(200, [], json_encode([['id' => 'US', 'full_name_english' => 'United States']], JSON_THROW_ON_ERROR)),
        ]);

        $client = new Client(['handler' => HandlerStack::create($mock)]);
        $findings = (new SmokeValidator($client, 'http://nginx', 'Nimbus'))->analyze();

        self::assertCount(4, $findings);
        foreach ($findings as $finding) {
            self::assertSame(Severity::PASS, $finding->severity);
        }
    }

    public function testSmokeValidatorFailsOnExceptionPageAnd500(): void
    {
        $mock = new MockHandler([
            new Response(500, [], 'DB down'),
            new Response(200, [], 'Exception printing is disabled by default for security reasons.'),
            new Response(503, [], 'Service Unavailable'),
            new Response(404, [], 'Not Found'),
        ]);

        $client = new Client(['handler' => HandlerStack::create($mock)]);
        $findings = (new SmokeValidator($client, 'http://nginx'))->analyze();

        foreach ($findings as $finding) {
            self::assertSame(Severity::FAIL, $finding->severity);
        }
    }

    public function testReportExitCodeAndRenderers(): void
    {
        $report = new AuditReport(
            title: 'Test Audit',
            generatedAt: '2026-12-25T12:00:00+00:00',
            findings: [
                new Finding('T-1', 'DB', 'InnoDB check', Severity::PASS, 'All InnoDB'),
                new Finding('T-2', 'Code', 'FS write', Severity::FAIL, 'Writes to app/', 'Use VAR_DIR', ['app/code/Acme/Foo.php:12']),
            ],
        );

        self::assertTrue($report->hasFailures());
        self::assertSame(1, $report->exitCode());

        $json = (new JsonReporter())->renderAudit($report);
        /** @var array<string, mixed> $parsed */
        $parsed = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(false, $parsed['summary']['ready_for_cloud']);

        $md = (new MarkdownReporter())->renderAudit($report);
        self::assertStringContainsString('BLOCKED (FAIL)', $md);
        self::assertStringContainsString('app/code/Acme/Foo.php:12', $md);
    }
}
