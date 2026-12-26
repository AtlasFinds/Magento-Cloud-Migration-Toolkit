<?php

declare(strict_types=1);

namespace Mcmt\Toolkit\Model;

enum Severity: string
{
    case PASS = 'PASS';
    case WARN = 'WARN';
    case FAIL = 'FAIL';
}
