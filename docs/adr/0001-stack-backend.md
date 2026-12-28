# 0001. Stack y versiones del backend

- **Estado:** Aceptado
- **Fecha:** 2026-12-28
- **Issue:** #8

## Contexto

La propuesta inicial era Laravel 13 con PHP 8.4, MariaDB, Redis y Horizon, sin versiones exactas. Antes de crear el proyecto hay que elegir versiones con soporte vigente y compatibles entre sí.

Dos datos cambian la propuesta:

- El soporte activo de PHP 8.4 termina el 2026-12-31. Después solo recibirá correcciones de seguridad.
- Laravel 13 admite PHP 8.3 a 8.6, por lo que no obliga a usar 8.4.

## Decisión

### Plataforma

| Componente | Versión | Soporte |
|---|---|---|
| PHP | 8.5.14 | Activo hasta 2027-12-31; seguridad hasta 2029-12-31 |
| Laravel | 13.49.0 | Correcciones hasta el T3 de 2027; seguridad hasta 2028-03-17 |
| MariaDB | 12.3.4 (LTS) | Hasta 2029-06-12 |
| Redis | 8.12.2 | Rama estable actual |
| PhpRedis | 6.4.0 | Versión estable actual |
| nginx | 1.30.9 | Rama estable |
| Composer | 2.11.4 | Rama actual |

### Paquetes

| Paquete | Versión | Uso |
|---|---|---|
| laravel/sanctum | 4.5.0 | Sesión de la SPA y, en S6, tokens de servicio |
| laravel/horizon | 5.52.0 | Colas sobre Redis |
| pestphp/pest | 5.5.0 | Tests, incluidas reglas de arquitectura |
| pestphp/pest-plugin-laravel | 5.0.1 | Integración de Pest con Laravel |
| larastan/larastan | 3.16.0 | Análisis estático, nivel inicial 8 |
| laravel/pint | 1.33.0 | Estilo de código |

### Imágenes

- `php:8.5.14-fpm-trixie`, base única para API, worker y scheduler.
- `mariadb:12.3.4-noble`, `redis:8.12.2-trixie` y `nginx:1.30.9`.
- No se usa la etiqueta `latest`. En producción, las imágenes se fijarán también por digest.

### Reglas

- `composer.lock` se versiona y `config.platform.php` se fija en la versión de la imagen.
- Se usa la extensión PhpRedis, que es la opción recomendada por Laravel.
- Las actualizaciones de parche se aplican de forma periódica mediante PR. Un cambio de versión mayor de esta tabla requiere un ADR nuevo.
- Las reglas de arquitectura de Pest vigilarán los límites entre módulos, sin añadir otra herramienta.

## Alternativas consideradas

- **PHP 8.4:** compatible, pero sale del soporte activo tres días después de esta decisión.
- **PHP 8.6:** compatible con Laravel 13, pero se publicó en noviembre de 2026. Se prefiere una rama con un año de uso.
- **MariaDB 11.8 LTS:** válida, con un año menos de soporte que 12.3. Las ramas 13.x son de soporte corto.
- **Valkey:** tiene ciclos de soporte más largos y licencia BSD. Se descarta por ahora porque la documentación de Horizon exige Redis y no menciona Valkey. Se puede reconsiderar.
- **PHPUnit sin Pest:** es la opción del esqueleto de Laravel. Pest se apoya en PHPUnit y añade reglas de arquitectura, útiles en un monolito modular.
- **Deptrac:** cubre límites de módulos con más detalle, pero duplica lo que Pest ofrece para esta etapa.

## Consecuencias

- Todas las versiones con ciclo de soporte publicado reciben correcciones de seguridad al menos hasta marzo de 2028. El límite lo marca Laravel.
- Laravel publica una versión mayor al año: conviene planificar la actualización a la 14 durante 2027.
- Las ramas menores de Redis 8 tienen soporte corto, por lo que habrá que actualizarlas con frecuencia.
- Pest fija su propia versión de PHPUnit, así que PHPUnit no se declara directamente.

## Verificación

Se instaló el conjunto en un proyecto desechable, fuera del repositorio:

| Comprobación | Resultado |
|---|---|
| Resolución de dependencias para PHP 8.5.14 | Correcta |
| Requisitos de plataforma | Correctos |
| `composer audit` | Sin avisos |
| Tests con Pest, incluida una regla de arquitectura | 4 superados |
| Larastan nivel 8 | Sin errores |
| Rutas de Sanctum y Horizon registradas | Correcto |

La ejecución se hizo con PHP 8.5.4 local. **No se comprobó** la conexión real con MariaDB y Redis, la construcción de las imágenes ni la extensión PhpRedis en PHP 8.5.14.

La aceptación cubre las ramas elegidas. Las versiones exactas de esos componentes quedan sujetas a su ejecución real en #11 y no se consideran validadas hasta entonces. Si alguna falla, se ajustará el parche y se registrará aquí el resultado.

## Referencias

- [Política de soporte de Laravel](https://laravel.com/docs/13.x/releases#support-policy)
- [Bases de datos compatibles con Laravel](https://laravel.com/docs/13.x/database#introduction)
- [Redis en Laravel](https://laravel.com/docs/13.x/redis) y [Horizon](https://laravel.com/docs/13.x/horizon)
- [Versiones de PHP con soporte](https://www.php.net/supported-versions.php)
- [Versiones de MariaDB](https://mariadb.org/about/#maintenance-policy)
- [Versiones de Redis](https://redis.io/docs/latest/operate/oss_and_stack/install/)
- Metadatos de los paquetes en [Packagist](https://packagist.org/) e imágenes en [Docker Hub](https://hub.docker.com/), consultados el 2026-12-28
