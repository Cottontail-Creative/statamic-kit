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

# Flush pending CP edits synchronously, using Statamic's own commit/push logic.
# Any commit or push failure stops here, before pulling code or installing it.
"$cottontail_php" please git:commit --no-interaction
git pull --rebase --no-autostash origin "${FORGE_SITE_BRANCH:-main}"
"$cottontail_composer" install --no-dev --no-interaction --prefer-dist --optimize-autoloader

# Add the site's own frontend build here if its assets are built on Forge.
# Clear config/routes/views, the content index, and old full-measure HTML before
# warming. Never reuse production HTML after switching SITE_ENV to a preview.
"$cottontail_php" artisan optimize:clear --no-interaction
"$cottontail_php" please stache:clear --no-interaction
"$cottontail_php" please static:clear --no-interaction
"$cottontail_php" please static:warm --no-interaction
