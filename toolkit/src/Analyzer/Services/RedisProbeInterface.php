<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Analyzer\Services;

interface RedisProbeInterface
{
    public function ping(): bool;

    /**
     * @return array<string, string>
     */
    public function info(): array;
}
