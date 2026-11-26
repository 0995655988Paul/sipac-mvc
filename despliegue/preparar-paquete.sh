#!/usr/bin/env bash
set -euo pipefail

PROYECTO="$(cd "$(dirname "$0")/.." && pwd)"
TEMPORAL="$(mktemp -d)"
trap 'rm -rf "$TEMPORAL"' EXIT
DESTINO="$TEMPORAL/sipac-mvc"
mkdir -p "$DESTINO" "$PROYECTO/build"

# Solo código y dependencias: excluye datos, sesiones y credenciales locales.
cp -R "$PROYECTO/app" "$PROYECTO/public" "$PROYECTO/despliegue" "$DESTINO/"
for ARCHIVO in composer.json composer.lock spark LICENSE README.md .env.production.example; do
    cp "$PROYECTO/$ARCHIVO" "$DESTINO/"
done
for CARPETA in cache logs session uploads debugbar; do
    mkdir -p "$DESTINO/writable/$CARPETA"
done

# Reutiliza las dependencias descargadas sin modificar el vendor local.
if [ -d "$PROYECTO/vendor" ]; then
    cp -R "$PROYECTO/vendor" "$DESTINO/vendor"
fi
composer install --working-dir="$DESTINO" --no-dev --prefer-dist --no-interaction --no-scripts --no-plugins --optimize-autoloader

(cd "$TEMPORAL" && zip -qr paquete.zip sipac-mvc)
mv "$TEMPORAL/paquete.zip" "$PROYECTO/build/sipac-produccion.zip"
printf 'Paquete preparado: %s\n' "$PROYECTO/build/sipac-produccion.zip"
