#!/usr/bin/env bash
# Inicia MariaDB y define sus cuentas en cada arranque, también si la base ya existía. No toca los datos.
#
# - Migraciones: modifica la estructura y concede permisos, solo en la base de SENTINEL.
# - Aplicación: no recibe permisos aquí. Los concede sentinel:sync-database-privileges, tabla por tabla.
# - root: solo desde dentro de este contenedor.
set -euo pipefail

random() { od -An -N24 -tx1 /dev/urandom | tr -d ' \n'; }

name() {
  if ! [[ "$2" =~ ^[A-Za-z0-9_-]+$ ]]; then
    echo "$1 solo admite letras, números, guiones y guiones bajos." >&2
    exit 1
  fi
}

quoted() {
  if [ -z "$2" ] || [[ "$2" == *$'\n'* ]]; then
    echo "$1 está vacía o tiene varias líneas." >&2
    exit 1
  fi
  local value="${2//\\/\\\\}"
  printf "'%s'" "${value//\'/\'\'}"
}

name MARIADB_DATABASE "${MARIADB_DATABASE:-}"
name DB_USERNAME "${DB_USERNAME:-}"
name DB_MIGRATIONS_USERNAME "${DB_MIGRATIONS_USERNAME:-}"
if [ "$DB_USERNAME" = "$DB_MIGRATIONS_USERNAME" ]; then
  echo 'La aplicación y las migraciones deben usar cuentas distintas.' >&2
  exit 1
fi
app_password="$(quoted DB_PASSWORD "${DB_PASSWORD:-}")"

# La contraseña de migraciones se genera en cada arranque y solo existe en un volumen que montan la base y el servicio
# migrate. Nunca pasa por la carpeta del proyecto, que los demás contenedores pueden leer.
if [ -z "${DB_MIGRATIONS_PASSWORD:-}" ]; then
  credential=/run/sentinel-migrations
  if ! mountpoint -q "$credential"; then
    echo "Falta el volumen $credential." >&2
    exit 1
  fi
  DB_MIGRATIONS_PASSWORD="$(random)"
  printf '%s' "$DB_MIGRATIONS_PASSWORD" >"$credential/.password"
  # El servicio migrate la lee con el usuario del equipo. Se reemplaza de una vez, para que no se lea a medias.
  chmod 444 "$credential/.password"
  mv -f "$credential/.password" "$credential/password"
fi
migrations_password="$(quoted DB_MIGRATIONS_PASSWORD "$DB_MIGRATIONS_PASSWORD")"

app="'$DB_USERNAME'@'%'"
migrations="'$DB_MIGRATIONS_USERNAME'@'%'"
# En GRANT, un guion bajo equivale a cualquier carácter.
database="\`${MARIADB_DATABASE//_/\\_}\`.*"

accounts=/run/sentinel-accounts.sql
umask 077
# El REVOKE retira el acceso completo que tenía la aplicación en instalaciones anteriores. Falla si no hay nada
# que retirar: por eso se concede antes. Conserva los permisos de cada tabla.
#
# Esas instalaciones también tenían una cuenta root accesible por la red, con la contraseña escrita en los registros.
# Aquí se elimina, y la local deja de tener contraseña: solo la usa root desde dentro de este contenedor.
# Se omite en el servidor temporal, sin red, con el que la imagen crea una base nueva: todavía necesita esa cuenta.
cat >"$accounts" <<SQL
CREATE USER IF NOT EXISTS $migrations;
ALTER USER $migrations IDENTIFIED BY $migrations_password;
GRANT ALL PRIVILEGES ON $database TO $migrations WITH GRANT OPTION;
CREATE USER IF NOT EXISTS $app;
ALTER USER $app IDENTIFIED BY $app_password;
GRANT SELECT ON $database TO $app WITH GRANT OPTION;
REVOKE ALL PRIVILEGES ON $database FROM $app;
REVOKE GRANT OPTION ON $database FROM $app;
DROP USER IF EXISTS 'root'@'%';
EXECUTE IMMEDIATE IF(@@skip_networking, 'DO 0', "ALTER USER 'root'@'localhost' IDENTIFIED VIA unix_socket");
SQL
chown mysql "$accounts"

# La imagen la exige para crear la base. Deja de servir en cuanto MariaDB arranca.
MARIADB_ROOT_PASSWORD="$(random)"
export MARIADB_ROOT_PASSWORD MARIADB_ROOT_HOST=localhost

exec env -u DB_PASSWORD -u DB_MIGRATIONS_PASSWORD docker-entrypoint.sh mariadbd --init-file="$accounts" "$@"
