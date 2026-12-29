<?php

declare(strict_types=1);

namespace App\Http\Responses;

enum FreshnessState: string
{
    case NeverSynced = 'never_synced';
    case Syncing = 'syncing';
    case Current = 'current';
    case Stale = 'stale';
    case Partial = 'partial';
    case Forbidden = 'forbidden';
    case Error = 'error';
}
