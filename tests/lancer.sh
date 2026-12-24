#!/usr/bin/env bash
# Base de test jetable (MADAR_DSN, MADAR_DB_USER, MADAR_DB_PASSWORD), serveur PHP local, essais API puis parcours navigateur.
set -euo pipefail
cd "$(dirname "$0")/.."
: "${MADAR_DSN:?base de test VIDE requise}"
export MADAR_URL=http://127.0.0.1:8765
export JAWLA_ADMIN_KEY=cle-de-test-publique-ne-pas-utiliser-0000 MADAR_JAWLA_ADMIN_HTTP=1 MADAR_DATA_DIR="$(mktemp -d)" MADAR_BASE_URL=$MADAR_URL
php -S 127.0.0.1:8765 -t web tests/routeur.php >/dev/null 2>&1 &
serveur=$!
trap 'kill $serveur' EXIT
sleep 1
php tests/api.php
node outils/generer-kb.js --verifier
node tests/parcours.js
node tests/terrain.js
