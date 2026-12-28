# API v1 — contrato funcional propuesto
La API es compartida por Angular y Cortex. openapi.yaml es el contrato inicial de
transporte, a ampliar con schemas específicos y ejemplos antes de cada sprint.
Versionar cambios incompatibles. Base /api/v1, JSON camelCase, UTF-8, ISO-8601 UTC,
IDs opacos string, ausencia desconocida = null; no inventar ceros.
Organización activa explícita en header X-Organization-Id (verificar membresía; token
Cortex vinculado a org y jamás puede cambiarla). Usuario web cookie/CSRF, servicio bearer.
Permisos: catalog:read, pr:read, pipeline:read, deployment:read, activity:read,
health:read, alert:read, metrics:read, pipeline:logs:read y pr:diff:read (por proyecto, además del permiso del recurso),
integration:manage, sync:manage, project:manage, member:read, member:manage, alert:manage,
audit:read; roles mapeados a permisos. Por defecto deny.
Colecciones: limit 1..100 defecto 25; cursor opaco estable, orden determinista con ID tie-break;
filters allowlist; no interpolar órdenes. Respuesta:

```json
{
  "data": [],
  "meta": {
    "nextCursor": null,
    "hasMore": false,
    "freshness": {"state":"partial","lastSuccessfulSyncAt":"2026-12-28T16:00:00Z","observedAt":"2026-12-28T16:04:00Z"}
  }
}
```
Objeto: {"data": {...}, "meta": {"freshness": {...}}}. Freshness enum
never_synced, syncing, current, stale, partial, forbidden, error; null timestamp cuando
no haya sync; overview puede agregar coverage. HTTP 200 para datos obsoletos conocidos,
no 200 vacío para error. Errores JSON {"error":{"code":"FORBIDDEN","message":"Acceso denegado",
"requestId":"...","details":{}}}. 401,403,404 (recurso inaccesible para no enumerar),
409 conflicto,419 token CSRF ausente o vencido,422 validación,429 rate limit,503 no disponible; 202 sync encolada.
Sin token, raw payload, instrucciones, credenciales o datos de terceros en error.

Aislamiento por proyecto: toda ruta con datos de un proyecto exige asignación explícita. Recurso de
un proyecto no asignado => 404; proyecto asignado sin permiso de logs o diffs => 403; listado sin
proyectos asignados => 200 vacío. projectId solo reduce el resultado, nunca lo amplía. El filtro se
aplica antes de contar, agregar o paginar, también en overview, metrics, búsquedas y exportaciones.
Conceder permisos de logs o diffs al propio usuario => 403. Las rutas para gestionar asignaciones y
concesiones se definirán en el contrato de S1.

## Rutas
| Método | Ruta relativa a /api/v1 | Permiso / filtro |
|---|---|---|
| GET | /health | liveness mínimo público; sin detalles infraestructura |
| GET | /me | sesión usuario; memberships, roles; no secretos |
| GET | /overview | permisos efectivos por sección; projectId, from,to |
| GET | /projects | catalog:read; q,workspaceId |
| GET | /projects/{id}/status | catalog:read + permisos secciones intersectados |
| GET | /repositories | catalog:read; projectId,workspaceId,q |
| GET | /repositories/{id} | catalog:read |
| GET | /repositories/{id}/refs | catalog:read; kind,q |
| GET | /repositories/{id}/commits | catalog:read; ref,from,to |
| GET | /pull-requests | pr:read; state,reviewState,checkState,readiness,projectId,repositoryId,authorId,reviewerId,targetBranch,minAgeDays,q |
| GET | /pull-requests/{id} | pr:read |
| GET | /pull-requests/{id}/comments | pr:read |
| GET | /pull-requests/{id}/timeline | pr:read |
| GET | /pull-requests/{id}/commits | pr:read |
| GET | /pull-requests/{id}/diffstat | pr:read |
| GET | /pull-requests/{id}/diff | pr:read + pr:diff:read en el proyecto; bounded plain text; audited |
| GET | /pipelines | pipeline:read; projectId,repositoryId,state,ref,from,to |
| GET | /pipelines/{id} | pipeline:read |
| GET | /pipelines/{id}/steps | pipeline:read |
| GET | /pipelines/{id}/steps/{stepId}/log | pipeline:read + pipeline:logs:read en el proyecto; bounded text; audited |
| GET | /environments | deployment:read; projectId |
| GET | /deployments | deployment:read; projectId,repositoryId,environmentId,state,from,to |
| GET | /deployments/{id} | deployment:read |
| GET | /deployment-matrix | deployment:read; projectId,environmentId |
| GET | /health-checks | health:read; projectId,environmentId |
| GET | /events | activity:read; projectId,repositoryId,type,from,to |
| GET | /alerts | alert:read; state,severity,projectId |
| GET | /metrics | metrics:read; projectId,environmentId,from,to |
| GET | /integrations | integration:manage; redacted |
| POST | /integrations | integration:manage; input secret (write-only) |
| POST | /integrations/{id}/test | integration:manage |
| PATCH | /integrations/{id} | integration:manage; rotate/disable |
| POST | /integrations/{id}/sync | sync:manage; 202 runId |
| GET | /sync-runs | sync:manage; integrationId,resource,state |
| GET | /sync-runs/{id} | sync:manage |
| POST | /webhooks/bitbucket/{integrationId} | signature only, no user session; 202 |

