#!/usr/bin/env bash
# scripts/check-security-gate.sh – SÄKERHETSGRIND före deploy.
#
# Kontrollerar att inga oaccepterade sårbarheter finns. Körs i GitHub Actions-
# jobbet "security-gate" som måste vara grönt innan deploy-jobbet får starta.
#
#   1. Dependabot-alerts        (öppna, dvs ej åtgärdade/avfärdade)
#   2. Code scanning-alerts     (CodeQL + SonarQube Cloud, öppna)
#   3. Secret scanning-alerts  (öppna)
#   4. composer audit           (kända sårbarheter i composer.lock)
#
# Vad som räknas som ACCEPTERAT (och alltså inte stoppar deployen):
#   - Alerts som avfärdats i GitHub:s UI (dismissed) syns inte bland "open".
#   - Poster i .github/accepted-vulnerabilities.json (se filens _comment).
#
# Avslutskod: 0 = grönt (deploy får köras), 1 = STOPP.
#
# Miljövariabler:
#   GITHUB_REPOSITORY  ägare/repo, t.ex. "Naslund-Vitvingevagen/ReceptLista"
#                      (sätts automatiskt av GitHub Actions)
#   GITHUB_TOKEN       token för API-anrop (sätts automatiskt av Actions)
#   GH_PAT             VALFRITT: fine-grained PAT som används i stället för
#                      GITHUB_TOKEN om denna skulle få 403 från API:et.
#                      Behöver läsrättighet på Dependabot alerts, Code scanning
#                      alerts och Secret scanning alerts för repot.
set -euo pipefail

REPO="${GITHUB_REPOSITORY:?GITHUB_REPOSITORY saknas – kör scriptet i GitHub Actions eller sätt variabeln}"
TOKEN="${GH_PAT:-${GITHUB_TOKEN:?GITHUB_TOKEN saknas}}"
ALLOWLIST="${ALLOWLIST_FILE:-.github/accepted-vulnerabilities.json}"
API="https://api.github.com/repos/${REPO}"
FAILED=0

log()  { echo "[gate] $*"; }
fail() { echo "[gate] STOPP: $*"; FAILED=1; }

# --- Allowlistan -----------------------------------------------------------

if [[ -f "$ALLOWLIST" ]]; then
  # Validera att filen är giltig JSON redan nu – annars failar vi direkt.
  if ! jq -e '.accepted | type == "array"' "$ALLOWLIST" > /dev/null 2>&1; then
    echo "[gate] STOPP: $ALLOWLIST är inte giltig JSON med en 'accepted'-array."
    exit 1
  fi
  log "Allowlista: $ALLOWLIST ($(jq '.accepted | length' "$ALLOWLIST") accepterade poster)"
else
  log "VARNING: $ALLOWLIST saknas – inga fynd kan accepteras via fil."
fi

# Sant (exit 0) om alert av given typ+nummer finns i allowlistan.
is_accepted_alert() { # typ nummer
  [[ -f "$ALLOWLIST" ]] || return 1
  jq -e --arg t "$1" --argjson n "$2" \
    '(.accepted // []) | any(.[]; .type == $t and .number == $n)' \
    "$ALLOWLIST" > /dev/null 2>&1
}

# Sant (exit 0) om composer-rådet (GHSA/CVE-id) finns i allowlistan.
is_accepted_advisory() { # advisory-id
  [[ -f "$ALLOWLIST" ]] || return 1
  jq -e --arg id "$1" \
    '(.accepted // []) | any(.[]; .type == "composer" and .advisory == $id)' \
    "$ALLOWLIST" > /dev/null 2>&1
}

# --- GitHub API ------------------------------------------------------------

API_BODY=$(mktemp)
trap 'rm -f "$API_BODY"' EXIT

# GET mot GitHub API. Resultatet hamnar i $API_BODY, statuskoden i $HTTP_STATUS.
api_get() { # url
  HTTP_STATUS=$(curl -sS -o "$API_BODY" -w "%{http_code}" \
    -H "Authorization: Bearer ${TOKEN}" \
    -H "Accept: application/vnd.github+json" \
    -H "X-GitHub-Api-Version: 2022-11-28" \
    "$1")
}

# Generisk koll av en alert-lista. Failar (stänger grinden) om någon öppen
# alert inte finns i allowlistan. Failar också om API:et svarar något annat
# än 200 – en grind som inte kan läsa sina källor ska inte släppa igenom.
check_alerts() { # typ  url  jq-uttryck-som-ger-beskrivning
  local type="$1" url="$2" desc="$3"
  api_get "$url"
  if [[ "$HTTP_STATUS" != "200" ]]; then
    fail "$type: GitHub API svarade HTTP $HTTP_STATUS – $(head -c 300 "$API_BODY")"
    log "  Åtgärd: aktivera funktionen under repo:t -> Settings -> Code security,"
    log "  eller sätt hemligheten GH_PAT (fine-grained PAT med läsrättighet på"
    log "  alerts) så används den i stället för GITHUB_TOKEN."
    return
  fi

  # Validera att body är en JSON-array innan vi parsar – annars skulle jq
  # kunna döda scriptet tyst under set -e (samma felklass som composer-delen).
  if ! jq -e 'type == "array"' > /dev/null 2>&1 < "$API_BODY"; then
    fail "$type: API svarade 200 men med ogiltig JSON: $(head -c 200 "$API_BODY")"
    return
  fi

  local count
  count=$(jq 'length' "$API_BODY")
  if [[ "$count" == "0" ]]; then
    log "$type: inga öppna alerts."
    return
  fi

  local row number description
  while IFS= read -r row; do
    number=$(jq -r '.number' <<< "$row")
    description=$(jq -r "$desc" <<< "$row")
    if is_accepted_alert "$type" "$number"; then
      log "$type #$number: ACCEPTERAD (allowlista) – $description"
    else
      fail "$type #$number: $description"
      log "  Åtgärda den, avfärda den i GitHub:s UI, eller lägg till den i $ALLOWLIST"
    fi
  done < <(jq -c '.[]' "$API_BODY")
}

