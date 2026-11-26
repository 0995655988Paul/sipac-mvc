#!/bin/sh
set -eu

: "${SIPAC_BASE_URL:?Configura la dirección HTTPS de SIPAC}"
: "${SIPAC_DATABASE_URL:=${DATABASE_URL_UNPOOLED:-${DATABASE_URL:-}}}"
: "${SIPAC_DATABASE_URL:?Configura una conexión PostgreSQL directa y persistente}"
export SIPAC_DATABASE_URL

SIPAC_WRITABLE_PATH="${SIPAC_WRITABLE_PATH:-/tmp/sipac}"
export SIPAC_WRITABLE_PATH
case "$SIPAC_WRITABLE_PATH" in
    /?*) ;;
    *) printf '%s\n' 'SIPAC_WRITABLE_PATH debe ser una carpeta absoluta distinta de /' >&2; exit 1 ;;
esac
for CARPETA in cache logs session uploads debugbar; do
    mkdir -p "$SIPAC_WRITABLE_PATH/$CARPETA"
done

# Permite ejecutar migraciones por separado; nunca las ejecuta al iniciar la web.
exec "$@"
