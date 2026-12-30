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
├── Models/
└── Http/        controladores, solicitudes y recursos
```

## Reglas

- Un módulo solo puede usar de otro lo que esté en su carpeta `Contracts`.
- Los controladores delegan en casos de uso y no consultan proveedores externos.
- Las dependencias entre módulos no forman ciclos.

`tests/Architecture` comprueba la primera regla de forma automática.

## Auditoría

Un módulo registra una acción con `Identity\Contracts\AuditTrail`, sin conocer dónde se guarda:

```php
DB::transaction(function () use ($membership, $actor): void {
    $membership->save();

    $this->audit->record(new AuditEvent(
        actor: AuditActor::user($actor->id),
        action: 'membership.role_changed',
        organizationId: $membership->organization_id,
        entityType: 'membership',
        entityId: $membership->id,
        metadata: ['previousRole' => 'viewer', 'role' => 'developer'],
    ));
});
```

- **Misma transacción:** si la operación se revierte, no queda un registro de éxito. Si no se puede auditar, la operación falla.
- **Actor explícito:** `user`, `anonymous`, `console` o `system`. En un job originado por una persona, el actor es esa persona.
- **Metadatos:** solo las claves de `AuditField`, con identificadores o códigos propios. Para añadir una, define también qué valores acepta. Nunca texto libre.
- **Correlación:** el identificador de la solicitud se añade solo, también en los jobs que origina.
- **Solo añadir:** la base de datos rechaza modificar o eliminar un registro.
