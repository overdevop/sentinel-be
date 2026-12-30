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

## Datos de una organización

El aislamiento sigue el [ADR 0003](../../docs/adr/0003-aislamiento-por-organizacion.md). Para añadir un recurso:

1. La tabla lleva `organization_id` obligatorio y claves foráneas compuestas hacia otras tablas de la organización.
2. El modelo usa `BelongsToOrganization`. Las consultas se filtran y las escrituras se comprueban. Sin organización se lanza un error. Para guardar o eliminar un modelo, no omitas `organization_id` al leerlo: sin esa columna se rechaza.
3. La ruta declara su acceso con `Access::permission(...)`, que incluye la sesión y la organización. Una ruta sin acceso declarado responde 403.
4. Los datos de un proyecto se autorizan, además, con `AccessPolicy::authorizeInProject()`, y los logs y diffs con `authorizeSensitive()`.
5. Un job implementa `OrganizationJob` y recibe identificadores, no modelos. Un comando usa `OrganizationContext::run()`.

Las consultas SQL directas, las reglas de validación `exists` y `unique`, y las escrituras masivas (`insert`, `upsert`, `update` sobre una consulta) no están cubiertas del todo: indica la organización y prueba su aislamiento.

`Membership` no usa el filtro porque sirve para decidir el acceso. Consúltala siempre por usuario o por organización.

## Reglas

- Un módulo solo puede usar de otro lo que esté en su carpeta `Contracts`.
- Los controladores delegan en casos de uso y no consultan proveedores externos.
- Las dependencias entre módulos no forman ciclos.

`tests/Architecture` comprueba de forma automática la primera regla y que nadie omita el filtro por organización.
