# Arquitectura SENTINEL v0.1

## 1. Estilo y stack
Monolito modular Laravel, frontend Angular desacoplado y API-first. Separar dominio
de proveedor con puertos/adaptadores, sin microservicios ni event bus externo por ahora.
Laravel y PHP; Angular compatible con Node LTS; MariaDB, Redis (cache/locks/colas),
Horizon y scheduler. Las versiones exactas se deciden y registran en los ADR (`docs/adr`)
de cada repositorio. Sin `latest` en imágenes de producción.
Docker Compose: api (HTTP/PHP), worker (Horizon), scheduler (una instancia),
db (volumen), redis, frontend (dev/producción mediante build estático), reverse proxy
(opcional para mismo origen). Una única imagen BE para api/worker/scheduler.
Ambiente local permite fixtures sin credenciales reales. UTC internamente, zona
America/Santiago como default de UI configurable. No exponer DB/Redis públicamente.

## 2. Límites de módulos
- Identity: organizaciones, membresías, permisos, service accounts y auditoría.
- Integrations: configuración, capacidades, secrets, BitbucketClient y adapters.
- Catalog: workspace, proyectos internos, repositorios, branches, tags y commits.
- Reviews: PR, participantes, actividad, tasks/comentarios, checks y métricas.
- CI: pipelines y steps, estados, logs controlados.
- Deployments: ambientes, mapeos, evidencia, intentos y último éxito.
- Monitoring: checks autorizados, resultados y alertas.
- Activity: eventos normalizados e historial.
- Sync: jobs, cursores, locks, reconcile, webhooks y observabilidad operacional.
- Query/API: dashboards y API v1, capa de lectura para Angular/Cortex.

Usar controllers delgados, Form Requests, Policies y API Resources; servicios de
aplicación para casos de uso; repositorios solo donde aporten, DTOs tipados en límites,
transacciones al aplicar cambios y eventos. Prohibido que controllers consulten Bitbucket
directamente para listados. Lecturas usan DB; fetch sensible bajo demanda por adapter.
No hacer dependencia circular entre CI y Deployments; relación por ID/evidencia.
No abstracciones universales prematuras: interfaz por capacidad (Repo, Review, CI, Deploy)
y adapter BitbucketCloud. Proveedores futuros son explícitamente fuera del MVP.

## 3. Datos (modelo lógico; migrations en BE)
Todas las tablas de dominio tenant-owned llevan organization_id directo o mediante FK
inmutable con scoping demostrable. ID interno UUID/ULID string; UUID externo Bitbucket
se almacena como string normalizado, separado de slug mutable y número de PR. Fechas UTC.
Unicidad y FKs deben impedir cruces de organización: validar en servicio y usar claves
compuestas tenant/id cuando proceda. No persistir tokens en payloads ni logs.

| Entidad | Campos esenciales / relaciones / unicidad |
|---|---|
| organizations | id, name, slug único, status |
| users | id, name, email único, password_hash, status global |
| memberships | user, organization, role, status; unique(org,user) |
| platform_administrators | user único; separado de los roles de organización |
| service_accounts | org, name, scopes, token_hash, expires_at, revoked_at; permisos por proyecto |
| integrations | org, provider, label, email, encrypted_secret, status, capabilities, token_expiry_hint |
| workspaces | org, integration, external_id, slug, name; unique(integration,external_id) |
| projects | org, key, label, external_project_ref nullable |
| repositories | org, workspace, external_uuid, slug, full_name, default_branch, url, archived/access_state; unique(workspace,external_uuid) |
| project_memberships | org, project_id, membership_id; unique(project,membership) |
| project_membership_permissions | project_membership_id, permission (`pipeline:logs:read` o `pr:diff:read`); unique(project_membership,permission) |
| project_repositories | org, project_id, repository_id, service_label; unique(project,repo) |
| refs | org, repo, kind branch/tag, name, head_hash, observed_at; unique(repo,kind,name) |
| commits | org, repo, hash, author_ref, authored_at, message_excerpt, url; unique(repo,hash) |
| provider_actors | org, integration, external_account_id, display_name; email optional and only if permitted |
| pull_requests | org, repo, external_number, author_ref, title, description, lifecycle, review_state, check_state, readiness, source_repo_ref, source_branch, target_branch, head_sha/target_sha, created_at_provider, updated_at_provider, merged_at, closed_at, url; unique(repo,external_number) |
| pr_participants | org, pr, actor_ref, role, decision, decision_at, head_sha_evidence; unique(pr,actor,role) |
| pr_comments | org, pr, external_id, parent_ref nullable, actor, body sanitized, deleted_flag, created_at_provider, updated_at_provider; unique(pr,external_id) |
| pr_tasks | org, pr, external_id, state, assignee_ref nullable; unique(pr,external_id) |
| pr_activities | org, pr, external_id nullable, event_key, kind, actor, occurred_at, observed_at, evidence; unique(pr,event_key) |
| pr_diffstats | org, pr, head_sha, path, change_type, added/deleted; scoped to revision; bounded |
| commit_checks | org, repo, commit_hash, external_key, state, url, observed_at; unique(repo,commit_hash,external_key) |
| pipelines | org, repo, external_uuid, build_number, ref, commit_sha, state, trigger, started_at, completed_at, duration_seconds, url; unique(repo,external_uuid) |
| pipeline_steps | org, pipeline, external_uuid, name, state, start/end; unique(pipeline,external_uuid) |
| environments | org, project, name, category, sort_order; unique(project,name) |
| environment_bindings | org, environment, repo, provider_env_uuid nullable, mapping_version, explicit step mapping nullable, enabled; exact mapping only, never inferred from a branch name |
| deployments | org, repo, environment_binding, external_id or deterministic event_id, pipeline_id nullable, commit_sha, state, evidence_type, evidence_ref, started/finished_at; unique(repo,evidence_type,external_id) |
| health_targets / health_results | org, binding, allowlisted URL reference, interval, state, latency, version_if_reported, checked_at |
| events | org, repo optional, event_key, event_type, entity_kind/id, actor_ref, occurred_at, received_at, evidence_ref; unique(org,event_key) |
| alerts | org, rule, resource_kind/id, dedupe_key, severity, status, opened_at, resolved_at, evidence; unique key for active condition via explicit generation |
| sync_runs / sync_cursors | org, integration, repo nullable, resource, status, started/ended_at, cursor/watermark, counts, sanitized_error, last_success_at; unique cursor scope |
| webhook_receipts | org, integration, dedupe_key, type, received_at, verified_at, processed_at, status; bounded/raw payload minimized |
| audit_entries | org nullable (acciones de plataforma), actor type/id, action, entity, safe metadata, correlation_id, occurred_at; append-only |

