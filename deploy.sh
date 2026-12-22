#!/bin/bash
# Deploy ibid. Run it from the repo root on your Mac:
#
#   ./deploy.sh        test, push, then update the server over ssh
#   ./deploy.sh env    edit the server .env in vim, then reload the config
#
# On the server it does the server half (pull, install, migrate, cache), so
# running it there by hand still works too.
set -euo pipefail

REMOTE_HOST="${REMOTE_HOST:-hetzner}"
REMOTE_PATH=/var/www/ibid.vjbe.net

bold=$(tput bold 2>/dev/null || true); green=$(tput setaf 2 2>/dev/null || true)
red=$(tput setaf 1 2>/dev/null || true); plain=$(tput sgr0 2>/dev/null || true)
step() { printf '\n%s==> %s%s\n' "$bold" "$1" "$plain"; }
fail() { printf '\n%s%sStopped: %s%s\n' "$bold" "$red" "$1" "$plain" >&2; exit 1; }

on_server() {
    cd "$REMOTE_PATH"
    if [ "${1:-}" != "pulled" ]; then
        step "Pulling the code"
        git pull --ff-only origin main
        exec ./deploy.sh server pulled
    fi

    step "Pulling the texts"
    # The copyrighted transcriptions come from a separate private repository.
    git -C resources/readings/texts pull --ff-only origin main

    step "Installing PHP packages"
    composer install --no-dev --optimize-autoloader --no-interaction --quiet

    # Create the SQLite DB if it doesn't exist yet; storage dirs can be
    # missing from fresh checkouts (only .gitignore files are tracked).
    touch database/database.sqlite
    mkdir -p storage/framework/{sessions,views,cache/data} storage/logs bootstrap/cache

    step "Migrating and caching"
    php artisan migrate --force
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache

    # The full-text index the search_readings tool searches: brought up to
    # date for any text that changed, so the first search doesn't wait for it.
    step "Indexing the texts"
    php artisan ibid:index-corpus

    # The web server (www-data) needs to write storage, the cache and the database.
    # Files the web server created are already its own, so skip errors on those.
    chgrp -R www-data storage bootstrap/cache database 2>/dev/null || true
    chmod -R g+w storage bootstrap/cache database 2>/dev/null || true
}

# On the server itself, or called by the Mac half below.
if [ "${1:-}" = server ] || [ "$(cd "$(dirname "$0")" && pwd -P)" = "$REMOTE_PATH" ]; then
    [ "${1:-}" = server ] && shift
    on_server "$@"
    printf '\n%s%sServer updated.%s\n' "$bold" "$green" "$plain"
    exit 0
fi

cd "$(dirname "$0")"

case "${1:-}" in
env)
    step "Opening the server .env in vim (save with :wq)"
    ssh -t "$REMOTE_HOST" "vim $REMOTE_PATH/.env"
    step "Reloading the config"
    ssh "$REMOTE_HOST" "cd $REMOTE_PATH && php artisan config:cache"
    printf '\n%s%sDone.%s The new settings are live.\n' "$bold" "$green" "$plain"
    exit 0
    ;;
"") ;;
*) fail "unknown command '$1'. Use: ./deploy.sh or ./deploy.sh env" ;;
esac

[ "$(git branch --show-current)" = main ] || fail "you're not on main."
git diff --quiet HEAD -- || fail "there are uncommitted changes. Commit them (or stash) first."

if git diff --name-only "origin/main" HEAD 2>/dev/null | grep -q '^resources/\(css\|js\)/'; then
    echo "(CSS or JS changed: did you run npm run build and commit public/build?)"
fi

step "Running tests"
composer test

step "Pushing the code"
git push origin main

texts=resources/readings/texts
if [ -d "$texts/.git" ] && [ -n "$(git -C "$texts" log --oneline '@{u}..' 2>/dev/null)" ]; then
    step "Pushing the texts"
    git -C "$texts" push origin main
fi

ssh "$REMOTE_HOST" "cd $REMOTE_PATH && ./deploy.sh server" \
    || fail "the server half went wrong (see its output)."

printf '\n%s%sDeployed:%s https://ibid.vjbe.net\n' "$bold" "$green" "$plain"
