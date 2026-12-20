#!/usr/bin/env bash
set -euo pipefail

# Forge standard (in-place) deployment for a licensed Statamic Pro CP server.
# Configure Statamic Git integration to prefix commit subjects with [BOT].
# Paste this script into Forge after the site's initial Composer install.
if [[ "${FORGE_DEPLOY_MESSAGE:-}" == *"[BOT]"* ]]; then
    printf '%s\n' 'Content was committed on this server; nothing to deploy.'
    exit 0
fi

if [[ -n "${FORGE_RELEASE_DIRECTORY:-}" ]]; then
    printf '%s\n' 'Use a standard deployment: CP edits must stay in the existing Git checkout.' >&2
    exit 1
fi

: "${FORGE_SITE_PATH:?Forge must provide the existing site checkout path.}"
cd "$FORGE_SITE_PATH"

cottontail_php="${FORGE_PHP:-php}"
cottontail_composer="${FORGE_COMPOSER:-composer}"

# Check availability without committing; disabled integration has no Git commands.
if ! "$cottontail_php" please help git:commit --no-interaction >/dev/null 2>&1; then
    printf '%s\n' 'Statamic git:commit is unavailable. Enable STATAMIC_GIT_ENABLED and check application boot/configuration.' >&2
    exit 1
fi

# Statamic can exit successfully even when its underlying Git commit/push fails.
# Require a clean checkout after flushing edits before attempting the rebase.
"$cottontail_php" please git:commit --no-interaction
cottontail_pending="$(git status --porcelain)"
if [[ -n "$cottontail_pending" ]]; then
    printf '%s\n' 'Uncommitted changes remain after git:commit. Check Git identity, hooks, and Statamic tracked paths before retrying.' >&2
    exit 1
fi

git pull --rebase --no-autostash origin "${FORGE_SITE_BRANCH:-main}"
cottontail_unpushed="$(git rev-list --count '@{u}..HEAD')"
if [[ "$cottontail_unpushed" -gt 0 ]]; then
    git push
fi
"$cottontail_composer" install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Add the site's own frontend build here if its assets are built on Forge.
# Clear config/routes/views, the content index, and old full-measure HTML before
# warming. Never reuse production HTML after switching SITE_ENV to a preview.
"$cottontail_php" artisan optimize:clear --no-interaction
"$cottontail_php" please stache:clear --no-interaction
"$cottontail_php" please static:clear --no-interaction

# Boot the Artisan kernel to read the actual config, including .env and kit defaults.
# Emit only this boolean decision, never environment values or secrets.
# shellcheck disable=SC2016 # $app is a PHP variable, not a shell variable.
cottontail_caching="$("$cottontail_php" -r 'require "vendor/autoload.php"; $app = require "bootstrap/app.php"; $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap(); echo config("statamic.static_caching.strategy") === null ? "disabled" : "enabled";')"
case "$cottontail_caching" in
    enabled) "$cottontail_php" please static:warm --no-interaction ;;
    disabled) printf '%s\n' 'Static caching is disabled; skipping static:warm.' ;;
    *) printf '%s\n' 'Could not determine the static caching strategy.' >&2; exit 1 ;;
esac

# Insert Forge's PHP-FPM reload snippet here, using the site's Forge configuration.
