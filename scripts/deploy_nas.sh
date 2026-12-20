#!/usr/bin/env bash
# scripts/deploy_nas.sh – installerar artefakten från GitHub Actions på rätt
# platser på NAS:en. Körs av den självbyggda runnern (deploy-runner/).
#
#   /volume1/webapps/receptdb   ← kod (src, bootstrap.php, vendor, …)
#   /volume1/web/ReceptDB       ← endast innehållet i public/
#
# .env på NAS:en RÖRS ALDRIG (exkluderas från rsync och skyddas mot --delete).
# Databasen ReceptDB rörs INTE alls av deployen – migreringar körs manuellt
# via phpMyAdmin (se database_init/readme.txt).
#
# Miljövariabler (valfria, rimliga standardvärden finns):
#   CODE_DIR   kodmappen utanför webroten   (default /volume1/webapps/receptdb)
#   WEB_DIR    webroten                     (default /volume1/web/ReceptDB)
#   HTTP_UID   uid för användaren "http" på NAS:en  (default 1026, kolla: id http)
#   HTTP_GID   gid för användaren "http" på NAS:en  (default 1026)
set -euo pipefail

ARTIFACT_DIR="${1:-artifact}"
CODE_DIR="${CODE_DIR:-/volume1/webapps/receptdb}"
WEB_DIR="${WEB_DIR:-/volume1/web/ReceptDB}"
HTTP_UID="${HTTP_UID:-1026}"
HTTP_GID="${HTTP_GID:-1026}"

# --- Säkerhetsspärrar -------------------------------------------------------

[[ -f "$ARTIFACT_DIR/receptlista.tar.gz" ]] || {
  echo "FEL: artefakten $ARTIFACT_DIR/receptlista.tar.gz saknas." >&2
  exit 1
}
[[ -d "$CODE_DIR" ]] || {
  echo "FEL: kodmappen $CODE_DIR finns inte. Skapa den först – se prepare_NAS_readme.txt." >&2
  exit 1
}
[[ -d "$WEB_DIR" ]] || {
  echo "FEL: webroten $WEB_DIR finns inte. Skapa den först – se prepare_NAS_readme.txt." >&2
  exit 1
}
[[ -f "$CODE_DIR/.env" ]] || {
  echo "VARNING: $CODE_DIR/.env saknas. Appen fungerar inte förrän den skapats"
  echo "(kopiera .env.example och fyll i värden – se manual_install_NAS_readme.txt)."
}

# --- Packa upp ---------------------------------------------------------------

TMP=$(mktemp -d)
trap 'rm -rf "$TMP"' EXIT
tar xzf "$ARTIFACT_DIR/receptlista.tar.gz" -C "$TMP"

# --- Kod utanför webroten ----------------------------------------------------
# --exclude skyddar både mot att skriva över och (tillsammans med --delete)
# mot att radera: .env och vendor/ på NAS:en lämnas orörda av rsync.
rsync -a --delete \
  --exclude='.git' --exclude='.env' --exclude='vendor' \
  --exclude='.phpunit.cache' --exclude='.DS_Store' --exclude='deploy-runner' \
  "$TMP"/ "$CODE_DIR"/

# --- Webroten: endast innehållet i public/ -----------------------------------
rsync -a --delete "$TMP"/public/ "$WEB_DIR"/

# --- Composer-beroenden (vendor/ ingick inte i artefakten) -------------------
cd "$CODE_DIR"
COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --optimize-autoloader --no-interaction

# --- Rättigheter (PHP på NAS:en kör som användaren "http") -------------------
chown -R "$HTTP_UID:$HTTP_GID" "$CODE_DIR" "$WEB_DIR"
chmod -R u+rwX,go+rX "$CODE_DIR" "$WEB_DIR"
# .env innehåller lösenord – ägaren (http) ska kunna läsa, ingen annan.
[[ -f "$CODE_DIR/.env" ]] && chmod 640 "$CODE_DIR/.env"

echo "Deploy klar: kod i $CODE_DIR, webroot i $WEB_DIR"
echo "Om ändringar inte syns direkt i webbläsaren: starta om PHP-paketet på"
echo "NAS:en (sudo synopkg restart PHP8.4) så töms opcache/realpath-cache."
