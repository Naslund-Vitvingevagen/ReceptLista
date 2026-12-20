#!/usr/bin/env bash
# deploy-runner/entrypoint.sh – startpunkt för runner-containern på NAS:en.
#
# SÄKERHETSDESIGN (non-root):
#   Containern STARTAR som root men endast för setup (fas 1 nedan):
#   skapa en användare med SAMMA uid/gid som "http" på NAS:en
#   (HTTP_UID/HTTP_GID), ladda ner runnern, förbereda kataloger.
#   Sedan DROPPAS privilegierna med gosu och ALLT annat – runner,
#   config.sh, run.sh och all jobbkod – kör som den användaren.
#   Jobbkod kör alltså ALDRIG som root, och filer som skrivs till de
#   monterade NAS-katalogerna ägs direkt av http på hosten (därför
#   behövs ingen chown i deploy-skriptet).
#
# Gör i fas 2 (som icke-root) vid VARJE containerstart:
#   1. Hämtar en färsk registreringstoken från GitHub API med ACCESS_TOKEN
#      (en token från GitHub:s UI gäller bara 1 timme – därför hämtar vi
#      en ny varje gång i stället).
#   2. Registrerar runnern (ephemeral = tillfällig registrering som tas
#      bort efter varje jobb, säkrare) och kör den.
#   3. När jobbet är klart: loopa om från steg 1 (ny registrering).
#
# Miljövariabler (sätts i deploy-runner/.env, se .env.example):
#   REPO_URL       https://github.com/ÄGARE/REPO   (obligatorisk)
#   ACCESS_TOKEN   fine-grained PAT med "Administration: read and write" på
#                  repot (obligatorisk – används för registreringstokens)
#   RUNNER_NAME    runnerns namn i GitHub UI       (default nas-receptlista)
#   RUNNER_LABELS  labels, komma-separerat         (default nas)
#   EPHEMERAL      true/false                      (default true)
#   HTTP_UID       uid för "http" på NAS:en        (default 1026 – sätts i
#                  deploy-runner/.env; din NAS: 1023) – även den
#   HTTP_GID       gid för "http" på NAS:en        (default 1026 – se ovan) –
#                  användare som runnern och jobben kör som. Måste matcha
#                  "id http".
set -euo pipefail

: "${REPO_URL:?REPO_URL måste sättas i deploy-runner/.env (t.ex. https://github.com/ägare/ReceptLista)}"
: "${ACCESS_TOKEN:?ACCESS_TOKEN måste sättas i deploy-runner/.env (fine-grained PAT)}"

RUNNER_NAME="${RUNNER_NAME:-nas-receptlista}"
RUNNER_LABELS="${RUNNER_LABELS:-nas}"
RUNNER_WORKDIR="${RUNNER_WORKDIR:-/work}"
EPHEMERAL="${EPHEMERAL:-true}"
HTTP_UID="${HTTP_UID:-1026}"
HTTP_GID="${HTTP_GID:-1026}"

# repo-sökväg för API-anrop: "https://github.com/ägare/repo" -> "ägare/repo"
REPO_PATH="${REPO_URL#https://github.com/}"
REPO_PATH="${REPO_PATH%/}"
API_BASE="https://api.github.com/repos/${REPO_PATH}"

cd /runner

