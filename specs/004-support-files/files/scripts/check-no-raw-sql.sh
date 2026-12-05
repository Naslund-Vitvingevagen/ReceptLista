#!/usr/bin/env bash
# scripts/check-no-raw-sql.sh
# CI-spärr: stoppar rå databasåtkomst utanför src/Db.php.
# Förbjudet utanför src/Db.php: new PDO, new mysqli, ->query(, ->exec(
# Använd alltid App\Db::query() med platshållare istället.

set -euo pipefail

cd "$(dirname "$0")/.."

violations=$(grep -rnE "new PDO|new mysqli|->query\(|->exec\(" \
    --include="*.php" . \
    | grep -v "^\./vendor/" \
    | grep -v "^\./src/Db\.php" \
    || true)

if [ -n "$violations" ]; then
    echo "FEL: rå databasåtkomst hittad utanför src/Db.php:"
    echo "$violations"
    echo "Använd App\\Db::query() med platshållare istället."
    exit 1
fi

echo "OK: ingen rå SQL eller direkt PDO/mysqli utanför src/Db.php"
