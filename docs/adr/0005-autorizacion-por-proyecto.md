# 0005. Autorización por proyecto

- **Estado:** Aceptado
- **Fecha:** 2026-12-28
- **Issue:** #9

## Contexto

Una organización puede tener proyectos que no todos sus miembros deben ver. Si el acceso dependiera solo de la organización, al importar repositorios reales cualquier miembro vería todos los proyectos. El aislamiento debe existir **antes** de importar esos datos.

## Decisión

### Modelo mínimo

| Tabla | Contenido |
|---|---|
| `project_memberships` | Organización, proyecto y membresía, sin duplicados |
| `project_membership_permissions` | Permisos sensibles concedidos en esa asignación: `pipeline:logs:read` o `pr:diff:read` |

- Las claves foráneas compuestas incluyen `organization_id`, para que la base impida asignar una membresía a un proyecto de otra organización.
- No hay roles por proyecto. El rol de la organización define **qué** se puede hacer y la asignación define **dónde**.

### Regla de acceso

```text
acceso de organización (ADR 0003 y 0004)
Y permiso del rol
Y asignación al proyecto
Y, para logs o diffs, permiso sensible en esa asignación
```

- Sin asignación no hay acceso. Un miembro nuevo no ve ningún proyecto.
- La regla también se aplica a los administradores de organización. Con `project:manage` pueden gestionar proyectos y asignaciones, pero para leer su contenido necesitan una asignación.
- Un administrador de organización puede asignarse a sí mismo a un proyecto de su organización. Obtiene solo el acceso habitual de su rol, **sin permisos de logs ni diffs**.
- Los administradores de plataforma no tienen acceso a proyectos por su condición.

### Concesión de permisos sensibles

`pipeline:logs:read` y `pr:diff:read` siempre requieren una concesión explícita, separada de la asignación.

- Los puede conceder otro administrador activo de la misma organización o un administrador de plataforma.
- **Nadie puede concedérselos a sí mismo desde la aplicación o la API**, sea cual sea su rol.
- La persona beneficiada debe estar asignada al proyecto. Retirar la asignación elimina también estos permisos.
- El administrador de plataforma gestiona estas concesiones viendo solo organización, proyecto y miembros. No adquiere acceso a los datos del proyecto.
- Administrar integraciones o credenciales no concede lectura de código fuente ni de logs.
- Revocar un permiso tiene efecto en la siguiente solicitud. Un administrador puede revocar los suyos.

#### Instalaciones con un único administrador

Si no hay otra persona que pueda autorizar, la concesión se hace desde la consola del servidor con `php artisan sentinel:grant-project-permission`:

- Exige indicar organización, proyecto, usuario y **un solo permiso**. No admite comodines.
- Comprueba que el usuario esté activo y asignado al proyecto.
- Se niega a ejecutarse si existe otro administrador activo que pueda conceder el permiso.
- Muestra lo que se va a conceder y pide confirmación.
- La auditoría es obligatoria: si no se puede registrar, el permiso no se concede.

No se incluye un sistema de solicitudes y aprobaciones.

### Auditoría

| Acción | Se registra |
|---|---|
| Autoasignación a un proyecto | Como acción distinta de asignar a otra persona |
| Asignación y retiro de miembros | Sí |
| Concesión y revocación de permisos sensibles | Sí, con el permiso afectado |
| Acceso efectivo a logs o diffs | Sí, con el pipeline y paso, o el pull request |

Cada registro incluye actor, usuario beneficiado cuando corresponda, organización, proyecto, fecha y si se originó en la aplicación o en la consola. Nunca incluye el contenido de logs, diffs, credenciales ni otros datos sensibles.

### Recursos asociados

El proyecto de un recurso se obtiene siempre en el backend, a través de su repositorio o ambiente:

| Recurso | Se autoriza mediante |
|---|---|
| Repositorios, ramas y commits | Proyectos que contienen el repositorio |
| Pull requests, comentarios, checks y diffs | Repositorio |
| Pipelines, pasos y logs | Repositorio |
| Ambientes, despliegues y health checks | Proyecto del ambiente |
| Eventos y alertas | Recurso al que se refieren |

- Si un repositorio pertenece a varios proyectos, basta con tener acceso a uno. Los permisos sensibles se comprueban en uno de los proyectos asignados que lo contienen.
- Un repositorio sin proyecto solo aparece en la administración del catálogo, con sus datos básicos. Su contenido no es accesible.
- Un evento sin proyecto solo es visible para quien administra la organización.

### Listados, agregados y exportaciones

- El filtro por proyecto se aplica en la consulta, **antes** de contar, agregar, ordenar o paginar.
- Rige igual para dashboards, métricas, búsquedas, exportaciones y sugerencias de filtros.
- Un `projectId` enviado por el cliente reduce el resultado. Nunca lo amplía.
- Los resultados en caché incluyen el conjunto de proyectos autorizados en su clave.

### Respuestas

| Caso | Código |
|---|---|
| Recurso o proyecto sin asignación | 404 |
| Con acceso al proyecto, pero sin permiso sensible | 403 |
| Listado sin proyectos asignados | 200 con lista vacía |

### Cuentas de servicio

Las cuentas de servicio (S6) usarán la misma regla con su propia lista de proyectos. Las policies dependen de un "alcance de acceso" que entrega los proyectos y permisos autorizados, sin importar si el actor es una persona o un servicio.

### Entregas

| Entrega | Alcance |
|---|---|
| S0 | Permisos definidos, policies que admiten un proyecto, contrato y utilidades de prueba |
| S1 | Tablas, asignación y filtros, **antes de importar datos reales** |
| S2 a S5 | Cada recurso nuevo aplica la regla y se incorpora a la suite de aislamiento |
| S6 | Cuentas de servicio limitadas por proyecto |

## Alternativas consideradas

- **Acceso a todos los proyectos de la organización:** más simple, pero expone proyectos a personas que no los necesitan.
- **Roles por proyecto:** más flexibles, pero multiplican las combinaciones que hay que explicar y probar.
- **Acceso automático para administradores de organización:** menos pasos, pero contradice la denegación por defecto y deja menos rastro.
- **Permitir que un administrador se conceda permisos sensibles:** evita bloqueos, pero elimina el control de una segunda persona.
- **Flujo de solicitudes y aprobaciones:** más completo, pero innecesario en esta etapa.
- **Filtrar después de consultar:** los totales y la paginación revelarían datos no autorizados.

## Consecuencias

- Añadir a una persona requiere dos pasos: la membresía y los proyectos. La interfaz debe explicar por qué alguien no ve datos.
- Con un único administrador, leer logs o diffs exige acceso a la consola del servidor una vez por permiso y proyecto.
- Todas las consultas de contenido incorporan un filtro más. Se medirá su costo con volumen representativo.
- La importación desde Bitbucket depende de que este aislamiento esté terminado y probado.
- La suite de aislamiento debe cubrir dos proyectos de una misma organización, además de dos organizaciones.

## Referencias

- [Laravel: autorización](https://laravel.com/docs/13.x/authorization)
- [OWASP: autorización](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html)
