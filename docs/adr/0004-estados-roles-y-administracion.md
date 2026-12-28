# 0004. Estados, roles y administración de plataforma

- **Estado:** Propuesto
- **Fecha:** 2026-12-28
- **Issue:** #9

## Contexto

Un usuario puede pertenecer a varias organizaciones. Si un administrador de una de ellas pudiera desactivar su cuenta, le quitaría el acceso a las demás. Hay que separar qué se administra, quién puede hacerlo y cómo se crea el primer administrador.

## Decisión

### Tres estados independientes

| Estado | Qué controla | Quién lo cambia |
|---|---|---|
| Usuario (global) | Acceso a toda la plataforma | Solo un administrador de plataforma |
| Organización | Acceso de todos sus miembros a esa organización | Solo un administrador de plataforma |
| Membresía | Acceso de un usuario a una organización | Administrador de esa organización o de plataforma |

El acceso a un recurso exige **todas** estas condiciones:

```text
usuario activo Y organización activa Y membresía activa Y permiso del rol
```

- Desactivar una membresía no modifica al usuario ni sus otras membresías.
- Desactivar un usuario conserva sus membresías, que vuelven a aplicarse si se reactiva.
- Los cambios se aplican en la siguiente solicitud, porque el estado se consulta cada vez.
- Nada se elimina: la historia y la auditoría se conservan.

### Roles por organización

Cada membresía tiene un solo rol. Los roles son fijos y sus permisos se definen en código, con revisión y pruebas.

| Permiso | Administrador | Líder técnico | Desarrollador | Observador |
|---|:-:|:-:|:-:|:-:|
| Lectura: `catalog`, `pr`, `pipeline`, `deployment`, `activity`, `health`, `alert`, `metrics` | Sí | Sí | Sí | Sí |
| `sensitive:read` (logs y diffs) | Sí | Sí | No | No |
| `alert:manage` | Sí | Sí | No | No |
| `integration:manage`, `sync:manage` | Sí | No | No | No |
| `member:read`, `member:manage` | Sí | No | No | No |
| `audit:read` | Sí | No | No | No |

Lo que no está permitido de forma explícita se deniega. La tabla es una propuesta: el PRD no define los permisos de cada rol con este detalle.

### Administrador de plataforma

- Es una condición separada de los roles de organización y no se obtiene mediante una membresía.
- Gestiona usuarios, organizaciones y sus estados.
- **No concede acceso a los datos de las organizaciones.** Para verlos, necesita una membresía como cualquier otra persona.
- Sus rutas se agrupan en `/api/v1/platform/`.

### Alta de usuarios en v0.1.0

- Solo el administrador de plataforma crea cuentas y añade un usuario a una organización.
- El administrador de una organización gestiona el rol y el estado de las membresías que ya existen en ella.
- Así, nadie puede averiguar qué correos están registrados en otras organizaciones. Las invitaciones con aceptación se evaluarán en S4.

### Credencial inicial

- Al crear un usuario se genera un enlace de activación de un solo uso, válido por 24 horas, que se muestra una única vez.
- La base solo guarda el hash del token.
- La persona define su propia contraseña. El administrador nunca la conoce.
- El token viaja en el fragmento de la URL (`#`), que el navegador no envía al servidor ni queda en los logs de acceso.

### Primer administrador

- Se crea con un comando de consola: `php artisan sentinel:create-platform-admin`.
- La contraseña se pide de forma interactiva y oculta. En despliegues automatizados se lee desde la entrada estándar o un archivo de secreto, nunca desde un argumento.
- El comando se niega a ejecutarse si ya existe un administrador de plataforma.
- No hay credenciales predeterminadas en el código, las migraciones, los seeders de producción ni las imágenes.
- La acción queda auditada, con la consola como actor.

### Protecciones

- No se puede desactivar ni retirar al último administrador de plataforma activo.
- Una organización activa conserva al menos un administrador activo. El administrador de plataforma puede asignar otro si esa persona es desactivada globalmente.
- Nadie puede conceder un permiso que no tiene ni cambiar su propio rol.
- Estas reglas se comprueban dentro de una transacción con bloqueo, para evitar que dos cambios simultáneos las incumplan.

## Alternativas consideradas

- **Un único estado por usuario:** una organización afectaría a las demás.
- **"Superadministrador" con acceso a todo:** concentra demasiado riesgo en una cuenta.
- **Roles editables desde la interfaz:** más flexibles, pero difíciles de auditar y probar en esta etapa.
- **Contraseña temporal elegida por el administrador:** otra persona la conocería.
- **Administrador definido en variables de entorno:** la contraseña quedaría en la configuración.

## Consecuencias

- La cuenta y el acceso a una organización se pueden gestionar por separado, sin efectos cruzados.
- Añadir personas a una organización depende del administrador de plataforma hasta S4.
- Si se pierde el acceso del único administrador de plataforma, hará falta un procedimiento de recuperación por consola, que se documentará en 0B.
- El modelo de datos necesita estado en usuarios, organizaciones y membresías, y un registro separado de administradores de plataforma.

## Referencias

- [OWASP: autorización](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html)
- [Laravel: policies](https://laravel.com/docs/13.x/authorization#creating-policies)
- [Laravel: bloqueo pesimista](https://laravel.com/docs/13.x/queries#pessimistic-locking)
