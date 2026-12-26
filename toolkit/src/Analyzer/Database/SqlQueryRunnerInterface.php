<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\Database;

interface SqlQueryRunnerInterface
{
    /**
     * @param array<string, mixed> $params
     * @return list<array<string, mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array;
}
