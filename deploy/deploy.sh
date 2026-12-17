#!/usr/bin/env bash
#
# Ship a release. Run on the server, from the checkout, without pulling first:
#
#   cd /var/www/construye && deploy/deploy.sh
#
# It fetches the branch the checkout follows and moves the checkout forward to
# it (fast-forward only). Order matters:
#
# 1. The release is built and checked in a copy of its own (.release/, a git
#    worktree) with the live settings: its dependencies, the secrets gate, the
#    translations check, the front-end build. The live site is untouched: a
#    deploy that stops here leaves it exactly as it was.
# 2. Maintenance mode, then a copy of the database (deploy/backup.sh
#    --database): the point to go back to if a migration goes wrong. The
#    deploy stops if the copy fails.
# 3. The checkout moves to the release: dependencies, migrations, caches, the
#    new front end, the workers. Out of maintenance.
# 4. /up, which answers only when the database, the cache, storage and the
#    queue worker work.
#
# It runs from a copy of itself, because the checkout it lives in changes
# under it: a change to this file takes effect from the next deploy.
#
# Environment overrides:
#   PHP=php8.3                       PHP binary (default: php)
#   PHP_FPM_SERVICE=php8.3-fpm       reload it at the end so OPcache drops old code
#   FINANCIALS_PROGRAM=construye-financials
#                                    restart the financial template service
#                                    (supervisor program) at the end
#   SKIP_WEB=1                       back-end only (e.g. a PHP hotfix)
#   BACKUP_DIR=/var/backups/construye
#                                    where the copy of the database goes (as backup.sh)

set -euo pipefail

ROOT="${DEPLOY_ROOT:-$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)}"
if [ -z "${DEPLOY_ROOT:-}" ]; then
  copy="$(mktemp "${TMPDIR:-/tmp}/construye-deploy.XXXXXX")"
  cp "${BASH_SOURCE[0]}" "$copy"
  DEPLOY_ROOT="$ROOT" DEPLOY_COPY="$copy" exec bash "$copy" "$@"
fi
trap 'rm -f "${DEPLOY_COPY:-}"' EXIT

API="$ROOT/api"
WEB="$ROOT/web"
RELEASE="$ROOT/.release"
PHP="${PHP:-php}"

step() { printf '\n\033[1m==> %s\033[0m\n' "$*"; }
fail() { printf '\n\033[31m%s\033[0m\n' "$*" >&2; exit 1; }

[ -f "$API/.env" ] || fail "api/.env is missing. Start from api/.env.production.example."

# Read one value from api/.env without sourcing it (values may hold spaces,
# quotes or characters the shell would interpret).
env_get() {
  { grep -E "^$1=" "$API/.env" || true; } | tail -n1 | cut -d= -f2- | sed -E 's/^"(.*)"$/\1/; s/^'"'"'(.*)'"'"'$/\1/'
}

cd "$ROOT"
BRANCH="$(git symbolic-ref --quiet --short HEAD)" \
  || fail "The checkout is not on a branch. Check out the branch it deploys (git checkout main), then run this again."
UPSTREAM="$(git rev-parse --abbrev-ref --symbolic-full-name '@{upstream}' 2>/dev/null)" \
  || fail "Branch $BRANCH follows no remote branch: git branch --set-upstream-to=origin/$BRANCH"
git diff --quiet HEAD -- || fail "The checkout has local changes (git status): a deploy would lose them. Nothing was changed."

step "Fetch $UPSTREAM"
git fetch --quiet "${UPSTREAM%%/*}"
SHA="$(git rev-parse "$UPSTREAM^{commit}")"
RUNNING="$(git rev-parse --short HEAD)"
git merge-base --is-ancestor HEAD "$SHA" \
  || fail "$UPSTREAM ($(git rev-parse --short "$SHA")) does not continue the running release ($RUNNING): its history was rewritten. Nothing was changed."
# A file the release adds that is already on disk, outside git, would stop the
# switch half-way: found now, before anything changes.
while IFS= read -r -d '' added; do
  if [ -e "$ROOT/$added" ] || [ -L "$ROOT/$added" ]; then
    fail "$added is in the release and already on disk, outside git: move it away. Nothing was changed."
  fi
done < <(git diff -z --name-only --diff-filter=A HEAD "$SHA")

step "Release $(git rev-parse --short "$SHA") — $(git log -1 --format=%s "$SHA")  (running: $RUNNING)"

step "Build and check the release in .release/ — the live site is untouched"
if [ -e "$RELEASE" ]; then git worktree remove --force "$RELEASE" 2>/dev/null || rm -rf "$RELEASE"; fi
git worktree prune
git worktree add --quiet --detach "$RELEASE" "$SHA"
install -m 600 "$API/.env" "$RELEASE/api/.env"

cd "$RELEASE/api"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci --prefix "$RELEASE/curso/2_plantilla_financiera/motor" --ignore-scripts --no-audit --no-fund

step "Secrets and production settings — the deploy stops here if anything is wrong"
"$PHP" artisan config:clear
"$PHP" artisan app:check-secrets --strict
# A course translation that lost a figure or a law number stops here, site up.
"$PHP" artisan app:check-translations

if [ "${SKIP_WEB:-}" != "1" ]; then
  step "Front-end build"
  APP_URL="$(env_get APP_URL)"
  [ -n "$APP_URL" ] || fail "APP_URL is empty in api/.env."
  cd "$RELEASE/web"
  npm ci --no-audit --no-fund
  npx tsc -b
  VITE_API_URL="$APP_URL" VITE_SITE_URL="${APP_URL%/}" npx vite build --outDir dist --emptyOutDir
