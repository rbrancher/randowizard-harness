#!/usr/bin/env bash
# Local development wrapper around docker compose. No PHP needed on the host.
#
#   dev.sh setup     build the image, then run setup.sh in the container
#   dev.sh test      lint + phpunit (what CI runs)
#   dev.sh phpunit   phpunit only; extra args are passed through
#   dev.sh shell     a bash shell in the PHP container
#   dev.sh up        start MySQL 5.7 in the background
#   dev.sh down      stop containers (the database volume is kept)
#   dev.sh run CMD   run any command in the PHP container
set -euo pipefail
cd "$(dirname "$0")/../.."
export HOST_UID=$(id -u) HOST_GID=$(id -g)
run() { docker compose run --rm --no-deps php "$@"; }

case "${1:-}" in
  setup)   docker compose build php && run bash harness/scripts/setup.sh ;;
  test)    run bash -c 'bash harness/scripts/lint.sh && vendor/bin/phpunit' ;;
  phpunit) shift; run vendor/bin/phpunit "$@" ;;
  shell)   run bash ;;
  up)      docker compose up -d db ;;
  down)    docker compose down ;;
  run)     shift; run "$@" ;;
  *)       sed -n '3,12p' "$0"; exit 1 ;;
esac
