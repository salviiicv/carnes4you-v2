#!/usr/bin/env bash
# Despliega la última versión de carnes4you en el servidor.
# Uso (desde /opt/stacks/carnes4you):  bash deploy.sh
set -euo pipefail

cd "$(dirname "$0")"

echo "==> Descargando la última versión del código..."
git pull --ff-only

echo "==> Construyendo la imagen (la primera vez tarda varios minutos)..."
docker compose build

echo "==> Arrancando los servicios (las migraciones se ejecutan al arrancar)..."
docker compose up -d

echo "==> Eliminando imágenes antiguas..."
docker image prune -f

echo "==> Estado:"
docker compose ps