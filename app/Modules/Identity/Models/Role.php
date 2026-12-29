<?php

declare(strict_types=1);

namespace App\Modules\Identity\Models;

use App\Modules\Identity\Contracts\Permission;

/** Rol de una membresía. Los permisos se definen aquí, con revisión y pruebas (docs/adr/0004). */
enum Role: string
{
    case OrganizationAdmin = 'organization_admin';
    case TechLead = 'tech_lead';
    case Developer = 'developer';
    case Observer = 'observer';

    private const array READ = [
        Permission::CatalogRead,
        Permission::PullRequestRead,
        Permission::PipelineRead,
        Permission::DeploymentRead,
        Permission::ActivityRead,
        Permission::HealthRead,
        Permission::AlertRead,
        Permission::MetricsRead,
    ];

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::OrganizationAdmin => [
                ...self::READ,
                Permission::AlertManage,
                Permission::IntegrationManage,
                Permission::SyncManage,
                Permission::ProjectManage,
                Permission::MemberRead,
                Permission::MemberManage,
                Permission::AuditRead,
            ],
            self::TechLead => [...self::READ, Permission::AlertManage],
            self::Developer, self::Observer => self::READ,
        };
    }

    public function allows(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }
}