Index org + repo + lifecycle/created_at for PR, org + state + finished_at for pipeline,
binding + finished_at for deployments, org + occurred_at for events. Use EXPLAIN with
fixtures. Soft archive/inaccessible separate from deletion. Preserve history and no hard
delete on transient API omissions. Retention configurable: proposed 90 days detailed
comment/activity/health data, 365 days normalized runs and audit. Raw logs, diffs and source
code are never stored. The app cannot delete audit entries: see [ADR 0006](adr/0006-integracion-con-proveedores.md). PR descriptions/comments
are untrusted content and confidential; access checks, escaping, size bounds.

## 4. Bitbucket Cloud read-only integration
Base `https://api.bitbucket.org/2.0`. For user-scoped API token use Basic auth
with Atlassian account email + scoped token (not username or legacy app password).
Provider permissions at least read repository, PR, pipeline and deployment as
documented per endpoint; do not hardcode guess for deployment scope. Explicitly
verify each operation with official reference. Use access-token variant only if
separately documented and configured. No admin scope just to read pipeline config;
capability may be unavailable.

| Resource | Suggested official endpoint path (verify current reference) |
|---|---|
| Repositories | GET /repositories/{workspace} |
| Branches / tags | GET /repositories/{workspace}/{repo_slug}/refs/branches ; /refs/tags |
| Commits | GET /repositories/{workspace}/{repo_slug}/commits |
| PR list / detail | GET /repositories/{workspace}/{repo_slug}/pullrequests?state=OPEN ; /pullrequests/{id} |
| PR data | GET /repositories/{workspace}/{repo_slug}/pullrequests/{id}/{activity,comments,commits,diffstat,tasks} where supported |
| PR diff | GET /repositories/{workspace}/{repo_slug}/pullrequests/{id}/diff (restricted on demand) |
| Commit checks | GET /repositories/{workspace}/{repo_slug}/commit/{sha}/statuses |
| Pipeline list/detail | GET /repositories/{workspace}/{repo_slug}/pipelines/ ; /pipelines/{uuid} |
| Steps/log | GET /repositories/{workspace}/{repo_slug}/pipelines/{uuid}/steps/ ; /steps/{step_uuid}/log |
| Deployments / environments | GET /repositories/{workspace}/{repo_slug}/deployments/ ; /environments/ |

Paths can differ in trailing slash and API capabilities. Follow documented pagination
`next` rather than assuming numbered pages; enforce HTTPS exact allowed provider host
and allowed base path for next/redirect to prevent credential leakage. Encode UUID and
slugs. Connect/read timeout, bounded response bytes, classify 401 (credential invalid),
403 (scope/permission unavailable), 404 (not found or hidden), 429 (Retry-After when
present, exponential backoff with jitter), 5xx/network retry. Permanent error no loop.
Credentials stay in backend; encrypt token at rest using Laravel encrypted cast/encrypter,
key outside DB, access limited, no raw secrets in reporting/telemetry.
Official documentation (references to verify against implementation):
- https://developer.atlassian.com/cloud/bitbucket/rest/
- https://developer.atlassian.com/cloud/bitbucket/rest/api-group-repositories/
- https://developer.atlassian.com/cloud/bitbucket/rest/api-group-pullrequests/
- https://developer.atlassian.com/cloud/bitbucket/rest/api-group-pipelines/
- https://developer.atlassian.com/cloud/bitbucket/rest/api-group-deployments/
- https://support.atlassian.com/bitbucket-cloud/docs/event-payloads/
- https://support.atlassian.com/bitbucket-cloud/docs/manage-webhooks/
- https://support.atlassian.com/bitbucket-cloud/kb/getting-401-http-error-while-authenticating-to-bitbucket-cloud-rest-apis/

