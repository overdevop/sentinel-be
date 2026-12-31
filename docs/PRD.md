# PRD — SENTINEL
**Producto:** SENTINEL | DevOps Intelligence & Observability
**Versión:** 0.2 — en desarrollo | **Owner:** overdevop
**Lema:** Visibilidad completa, desde el commit hasta producción.

## 1. Contexto y problema
La operación diaria exige entrar a múltiples repositorios Bitbucket para revisar PR,
comentarios y revisiones, ramas, commits, pipelines y versiones desplegadas. El estado
fragmentado dificulta saber qué requiere atención, qué cambios llegaron a QA/PRD y qué
automatización falló. SENTINEL centraliza y mantiene historia de eventos, sin modificar
el flujo de desarrollo ni ejecutar operaciones sobre el proveedor.

## 2. Objetivos
- Conocer el último intento y el último despliegue exitoso por servicio y ambiente.
- Unificar todos los PR abiertos con autor, revisión, cambios solicitados, comentarios,
  checks, antigüedad y enlaces al proveedor, sin depender del dashboard de un solo repo.
- Mostrar actividad reciente y evolución de repositorios, ramas, commits y PR.
- Detectar fallas operativas y cuellos de botella; diferenciar datos desconocidos,
  desactualizados o inaccesibles de un estado sano.
- Proveer API REST estable, documentada y segura para Cortex y el frontend.
- Preparar el dominio para más workspaces y proveedores sin implementarlos en el MVP.

## 3. Usuarios y permisos
| Rol | Alcance |
|---|---|
| Administrador de plataforma | Usuarios y organizaciones, incluida su activación global. No accede a los datos de una organización sin una membresía |
| Administrador | En su organización: membresías, roles, conexiones, mapeos, sincronización y auditoría |
| Líder técnico | Vistas y métricas de los proyectos asignados; configurar alertas internas si tiene permiso |
| Desarrollador | Lectura de los proyectos asignados |
| Observador | Lectura de los proyectos asignados, sin logs ni diffs por defecto |
| Servicio Cortex | Cuenta de servicio separada, scopes de lectura, acceso explícito por organización/proyecto |
Todos los permisos se aplican en backend, por recurso y organización; UI no es seguridad.

Un usuario puede pertenecer a varias organizaciones, con un rol en cada una. El estado global del
usuario, el de la organización y el de la membresía son independientes: desactivar una membresía
no afecta a las demás. Solo un administrador de plataforma puede desactivar globalmente a un usuario.

Pertenecer a una organización no da acceso a sus proyectos: cada membresía se asigna de forma
explícita a los que puede ver. Leer logs (`pipeline:logs:read`) y diffs (`pr:diff:read`) requiere
permisos independientes, concedidos por proyecto y auditados. Ningún rol los incluye y nadie puede
concedérselos a sí mismo desde la aplicación. Un administrador de organización puede asignarse a un
proyecto, pero eso no le da acceso a logs ni diffs.

## 4. Alcance del MVP
**Incluido:** Bitbucket Cloud, autenticación de SENTINEL, roles, selección y sincronización
de workspace/repositorios, agrupación lógica de repos (FE, BE, workers), inventario de ramas,
commits recientes, PR e historial, pipelines y pasos, despliegues y ambientes, dashboard,
feed, alertas internas, health checks opcionales, audit trail, API v1 y operación Docker.
**Fuera:** aprobar/comentar/mergear PR, disparar pipelines, rollback, modificar Bitbucket,
Jira/GitHub/GitLab, IA dentro de SENTINEL, SaaS comercial/billing, SSO corporativo,
clonado íntegro de código, almacenamiento indefinido de logs/diffs. Integración Jira futura.
Crear webhooks en Bitbucket será una tarea explícitamente autorizada del administrador;
la conexión de lectura no necesita permisos de escritura.

