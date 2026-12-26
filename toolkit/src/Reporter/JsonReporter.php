<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Reporter;

use Mcmt\Toolkit\Model\AuditReport;
use Mcmt\Toolkit\Model\DiffResult;

final readonly class JsonReporter
{
    public function renderAudit(AuditReport $report): string
    {
        return json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }

    public function renderDiff(DiffResult $diff): string
    {
        return json_encode($diff->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    }
}
