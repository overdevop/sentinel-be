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
     * @param  string  $action  Por ejemplo, `membership.role_changed`
     * @param  string|null  $organizationId  Null solo en acciones de plataforma o de sesión
     * @param  string|null  $entityId  Null si no se conoce, por ejemplo en un inicio de sesión fallido
     * @param  array<string, string>  $metadata  Claves de AuditField
     */
    public function __construct(
        public AuditActor $actor,
        public string $action,
        public ?string $organizationId,
        public string $entityType,
        public ?string $entityId,
        public array $metadata = [],
    ) {
        if (preg_match('/\A[a-z_]{1,30}\.[a-z_]{1,30}\z/', $action) !== 1) {
            throw new InvalidArgumentException('La acción de auditoría debe tener la forma "entidad.accion".');
        }

        if (preg_match('/\A[a-z_]{1,30}\z/', $entityType) !== 1) {
            throw new InvalidArgumentException('El tipo de entidad de la auditoría no es válido.');
        }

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
