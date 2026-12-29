<?php

declare(strict_types=1);

namespace App\Modules\Identity\Contracts;

/** Permisos que puede conceder un rol en una organización (docs/adr/0004). */
enum Permission: string
{
    case CatalogRead = 'catalog:read';
    case PullRequestRead = 'pr:read';
    case PipelineRead = 'pipeline:read';
    case DeploymentRead = 'deployment:read';
    case ActivityRead = 'activity:read';
    case HealthRead = 'health:read';
    case AlertRead = 'alert:read';
    case MetricsRead = 'metrics:read';
    case AlertManage = 'alert:manage';
    case IntegrationManage = 'integration:manage';
    case SyncManage = 'sync:manage';
    case ProjectManage = 'project:manage';
    case MemberRead = 'member:read';
    case MemberManage = 'member:manage';
    case AuditRead = 'audit:read';
}
