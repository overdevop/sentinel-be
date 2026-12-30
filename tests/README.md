# Pruebas

## Suite de aislamiento

`Tests\Support\IsolationProbe` comprueba con solicitudes reales que un endpoint no muestra ni modifica datos de otra organización. Cualquier ruta que use `Access::permission()` debe estar en `tests/Feature/IsolationTest.php`: si falta, las pruebas fallan.

### Añadir un endpoint

Agrega una entrada en `isolatedEndpoints()` por cada método de la ruta:

```php
'GET /api/v1/repositories/{id}' => fn (): array => IsolationProbe::problems(
    'GET',
    '/api/v1/repositories/{id}',
    Permission::CatalogRead,
    fn (string $organizationId, string $projectId): Repository => Repository::factory()->create(['project_id' => $projectId]),
    perProject: true,
),
```

- **Dirección:** usa `{id}` para el registro. Sin `{id}`, un `GET` se trata como una lista.
- **Registro:** el closure se ejecuta en la organización indicada y devuelve un modelo nuevo en cada llamada, con textos distintos y de al menos 8 caracteres. Con ellos se detecta si la respuesta contiene datos ajenos.
- **Cuerpo:** en una escritura, indica en `body` datos válidos. La suite envía varias solicitudes correctas, así que, si un campo debe ser único, usa un closure que genere datos nuevos: `fn (): array => ['key' => Str::random(12)]`.
- **Proyectos:** usa `perProject: true` si los datos pertenecen a un proyecto. Escribe `{project}` donde vaya su identificador, en la dirección o en el cuerpo; es obligatorio al crear. La suite sustituye `ProjectAccess` por uno que solo asigna un proyecto.

### Qué comprueba

| Situación | Respuesta esperada |
|---|---|
| Sin sesión, o con un usuario desactivado y la sesión abierta | 401 |
| Sin `X-Organization-Id` | 4xx |
| Encabezado de una organización ajena, inexistente o inactiva, o membresía inactiva | 403 `ORGANIZATION_ACCESS_DENIED`, igual en todos los casos |
| Rol sin el permiso | 403 `FORBIDDEN` |
| Registro de otra organización, aunque la persona también pertenezca a ella | 404, igual que si no existe |
| Registro de un proyecto sin asignar, o creación en él | 404, igual que si no existe |
| `organizationId` u `organization_id` en la solicitud | Sin efecto |
| Acceso legítimo | 2xx, y la lista incluye el registro propio |

Además, ningún intento rechazado puede modificar datos, tampoco de la propia organización, aunque la respuesta sea la esperada. El acceso legítimo no puede mostrar ni cambiar los de otra organización ni los de un proyecto sin asignar. Se compara la tabla completa del registro.

### Límites

Solo se comparan los cambios en la tabla del registro, no en otras relacionadas. No comprueba totales ni agregados, porque no contienen textos del registro: escribe una prueba propia para ellos. Tampoco cubre los permisos sensibles, los jobs ni las exportaciones.

La suite se ejecuta con SQLite y, en `composer test:integration`, con MariaDB.
