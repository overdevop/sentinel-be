# 0006. Integración con proveedores de repositorios

- **Estado:** Aceptado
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

- Bitbucket permite por defecto **1.000 solicitudes por hora** a los datos de repositorios, en una ventana móvil. Las llamadas autenticadas se cuentan por usuario, no por token.
- Ese límite puede ampliarse hasta 10.000, según el plan, los usuarios y la autenticación (ver [Límites ampliados](#límites-ampliados)).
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

El polling es adaptativo y reparte un presupuesto de solicitudes:

| Recurso | Frecuencia inicial |
|---|---|
| Pull requests y pipelines de repositorios activos | 5 minutos |
| Pull requests y pipelines de los demás | 60 minutos |
| Catálogo | 60 minutos |

Un repositorio está activo si tiene un pipeline en curso o cambios recientes. El plazo es configurable.

#### Presupuesto

- El valor inicial es de **800 solicitudes por hora**. El resto de la cuota queda como margen.
- **Pertenece a la identidad que el proveedor limita, no a cada credencial.** Las conexiones que usan la misma cuenta lo comparten, aunque tengan tokens distintos o pertenezcan a varias organizaciones.
- La documentación no indica cómo se cuentan los tokens de acceso. Hasta comprobarlo, los de un mismo workspace comparten un solo presupuesto.
- Se ajusta a la cuota efectiva. Si el proveedor informa un límite menor o avisa que queda poco, SENTINEL reduce sus consultas. Un límite mayor no amplía el presupuesto por sí solo: requiere cambiar la configuración.
- Compartir el presupuesto no comparte datos: una organización no ve el uso ni los repositorios de otra.

No se usan varias cuentas para eludir el límite.

#### Prioridad

Cuando el presupuesto no alcanza para todo, se atiende en este orden:

1. Pipelines en ejecución y despliegues en ambientes de producción.
2. Sincronizaciones manuales.
3. Repositorios activos.
4. Los demás repositorios y el catálogo.

- Cada proyecto y cada ambiente tiene una prioridad configurable, que ordena los recursos de un mismo nivel.
- "Producción" es la categoría que se asigna al ambiente en SENTINEL. No se deduce de su nombre ni de una rama.
- Se reserva una parte pequeña del presupuesto para el último nivel, para que ningún repositorio quede sin actualizar indefinidamente.
- La interfaz muestra la antigüedad real de cada dato.

#### Sincronización manual

- Requiere el permiso `sync:manage` en la organización, y queda auditada.
- Usa el mismo presupuesto. Si no queda, la solicitud espera en cola y la interfaz lo indica.
- Si ya hay una igual pendiente o en curso, no se crea otra.

#### Fallos y simultaneidad

- Un límite alcanzado o un fallo temporal se reintenta con espera creciente y aleatoria, y un máximo de intentos. Se respeta `Retry-After` si se recibe. Los reintentos también consumen presupuesto.
- Un error permanente no se reintenta.
- Un bloqueo por conexión, recurso y repositorio impide ejecuciones simultáneas.

#### Límites ampliados

Bitbucket los concede cuando se cumplen **todas** estas condiciones:

| Condición | Requisito |
|---|---|
| Plan del workspace | Standard o Premium |
| Usuarios de pago | 100 o más |
| Autenticación | Token de acceso de repositorio, proyecto o workspace, o una app de Forge |

El plan también determina qué token se puede crear:

| Token | Plan que exige |
|---|---|
| De repositorio | La documentación no indica un plan mínimo |
| De proyecto o de workspace | Premium |
| De API, asociado a un usuario | No figura entre los que dan acceso al límite ampliado |

- Se añaden 10 solicitudes por hora por cada usuario de pago a partir de los primeros 100. Con 500 usuarios son 5.000, y el máximo es 10.000.
- En un workspace Standard con 100 o más usuarios, la vía documentada son los tokens de repositorio: uno por cada repositorio.
- Las respuestas con límite ampliado incluyen `X-RateLimit-Limit` y `X-RateLimit-NearLimit`. La documentación no menciona un encabezado con las solicitudes restantes.

El diseño no depende de estos límites. Si el workspace real los tiene, solo cambia la configuración.

### Ambientes

- Cada proyecto define los suyos, con nombre, categoría y orden.
- Un despliegue se asocia a un ambiente por el identificador que informa el proveedor o por un mapeo explícito a un paso del pipeline.
- **Ninguna regla deduce el ambiente del nombre de una rama.** La rama se muestra como dato.

### Retención

| Datos | Plazo inicial |
|---|---|
| Actividad, comentarios y health checks | 90 días |
| Ejecuciones de pipelines, sus pasos y despliegues | 365 días |
| Auditoría | 365 días |
| Logs completos, diffs y código fuente | No se almacenan |

**La evidencia del último despliegue exitoso observado se conserva por repositorio y ambiente**, aunque supere el plazo: el despliegue, su commit, su fecha y el pipeline y paso que lo demuestran. Sin ella, la matriz perdería la versión desplegada. Deja de estar protegida cuando otro despliegue exitoso la sustituye.

**La auditoría necesita un mecanismo propio.** Hoy la aplicación no puede eliminar esos registros, y eso no debe cambiar:

- La depuración la ejecuta un comando de operación con otra cuenta de base de datos, nunca la API, el worker ni el scheduler.
- Solo admite registros que superen el plazo, exige un mínimo que no se puede reducir por error y deja constancia de lo que eliminó.
- **Hasta que ese mecanismo esté implementado y aprobado, la auditoría se conserva íntegra**, también después de 365 días.

### Rendimiento

Las consultas del dashboard tienen como objetivo un p95 inferior a 2 segundos con al menos **200.000 ejecuciones de pipelines**, incluidos sus pasos y despliegues relacionados. Está sujeto a medición, en S6.

### Configuración

Las frecuencias, el presupuesto, las prioridades, los plazos, el proxy y los ambientes son configurables. Los valores de esta página son solo los iniciales.

### Cortex

La integración futura lee SENTINEL, no el proveedor. Usa la API versionada con una cuenta de servicio de solo lectura, limitada por organización y proyecto, y su uso queda auditado. No recibe logs ni diffs por defecto. Se implementa en S6.

## Pendiente de confirmar

Estos datos se confirman antes de la integración real con Bitbucket.

| Dato | Quién decide | Condición |
|---|---|---|
| Creación del workspace aislado, con tres repositorios ficticios | Propietario | **Bloquea** la prueba contra Bitbucket, no el desarrollo con respuestas ficticias |
| Responsable de crear y rotar la credencial | Propietario | **Bloquea** la prueba contra Bitbucket |
| Conectividad HTTPS del servidor, directa o con proxy | Propietario | Antes de instalar en ese servidor |
| Volumen real | Propietario | Antes de fijar las frecuencias definitivas |
| Plan, usuarios de pago y tipo de token del workspace real | Propietario | Antes de fijar el presupuesto definitivo |
| Cómo se cuentan los tokens de acceso | S1-BE-01 | Se comprueba con la credencial de prueba |
| Vencimiento de 30 días y permisos exactos | S1-BE-01 | Se comprueban al crear la credencial de prueba |
| Uso de despliegues nativos o de scripts | Propietario | Antes de S2 |
| Dominios de health checks | Propietario | Antes de S5 |

Los nombres y datos internos se registran fuera de este repositorio, que es público.

## Alternativas consideradas

- **Consultar todo cada 5 minutos:** supera el límite del proveedor.
- **Depender de los límites ampliados:** exigen condiciones que no todo workspace cumple.
- **Webhooks desde el inicio:** reducen las consultas, pero exigen exponer SENTINEL y no eliminan la reconciliación.
- **Una abstracción común para todos los proveedores:** sin un segundo proveedor, sería adivinar sus diferencias.
- **Un presupuesto por credencial:** dos tokens de la misma cuenta agotarían juntos una cuota que comparten.
- **Permitir a la aplicación borrar la auditoría vencida:** más simple, pero una vulnerabilidad podría usarlo para ocultar acciones.

## Consecuencias

- Los datos de un repositorio poco activo pueden tener hasta una hora de antigüedad. Un cambio inesperado en él tarda más en verse.
- El motor de sincronización necesita un planificador con presupuesto, no solo una tarea periódica.
- 500 pipelines diarios durante 365 días son unas 182.500 ejecuciones. El objetivo de 200.000 deja margen, y sus pasos multiplican las filas.
- Con 90 días de actividad, las métricas que dependen de ella no pueden cubrir periodos mayores.
- El vencimiento de 30 días exige rotar la credencial cada mes.

## Referencias

- [Bitbucket Cloud: límites de solicitudes](https://support.atlassian.com/bitbucket-cloud/docs/api-request-limits/)
- [Bitbucket Cloud: permisos de los tokens de API](https://support.atlassian.com/bitbucket-cloud/docs/api-token-permissions/)
- [Bitbucket Cloud: tokens de acceso](https://support.atlassian.com/bitbucket-cloud/docs/access-tokens/)
- Tokens de acceso [de repositorio](https://support.atlassian.com/bitbucket-cloud/docs/repository-access-tokens/), [de proyecto](https://support.atlassian.com/bitbucket-cloud/docs/project-access-tokens/) y [de workspace](https://support.atlassian.com/bitbucket-cloud/docs/workspace-access-tokens/)
- [Bitbucket Cloud: API REST](https://developer.atlassian.com/cloud/bitbucket/rest/)