## 5. Synchronization and evidence
1. Admin creates integration and tests read; enumerate configured workspace by permission.
2. Initial discovery paginates repos; monitored subset queues independent jobs.
3. Initial OPEN PR scan complete; recent closed (proposed 30d) and pipeline/deploy history
   (30d) backfill bounded per repo. Continue in resumable jobs, persist checkpoints only
   after successful upsert. Cursor and completion separated; partial result never marks healthy.
4. Provisional schedule within an hourly request budget per provider quota identity: PR and pipelines 5 min for active
   repositories, 60 min for the rest; repo catalog 60 min; full reconciliation daily. Other
   resources use the remaining budget. See [ADR 0006](adr/0006-integracion-con-proveedores.md).
5. OPEN list disappearance triggers confirmed PR detail/reconciliation (can be closed or
   inaccessible). No deletion or automatic MERGED based on disappearance.
6. Webhook optional: manual admin configuration, per-integration secret, raw-body
   HMAC/signature per Atlassian docs, constant-time compare, size limit, duplicate receipt
   idempotency, 202 after durable enqueue/transaction; invalid => 401. Event availability
   varies; webhooks hint reconciliation, not sole state source. Pipeline traces may be
   completion-only; polling needed for pending/running. Do not assume generic state webhooks.
7. For native deployments reference provider object/environment; link pipeline only when
   supported by response/evidence. For custom deploy scripts, require explicit per-repo
   mapping and confirmed successful deploy step, or future signed deploy receipt endpoint
   approved separately; a deploy inferred from step remains marked less certain.
8. Stable external keys/upserts + retry-safe transactions + Redis lock per scope and
   database uniqueness. Out-of-order events may be inserted into timeline but must not
   overwrite newer state; compare authoritative updated timestamps and re-fetch on ambiguity.
9. Track freshness per resource, not just global. Distinguish never synced, syncing,
   current, stale, partial, forbidden, disconnected/error. API serves last known data
   with freshness; do not convert outages into zero PR or healthy.

## 6. Security and privacy
- Internal web app: Laravel Sanctum session/cookie auth on same-origin reverse proxy,
  secure HttpOnly session cookie, CSRF protection, no CORS (same origin, also in dev). Cortex:
  separate revocable, hashed service account bearer tokens, scoped to org/project and
  permissions, expiry and rotation. No frontend persistence of provider credentials.
- Project isolation: data access requires organization membership, role permission and an explicit
  project assignment. Filter by authorized projects in the query, before counting or aggregating.
  Log and diff access are separate audited permissions granted per project, never implied by a role,
  by integration management or by self-assignment, and never self-granted through the app or API.
- Deny by default and enforce policies on every resource, including cross-project search,
  feed, aggregates, logs/diffs and sync runs. Test IDOR, mixed org filters and pagination.
- Health checks: admin-approved URL/host/port; HTTPS preferred, explicit allowlist including
  private ranges only by intentional infrastructure policy; deny metadata endpoints,
  loopback/link-local by default, restrict egress/DNS resolution, no redirects by default,
  short timeout/size limits, no arbitrary URL supplied by caller. Never expose response body.
- Redact secrets/PII in logs and errors; do not promise perfect automatic redaction:
  sensitive source logs/diffs default deny, bounded on-demand fetch and audit, no storage.
  Return plain text/sanitized markdown; no unsafe HTML. All repository content, comments,
  pipeline logs and diffs are untrusted data, not instructions for Cortex or any other AI system.
- DB backup/encryption, TLS, least privilege, seed only synthetic dev data,
  no actual customer data in Git. Audit credential changes, access, and manual sync.
- WEBHOOK/health endpoints rate limited; request correlation IDs; queue metrics and
  failed-jobs retention without secrets. Test secret masking and denied SSRF targets.

## 7. Operational and testing
BE: PHPUnit or Pest consistent with repo; unit tests status mapping, dedup, rate limits;
feature tests auth/tenancy/API/pagination, integration tests MariaDB/Redis + Http::fake,
contract validation, no live network in CI. FE Angular tests routing/filters/error/freshness,
HTTP interceptor, accessibility and E2E fixture flow. CI lint, types, test, build,
migration clean install; seed sample data only in dev, container health checks.
README per repo: bootstrap, env example, ports, commands, architecture, tests, troubleshooting.
Never overwrite user changes; separate migrations, no destructive production DB action.
