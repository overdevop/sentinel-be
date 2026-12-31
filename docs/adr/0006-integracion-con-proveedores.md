# 0006. Integración con proveedores de repositorios

- **Estado:** Propuesto
- **Fecha:** 2026-12-31
- **Issue:** #24

## Contexto

El Sprint 1 conectará SENTINEL con Bitbucket Cloud. Antes hay que decidir cómo se consulta, con qué credenciales, cuánto se conserva y cómo se evita que el dominio dependa de un proveedor.

Las cifras son **objetivos preliminares de diseño**, no mediciones:

| Dato | Objetivo |
|---|---|
| Repositorios | 100 |
| Pull requests abiertos | 300 |
| Pipelines por día | 500 |

Restricciones comprobadas en la documentación oficial:

- Bitbucket permite **1.000 solicitudes por hora y usuario** a los datos de repositorios, en una ventana móvil. Solo amplía ese límite, hasta 10.000, a workspaces con 100 o más usuarios de pago que usen tokens de acceso de workspace, proyecto o repositorio.
- Los pull requests de todos los autores y los pipelines se listan **por repositorio**. No hay una consulta para todo el workspace.

Consultar ambos en 100 repositorios cada 5 minutos exige al menos 2.400 solicitudes por hora. **No cabe en el límite habitual.**

## Decisión

### Proveedor

- Bitbucket Cloud es el primer proveedor y el único que se implementa. No se añade código para GitHub ni GitLab.
- El dominio usa interfaces por capacidad: repositorios, revisiones, CI y despliegues. Solo el adaptador conoce las rutas, los estados y los identificadores de Bitbucket.
- La API de SENTINEL y las tablas usan términos propios. El tipo de proveedor es un dato, no una parte del nombre de rutas o tablas.
- El adaptador se prueba con respuestas ficticias, sin conexión con el proveedor.

### Conexión

- SENTINEL inicia todas las conexiones, por HTTPS, y solo hacia el host permitido del proveedor. Admite un proxy de salida configurable.
- **No necesita una dirección pública.** Se usa polling. Los webhooks son una mejora posterior y opcional (S4).

### Credenciales

- Pertenecen a una cuenta dedicada, con acceso de lectura solo a los repositorios necesarios.
- Se registra su fecha de vencimiento, inicialmente a 30 días. SENTINEL avisa antes y permite rotarlas sin perder historia.
- **El cliente solo puede enviar `GET`**, y una prueba lo comprueba. No basta con el permiso: según la documentación, el de lectura de pull requests también permite comentar.

### Sincronización

Se reparte un presupuesto de solicitudes según la actividad:

| Recurso | Frecuencia inicial |
|---|---|
| Pull requests y pipelines de repositorios activos | 5 minutos |
| Pull requests y pipelines de los demás | 60 minutos |
| Catálogo | 60 minutos |

- Un repositorio está activo si tiene un pipeline en curso o cambios recientes. El plazo es configurable.
- El presupuesto inicial es de 800 solicitudes por hora por credencial. El resto queda como margen.
- Si el presupuesto no alcanza, se espacian primero los repositorios menos activos. La interfaz muestra la antigüedad real de cada dato.
- Ejemplo con 20 repositorios activos: 480 solicitudes, más 160 de los otros 80. Quedan unas 160 para el catálogo, las páginas adicionales y los detalles.
- Un límite alcanzado o un fallo temporal se reintenta con espera creciente y aleatoria, y un máximo de intentos. Se respeta `Retry-After` si se recibe. Un error permanente no se reintenta.
- Un bloqueo por conexión, recurso y repositorio impide ejecuciones simultáneas.

No se usan varias cuentas para eludir el límite.

### Ambientes

- Cada proyecto define los suyos, con nombre, categoría y orden.
- Un despliegue se asocia a un ambiente por el identificador que informa el proveedor o por un mapeo explícito a un paso del pipeline.
- **Ninguna regla deduce el ambiente del nombre de una rama.** La rama se muestra como dato.

