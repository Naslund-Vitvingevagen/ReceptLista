#!/usr/bin/env bash
set -e

if grep -rnE "new PDO\(|mysqli_query" src public/api --include="*.php" | grep -v "src/Db.php"; then
  echo "Hittade databasanrop utanfor App\\Db - bryter mot AGENTS.md."
  exit 1
fi

echo "Inga databasanrop utanfor App\\Db hittades."