# --- 1–3: GitHub-alerts ------------------------------------------------------

check_alerts "dependabot" \
  "$API/dependabot/alerts?state=open&per_page=100" \
  '(.security_vulnerability.package.name // "?") + " – " + (.security_vulnerability.summary // .security_vulnerability.description // "?") + " [" + (.security_vulnerability.severity // "?") + "]"'

check_alerts "code-scanning" \
  "$API/code-scanning/alerts?state=open&per_page=100" \
  '(.rule.id // "?") + " – " + (.rule.description // .rule.name // "?")'

check_alerts "secret-scanning" \
  "$API/secret-scanning/alerts?state=open&per_page=100" \
  '.secret_type // "okänd hemlighet"'

# --- 4: composer audit -------------------------------------------------------

check_composer_audit() {
  if [[ ! -f composer.lock ]]; then
    # Fail closed: utan lock-fil kan composer audit inte köras, och en grind
    # som tyst hoppar över en kontroll är värdelös. composer.lock ska alltid
    # finnas committad i repot (generera med: composer update --no-install).
    fail "composer audit: composer.lock saknas i repot – committa den (composer update --no-install) så att granskningen kan köras."
    return
  fi
  if ! command -v composer > /dev/null 2>&1; then
    fail "composer audit: composer hittas inte i PATH."
    return
  fi

  local out status
  set +e
  # --no-abandoned: övergivna paket är inte sårbarheter. Flaggan finns i
  # Composer >= 2.7; kör fallback utan flaggan om den inte känns igen.
  out=$(composer audit --locked --no-interaction --format=json --no-abandoned 2>&1)
  status=$?
  # VIKTIGT: grep måste vara skiftlägesOKÄNSLIG (-i) – Composers felmeddelande
  # skriver "does not exist" med litet d (verifierat 2026-12). Med stort D
  # matchade fallback:en aldrig, vilket ledde till nästa bugg nedan.
  if [[ $status -ne 0 ]] && grep -qi "does not exist\|unknown option\|ambiguity" <<< "$out"; then
    out=$(composer audit --locked --no-interaction --format=json 2>&1)
    status=$?
  fi
  set -e

  if [[ $status -eq 0 ]]; then
    log "composer audit: inga kända sårbarheter i composer.lock."
    return
  fi

  # Validera att utdata är JSON INNAN vi parsar. Utan detta dör scriptet
  # TYST med exit 5 (jq:s felkod för icke-JSON) under set -e om composer
  # skriver ett felmeddelande i stället för JSON – exakt det som hände i
  # körningen 2026-12-20. Nu syns råtexten i loggen i stället.
  if ! jq -e . > /dev/null 2>&1 <<< "$out"; then
    fail "composer audit: exit $status och utdata var INTE JSON. Råtext från composer:"
    sed 's/^/  | /' <<< "$out" | head -20
    return
  fi

  # Plocka ut advisory-id:n (GHSA-.... / CVE-.... / PKSA-...) GRUPPERAT per
  # råd – ett råd kan ha både ett GHSA-id och ett CVE-id, och då räcker det
  # att acceptera ETT av id:na i allowlistan. Fungerar oavsett vilken
  # JSON-struktur just din Composer-version skriver ut.
  # || true: jq får ALDRIG döda scriptet tyst under set -e.
  local rows
  rows=$(jq -c '.. | objects
    | select(has("advisoryId") or has("cve"))
    | [ .. | strings
        | select(test("^(GHSA-[a-z0-9]{4}-[a-z0-9]{4}-[a-z0-9]{4}|CVE-[0-9]{4}-[0-9]+|PKSA-[a-z0-9-]+)$")) ]
    | unique | select(length > 0)' \
      <<< "$out" 2>/dev/null || true)

  if [[ -z "$rows" ]]; then
    # Kunde inte tolka utdata – fail safe med råtexten synlig i loggen.
    fail "composer audit: exit $status men inga advisory-id gick att tolka. Råtext:"
    sed 's/^/  | /' <<< "$out" | head -20
    return
  fi

  local row id first_id accepted
  while IFS= read -r row; do
    first_id=$(jq -r '.[0]' <<< "$row")
    accepted=0
    while IFS= read -r id; do
      if is_accepted_advisory "$id"; then accepted=1; break; fi
    done < <(jq -r '.[]' <<< "$row")
    if [[ $accepted -eq 1 ]]; then
      log "composer audit: $first_id ACCEPTERAD (allowlista)"
    else
      fail "composer audit: känd sårbarhet $(jq -r 'join(", ")' <<< "$row") i composer.lock"
      log "  Åtgärd: kör 'composer update' för paketet, eller acceptera i $ALLOWLIST"
    fi
  done <<< "$rows"
}

check_composer_audit

# --- Summering ---------------------------------------------------------------

echo
if [[ $FAILED -ne 0 ]]; then
  echo "[gate] RESULTAT: STOPP – oaccepterade sårbarheter finns. Deploy körs INTE."
  exit 1
fi
echo "[gate] RESULTAT: GRÖNT – inga oaccepterade sårbarheter. Deploy får köras."
