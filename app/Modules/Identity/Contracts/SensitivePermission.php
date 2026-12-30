<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/**
 * Permisos que se conceden de forma explícita a una persona en un proyecto (docs/adr/0005).
 *
 * Es un tipo distinto de Permission para que ningún rol pueda incluirlos.
 */
enum SensitivePermission: string
{
    case PipelineLogsRead = 'pipeline:logs:read';
    case PullRequestDiffRead = 'pr:diff:read';

    /** Permiso del recurso que también se exige. */
    public function resource(): Permission
    {
        return match ($this) {
            self::PipelineLogsRead => Permission::PipelineRead,
            self::PullRequestDiffRead => Permission::PullRequestRead,
        };
    }
}
