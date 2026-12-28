# 0003. Organización activa y aislamiento de datos

- **Estado:** Propuesto
- **Fecha:** 2026-12-28
- **Issue:** #9

## Contexto

Un usuario puede pertenecer a varias organizaciones con roles distintos. Un error de filtrado expondría datos de una organización a otra, por lo que el aislamiento no puede depender de que cada consulta lo recuerde.

## Decisión

### Organización activa

- El frontend indica la organización en `X-Organization-Id`. Ese encabezado **expresa una preferencia, no concede acceso**.
- En cada solicitud, el backend comprueba en la base de datos que el usuario, la organización y la membresía estén activos.
- `/api/v1/me` y las rutas de sesión no requieren el encabezado.
- Una credencial de servicio (S6) estará vinculada a una organización y no podrá cambiarla.

### Almacenamiento

- Base de datos compartida. Toda tabla de una organización lleva `organization_id` obligatorio.
- Las relaciones entre tablas de una misma organización usan claves foráneas compuestas (`organization_id`, `id`), para que la base impida cruces.
- Los identificadores expuestos son ULID: no son secuenciales, aunque revelan la fecha de creación. Nunca sustituyen a la autorización.

### Acceso a los datos

- Un contexto de organización se resuelve al inicio de la solicitud y es inmutable durante ella.
- Los modelos de una organización aplican un filtro global. **Si no hay contexto, la consulta lanza un error** en lugar de devolver todos los datos.
- Omitir el filtro solo se permite en el módulo de administración de plataforma, mediante un método explícito. Una prueba de arquitectura vigila su uso.
- Las consultas SQL directas sobre estas tablas deben filtrar por organización y requieren una prueba de aislamiento.
- Los jobs reciben `organization_id` de forma explícita, establecen el contexto al empezar y lo limpian al terminar, también si fallan.
- Las claves de caché y los bloqueos incluyen la organización.

### Pruebas obligatorias

Con una sesión ya abierta, la siguiente solicitud debe perder el acceso después de desactivar:

- el usuario: responde 401 en todas las organizaciones;
- la organización: responde 403 para todos sus miembros;
- la membresía: responde 403 solo en esa organización, y las demás siguen funcionando.

### Respuestas

| Caso | Código |
|---|---|
| Falta `X-Organization-Id` o tiene formato no válido | 422 |
| Organización inexistente, ajena o inactiva, o membresía inactiva | 403, con la misma respuesta en todos los casos |
| El recurso no existe o pertenece a otra organización | 404 |
| El recurso es de la organización, pero falta el permiso | 403 |

Si el usuario carece del permiso para ese tipo de recurso, el 403 se devuelve antes de buscarlo, de modo que tampoco revela si existe.

## Alternativas consideradas

- **Una base de datos o esquema por organización:** aislamiento más fuerte, pero complica migraciones, respaldos y operación en esta etapa.
- **Organización en la ruta:** es explícita, pero cambiaría todo el contrato propuesto y no evita la validación.
- **Organización guardada en la sesión:** dos pestañas con organizaciones distintas se interferirían.
- **Filtrar en cada consulta:** un solo olvido basta para exponer datos.

## Consecuencias

- Olvidar el contexto produce un error visible, no una fuga.
- Cada solicitud añade una consulta de membresía. No se guardará en caché mientras no haya una medición que lo justifique.
- Las claves compuestas hacen más extensas las migraciones.
- Todo recurso nuevo debe incorporarse a la suite de aislamiento.
- Pertenecer a la organización no basta para leer sus datos: también se exige acceso al proyecto, según el [ADR 0005](0005-autorizacion-por-proyecto.md).

## Referencias

- [Laravel: filtros globales](https://laravel.com/docs/13.x/eloquent#global-scopes)
- [Laravel: claves ULID](https://laravel.com/docs/13.x/eloquent#uuid-and-ulid-keys)
- [OWASP: autorización](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html)
- [OWASP: seguridad en sistemas multi-tenant](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html)
