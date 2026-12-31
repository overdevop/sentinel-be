#!/usr/bin/env bash
# Actualiza una instalación del Sprint 0A con datos y con sus contenedores en marcha, y comprueba que:
#   - la API, el worker y el scheduler anteriores nunca pueden leer la credencial de migraciones;
#   - los datos no cambian;
#   - la cuenta root que era accesible por la red deja de existir.
#
# Uso: tests/upgrade/from-sprint-0a.sh [commit]. Sin argumento, prueba el commit actual.
# Todo es desechable: usa una copia temporal y otro proyecto de Docker, y al terminar elimina solo eso.
set -euo pipefail
cd "$(dirname "$0")/../.."

repository="$PWD"
target="$(git rev-parse "${1:-HEAD}")"
previous=0f6d5645a7139765bce13ebb0dc504521a270c1e # Último commit con una sola cuenta de base de datos.
services=(api worker scheduler)

work="$(mktemp -d)"
installation="$work/sentinel-be"
export COMPOSE_PROJECT_NAME=sentinel-actualizacion APP_PORT="${UPGRADE_PORT:-18090}"

ok() { echo "ok    $1"; }
fail() { echo "FALLA $1" >&2; exit 1; }
equal() { if [ "$2" = "$3" ]; then ok "$1"; else fail "$1: se esperaba '$3' y se obtuvo '$2'"; fi; }

clean() {
  jobs -p | xargs kill 2>/dev/null || true
  if [ -f "$installation/compose.yaml" ]; then (cd "$installation" && docker compose down --volumes --remove-orphans >/dev/null 2>&1) || true; fi
  rm -rf "${work:?}"
}
trap clean EXIT

# Otra imagen, para no reemplazar la de desarrollo.
image() {
  printf 'services:\n' >"$work/image.yaml"
  for service in "$@"; do printf '  %s:\n    image: sentinel-api:actualizacion\n' "$service" >>"$work/image.yaml"; done
}
export COMPOSE_FILE="compose.yaml:$work/image.yaml"

setup() { bin/setup >"$work/setup.log" 2>&1 || { tail -n 40 "$work/setup.log" >&2; fail 'bin/setup'; }; }
# Compara las columnas anteriores: una migración puede añadir otras sin cambiar los datos.
tables=(users organizations memberships platform_administrators audit_entries)
query() { docker compose exec -T db sh -c 'exec mariadb -N "$MARIADB_DATABASE" -e "$1"' _ "$1"; }
query_before() { docker compose exec -T db sh -c 'MYSQL_PWD="$MARIADB_PASSWORD" exec mariadb -N -u"$MARIADB_USER" "$MARIADB_DATABASE" -e "$1"' _ "$1"; }
data() { for i in "${!tables[@]}"; do echo "${tables[$i]} $("$1" "select ${columns[$i]} from ${tables[$i]} order by 1" | cksum)"; done; }

git clone --quiet --no-checkout "$repository" "$installation"
cd "$installation"
git checkout --quiet "$previous"
image "${services[@]}"
setup
docker compose exec -T api php artisan db:seed >/dev/null
printf 'frase ficticia de prueba' | docker compose exec -T api php artisan sentinel:create-platform-admin \
  --name=Demo --email=plataforma@example.com --password-file=- --no-interaction >/dev/null
columns=()
for table in "${tables[@]}"; do
  columns+=("$(query_before "select group_concat(column_name order by ordinal_position) from information_schema.columns where table_schema = database() and table_name = '$table'")")
done
before="$(data query_before)"
[ "$(query_before 'select count(*) > 0 from users')" = 1 ] || fail 'no hay datos que comparar'
root_password="$(docker compose logs --no-log-prefix db | sed -n 's/.*GENERATED ROOT PASSWORD: //p' | tail -1)"
volume="$(docker volume ls -q --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" --filter label=com.docker.compose.volume=db)"

# Se conecta por la red, desde otro contenedor.
remote_root() {
  docker run --rm --network "${COMPOSE_PROJECT_NAME}_internal" --env MYSQL_PWD="$root_password" mariadb:12.3.4-noble \
    mariadb -N -h db -uroot -e 'select 1' 2>&1
}
equal 'antes, root entra por la red con la contraseña de los registros' "$(remote_root)" 1

# Cada contenedor anterior guarda todo archivo nuevo y toda variable que pueda leer mientras exista.
for service in "${services[@]}"; do
  container="$(docker compose ps -q "$service")"
  docker exec "$container" sh -c 'touch /tmp/marca; sleep 1; echo listo
    while :; do
      touch /tmp/siguiente
      find /app /run /tmp /home -newer /tmp/marca -type f ! -path "*/vendor/*" ! -path "*/.git/*" -exec cat {} + 2>/dev/null
      cat /proc/[0-9]*/environ 2>/dev/null
      mv /tmp/siguiente /tmp/marca
    done' >"$work/$service.leido" 2>/dev/null &
done
for service in "${services[@]}"; do
  for _ in $(seq 50); do grep -aq listo "$work/$service.leido" && break; sleep 0.1; done
  grep -aq listo "$work/$service.leido" || fail "no se pudo observar $service"
done

git checkout --quiet "$target"
# Control: la observación detecta un archivo escrito durante la actualización.
printf 'centinela-de-control' >.control
image "${services[@]}" migrate
upgraded_at="$(date -u +%Y-%m-%dT%H:%M:%S)"
setup
rm .control
ok 'la instalación se actualiza con los contenedores anteriores en marcha'

credential="$(docker compose exec -T db sh -c 'cat /run/sentinel-migrations/password 2>/dev/null || printf %s "$DB_MIGRATIONS_PASSWORD"')"
[ "${#credential}" -ge 32 ] || fail 'no se pudo obtener la credencial de migraciones'
for service in "${services[@]}"; do
  grep -aq centinela-de-control "$work/$service.leido" || fail "la observación de $service no funcionó"
  if grep -aqF "$credential" "$work/$service.leido"; then fail "el $service anterior pudo leer la credencial de migraciones"; fi
  ok "el $service anterior nunca pudo leer la credencial de migraciones"
  started="$(docker inspect --format '{{.State.StartedAt}}' "$(docker compose ps -q "$service")")"
  [[ "$started" > "$upgraded_at" ]] || fail "$service sigue ejecutando el código anterior"
  readable="$(docker compose exec -T "$service" sh -c 'grep -rlsF "$1" /app /run /tmp /proc/self/environ /proc/1/environ --exclude-dir=vendor --exclude-dir=.git | head -1' _ "$credential")"
  equal "el $service actualizado se reinició y tampoco puede leerla" "$readable" ''
done
if grep -rqF "$credential" . --exclude-dir=vendor; then fail 'la credencial está en la carpeta del proyecto'; fi
ok 'la credencial no está en la carpeta del proyecto'
if docker compose logs 2>&1 | grep -qF "$credential"; then fail 'la credencial aparece en los registros'; fi
ok 'la credencial no aparece en los registros'

equal 'los datos no cambian' "$(data query)" "$before"
equal 'las cuentas con contraseña figuran como activadas' "$(query 'select count(*) from users where (password is null) <> (activated_at is null)')" 0
equal 'se conserva el mismo volumen' "$(docker volume ls -q --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" --filter label=com.docker.compose.volume=db)" "$volume"
equal 'root ya no existe fuera del contenedor' "$(docker compose exec -T db mariadb -N -e 'select count(*) from mysql.global_priv where user = "root" and host <> "localhost"')" 0
[[ "$(remote_root)" == *'Access denied'* ]] && ok 'después, root no entra por la red' || fail 'root todavía entra por la red'
