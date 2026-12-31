<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Requests\ListRequest;
use App\Modules\Identity\Models\Status;
use Illuminate\Validation\Rule;

final class ListUsersRequest extends ListRequest
{
    /** @return array<string, list<mixed>> */
    protected function filters(): array
    {
        return ['status' => [Rule::enum(Status::class)]];
    }
}
