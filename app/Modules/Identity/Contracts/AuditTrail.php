<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Registro de auditoría. Solo permite añadir. */
interface AuditTrail
{
    /**
     * Registra una acción ya realizada.
     *
     * Llámalo dentro de la misma transacción que la operación: si se revierte, el registro también, y si no se puede
     * registrar, la operación falla.
     */
    public function record(AuditEvent $event): void;
}
