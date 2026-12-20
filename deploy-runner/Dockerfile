# Dockerfile för ReceptListas GitHub Actions-runner på Synology NAS.
# Byggs av deploy-runner/docker-compose.yml (Container Manager -> Project).
#
# Innehåll:
#   - Ubuntu 24.04 som bas
#   - PHP 8.3 + Composer + rsync + jq  (behövs av scripts/deploy_nas.sh)
#   - GitHub Actions runner laddas NER VID CONTAINERSTART (entrypoint.sh),
#     inte vid bygge – då får man alltid senaste versionen.
#
# Containern kör som root (user: "0:0" i compose) för att deploy-skriptet
# ska kunna chown:a filer till användaren "http" på NAS:en. Runner tillåter
# detta uttryckligen via RUNNER_ALLOW_RUNASROOT=1 (verifierat i actions/runner:
# config.sh vägrar root ANNAT än om variabeln är satt).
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
      php-cli \
      php-curl \
      php-mbstring \
      php-mysql \
      php-xml \
      composer \
    && rm -rf /var/lib/apt/lists/*

# Runner måste få köra som root i containern (se kommentaren ovan).
ENV RUNNER_ALLOW_RUNASROOT=1

WORKDIR /runner
COPY entrypoint.sh /runner/entrypoint.sh
RUN chmod +x /runner/entrypoint.sh

# Jobbens arbetskatalog (volume i compose)
ENV RUNNER_WORKDIR=/work
RUN mkdir -p /work

ENTRYPOINT ["/runner/entrypoint.sh"]