fi

step "Maintenance mode, and a copy of the database before the migrations"
cd "$API"
"$PHP" artisan down --retry=15 || true
trap 'printf "\n\033[31mDeploy failed after maintenance mode began: the site is still DOWN.\nFix the error, then run deploy/deploy.sh again, or go back to %s (deploy/README.md, «Going back»).\033[0m\n" "$RUNNING" >&2' ERR
# Labelled with the release it belongs to. While the site is down nothing is
# written, so going back to it loses nothing.
"$RELEASE/deploy/backup.sh" --database "$RUNNING"

step "Switch the checkout to the release"
cd "$ROOT"
git merge --ff-only --quiet "$SHA"
cd "$API"
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci --prefix "$ROOT/curso/2_plantilla_financiera/motor" --ignore-scripts --no-audit --no-fund
# A cached config from the previous release would hide a change to .env.
"$PHP" artisan config:clear

step "Migrations"
"$PHP" artisan migrate --force
# The legal parameters follow the package's parametros_legales.json, which the
# engine reads itself: the admin's values stay, a new rate is added, one the
# package no longer has is retired.
"$PHP" artisan db:seed --class=LegalParametersSeeder --force
# The course translations (traducciones/), checked before maintenance mode,
# re-read on every deploy: a corrected file goes live with the code.
"$PHP" artisan db:seed --class=CourseTranslationSeeder --force
# Nicolás's index of the course, rebuilt from what was just seeded. A changed
# course is a new version: students get it once its evaluation passes (below).
"$PHP" artisan assistant:index

step "Caches"
"$PHP" artisan optimize

if [ "${SKIP_WEB:-}" != "1" ]; then
  step "Swap in the new front end"
  cd "$WEB"
  rm -rf dist-prev dist-next
  mv "$RELEASE/web/dist" dist-next
  [ -d dist ] && mv dist dist-prev
  mv dist-next dist
  cd "$API"
fi

step "Restart the queue workers"
# Without this, workers keep running the previous release's code: invoices
# and e-mails go out from code that no longer exists on disk.
"$PHP" artisan queue:restart

if [ -n "${FINANCIALS_PROGRAM:-}" ]; then
  step "Restart the financial template service ($FINANCIALS_PROGRAM)"
  sudo supervisorctl restart "$FINANCIALS_PROGRAM"
fi

if [ -n "${PHP_FPM_SERVICE:-}" ]; then
  step "Reload $PHP_FPM_SERVICE"
  sudo systemctl reload "$PHP_FPM_SERVICE"
fi

"$PHP" artisan up
trap - ERR
git -C "$ROOT" worktree remove --force "$RELEASE"

step "Nicolás: the search check on the index just built (no model, no cost)"
# The questions of resources/assistant/retrieval.json: each must bring the piece of the
# course it names. A failure does not stop the deploy; the evaluation below will not run on it.
"$PHP" artisan assistant:retrieval --failed || printf '\033[33mThe search loses pieces of the course: see the cases above and docs/asistente-ia.md.\033[0m\n'

# Read as config/assistant.php reads it: true, 1, on or yes, in any case.
case "$(env_get ASSISTANT_ENABLED | tr '[:upper:]' '[:lower:]')" in true|"(true)"|1|on|yes) ASSISTANT_ON=1 ;; *) ASSISTANT_ON=0 ;; esac
if [ "$ASSISTANT_ON" = 1 ]; then
  step "Nicolás: the evaluation set, if this version has not passed it yet (calls the model)"
  # A failure keeps students on «Pronto» for this version; the site stays up.
  "$PHP" artisan assistant:eval --if-needed || printf '\033[33mThe evaluation did not pass: students do not get this version of Nicolás. See /admin/assistant and docs/asistente-ia.md.\033[0m\n'
fi

step "Health check"
APP_URL="$(env_get APP_URL)"
PLANTILLA_URL="$(env_get PLANTILLA_URL)"
PLANTILLA_URL="${PLANTILLA_URL:-http://127.0.0.1:3100}"
# The template takes a few seconds to load after a restart.
for _ in 1 2 3 4 5 6 7 8 9 10; do
  curl -fsS --max-time 3 "$PLANTILLA_URL/salud" > /dev/null 2>&1 && break
  sleep 2
done
if curl -fsS --max-time 3 "$PLANTILLA_URL/salud" > /dev/null 2>&1; then
  echo "The financial template service answers."
else
  printf '\033[33mThe financial template service does not answer on %s: the course works, the Financials calculator does not. See deploy/README.md.\033[0m\n' "$PLANTILLA_URL"
fi
if curl -fsS --max-time 10 "$APP_URL/up" > /dev/null; then
  echo "$APP_URL/up answers."
else
  fail "$APP_URL/up did not answer. The release is live but something is wrong: check storage/logs."
fi
# The home page must come from Laravel with its own head. Served as the bare
# app shell instead (an old vhost), it would tell search engines not to index it.
if curl -fsS --max-time 10 "$APP_URL/" | grep -q 'rel="canonical"'; then
  echo "The home page is rendered for search engines. Deployed."
else
  fail "$APP_URL/ is not rendered by Laravel (no canonical link): install the current deploy/nginx/construye.conf. Until then search engines are told not to index the site."
fi