## 5. Flujos
### F1. Inicio y conexión
Admin inicia sesión, registra conexión (email Atlassian, token limitado, workspace
explícito), prueba acceso, ve capacidades por recurso y repos disponibles; elige monitorear.
La prueba no devuelve token. Ejecuta importación asíncrona y observa progreso, permisos
faltantes, último éxito y errores sanitizados. Puede rotar credenciales sin perder historia.
### F2. Gestión de despliegues
Líder filtra workspace/proyecto/repositorio/ambiente. Ve matriz DEV/QA/UAT/PRD
(configurable) por servicio, intento más reciente, último éxito, commit y timestamps.
Abre un intento y ve pipeline y etapa fallida cuando exista vinculación comprobada,
duración, trigger, evidencia y enlace Bitbucket. Health check separado.
### F3. PR Center
Líder consulta TODOS los PR abiertos de repos monitorizados y permitidos, por defecto
ordenados por necesidad de atención y antigüedad. Filtra por proyecto, repo, autor,
revisor, estado, rama de destino, días abiertos, checks y búsqueda. Abre PR para revisar
descripción, participantes, aprobaciones, cambios solicitados, actividad, commits,
diffstat, comentarios/hilos y enlace a Bitbucket. Ver diffs o logs requiere un permiso específico para cada uno.
Puede acceder a historial de PR cerrados y fusionados por filtro.
### F4. Repositorio
Timeline de commits, ramas y tags, PR, pipelines y eventos. Estado de última actividad,
rama por defecto y fecha de sincronización. No equiparar cantidad de commits con productividad.
### F5. Cortex
Servicio autenticado consulta resúmenes y detalles dentro de sus permisos. Obtiene
evidencia, datos de origen y freshness, sin secretos ni posibilidad de mutar Bitbucket.

## 6. Requisitos funcionales
| ID | Requisito | Criterio de aceptación |
|---|---|---|
| AUTH-01 | Sesión y autorización | Usuario A no puede enumerar datos de org B; 401/403/404 según contrato; logout invalida sesión |
| AUTH-02 | Aislamiento por proyecto | Sin asignación no hay acceso; un usuario no obtiene datos de otro proyecto de su organización por ID, listados, agregados, búsquedas ni exportaciones; disponible antes de importar datos reales |
| INT-01 | Conexión Bitbucket | Prueba y rotación de token; capacidades diferenciadas; credencial jamás visible tras guardado |
| REP-01 | Inventario | Importa repos paginados mediante UUID; rename no duplica; acceso perdido no borra historia |
| REP-02 | Agrupación | Admin agrupa FE/BE por proyecto interno y configura ambiente; conserva referencia al proyecto Bitbucket |
| REP-03 | Actividad | Ramas/tags/commits recientes y enlace; commits deduplicados por repo/hash |
| DEP-01 | Matriz | Muestra por servicio/ambiente último intento y éxito por separado; fallo posterior no reemplaza versión exitosa |
| DEP-02 | Trazabilidad | Distingue deploy nativo, evento de CI confiable o mapeo; no inventa asociación pipeline/deploy |
| PIPE-01 | Ejecuciones | Estados normalizados, pasos, fecha, duración, trigger, SHA/rama cuando disponibles |
| PIPE-02 | Fallos | Detalle del paso fallido y enlace; logs bajo demanda, limitados, sanitizados y autorizados |
| PR-01 | Bandeja abierta | Importa todas las páginas de PR abiertos visibles; filtra por autor/revisor/branch/proyecto/antigüedad |
| PR-02 | Detalle | Autor, source/dest, descripción, participantes, decisiones, comentarios, tasks/diffstat si disponibles |
| PR-03 | Review | Distingue lifecycle OPEN/MERGED/DECLINED de review state y checks; desconocido no se convierte en aprobado |
| PR-04 | Historial | Guarda actividad desde observación/backfill, deduplica y reconcilia PR cerrados fuera de polling |
| PR-05 | Evidencia | Link PR, commit/check asociado a head SHA cuando comprobado; no inferir mergeable si API no lo informa |
| ACT-01 | Feed | Eventos ordenados por fecha, deduplicados, filtrables; fecha de origen separada de recepción |
| SYNC-01 | Polling | Job paginado, reintentos limitados, rate limit, bloqueo y control de ejecución concurrente |
| SYNC-02 | Webhooks opcionales | Firma validada, cola, deduplicado, reconciliación por API; no depende de disponer de todos los eventos |
| ALR-01 | Alertas internas | Fallas deploy/pipeline, PR sin revisor/antiguo, cambios solicitados pendientes; dedupe y resolución |
| HC-01 | Disponibilidad | HTTP check autorizado con timeout; healthy/unhealthy/unknown, independiente de despliegue |
| API-01 | Cortex | API v1 con token scoped, paginación, datos de origen y freshness; no expone secretos |
| AUD-01 | Auditoría | Cambios de conexión, mapeo, permisos, asignaciones (incluida la autoasignación), sync manual y acceso a contenido sensible trazables, sin guardar ese contenido |
| UI-01 | UX | Tablero responsive, filtros, links, skeleton/error/empty/stale/partial; no colores como único indicador |

