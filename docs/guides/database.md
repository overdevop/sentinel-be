# Cuentas y permisos de MariaDB

SENTINEL usa dos cuentas, para que una vulnerabilidad en la aplicación no permita vaciar la auditoría ni cambiar la estructura de la base.

| Cuenta | Quién la usa | Permisos |
|---|---|---|
| Aplicación (`DB_USERNAME`) | API, worker y scheduler | Los declarados para cada tabla en [`config/database.php`](../../config/database.php). En `audit_entries`, solo leer y añadir |
| Migraciones (`DB_MIGRATIONS_USERNAME`) | Solo el servicio `migrate`, mientras se ejecuta | Todos, limitados a la base de SENTINEL, y concederlos a la aplicación |

- **La aplicación no recibe la credencial de migraciones.** Está en `.secrets/db.env`, que Git ignora y sus contenedores no pueden leer.
- **Los permisos se conceden tabla por tabla,** después de cada migración. Una tabla sin permisos declarados no es accesible y detiene la instalación.
- **La auditoría tiene dos protecciones:** los permisos y los triggers, que rechazan modificaciones y eliminaciones de cualquier cuenta. La cuenta de migraciones sí podría eliminar los triggers, por lo que su credencial debe quedar restringida a quien despliega.

## Actualizar una instalación existente

Las instalaciones anteriores usaban una sola cuenta con todos los permisos. La actualización **conserva los datos**: no elimines el volumen de la base.

1. Haz un respaldo. Sustituye `ruta/segura`: el archivo contiene toda la información.

   ```bash
   (umask 077; docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb-dump --single-transaction --triggers -u"$MARIADB_USER" "$MARIADB_DATABASE"' > ruta/segura/sentinel.sql)
   ```

2. Obtén la versión nueva y ejecuta:

   ```bash
   bin/setup
   ```

   Crea la cuenta de migraciones, retira a la aplicación el acceso completo y le concede solo los permisos declarados. La aplicación no está disponible mientras se recrea MariaDB.

3. Comprueba el resultado:

   ```bash
   bin/check-environment
   ```

   Reinicia los contenedores, sin borrar datos.

Si actualizas el código y ejecutas `docker compose up` sin pasar por `bin/setup`, Docker avisa que falta `.secrets/db.env` y no inicia nada.

Para volver a la versión anterior hay que restaurar también los permisos: con esa versión, la cuenta de la aplicación no puede aplicar migraciones. Conserva el respaldo hasta confirmar que todo funciona.

## Cambiar una contraseña

Edita `DB_PASSWORD` en `.env` o `DB_MIGRATIONS_PASSWORD` en `.secrets/db.env` y ejecuta `bin/setup`. MariaDB aplica las contraseñas de esos archivos en cada arranque.

## Otros despliegues

Con un MariaDB administrado fuera de Docker, crea las cuentas con un usuario administrador. En `GRANT`, un guion bajo en el nombre de la base se escribe `\_`.

```sql
CREATE USER 'sentinel_migrations'@'%' IDENTIFIED BY '…';
GRANT ALL PRIVILEGES ON `sentinel`.* TO 'sentinel_migrations'@'%' WITH GRANT OPTION;
CREATE USER 'sentinel'@'%' IDENTIFIED BY '…';
```

Limita `%` a las direcciones que correspondan. Después de cada versión, con ambas credenciales disponibles solo en ese proceso:

```bash
php artisan migrate --database=migrations --force
php artisan sentinel:sync-database-privileges
```

El segundo comando falla si la cuenta de la aplicación conserva cualquier otro permiso. No definas `DB_MIGRATIONS_PASSWORD` en la API, el worker ni el scheduler.
