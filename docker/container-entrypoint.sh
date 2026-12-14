#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY must be injected from the deployment secret manager." >&2
    exit 1
fi

case "${APP_URL:-}" in
    https://*) ;;
    *) echo "APP_URL must use the approved HTTPS origin." >&2; exit 1 ;;
esac

if [ "${APP_DEBUG:-false}" != "false" ]; then
    echo "APP_DEBUG must be false in production." >&2
    exit 1
fi

php artisan config:cache
exec "$@"