### Semántica PR
- Lifecycle: OPEN, MERGED, DECLINED, SUPERSEDED (si existe), UNKNOWN.
- Review: UNREVIEWED, WAITING_REVIEW, CHANGES_REQUESTED, APPROVED, UNKNOWN;
  derivado de participantes/decisiones vigentes y reglas disponibles, no de conteo arbitrario.
- Checks: PASSING, FAILING, PENDING, NOT_CONFIGURED (solo con evidencia), UNKNOWN.
- Readiness: READY solo con evidencia suficiente de aprobaciones y checks requeridos,
  sin bloqueo conocido y mergeability comprobada; de otro modo NEEDS_ATTENTION o UNKNOWN.
- Tasks abiertas y comentarios no son intercambiables. No contar texto como resolución.
- Antigüedad en días calendario por defecto; regla hábil opcional con calendario configurable.
### Semántica despliegues
- Intento: queued/running/succeeded/failed/stopped/unknown; pipeline y deployment son objetos distintos.
- Versión desplegada: último éxito observado, no necesariamente la versión REAL activa.
  Mostrar "último despliegue exitoso observado"; si rollback/drift imposible de comprobar,
  estado real desconocido. Si no hay registros nativos ni evidencia confiable, mostrar sin datos.
- Health check: no prueba identidad de versión salvo endpoint/version explícitamente verificado.
- Fecha/commit desconocidos = null; nunca placeholder inventado.

## 7. Indicadores
- PR abiertos; sin revisor comprobado; tiempo desde creación; tiempo hasta primera
  revisión humana observada; tiempo desde última solicitud de cambios; tiempo hasta merge.
- Mediana y p90 de duración de PR fusionados / pipelines completados para ventana seleccionada,
  indicando cobertura y tamaño de muestra. No atribuir desempeño a personas por commits.
- Frecuencia de despliegues exitosos observados por ambiente y tasa de intentos fallidos
  = fallidos / (fallidos + exitosos), excluyendo cancelados/desconocidos y reportando excluidos.
- Lead time solo si commit y despliegue pueden vincularse de forma fiable; no llamar DORA
  completo a aproximaciones. MTTR requiere incidente/recuperación observable.
- Freshness: edad desde última reconciliación exitosa por recurso, con estado parcial.
- Metas propuestas: tablero p95 < 2 s con 100 repos/10k PR/al menos 200k ejecuciones de
  pipelines, con sus pasos y despliegues relacionados, en ambiente
  de prueba acordado; PR y pipeline de repositorios activos objetivo 5 min cuando proveedor disponible;
  no prometer SLA sin medir cuotas y capacidad.

## 8. Experiencia y diseño
App web de escritorio primero, responsive. Grafito/azul petróleo, acento cyan moderado,
tipografía Inter o system sans, tablas densas legibles, alto contraste, navegación lateral.
Overview: KPIs, matriz despliegues, PR attention, actividad, freshness global.
Secciones: Projects/Repositories, PR Center, Pipelines, Deployments, Activity, Alerts,
Integrations, Administration. Drill-down consistente y filtros en URL; timestamps absolutos
y relativos, links externos seguros. Demo solo en modo explícito identificado y sin mezclar
datos ficticios con reales. Empty, parcial, permiso denegado y desconectado son distintos.

## 9. Criterios de salida del MVP
Con workspace de prueba autorizado: importación completa paginada; PR abierto nuevo y
cerrado convergen; pipeline fallido no se presenta como despliegue exitoso; último éxito
se mantiene separado; eventos duplicados no duplican; error 429 recuperable; scopes
limitados; prueba de aislamiento multi-organización; dashboard consume API real;
API de Cortex funciona mediante token de prueba restringido; documentación operativa.
No desplegar a producción hasta revisión humana, pruebas y credenciales autorizadas.

## 10. Preguntas a resolver en S0 / S1
Workspace(s) y repos iniciales; deployments nativos vs scripts SSH/rsync/runner externo;
ambientes y mapeo branch/step; dominios de health checks; política de datos y logs;
volumen esperado, red y cuotas; usuarios/roles iniciales; disponibilidad de webhook público.
Mantener estas decisiones configurables y documentadas, no hardcodear datos de clientes.
Lo decidido y lo que falta confirmar están en el [ADR 0006](adr/0006-integracion-con-proveedores.md).
