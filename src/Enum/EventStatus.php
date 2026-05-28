<?php

declare(strict_types=1);

namespace App\Enum;

enum EventStatus: string
{
    case Pending = 'PENDING';
    case Processed = 'PROCESSED';
    case Failed = 'FAILED';
}
