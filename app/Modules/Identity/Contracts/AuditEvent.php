<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Acción que se audita.
 *
 * Los errores nunca repiten el valor rechazado, que podría ser un secreto.
 */
final readonly class AuditEvent
{
    /**
     * @param  string|null  $organizationId  Null solo en acciones de plataforma o de sesión
     * @param  string|null  $entityId  Null si no se conoce, por ejemplo en un inicio de sesión fallido
     * @param  array<string, string>  $metadata  Claves de AuditField
     */
    public function __construct(
        public AuditActor $actor,
        public AuditAction $action,
        public ?string $organizationId,
        public ?string $entityId,
        public array $metadata = [],
    ) {
        foreach (['organización' => $organizationId, 'entidad' => $entityId] as $name => $id) {
            if ($id !== null && ! Str::isUlid($id)) {
                throw new InvalidArgumentException("El identificador de la {$name} auditada no es válido.");
            }
        }

        foreach ($metadata as $key => $value) {
            $field = AuditField::tryFrom($key) ?? throw new InvalidArgumentException('La auditoría no admite uno de los metadatos.');

            if (! $field->accepts($value)) {
                throw new InvalidArgumentException("El metadato {$field->value} de la auditoría no es válido.");
            }
        }
    }
}
