# 0002. Sesión web con cookie en un mismo origen

- **Estado:** Aceptado
- **Fecha:** 2026-12-28
- **Issue:** #9

## Contexto

SENTINEL es una aplicación web privada: un frontend Angular que consume una API Laravel, en repositorios separados. Guardar tokens en el navegador los expondría ante un XSS. Cortex IA usará credenciales de servicio propias, previstas para S6.

## Decisión

### Sesión

- Se usa Laravel Sanctum en modo SPA, con el guard `web` y cookie de sesión. No se emiten tokens para el navegador.
- La cookie de sesión es `HttpOnly`, `SameSite=Lax` y `Secure` en producción, sin atributo `Domain`.
- La cookie `XSRF-TOKEN` sí es legible por JavaScript: Angular la envía en el encabezado `X-XSRF-TOKEN`.
- El token CSRF se exige en toda escritura. Laravel 13 lo omite de forma predeterminada si `Sec-Fetch-Site` indica el mismo origen, y ese atajo se desactiva para que la regla no dependa del navegador.
- El identificador de sesión se regenera al iniciar sesión y la sesión se invalida al cerrarla.
- Las sesiones se guardan en Redis. Vencen tras 120 minutos de inactividad y, como máximo, a las 12 horas.
- No hay opción "recordarme" en v0.1.0.

### Rutas

| Método | Ruta | Uso |
|---|---|---|
| GET | `/sanctum/csrf-cookie` | Obtiene la cookie CSRF |
| POST | `/auth/login` | Inicia sesión |
| POST | `/auth/logout` | Cierra la sesión |
| GET | `/api/v1/me` | Identidad, membresías y permisos |

Las rutas de sesión usan el prefijo `/auth` porque, en un mismo origen, `/login` es una ruta de Angular y no debe coincidir con la API.

### Mismo origen

Un proxy nginx es la única entrada:

| Ruta | Destino |
|---|---|
| `/api/`, `/auth/`, `/sanctum/` | API |
| Resto | Frontend |

En desarrollo, el proxy publica solo `127.0.0.1:8080`. API (9000), servidor de Angular (4200), MariaDB (3306) y Redis (6379) quedan en la red interna de Docker. `SANCTUM_STATEFUL_DOMAINS` incluye el puerto: `localhost:8080`. No se habilita CORS.

### Contraseñas y límite de intentos

- Entre 15 y 128 caracteres, sin reglas de composición, y se rechazan las que figuren en una lista local de contraseñas comunes.
- Hash con Argon2id. Bcrypt solo considera los primeros 72 bytes.
- Máximo de 5 intentos por minuto por combinación de correo e IP, y 20 por minuto por IP. Al superarlo se responde 429.
- El error es el mismo si el usuario no existe, está inactivo o la contraseña es incorrecta. También se iguala el trabajo de comprobación, para no revelar usuarios por el tiempo de respuesta.

### Respuestas

| Código | Cuándo |
|---|---|
| 401 | No hay sesión válida, o el usuario está desactivado. Reactivarlo no recupera sus sesiones anteriores |
| 419 | Falta el token CSRF o venció. El frontend obtiene uno nuevo y reintenta una sola vez |
| 422 | Datos no válidos, incluidas las credenciales incorrectas |
| 429 | Demasiados intentos |

## Alternativas consideradas

- **Token en `localStorage`:** accesible desde cualquier script inyectado.
- **JWT propio:** añade revocación y rotación sin beneficio para una SPA del mismo producto.
- **Subdominios distintos:** Sanctum lo permite, pero exige CORS con credenciales y una cookie compartida entre subdominios.
- **Laravel Fortify:** cubre más funciones de las necesarias. Se puede reconsiderar al incorporar segundo factor o recuperación de contraseña.

## Consecuencias

- El navegador nunca maneja una credencial reutilizable.
- El entorno local necesita un proxy desde el inicio.
- Un XSS todavía podría actuar mientras la página esté abierta. Se necesita además una política CSP y sanitizar el contenido externo.
- El contrato de API debe incorporar el código 419, que no figuraba en la propuesta.
- Sin correo no hay recuperación de contraseña autónoma en v0.1.0.

## Verificación

Comprobado en un proyecto desechable con Laravel 13.49.0 y Sanctum 4.5.0:

- Una petición sin token CSRF recibe 419.
- `/sanctum/csrf-cookie` entrega `XSRF-TOKEN` legible y la cookie de sesión como `HttpOnly`.
- Bcrypt acepta como iguales dos contraseñas que solo difieren después del byte 72.

El flujo completo a través del proxy se validará en los issues de Docker (#11) y login (#16). Allí se probará también que desactivar un usuario, una organización o una membresía retira el acceso de una sesión ya abierta.

## Referencias

- [Sanctum: autenticación de SPA](https://laravel.com/docs/13.x/sanctum#spa-authentication)
- [Angular: protección XSRF](https://angular.dev/best-practices/security#httpclient-xsrf-csrf-security)
- [OWASP: gestión de sesiones](https://cheatsheetseries.owasp.org/cheatsheets/Session_Management_Cheat_Sheet.html)
- [OWASP: almacenamiento de contraseñas](https://cheatsheetseries.owasp.org/cheatsheets/Password_Storage_Cheat_Sheet.html)
