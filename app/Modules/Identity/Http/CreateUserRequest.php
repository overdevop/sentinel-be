<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Http\Requests\JsonRequest;

final class CreateUserRequest extends JsonRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'name' => self::NAME,
            'email' => ['required', 'string', 'email', 'max:254'],
        ];
    }
}
