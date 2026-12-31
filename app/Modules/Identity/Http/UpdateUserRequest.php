<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Requests\JsonRequest;
use App\Modules\Identity\Models\Status;
use Illuminate\Validation\Rule;

final class UpdateUserRequest extends JsonRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', ...self::NAME],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:254'],
            'status' => ['sometimes', 'required', Rule::enum(Status::class)],
        ];
    }
}
