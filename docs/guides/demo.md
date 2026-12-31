# Demo funcional del Sprint 0A

Recorrido de unos 10 minutos por lo que SENTINEL hace hoy: acceso, organizaciones, retiro del acceso y auditoría. Usa solo datos ficticios.

> [!NOTE]
> SENTINEL todavía no se conecta a Bitbucket ni muestra repositorios, pull requests o pipelines. La administración de usuarios desde la interfaz corresponde al Sprint 0B, por lo que aquí algunos cambios se hacen desde la terminal.

## Preparación

Necesitas Git, Docker con Compose y el puerto 8080 libre. Usa una instalación nueva, sin información real.

```bash
git clone https://github.com/overdevop/sentinel-be.git
git clone https://github.com/overdevop/sentinel-fe.git
cd sentinel-be
bin/setup
(cd ../sentinel-fe && docker compose up -d --wait)
```

Ejecuta el resto de los comandos desde `sentinel-be`. Crea los datos ficticios y copia la contraseña que aparece, común a todas las cuentas:

```bash
docker compose exec api php artisan db:seed
```

| Cuenta | Para mostrar |
|---|---|
| `ambas@example.com` | Una persona con dos organizaciones |
| `desarrollo.norte@example.com` | Una persona con una organización |
| `membresia.inactiva@example.com` | Una persona sin acceso a ninguna organización |

## Recorrido

### 1. Inicio de sesión

1. Abre `http://localhost:8080/una/ruta`. Se pide iniciar sesión.
2. Escribe `ambas@example.com` con una contraseña incorrecta. El mensaje no indica si la cuenta existe.
3. Usa la contraseña correcta. Vuelves a la dirección solicitada, que muestra **Página no encontrada** porque no existe.
4. Selecciona **Volver al inicio**.

### 2. Cambio de organización

1. En el menú lateral, elige la otra organización y selecciona **Cambiar**. El contenido indica la nueva.
2. Recarga la página. Se conserva la elección.

### 3. Cierre de sesión

1. Selecciona **Cerrar sesión**.
2. Usa el botón atrás del navegador. No aparece la página privada.

### 4. Persona sin organización

Inicia sesión como `membresia.inactiva@example.com`. La página explica que no hay una membresía activa y qué hacer. Cierra la sesión.

### 5. Retiro del acceso con la sesión abierta

1. Inicia sesión como `desarrollo.norte@example.com` y deja la página abierta.
2. Desactiva la cuenta desde la terminal:

   ```bash
   docker compose exec api php artisan tinker --execute '$u = App\Modules\Identity\Models\User::where("email", "desarrollo.norte@example.com")->sole(); $u->status = App\Modules\Identity\Models\Status::Inactive; $u->save();'
   ```

3. Recarga la página. Se pide iniciar sesión, y la cuenta ya no puede entrar.

### 6. Servicio no disponible

1. Inicia sesión como `ambas@example.com` y detén Redis:

   ```bash
   docker compose stop redis
   ```

2. Recarga la página. Informa que SENTINEL no está disponible, sin tratarlo como una sesión cerrada.
3. Inicia Redis y selecciona **Reintentar**. La sesión continúa:

   ```bash
   docker compose up -d --wait redis
   ```

### 7. Auditoría

Muestra los últimos eventos. No contienen correos ni contraseñas:

```bash
docker compose exec api php artisan tinker --execute 'echo DB::table("audit_entries")->latest("id")->limit(10)->get()->toJson(JSON_PRETTY_PRINT);'
```

### 8. Primer administrador

Crea el administrador de plataforma. El comando pide los datos y no muestra la contraseña, que debe tener entre 15 y 128 caracteres. Usa un correo ficticio, como `plataforma@example.com`:

```bash
docker compose exec api php artisan sentinel:create-platform-admin
```

1. Inicia sesión con esa cuenta. La página explica que administrar la plataforma no da acceso a los datos de las organizaciones.
2. Ejecuta el comando otra vez. Se niega, porque ya existe un administrador.

## Repetir o terminar

Para restaurar las cuentas ficticias, ejecuta `db:seed` de nuevo. La contraseña cambia.

Si aparece el aviso de demasiados intentos, espera un minuto.

Para terminar y **borrar todos los datos** de esta instalación:

```bash
(cd ../sentinel-fe && docker compose down --volumes)
docker compose down --volumes
```
