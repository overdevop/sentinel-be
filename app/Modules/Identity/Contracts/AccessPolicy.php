<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

use App\Http\Errors\ApiException;
use App\Http\Errors\ErrorCode;
use App\Modules\Identity\CurrentMembership;

/**
 * Decide si quien hace la solicitud puede realizar una acción. Lo que no está permitido se deniega.
 *
 * El orden de las comprobaciones evita revelar si existe un recurso al que no se tiene acceso.
 */
final readonly class AccessPolicy
{
    public function __construct(
        private OrganizationContext $organization,
        private CurrentMembership $membership,
        private ProjectAccess $projects,
    ) {}

    /** Sin una organización activa se deniega: un permiso solo existe dentro de una. */
    public function allows(Permission $permission): bool
    {
        return $this->organization->isDefined()
            && $this->membership->roleIn($this->organization->id())?->allows($permission) === true;
    }

    /** @throws ApiException 403 si el rol no concede el permiso */
    public function authorize(Permission $permission): void
    {
        if (! $this->allows($permission)) {
            throw new ApiException(ErrorCode::Forbidden);
        }
    }

    /**
     * Para datos de un proyecto. Usa null si no se pudo determinar cuál: el acceso se deniega.
     *
     * @throws ApiException 403 si falta el permiso, o 404 si el proyecto no está asignado
     */
    public function authorizeInProject(Permission $permission, ?string $projectId): void
    {
        $this->authorize($permission);

        if ($projectId === null || ! $this->projects->isAssigned($projectId)) {
            throw new ApiException(ErrorCode::NotFound);
        }
    }

    /** @throws ApiException además de los anteriores, 403 si no se concedió el permiso sensible */
    public function authorizeSensitive(SensitivePermission $permission, ?string $projectId): void
    {
        $this->authorizeInProject($permission->resource(), $projectId);

        if ($projectId === null || ! $this->projects->isGranted($permission, $projectId)) {
            throw new ApiException(ErrorCode::SensitivePermissionRequired);
        }
    }
}
