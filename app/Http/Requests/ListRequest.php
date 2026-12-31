<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Str;

/**
 * Parámetros comunes de las listas del contrato: `limit`, `cursor` y `q`.
 *
 * Las listas se ordenan por `id`, que no cambia: editar un registro no lo repite ni lo omite en la página siguiente.
 */
abstract class ListRequest extends FormRequest
{
    /** @return array<string, list<mixed>> filtros propios de la lista */
    abstract protected function filters(): array;

    /** @return array<string, list<mixed>> */
    final public function rules(): array
    {
        return [
            'limit' => ['integer', 'min:1', 'max:100'],
            'cursor' => ['string', function (string $attribute, mixed $value, Closure $fail): void {
                // Laravel ignoraría un cursor ilegible, y uno incompleto causaría un error interno.
                if (self::decode($value) === null) {
                    $fail('La página solicitada no es válida.');
                }
            }],
            'q' => ['nullable', 'string', 'max:120'],
            ...$this->filters(),
        ];
    }

    final public function limit(): int
    {
        return $this->integer('limit', 25);
    }

    final public function position(): ?Cursor
    {
        return self::decode($this->query('cursor'));
    }

    /** Patrón para whereLike(), o null si no se busca. Los comodines escritos por la persona se buscan tal cual. */
    final public function pattern(): ?string
    {
        $text = $this->string('q')->value();

        return $text === '' ? null : '%'.addcslashes($text, '%_\\').'%';
    }

    private static function decode(mixed $cursor): ?Cursor
    {
        $data = is_string($cursor) ? json_decode((string) base64_decode(strtr($cursor, '-_', '+/'), true), true) : null;
        $id = is_array($data) ? $data['id'] ?? null : null;

        return is_string($id) && Str::isUlid($id) && $data === ['id' => $id, '_pointsToNextItems' => true] ? new Cursor(['id' => $id]) : null;
    }
}
