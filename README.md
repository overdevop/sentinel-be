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
| API, MariaDB y Redis | Ninguno: solo red interna |

```bash
docker compose up -d --wait            # iniciar
docker compose stop                    # detener
docker compose logs -f api             # ver registros
docker compose exec api composer check # ejecutar las comprobaciones
bin/check-environment                  # comprobar versiones, red y persistencia
```

`docker compose down` conserva los datos. `docker compose down --volumes` los **borra**.

También puedes ejecutar las comprobaciones sin Docker, con PHP 8.5 y Composer 2: `composer install` y `composer check`.

| Comando | Qué hace |
|---|---|
| `composer check` | Ejecuta estilo, análisis y pruebas |
| `composer lint` / `composer lint:fix` | Comprueba o corrige el estilo |
| `composer analyse` | Ejecuta el análisis estático |
| `composer test` | Ejecuta las pruebas |

Las pruebas no leen tu archivo `.env` ni las variables de tu terminal y, por ahora, usan SQLite en memoria. No sustituyen la validación con MariaDB.

El código se organiza por módulos. Consulta sus reglas en [app/Modules](app/Modules/README.md).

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
