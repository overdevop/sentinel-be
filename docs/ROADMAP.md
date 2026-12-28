# Roadmap y backlog inicial
Estimaciones deliberadamente no fijadas sin volumen ni acceso a repos; sprints son
bloques de entrega, validar duración/HH con equipo. Cada sprint termina con revisión.

| Sprint | Historias (PRD) | Entregable y aceptación |
|---|---|---|
| S0A Technical Foundation | AUTH-01, AUD-01 base, UI-01 base, API-01 base | Versiones y ADR, BE/FE bootstrap, Docker, CI, contrato base, login/logout, organizaciones, membresías y permisos, primer administrador seguro, auditoría mínima, /health y /me, layout, selector de organización, tests de integración y aislamiento. |
| S0B Administration & Release | AUTH-01, AUD-01, UI-01, API-01 | API e interfaz de administración de usuarios, organizaciones y membresías; auditoría de esas operaciones, demo explícita, verificación de OpenAPI, documentación operativa, E2E y versión v0.1.0. |
| S1 Conexión y catálogo | AUTH-02, INT-01, REP-01/02/03 base, SYNC-01, AUD-01 | Aislamiento por proyecto terminado antes de importar datos reales; Token cifrado, auditoría de conexiones y credenciales, test conexión, import paginado de workspace seleccionado, selecciona repos, mapea proyectos FE/BE, UI catálogo y sync status; fixtures + smoke autorizado. |
| S2 Deploy y CI | PIPE-01/02, DEP-01/02, AUD-01 | Auditoría de acceso a logs sensibles; pipeline y steps, ambientes, última ejecución y última exitosa, links/duración, matriz y detalle; caso fallo posterior y datos desconocidos. |
| S3 PR Center | PR-01/02/03/04/05, REP-03 | Lista completa OPEN y cerrados recientes, filtros, participantes/tareas/checks, detalle/timeline/sync; PR cerrado durante outage reconciliado y paginación/aislamiento. |
| S4 Activity y robustez | ACT-01, SYNC-01/02, AUD-01 | Feed, eventos históricos, webhooks opcionales verificados, job dedup/backoff, reconciliación, consulta avanzada de auditoría, invitaciones de usuarios y administración avanzada; probar replay/orden/429. |
| S5 Alertas y métricas | ALR-01, HC-01, UI-01 | Reglas, alertas internas, checks seguros, métricas con denominador/muestra y freshness, overview completo. |
| S6 Cortex y release | API-01, AUD-01, todas | Service accounts scoped, endpoints v1, OpenAPI validado, pruebas integración consumer, observabilidad app, runbook backup/restore, UAT. |
| S7 futuro | Jira, GitHub | Fuera MVP: correlación ticket→commit→PR→deploy, proveedores adicionales. |

## Secuencia de microtareas S0 (orden según dependencias del tablero)
- S0.1 Inspeccionar repos, AGENTS/CLAUDE y restricciones, confirmar stack/lockfiles; ADR.
- S0.2 BE: Docker dev, db/cache/worker/scheduler, env.example, health/readiness, migrations mínimas.
- S0.3 BE: identidad/roles/tenant scoping, auth, /me, auditoría base, administración básica,
  tests incluyendo cross-org.
- S0.4 Contrato API acordado tras los ADR, antes de implementar, para permitir trabajo
  paralelo BE/FE; verificado contra la implementación; fixtures sintéticas compartidas.
- S0.5 FE: app shell, routing, login/logout, organización activa, HTTP client, errores.
- S0.6 Smoke integrado y docs; review; no añadir módulos S1 sin autorización.

S0.1 a S0.5 forman el Sprint 0A, salvo la administración básica, que junto con S0.6 pertenece al
Sprint 0B. Cada entrega se valida contra la API real: las pruebas con mocks no la sustituyen.

## Gates por sprint
1. Plan breve, lista de archivos/decisiones/supuestos y criterio de aceptación.
2. Implementación vertical pequeña: migración + API + UI + pruebas, sin cambios ajenos.
3. Resultados reproducibles: comandos ejecutados, tests exitosos/fallidos, evidencias;
   distinguir no ejecutado por falta de acceso.
4. Contrato y documentación actualizados en ambos repos; si rompe contrato, detener y
   proponer migración versionada. Sin modificar Bitbucket remoto.
5. Cero credenciales, datos reales no autorizados, acciones destructivas ni deployment.
6. Reporte de cierre: hecho, pendiente, riesgos, deuda, instrucciones de validación.
   Esperar aprobación del propietario para siguiente sprint.

## Definición de terminado
Criterios PRD cubiertos + pruebas relevantes ejecutadas; lint/typecheck/build pasan;
DB migrable fresh y upgrade local; permisos y tenant isolation comprobados; UI con
loading/error/empty/stale y navegación; OpenAPI documenta DTOs y errores; sin mocks
como fuente real; changelog y README, .env.example sin secretos. PR humano revisado.