### Retención

| Datos | Plazo inicial |
|---|---|
| Actividad, comentarios y health checks | 90 días |
| Ejecuciones de pipelines y despliegues | 365 días |
| Auditoría | 365 días |
| Logs completos, diffs y código fuente | No se almacenan |

El último despliegue exitoso observado de cada ambiente se conserva aunque supere el plazo: sin él, la matriz perdería la versión desplegada.

**La auditoría necesita un mecanismo propio.** Hoy la aplicación no puede eliminar esos registros, y eso no debe cambiar:

- La depuración la ejecuta un comando de operación con otra cuenta de base de datos, nunca la API, el worker ni el scheduler.
- Solo admite registros que superen el plazo, exige un mínimo que no se puede reducir por error y deja constancia de lo que eliminó.
- Mientras no exista, la auditoría se conserva completa.

### Configuración

Las frecuencias, el presupuesto, los plazos, el proxy y los ambientes son configurables. Los valores de esta página son solo los iniciales.

### Cortex

La integración futura lee SENTINEL, no el proveedor. Usa la API versionada con una cuenta de servicio de solo lectura, limitada por organización y proyecto, y su uso queda auditado. No recibe logs ni diffs por defecto. Se implementa en S6.

## Pendiente de confirmar

| Dato | Quién decide | Condición |
|---|---|---|
| Creación del workspace aislado, con tres repositorios ficticios | Propietario | **Bloquea** la prueba contra Bitbucket, no el desarrollo con respuestas ficticias |
| Responsable de crear y rotar la credencial | Propietario | **Bloquea** la prueba contra Bitbucket |
| Conectividad HTTPS del servidor, directa o con proxy | Propietario | Antes de instalar en ese servidor |
| Volumen real | Propietario | Antes de fijar las frecuencias definitivas |
| Vencimiento de 30 días y permisos exactos | S1-BE-01 | Se comprueban al crear la credencial de prueba |
| Uso de despliegues nativos o de scripts | Propietario | Antes de S2 |
| Dominios de health checks | Propietario | Antes de S5 |

Los nombres y datos internos se registran fuera de este repositorio, que es público.

## Alternativas consideradas

- **Consultar todo cada 5 minutos:** supera el límite del proveedor.
- **Tokens de acceso de workspace, con límite ampliado:** requieren un plan Premium y 100 usuarios de pago. Se podrán usar si el workspace real cumple esas condiciones.
- **Webhooks desde el inicio:** reducen las consultas, pero exigen exponer SENTINEL y no eliminan la reconciliación.
- **Una abstracción común para todos los proveedores:** sin un segundo proveedor, sería adivinar sus diferencias.
- **Permitir a la aplicación borrar la auditoría vencida:** más simple, pero una vulnerabilidad podría usarlo para ocultar acciones.

## Consecuencias

- Los datos de un repositorio poco activo pueden tener hasta una hora de antigüedad. Un cambio inesperado en él tarda más en verse.
- El motor de sincronización necesita un planificador con presupuesto, no solo una tarea periódica.
- 500 pipelines diarios durante 365 días son unas 182.500 ejecuciones, más que las 50.000 previstas en el PRD para medir el rendimiento.
- Con 90 días de actividad, las métricas que dependen de ella no pueden cubrir periodos mayores.
- El vencimiento de 30 días exige rotar la credencial cada mes.

## Referencias

- [Bitbucket Cloud: límites de solicitudes](https://support.atlassian.com/bitbucket-cloud/docs/api-request-limits/)
- [Bitbucket Cloud: permisos de los tokens de API](https://support.atlassian.com/bitbucket-cloud/docs/api-token-permissions/)
- [Bitbucket Cloud: tokens de acceso](https://support.atlassian.com/bitbucket-cloud/docs/access-tokens/)
- [Bitbucket Cloud: API REST](https://developer.atlassian.com/cloud/bitbucket/rest/)
