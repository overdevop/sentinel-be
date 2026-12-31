<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Escritura con cuerpo JSON. Como indica el contrato, rechaza los campos que no conoce y los cambios vacíos.
 *
 * Usa validated(): input() también lee la dirección.
 */
abstract class JsonRequest extends FormRequest
{
    /** Nombre visible. Un salto de línea o un carácter de control no se vería al revisarlo. */
    protected const array NAME = ['required', 'string', 'max:120', 'not_regex:/\p{Cc}/u'];

    /** @return array<string, list<mixed>> */
    abstract public function rules(): array;

    /** @return array<array-key, mixed> */
    public function validationData(): array
    {
        return $this->json()->all();
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $fields = array_keys($this->validationData());

            foreach (array_diff($fields, array_keys($this->rules())) as $unknown) {
                $validator->errors()->add((string) $unknown, 'Este dato no se admite.');
            }

            if ($fields === [] && $validator->errors()->isEmpty()) {
                $validator->errors()->add('body', 'Indica al menos un cambio.');
            }
        }];
    }
}