Session endpoints /auth/login, /auth/logout and /sanctum/csrf-cookie live outside API v1
(see session ADR); their typed contract must be agreed before UI work. Config CRUD for projects, bindings, service accounts,
alert rules and allowed health targets to define and version in corresponding sprint.
All POST/PATCH above are internal configuration/read-trigger only, no provider mutations.
Avoid separate hardcoded /failed or /overdue routes: filter collections
(`?state=failed`, `?state=OPEN&minAgeDays=5`) for Cortex; frontend uses same.
Service account can only GET explicitly granted resources (no admin, sync, webhook).
No raw SQL/query or arbitrary provider endpoint passed by client.

## DTOs de referencia
### PR (synthetic)
```json
{
  "id":"pr_example_01","repositoryId":"repo_example","provider":"bitbucket_cloud",
  "externalNumber":142,"title":"Ejemplo PR","author":{"id":"actor_01","displayName":"Dev Demo"},
  "lifecycle":"OPEN","reviewState":"CHANGES_REQUESTED","checkState":"FAILING","readiness":"NEEDS_ATTENTION",
  "sourceBranch":"feature/demo","targetBranch":"qa","headSha":"abcdef1",
  "reviewers":[{"id":"actor_02","displayName":"Reviewer Demo","decision":"CHANGES_REQUESTED"}],
  "commentCount":4,"openTaskCount":2,"requiredApprovals":null,"currentApprovals":0,
  "createdAt":"2026-12-25T15:00:00Z","updatedAt":"2026-12-28T16:00:00Z","ageDays":3,
  "firstReviewAt":null,"mergedAt":null,"url":"https://bitbucket.org/example/demo/pull-requests/142"
}
```
reviewers + count may be null if unavailable; not empty/zero on forbidden. Detail extends
with description, source repo, activities metadata. List avoids massive nested content.
Age/freshness server derived; no client overrides. Only infer review with documented semantics.

### Deployment matrix row
```json
{
  "projectId":"project_demo","repositoryId":"repo_demo","serviceLabel":"Backend",
  "environmentId":"env_demo","environmentName":"QA",
  "latestAttempt":{"id":"dep_2","state":"failed","commitSha":"2222222","finishedAt":"2026-12-28T16:00:00Z"},
  "lastSuccessfulDeployment":{"id":"dep_1","state":"succeeded","commitSha":"1111111","finishedAt":"2026-12-28T14:00:00Z"},
  "evidenceType":"native_deployment","actualVersionVerified":false,
  "health":{"state":"unknown","checkedAt":null},"freshness":{"state":"current","lastSuccessfulSyncAt":"2026-12-28T16:03:00Z","observedAt":"2026-12-28T16:04:00Z"}
}
```
Unknown binding/attempt => null; actualVersionVerified false unless proven by trusted signal.
Evidence types native_deployment, mapped_step, signed_receipt (reserved future), unknown.
Pipeline DTO: id, repositoryId, providerExternalId, buildNumber, state, ref, commitSha,
trigger, startedAt, finishedAt, durationSeconds, url, freshness.
Activity DTO: id, type, entityId, repositoryId, actor, occurredAt, receivedAt, evidenceUrl.
Metrics: name, value, unit, window, numerator, denominator, sampleSize, exclusions,
coverage and computedAt. No denominator => value null.
Logs/diff: return bounded text, truncation marker and source URL; permission + audit,
no secret guarantee, redact, no automatic consumption by IA.

## Cortex contract test
Generate service token in fixture org A with read scopes; GET deployment-matrix,
GET pull-requests?state=OPEN and GET detail, verify source/freshness and null semantics;
org B IDs return 404, missing scope => 403, POST internal admin => 403, token revoked
=> 401. Treat all provider content as untrusted, never interpret as agent instructions.
