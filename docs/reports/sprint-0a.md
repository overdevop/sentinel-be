# Informe de cierre del Sprint 0A

Validación realizada el 2026-12-30 sobre `main` de ambos repositorios: `sentinel-be` en `9dff9b7` y `sentinel-fe` en `52b20e5`.

## Recomendación

| Decisión | Recomendación |
|---|---|
| Iniciar el Sprint 0B | **Go**: los objetivos del Sprint 0A se cumplen y no hay fallos conocidos que lo impidan |
| Usar SENTINEL con información real | **No-Go**, hasta cumplir los dos requisitos obligatorios |

Requisitos obligatorios antes de usar información real:

1. Separar los privilegios de base de datos de las migraciones y de la aplicación (#97).
2. Documentar y probar la recuperación del administrador de plataforma (#22).

La decisión final corresponde al propietario del proyecto.

## Objetivos

| Objetivo | Estado | Evidencia |
|---|---|---|
| Stack y decisiones de arquitectura | Cumplido | ADR 0001 a 0005 del backend y ADR 0001 del frontend |
| Entorno local reproducible | Cumplido | Instalación desde clones nuevos y workflow Entorno |
| Integración continua | Cumplido | Check Calidad obligatorio en ambos repositorios |
| Contrato de API compartido | Cumplido | OpenAPI, fixtures y tipos generados |
| Inicio y cierre de sesión | Cumplido | Recorrido en navegador |
| Organizaciones, membresías y permisos | Cumplido | Pruebas de autorización y suite de aislamiento |
| Primer administrador seguro | Cumplido | `sentinel:create-platform-admin` |
| Auditoría mínima | Cumplido | Inicio, cierre e intento fallido de sesión, y creación del administrador |
| `/health` y `/me` | Cumplido | Pruebas de contrato |
| Layout y selector de organización | Cumplido | Recorrido en navegador |

## Issues

| Repositorio | Completados | Pendientes |
|---|---|---|
| sentinel-be | 21 | 1: #70 |
| sentinel-fe | 9 | Ninguno |
| **Total** | **30 (93 Story Points)** | **1 (2 Story Points)** |

- **Completados en sentinel-be:** #8 a #19, #21, #55 a #58, #61, #62, #69 y #92.
- **Completados en sentinel-fe:** #1 a #8 y #29.
- **#70:** esta validación. Solo faltan la revisión de este informe y la aprobación del propietario.

## Pruebas

| Comprobación | Resultado |
|---|---|
| Pruebas del backend con SQLite | 602 aprobadas |
| Pruebas del backend con MariaDB y Redis | 564 aprobadas |
| Pruebas del frontend | 71 aprobadas |
| Estilo, análisis estático, lint y tipos | Sin errores |
| CI de `main` en ambos repositorios | En verde |
| `bin/check-environment` | 25 de 25 |
| Recorrido en navegador con la API real | 27 de 27 |
| [Guía de demo](../guides/demo.md) | Todos sus pasos comprobados |
| `composer audit` y `npm audit --omit=dev` | Sin vulnerabilidades conocidas |
| Búsqueda de credenciales en el historial de Git | Ninguna encontrada |

Los totales del backend incluyen las 5 pruebas de contrato que se añaden con este informe. Sin ellas, `main` aprueba 597 y 559.

### Recorrido en navegador

Con Chromium en macOS, sobre una instalación nueva y con los datos de `db:seed`:

- **Sesión:** vuelve a la ruta solicitada, usa el mismo error exista o no la cuenta, y avisa si la sesión venció.
- **Cierre:** el botón atrás no muestra la página privada y la cookie anterior deja de servir.
- **Organización:** solo muestra las propias, cambia sin dejar datos de la anterior y descarta una selección inválida.
- **Desactivación:** retirar el usuario, la organización o la membresía corta el acceso de una sesión abierta en la siguiente solicitud.
- **Fallos:** informa si el servicio no está disponible y permite reintentar. Muestra el límite de intentos.
- **Navegador:** no guarda tokens, y todas las solicitudes van al mismo origen.

### Lo que no se probó

- Firefox, Safari y lectores de pantalla.
- El entorno Docker del frontend en Linux o Windows. El del backend se prueba en Linux en cada cambio de infraestructura.
- Un endpoint real con datos de una organización: el Sprint 0A no incluye ninguno. El aislamiento se comprueba con endpoints ficticios, y la respuesta de la interfaz al 403 de organización, con respuestas simuladas.
- Rendimiento, carga y despliegue en producción.

El recorrido en navegador se ejecutó con un script que no forma parte de los repositorios. Las pruebas E2E permanentes corresponden al Sprint 0B.

## Riesgos y deuda técnica

| Riesgo | Efecto | Seguimiento | ¿Bloquea? |
|---|---|---|---|
| La aplicación usa la misma cuenta de base de datos que las migraciones | Una vulnerabilidad que permitiera ejecutar SQL podría vaciar la auditoría | #97 | Datos reales |
| No está documentada ni probada la recuperación del administrador de plataforma | Se podría perder la administración | #22 | Datos reales |
| Todavía no existe la asignación de proyectos | No se pueden aislar datos por proyecto | #74 | Importar repositorios |
| La suite no cubre agregados, permisos sensibles, jobs ni exportaciones | Una fuga en ellos no se detectaría automáticamente | Pruebas propias al implementar cada uno | No |
| Las alertas de Dependabot están desactivadas en ambos repositorios | Una vulnerabilidad nueva en una dependencia puede pasar inadvertida | Sin issue. Se recomienda activarlas | No |
| `main` no exige que la rama esté actualizada antes de fusionar | Dos cambios válidos por separado podrían fallar juntos. CI se ejecuta también después de fusionar | Sin issue. Decisión del propietario | No |
| Accesibilidad comprobada solo de forma parcial | Pueden existir barreras no detectadas | sentinel-fe#25 | No |

## Instalación reproducible

Requisitos: Git y Docker con Compose. El puerto 8080 debe estar libre.

```bash
git clone https://github.com/overdevop/sentinel-be.git
git clone https://github.com/overdevop/sentinel-fe.git

cd sentinel-be
bin/setup
bin/check-environment

cd ../sentinel-fe
docker compose up -d --wait
```

La aplicación queda en `http://localhost:8080`. Con las imágenes base ya descargadas, la instalación completa tardó alrededor de un minuto.

Para comprobarla con datos ficticios, desde `sentinel-be`:

```bash
docker compose exec api php artisan db:seed
```

Inicia sesión como `ambas@example.com`, con la contraseña que muestra el comando. La [guía de demo](../guides/demo.md) explica el recorrido completo.

Para ejecutar las pruebas:

```bash
# En sentinel-be
docker compose exec api composer check

# En sentinel-fe
docker compose exec frontend npm run check
```

Las pruebas con MariaDB y Redis se explican en el [README](../../README.md#desarrollo).

Para eliminar la instalación **y sus datos**, ejecuta `docker compose down --volumes` en `sentinel-fe` y después en `sentinel-be`.

## Siguiente paso

El Sprint 0B no se inicia sin la aprobación del propietario. Al aprobarlo y fusionar este informe, se cierra #70 y termina el Sprint 0A.
