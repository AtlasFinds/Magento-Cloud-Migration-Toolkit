<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer;

use Mcmt\Toolkit\Model\Finding;

interface AnalyzerInterface
{
    /**
     * @return list<Finding>
     */
    public function analyze(): array;
}