# =====================================================================
# FAS 1 – kör som root: skapa användare, ladda ner runner, förbered
# (hoppas över vid re-exekvering med --as-user)
# =====================================================================
if [[ "${1:-}" != "--as-user" ]]; then
  echo "[runner] Fas 1 (root, endast setup): skapar användare uid=${HTTP_UID} gid=${HTTP_GID} ..."

  # Grupp och användare med SAMMA uid/gid som http på NAS:en – då ägs
  # filer som skrivs till de monterade katalogerna av http på hosten.
  if ! getent group "$HTTP_GID" > /dev/null; then
    groupadd -g "$HTTP_GID" runnergrp
  fi
  if ! getent passwd "$HTTP_UID" > /dev/null; then
    useradd -o -m -u "$HTTP_UID" -g "$HTTP_GID" -s /bin/bash runner
  fi
  RUNNER_USER=$(getent passwd "$HTTP_UID" | cut -d: -f1)

  # Ladda ner runner om det behövs
  if [[ ! -f /runner/run.sh ]]; then
    echo "[runner] Laddar ner senaste GitHub Actions runner ..."
    case "$(uname -m)" in
      x86_64)        RUNNER_ARCH="x64" ;;
      aarch64|arm64) RUNNER_ARCH="arm64" ;;
      *) echo "[runner] FEL: okänd CPU-arkitektur: $(uname -m)" >&2; exit 1 ;;
    esac

    # Senaste version från actions/runner (PUBLIKT repo). Försök med
    # token först (högre rate limit); om token:en avvisas faller vi
    # tillbaka på oanonymt anrop. pipefail gör att curl:s fel kod
    # propagerar genom pipen till jq.
    RUNNER_VERSION=$(curl -fsSL --proto '=https' --proto-redir '=https' \
      -H "Authorization: Bearer ${ACCESS_TOKEN}" \
      -H "Accept: application/vnd.github+json" \
      "https://api.github.com/repos/actions/runner/releases/latest" \
      | jq -r '.tag_name | ltrimstr("v")') || \
    RUNNER_VERSION=$(curl -fsSL --proto '=https' --proto-redir '=https' \
      -H "Accept: application/vnd.github+json" \
      "https://api.github.com/repos/actions/runner/releases/latest" \
      | jq -r '.tag_name | ltrimstr("v")')
    [[ -n "$RUNNER_VERSION" && "$RUNNER_VERSION" != "null" ]] || {
      echo "[runner] FEL: kunde inte ta reda på senaste runner-versionen." >&2
      exit 1
    }

    echo "[runner] Version ${RUNNER_VERSION} för linux-${RUNNER_ARCH}"
    curl -fsSL --proto '=https' --proto-redir '=https' -o /tmp/runner.tar.gz \
      "https://github.com/actions/runner/releases/download/v${RUNNER_VERSION}/actions-runner-linux-${RUNNER_ARCH}-${RUNNER_VERSION}.tar.gz"
    tar xzf /tmp/runner.tar.gz -C /runner
    rm -f /tmp/runner.tar.gz
    # installdependencies behöver root (apt) – körs därför här i fas 1
    [[ -f /runner/bin/installdependencies.sh ]] && /runner/bin/installdependencies.sh || true
  fi

  mkdir -p "$RUNNER_WORKDIR"
  chown -R "$RUNNER_USER" /runner "$RUNNER_WORKDIR"

  echo "[runner] Fas 1 klar. Droppar privilegier -> kör som ${RUNNER_USER} (uid ${HTTP_UID})."
  exec gosu "$RUNNER_USER" "$0" --as-user
fi

# =====================================================================
# FAS 2 – kör som RUNNER_USER (aldrig root): registrera och kör jobb
# =====================================================================
echo "[runner] Fas 2: aktiv som $(id -un) (uid $(id -u), gid $(id -g)) – runner och jobbkod kör aldrig som root."

EPHEMERAL_FLAG=()
if [[ "$EPHEMERAL" == "true" ]]; then
  EPHEMERAL_FLAG=(--ephemeral)
fi

echo "[runner] Startar loop: registrera -> kör jobb -> registrera om ..."
while true; do
  # Färsk registreringstoken (gäller 1 timme, därför hämtas ny varje varv).
  # || true: om curl misslyckas (t.ex. 401 vid ogiltig token) ska vi inte
  # dö av set -e innan den tydliga feltexten nedan hinner skrivas ut.
  REG_TOKEN=$(curl -fsSL --proto '=https' --proto-redir '=https' -X POST \
    -H "Authorization: Bearer ${ACCESS_TOKEN}" \
    -H "Accept: application/vnd.github+json" \
    -H "X-GitHub-Api-Version: 2022-11-28" \
    "${API_BASE}/actions/runners/registration-token" \
    | jq -r '.token // empty' || true)
  if [[ -z "$REG_TOKEN" ]]; then
    echo "[runner] FEL: kunde inte hämta registreringstoken. Kontrollera" >&2
    echo "  ACCESS_TOKEN (behöver 'Administration: read and write' på repot," >&2
    echo "  och Resource owner = organisationen om repot ligger i en org)." >&2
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
