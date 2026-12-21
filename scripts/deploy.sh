#!/usr/bin/env bash
#
# Deploy a branch to the live site in this checkout (/var/www/new).
#
#   scripts/deploy.sh <branch>     fast-forward main to <branch>, then deploy
#   scripts/deploy.sh              redeploy what is checked out (e.g. after editing .env)
#
# Steps: fast-forward merge, PHP packages, assets (built beside the live ones
# and swapped in one move), database backup + migrations (only when some are
# pending), caches, queue restart, smoke test. Stops at the first failure.
# Nothing is pushed: push main yourself once the site checks out.
#
# Always run this after editing .env: the cached config keeps serving the old
# values until it is rebuilt.

set -euo pipefail

cd "$(dirname "${BASH_SOURCE[0]}")/.."
APP_DIR=$(pwd)
SITE_URL=${SITE_URL:-https://naegypt.org}

step() { printf '\n==> %s\n' "$*"; }
fail() { printf 'deploy: %s\n' "$*" >&2; exit 1; }

[ -f artisan ] && [ -f .env ] || fail "run this from the app checkout (no artisan or .env in $APP_DIR)"
[ -z "$(git status --porcelain)" ] || fail "working tree has changes; commit or move them first (never stash on the live site)"

before=$(git rev-parse HEAD)

if [ $# -gt 0 ]; then
    step "Fast-forward to $1"
    git merge --ff-only -q "$1"
fi
after=$(git rev-parse HEAD)
git log --oneline -1

changed() { [ "$before" != "$after" ] && ! git diff --quiet "$before" "$after" -- "$@"; }

step "PHP packages"
composer install --no-interaction --prefer-dist --optimize-autoloader -q

if [ ! -f public/build/manifest.json ] || changed package.json package-lock.json vite.config.js postcss.config.js resources/js resources/css resources/images resources/fonts; then
    step "Assets"
    npm ci --no-audit --no-fund --loglevel=error
    rm -rf public/build-next public/build-previous
    npx vite build --outDir public/build-next --logLevel warn
    [ -f public/build-next/manifest.json ] || fail "asset build produced no manifest"
    # Swap in one move so no request sees a half-written build.
    if [ -d public/build ]; then mv public/build public/build-previous; fi
    mv public/build-next public/build
    echo "previous assets kept in public/build-previous until the next asset deploy"
else
    echo "no asset changes"
fi

if php artisan migrate:status --pending 2>/dev/null | grep -q Pending; then
    step "Database backup and migrations"
    php artisan migrate:status --pending
    "$APP_DIR/db-backup/backup.sh"
    php artisan migrate --force
else
    step "No pending migrations"
fi

step "Caches"
composer cache-site -q
php artisan queue:restart -q

step "Smoke test ($SITE_URL)"
failed=0
for path in /up /ar /en /ar/meetings /api/v1/home; do
    code=$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$SITE_URL$path" || echo 000)
    printf '%s %s\n' "$code" "$path"
    [ "$code" = 200 ] || failed=1
done
if [ "$failed" != 0 ]; then
    fail "smoke test failed. To roll back the code: git reset --hard $before && scripts/deploy.sh
       (if assets were rebuilt, the old ones are in public/build-previous)"
fi

step "Deployed $(git rev-parse --short HEAD)"
