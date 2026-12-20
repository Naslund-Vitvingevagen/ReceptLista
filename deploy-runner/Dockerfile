# Dockerfile för ReceptListas GitHub Actions-runner på Synology NAS.
# Byggs av deploy-runner/docker-compose.yml (Container Manager -> Project).
#
# Innehåll:
#   - Ubuntu 24.04 som bas
#   - PHP 8.3 + Composer + rsync + jq + gosu  (behövs av deploy-skriptet
#     respektive entrypoint:ens privilegie-drop)
#   - GitHub Actions runner laddas NER VID CONTAINERSTART (entrypoint.sh),
#     inte vid bygge – då får man alltid senaste versionen.
#
# SÄKERHET (non-root):
#   Containern startar som root ENDAST för setup i entrypoint.sh (fas 1:
#   skapa användare med NAS:ens http-uid, ladda ner runner, chown:a
#   arbetskataloger). Därefter droppar entrypoint privilegierna med gosu
#   och runner + ALL jobbkod kör som uid HTTP_UID (fallback 1026 – sätts i
#   deploy-runner/.env efter "id http"; din NAS: 1023) – aldrig som root.
#   Därför behövs inte längre
#   RUNNER_ALLOW_RUNASROOT (som root-versionen krävde).
FROM ubuntu:24.04

ENV DEBIAN_FRONTEND=noninteractive
RUN apt-get update && apt-get install -y --no-install-recommends \
      bash \
      ca-certificates \
      curl \
      jq \
      rsync \
      tar \
      gzip \
      gosu \
      php-cli \
      php-curl \
      php-mbstring \
      php-mysql \
      php-xml \
      composer \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /runner
COPY entrypoint.sh /runner/entrypoint.sh
RUN chmod +x /runner/entrypoint.sh

# Jobbens arbetskatalog (volume i compose)
ENV RUNNER_WORKDIR=/work
RUN mkdir -p /work

ENTRYPOINT ["/runner/entrypoint.sh"]
