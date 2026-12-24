#!/usr/bin/env bash
# Base de test jetable (MADAR_DSN, MADAR_DB_USER, MADAR_DB_PASSWORD), serveur PHP local, essais API puis parcours navigateur.
set -euo pipefail
cd "$(dirname "$0")/.."
: "${MADAR_DSN:?base de test VIDE requise}"
export MADAR_URL=http://127.0.0.1:8765
php -S 127.0.0.1:8765 -t web >/dev/null 2>&1 &
serveur=$!
trap 'kill $serveur' EXIT
sleep 1
php tests/api.php
node tests/parcours.js
node tests/terrain.js
