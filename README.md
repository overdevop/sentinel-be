# SENTINEL — Backend

**DevOps Intelligence & Observability** · un proyecto open source de [overdevop](https://github.com/overdevop)

API backend de SENTINEL, una plataforma independiente para monitorear repositorios, pull requests, code reviews, pipelines, despliegues y actividad de ingeniería.

> [!NOTE]
> **Estado: desarrollo inicial.** Existe la base del proyecto, pero todavía no hay funciones disponibles ni versiones publicadas.

## Alcance previsto

El backend será responsable de:

- Integrarse con proveedores de repositorios, comenzando por **Bitbucket**.
- Recopilar y normalizar datos de repositorios, pull requests, code reviews, pipelines y despliegues.
- Calcular métricas de actividad y entrega.
- Exponer una API para el [frontend de SENTINEL](https://github.com/overdevop/sentinel-fe).
- Ofrecer una base preparada para una futura integración con **Cortex IA**.

El alcance puede cambiar durante el diseño.

## Stack

| Componente | Tecnología |
|---|---|
| Lenguaje | PHP 8.5 |
| Framework | Laravel 13 |
| Base de datos | MariaDB 12.3 |
| Caché, sesiones y colas | Redis 8 |

Las versiones exactas y sus motivos están en el [ADR 0001](docs/adr/0001-stack-backend.md).

## Desarrollo

Solo necesitas Docker con Compose.

```bash
bin/setup
```

El comando crea `.env` con una contraseña aleatoria, construye la imagen, instala las dependencias, ejecuta las migraciones y espera a que los servicios estén saludables. Se puede repetir sin perder datos. La API queda en `http://localhost:8080`; si ese puerto está ocupado, define `APP_PORT` y `APP_URL` en `.env`.

| Servicio | Puerto en tu equipo |
|---|---|
| nginx, única entrada | `127.0.0.1:8080` |
| API, worker, scheduler, MariaDB y Redis | Ninguno: solo red interna |

El frontend se levanta desde [sentinel-fe](https://github.com/overdevop/sentinel-fe) y se abre en la misma dirección. Mientras no esté disponible, el proxy responde 503.

```bash
docker compose up -d --wait            # iniciar
docker compose stop                    # detener
docker compose logs -f api             # ver registros
docker compose exec api composer check # ejecutar las comprobaciones
docker compose restart worker          # aplicar cambios de código en los jobs
docker compose run --rm migrate        # aplicar migraciones nuevas y sus permisos
bin/check-environment                  # comprobar versiones, red, colas y persistencia
```

La aplicación usa una cuenta de MariaDB sin permiso para cambiar la estructura ni alterar la auditoría. Las migraciones usan otra. Si tu instalación es anterior a este cambio, ejecuta `bin/setup`: conserva los datos. Consulta la [guía de base de datos](docs/guides/database.md).

Para trabajar con datos ficticios, ejecuta `docker compose exec api php artisan db:seed`. Crea dos organizaciones con todos los roles, una cuenta con acceso a ambas (`ambas@example.com`) y casos inactivos. La contraseña es aleatoria, cambia en cada ejecución y solo se muestra en la terminal. El comando se niega a ejecutarse si `APP_ENV` no es `local` o `testing`. Si una cuenta u organización que no creó él coincide con sus datos, o si una de sus cuentas administra la plataforma, falla sin cambiar nada.

El worker procesa las colas con Horizon y el scheduler ejecuta las tareas de `routes/console.php`. El panel web de Horizon no se publica: consulta su estado con `docker compose exec worker php artisan horizon:status`.

`docker compose down` conserva los datos. `docker compose down --volumes` los **borra**.

También puedes ejecutar las comprobaciones sin Docker, con PHP 8.5 y Composer 2: `composer install` y `composer check`.

| Comando | Qué hace |
|---|---|
| `composer check` | Ejecuta estilo, análisis y pruebas |
| `composer lint` / `composer lint:fix` | Comprueba o corrige el estilo |
| `composer analyse` | Ejecuta el análisis estático |
| `composer test` | Ejecuta las pruebas con SQLite en memoria |
| `composer test:integration` | Ejecuta las pruebas con MariaDB y Redis |

Las pruebas no leen archivos `.env` ni las variables de tu terminal. Se detienen antes de conectarse si la base de datos, Redis, la cola, la caché o las sesiones no son de prueba, o si existe una configuración en caché.

Las de integración necesitan la extensión PhpRedis y unos servicios desechables, separados de los de desarrollo:

```bash
docker compose -f compose.testing.yaml up -d --wait
composer test:integration
docker compose -f compose.testing.yaml down
```

Todo endpoint con datos de una organización debe pasar la [suite de aislamiento](tests/README.md).

### Sesión

El navegador se autentica con una cookie, no con un token ([ADR 0002](docs/adr/0002-sesion-web-mismo-origen.md)). En producción:

- Sirve SENTINEL por HTTPS y define `SESSION_SECURE_COOKIE=true`, que es el valor predeterminado. Las cookies son `SameSite=Lax`, y la de sesión, además, `HttpOnly`.
- Define en `SANCTUM_STATEFUL_DOMAINS` el dominio público, con su puerto si no es el habitual. Desde otro origen la sesión no se reconoce.
- Conserva `APP_KEY` en secreto: cifra las cookies y las sesiones.

### Primer administrador

Una instalación nueva no tiene cuentas ni credenciales predeterminadas. Crea el primer administrador de plataforma desde la consola, que pide el nombre, el correo y la contraseña sin mostrarla:

```bash
docker compose exec api php artisan sentinel:create-platform-admin
```

En un despliegue automatizado, la contraseña se lee de un archivo de secreto con `--password-file=/run/secrets/admin` o de la entrada estándar con `--password-file=-`, nunca de un argumento:

```bash
docker compose exec -T api php artisan sentinel:create-platform-admin \
  --name='Nombre' --email=persona@example.com --password-file=- < archivo-con-la-contraseña
```

La contraseña debe tener entre 15 y 128 caracteres y no figurar entre las más comunes. El comando se niega a ejecutarse si ya existe un administrador de plataforma, y la creación queda auditada.

### Recuperar al administrador de plataforma

Si nadie puede entrar como administrador de plataforma, una persona con acceso al servidor ejecuta:

```bash
docker compose exec api php artisan sentinel:recover-platform-admin
```

El comando pide el correo y una confirmación. Invalida la contraseña y las sesiones de esa cuenta, la reactiva si es necesario y muestra un enlace de un solo uso que vence en 15 minutos. Consulta el [procedimiento completo](docs/guides/platform-admin-recovery.md).

### Código

El código se organiza por módulos. Consulta sus reglas en [app/Modules](app/Modules/README.md).

## Integración continua

Cada pull request hacia `main` ejecuta el check **Calidad**: estilo, análisis estático, pruebas con SQLite, pruebas con MariaDB y Redis reales, y validación del contrato. Es obligatorio en la protección de `main`. No se llama a proveedores externos.

El check **E2E** instala este backend con `main` de `sentinel-fe` y recorre la aplicación en un navegador. La suite, las evidencias y cómo ejecutarla en tu equipo están en [sentinel-fe/e2e](https://github.com/overdevop/sentinel-fe/blob/main/e2e/README.md).

## Repositorios

| Repositorio | Descripción |
|---|---|
| [sentinel-be](https://github.com/overdevop/sentinel-be) | API backend |
| [sentinel-fe](https://github.com/overdevop/sentinel-fe) | Dashboard frontend |

## Documentación

El producto, la arquitectura, el roadmap y el contrato de API están en [docs](docs/README.md). El avance se publica en el [tablero del proyecto](https://github.com/users/overdevop/projects/8).

## Contribuir

Las propuestas y los reportes son bienvenidos. Consulta [CONTRIBUTING.md](CONTRIBUTING.md) antes de abrir un issue o un pull request.

## Seguridad

No reportes vulnerabilidades en issues públicos. Sigue las indicaciones de [SECURITY.md](SECURITY.md).

## Licencia

Distribuido bajo la [licencia MIT](LICENSE). Copyright (c) 2026 overdevop.
