#!/usr/bin/env bash
# deploy-runner/entrypoint.sh – startpunkt för runner-containern på NAS:en.
#
# Gör vid VARJE containerstart:
#   1. Laddar ner senaste GitHub Actions runner (linux x64/arm64) om den
#      inte redan finns i /runner.
#   2. Hämtar en färsk registreringstoken från GitHub API med ACCESS_TOKEN
#      (en token från GitHub:s UI gäller bara 1 timme – därför hämtar vi en
#      ny varje gång i stället).
#   3. Registrerar runnern (ephemeral = tillfällig registrering som tas bort
#      efter varje jobb, säkrare) och kör den.
#   4. När jobbet är klart: loopa om från steg 2 (ny registrering).
#
# Miljövariabler (sätts i deploy-runner/.env, se .env.example):
#   REPO_URL       https://github.com/ÄGARE/REPO   (obligatorisk)
#   ACCESS_TOKEN   fine-grained PAT med "Administration: read and write" på
#                  repot (obligatorisk – används för registreringstokens)
#   RUNNER_NAME    runnerns namn i GitHub UI       (default nas-receptlista)
#   RUNNER_LABELS  labels, komma-separerat         (default nas)
#   EPHEMERAL      true/false                      (default true)
set -euo pipefail

: "${REPO_URL:?REPO_URL måste sättas i deploy-runner/.env (t.ex. https://github.com/ägare/ReceptLista)}"
: "${ACCESS_TOKEN:?ACCESS_TOKEN måste sättas i deploy-runner/.env (fine-grained PAT)}"

RUNNER_NAME="${RUNNER_NAME:-nas-receptlista}"
RUNNER_LABELS="${RUNNER_LABELS:-nas}"
RUNNER_WORKDIR="${RUNNER_WORKDIR:-/work}"
EPHEMERAL="${EPHEMERAL:-true}"

# repo-sökväg för API-anrop: "https://github.com/ägare/repo" -> "ägare/repo"
REPO_PATH="${REPO_URL#https://github.com/}"
REPO_PATH="${REPO_PATH%/}"
API_BASE="https://api.github.com/repos/${REPO_PATH}"

cd /runner

# --- 1. Ladda ner runner om det behövs ---------------------------------------

if [[ ! -f /runner/run.sh ]]; then
  echo "[runner] Laddar ner senaste GitHub Actions runner ..."
  case "$(uname -m)" in
    x86_64)        RUNNER_ARCH="x64" ;;
    aarch64|arm64) RUNNER_ARCH="arm64" ;;
    *) echo "[runner] FEL: okänd CPU-arkitektur: $(uname -m)" >&2; exit 1 ;;
  esac

  # Senaste version från actions/runner-releaser (PUBLIKT repo – token behövs
  # normalt inte, men skickas med om den finns för att slippa rate limits)
  RUNNER_VERSION=$(curl -fsSL \
    -H "Authorization: Bearer ${ACCESS_TOKEN}" \
    -H "Accept: application/vnd.github+json" \
    "https://api.github.com/repos/actions/runner/releases/latest" \
    | jq -r '.tag_name | ltrimstr("v")')
  [[ -n "$RUNNER_VERSION" && "$RUNNER_VERSION" != "null" ]] || {
    echo "[runner] FEL: kunde inte ta reda på senaste runner-versionen." >&2
    exit 1
  }

  echo "[runner] Version ${RUNNER_VERSION} för linux-${RUNNER_ARCH}"
  curl -fsSL -o /tmp/runner.tar.gz \
    "https://github.com/actions/runner/releases/download/v${RUNNER_VERSION}/actions-runner-linux-${RUNNER_ARCH}-${RUNNER_VERSION}.tar.gz"
  tar xzf /tmp/runner.tar.gz -C /runner
  rm -f /tmp/runner.tar.gz
  # Kör installdependencies om den finns (lägger in ev. saknade libs)
  [[ -f /runner/bin/installdependencies.sh ]] && /runner/bin/installdependencies.sh || true
fi

# --- 2–4. Registrerings-loop --------------------------------------------------

EPHEMERAL_FLAG=()
if [[ "$EPHEMERAL" == "true" ]]; then
  EPHEMERAL_FLAG=(--ephemeral)
fi

echo "[runner] Startar loop: registrera -> kör jobb -> registrera om ..."
while true; do
  # Färsk registreringstoken (gäller 1 timme, därför hämtas ny varje varv)
  REG_TOKEN=$(curl -fsSL -X POST \
    -H "Authorization: Bearer ${ACCESS_TOKEN}" \
    -H "Accept: application/vnd.github+json" \
    -H "X-GitHub-Api-Version: 2022-11-28" \
    "${API_BASE}/actions/runners/registration-token" \
    | jq -r '.token // empty')
  if [[ -z "$REG_TOKEN" ]]; then
    echo "[runner] FEL: kunde inte hämta registreringstoken. Kontrollera" >&2
    echo "  ACCESS_TOKEN (behöver 'Administration: read and write' på repot)." >&2
    exit 1
  fi

  ./config.sh --url "$REPO_URL" --token "$REG_TOKEN" \
    --name "$RUNNER_NAME" --labels "$RUNNER_LABELS" \
    --work "$RUNNER_WORKDIR" \
    --unattended --replace "${EPHEMERAL_FLAG[@]}"

  echo "[runner] Registrerad som '$RUNNER_NAME' (labels: $RUNNER_LABELS). Väntar på jobb ..."
  ./run.sh

  echo "[runner] $(date '+%Y-%m-%d %H:%M:%S') – jobbet klart, registrerar om om 10 s ..."
  sleep 10
done
