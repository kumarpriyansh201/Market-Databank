#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY must be set for hosted demo." >&2
    exit 1
fi

case "${APP_URL:-}" in
    https://*) ;;
    *) echo "APP_URL must use HTTPS." >&2; exit 1 ;;
esac

if [ "${APP_DEBUG:-false}" != "false" ]; then
    echo "APP_DEBUG must be false." >&2
    exit 1
fi

# This target is intentionally a constrained public demo. Runtime dashboard
# overrides cannot accidentally turn unsupported operations back on.
export APP_ENV=production
export APP_DEBUG=false
export HOSTED_DEMO_MODE=true
export HOSTED_DEMO_EMAIL_ENABLED=false
export HOSTED_DEMO_SCHEDULING_ENABLED=false
export HOSTED_DEMO_UPLOADS_ENABLED=false
export HOSTED_DEMO_MARKET_FEEDS_ENABLED=false
export HOSTED_DEMO_AI_ENABLED=false
export AI_ENABLED=false
export MARKETS_ALLOW_AUTH_EVALUATION=false
export MARKETS_COMMERCIAL_LICENSES_VERIFIED=false
export MARKETS_ALLOW_COINGECKO_NONCOMMERCIAL=false
export SESSION_DRIVER=database
export SESSION_ENCRYPT=true
export SESSION_SECURE_COOKIE=true
export SESSION_SAME_SITE=lax
export QUEUE_CONNECTION=sync
export LOG_CHANNEL=stderr

port="${PORT:-10000}"
case "$port" in
    ''|*[!0-9]*) echo "PORT must be a numeric TCP port." >&2; exit 1 ;;
esac
if [ "$port" -lt 1024 ] || [ "$port" -gt 65535 ]; then
    echo "PORT must be between 1024 and 65535." >&2
    exit 1
fi

mkdir -p /tmp/nginx/client_temp /tmp/nginx/fastcgi_temp
sed "s/\${PORT}/$port/g" /etc/nginx/render.conf.template > /tmp/nginx.conf
php artisan config:cache

# A trusted operator can run a one-off Artisan task using the same runtime image,
# e.g. `docker run IMAGE artisan migrate --force`; the web container remains the default.
if [ "${1:-}" = "artisan" ]; then
    shift
    exec php artisan "$@"
fi

nginx -t -c /tmp/nginx.conf
exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/render.conf
