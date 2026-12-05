#!/usr/bin/env bash
# Turn this repo into a runnable CodeIgniter 4 project around the fork.
#
# The fork (rbrancher/randowizard) is only CodeIgniter's app/ directory. Its Config/,
# Libraries/Secret/ and Libraries/fpdf/ are gitignored upstream because they hold the
# production site's configuration and secrets. This script fills those gaps with the
# framework's stock files and harness stubs. Everything it writes is gitignored, both
# here and in the fork, so none of it can end up in a commit.
#
# Idempotent. Usage: bash harness/scripts/setup.sh   (run from anywhere)
set -euo pipefail
cd "$(dirname "$0")/../.."
ROOT=$PWD
FORK_URL=${FORK_URL:-https://github.com/rbrancher/randowizard.git}

if [ ! -d app/.git ] && [ ! -L app ]; then
  echo "app/ missing: cloning $FORK_URL"
  git clone --quiet "$FORK_URL" app
fi

if [ ! -f vendor/autoload.php ]; then
  composer install --no-interaction --no-progress
fi

FW=vendor/codeigniter4/framework

# Project skeleton from the framework package (public/, writable/, spark).
[ -d public ]   || cp -r "$FW/public" public
[ -d writable ] || cp -r "$FW/writable" writable
[ -f spark ]    || cp "$FW/spark" spark

# Stock app/Config, then harness overrides (GroceryCrud config, test-friendly settings).
if [ ! -f app/Config/App.php ]; then
  mkdir -p app/Config
  cp -rn "$FW/app/Config/." app/Config/
fi
cp harness/stubs/Config/*.php app/Config/

# Secrets: dummy values only. The real file lives on the production server.
mkdir -p app/Libraries/Secret
cp harness/stubs/Secrets.php app/Libraries/Secret/Secrets.php

# fpdf 1.86, which upstream vendors by hand under Libraries/fpdf/.
if [ ! -f app/Libraries/fpdf/fpdf.php ]; then
  mkdir -p app/Libraries/fpdf
  cp -r vendor/setasign/fpdf/. app/Libraries/fpdf/
fi

[ -f .env ] || printf 'CI_ENVIRONMENT = testing\n' > .env

echo "ok: CodeIgniter project ready at $ROOT (app/ on $(git -C app rev-parse --abbrev-ref HEAD))"
