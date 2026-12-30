<?php

declare(strict_types=1);

namespace App\Modules\Identity;

use App\Http\Middleware\AssignRequestId;
use App\Modules\Identity\Contracts\AuditEvent;
use App\Modules\Identity\Contracts\AuditTrail;
use App\Modules\Identity\Contracts\CrossOrganizationAccess;
use App\Modules\Identity\Contracts\OrganizationContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Guarda la auditoría en `audit_entries`, que la base de datos no permite modificar. */
final class DatabaseAuditTrail implements AuditTrail
{
    public function record(AuditEvent $event): void
    {
        // DB::table no pasa por el filtro de organización, así que se comprueba aquí.
        if (app(OrganizationContext::class)->excludes($event->organizationId)) {
            throw new CrossOrganizationAccess('auditoría');
        }

        DB::table('audit_entries')->insert([
            'id' => strtolower((string) Str::ulid()),
            'organization_id' => $event->organizationId,
            'actor_type' => $event->actor->type,
            'actor_id' => $event->actor->id,
            'action' => $event->action->value,
            'entity_type' => $event->action->entity()->value,
            'entity_id' => $event->entityId,
            'metadata' => json_encode((object) $event->metadata, JSON_THROW_ON_ERROR),
            // Un job conserva el identificador de la solicitud que lo originó.
            'correlation_id' => AssignRequestId::current(),
            'occurred_at' => now()->utc()->format('Y-m-d H:i:s.u'),
        ]);
    }
}
