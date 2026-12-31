<?php

declare(strict_types=1);

namespace App\Modules\Identity\Http;

use App\Modules\Identity\Actions\PasswordPolicy;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class ActivateRequest extends FormRequest
{
    /** @return array<string, list<string|Closure>> */
    public function rules(PasswordPolicy $policy): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'password' => ['bail', 'required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($policy): void {
                $problem = is_string($value) ? $policy->problem($value) : null;

                if ($problem !== null) {
                    $fail($problem);
                }
            }],
        ];
    }
}
