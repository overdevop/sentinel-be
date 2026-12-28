# SENTINEL — Backend

**DevOps Intelligence & Observability** · un proyecto open source de [overdevop](https://github.com/overdevop)

API backend de SENTINEL, una plataforma independiente para monitorear repositorios, pull requests, code reviews, pipelines, despliegues y actividad de ingeniería.

> [!NOTE]
> **Estado: preparación.** Este repositorio contiene solo la documentación y la configuración inicial. Todavía no hay código funcional ni versiones publicadas.

## Alcance previsto

El backend será responsable de:

- Integrarse con proveedores de repositorios, comenzando por **Bitbucket**.
- Recopilar y normalizar datos de repositorios, pull requests, code reviews, pipelines y despliegues.
- Calcular métricas de actividad y entrega.
- Exponer una API para el [frontend de SENTINEL](https://github.com/overdevop/sentinel-fe).
- Ofrecer una base preparada para una futura integración con **Cortex IA**.

El alcance puede cambiar durante el diseño.

## Stack previsto

| Componente | Tecnología |
|---|---|
| Framework | Laravel |
| Lenguaje | PHP |
| Base de datos | MariaDB |
| Caché y colas | Redis |
| Contenedores | Docker |

Las versiones se definirán al iniciar el desarrollo.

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
