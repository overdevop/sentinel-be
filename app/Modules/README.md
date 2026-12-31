# Módulos

SENTINEL es un monolito modular. Cada módulo vive en `app/Modules/<Nombre>` y se crea junto con su primera funcionalidad, nunca vacío.

| Módulo | Responsabilidad |
|---|---|
| `Identity` | Usuarios, organizaciones, membresías, permisos y auditoría |
| `Integrations` | Conexiones, credenciales y clientes de proveedores |
| `Catalog` | Proyectos, repositorios, ramas y commits |
| `Reviews` | Pull requests, revisiones y checks |
| `CI` | Pipelines y pasos |
| `Deployments` | Ambientes, despliegues y evidencia |
| `Monitoring` | Health checks y alertas |
| `Activity` | Eventos e historial |
| `Sync` | Jobs, cursores y reconciliación |
| `Query` | Lecturas combinadas para la API |

## Estructura

Usa solo las carpetas que el módulo necesite:

```text
app/Modules/Identity/
├── Contracts/   API pública del módulo para los demás
├── Actions/     casos de uso
├── Console/     comandos, que registra el proveedor del módulo
├── Models/
└── Http/        controladores, solicitudes y recursos
```

## Datos de una organización

El aislamiento sigue el [ADR 0003](../../docs/adr/0003-aislamiento-por-organizacion.md). Para añadir un recurso:

1. La tabla lleva `organization_id` obligatorio y claves foráneas compuestas hacia otras tablas de la organización.
2. El modelo usa `BelongsToOrganization`. Las consultas se filtran y las escrituras se comprueban. Sin organización se lanza un error. Para guardar o eliminar un modelo, no omitas `organization_id` al leerlo: sin esa columna se rechaza.
3. La ruta declara su acceso con `Access::permission(...)`, que incluye la sesión y la organización. Una ruta que no comprueba su acceso responde 403, también si queda fuera de los grupos `api` y `web` o si excluye el middleware.
4. Los datos de un proyecto se autorizan, además, con `AccessPolicy::authorizeInProject()`, y los logs y diffs con `authorizeSensitive()`.
5. Un job implementa `OrganizationJob` y recibe identificadores, no modelos. Un comando usa `OrganizationContext::run()`.

Una consulta que no esté limitada a la organización no se ejecuta, tampoco con `forceDelete()` o `withoutGlobalScopes()`:

- `insert` acepta varias filas si todas indican la organización actual y tienen las mismas columnas.
- `update`, `delete`, `forceDelete` e `increment` masivos solo afectan a la organización actual.
- `upsert`, `updateOrInsert`, `insertUsing`, `updateFrom`, `truncate` y `fromQuery` se rechazan, porque no se puede comprobar cada registro.
- Una consulta solo se puede ampliar y ejecutar en la organización en la que se creó.
- Los `join` se rechazan, también al leer, porque el filtro no limita la otra tabla. Esto incluye `belongsToMany` y las relaciones `through`.
- Una subconsulta, `union` o `whereHas` solo se admite si parte de otro modelo con `BelongsToOrganization`. Se rechazan los closures sobre una tabla y las relaciones con modelos sin filtro, como `User`. Cargarlas con `with()` sí funciona.

El SQL directo (`DB::table()`, `DB::select()`, `whereRaw()`), los `join` desde un modelo sin filtro y las reglas `exists` y `unique` no pasan por esta protección. Una prueba de arquitectura los rechaza en `app/`: cada excepción se añade allí de forma explícita, con su prueba de aislamiento.

`Membership` no usa el filtro porque sirve para decidir el acceso. Consúltala siempre por usuario o por organización.

## Tablas nuevas

Declara en `config/database.php` (`privileges`) qué puede hacer la aplicación en cada tabla. Concede solo lo que usa: si nada se elimina, no incluyas `DELETE`. Sin esa declaración, las pruebas y la instalación fallan. Las cuentas se explican en la [guía de base de datos](../../docs/guides/database.md).

## Reglas

- Un módulo solo puede usar de otro lo que esté en su carpeta `Contracts`.
- Los controladores delegan en casos de uso y no consultan proveedores externos.
- Las dependencias entre módulos no forman ciclos.

`tests/Architecture` comprueba de forma automática la primera regla y que nadie omita el filtro por organización.

## Auditoría

Un módulo registra una acción con `Identity\Contracts\AuditTrail`, sin conocer dónde se guarda:

```php
DB::transaction(function () use ($membership, $actor): void {
    $membership->save();

    $this->audit->record(new AuditEvent(
        actor: AuditActor::user($actor->id),
        action: AuditAction::MembershipRoleChanged,
        organizationId: $membership->organization_id,
        entityId: $membership->id,
        metadata: ['previousRole' => 'observer', 'role' => 'developer'],
    ));
});
```

- **Misma transacción:** si la operación se revierte, no queda un registro de éxito. Si no se puede auditar, la operación falla. La única excepción es cerrar sesión: la sesión se cierra siempre, la respuesta es 204 y el fallo de auditoría queda en el registro de errores.
- **Misma organización:** con una organización activa, solo se admiten registros de esa organización. Sin ella, por ejemplo en un comando o al iniciar sesión, se registra la que indique la acción.
- **Actor explícito:** `user`, `anonymous`, `console` o `system`. En un job originado por una persona, el actor es esa persona.
- **Listas cerradas:** la acción es un caso de `AuditAction`, que define también el tipo de entidad. Los metadatos usan las claves de `AuditField`, y cada una acepta solo identificadores o valores de una lista. Añade el caso nuevo junto con el código que lo usa. No aceptes un valor solo por su forma.
- **Correlación:** el identificador de la solicitud se añade solo, también en los jobs que origina.
- **Solo añadir:** la base de datos rechaza modificar o eliminar un registro.
