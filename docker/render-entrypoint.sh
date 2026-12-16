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
umask 077

# /tmp may be a fresh tmpfs on every start. Prepare the entire runtime layout
# before writing the Supabase CA, generating Nginx config, or starting services.
current_uid="$(id -u)"
prepare_private_dir() {
    path="$1"
    if [ -L "$path" ]; then
        echo "Runtime directory must not be a symbolic link: $path" >&2
        exit 1
    fi
    if [ ! -d "$path" ]; then
        (umask 077 && mkdir -p "$path") || {
            echo "Could not create runtime directory: $path" >&2
            exit 1
        }
    fi
    owner_uid="$(stat -c '%u' "$path")"
    if [ "$owner_uid" != "$current_uid" ]; then
        echo "Runtime directory is not owned by the application user: $path" >&2
        exit 1
    fi
    chmod 0700 "$path"
    if [ ! -w "$path" ]; then
        echo "Runtime directory is not writable by the application user: $path" >&2
        exit 1
    fi
}

for path in \
    /tmp/nginx \
    /tmp/nginx/client_body \
    /tmp/nginx/proxy \
    /tmp/nginx/fastcgi \
    /tmp/nginx/uwsgi \
    /tmp/nginx/scgi \
    /tmp/runtime \
    /tmp/runtime/php-upload \
    "$APP_HOME/storage" \
    "$APP_HOME/storage/app" \
    "$APP_HOME/storage/app/private" \
    "$APP_HOME/storage/app/public" \
    "$APP_HOME/storage/framework" \
    "$APP_HOME/storage/framework/cache" \
    "$APP_HOME/storage/framework/cache/data" \
    "$APP_HOME/storage/framework/sessions" \
    "$APP_HOME/storage/framework/views" \
    "$APP_HOME/storage/logs" \
    "$APP_HOME/bootstrap/cache"; do
    prepare_private_dir "$path"
done

# Use Supabase's database CA rather than assuming the pooler CA is in the
# container's generic system trust bundle. Keep the file private and fail closed.
if [ -z "${SUPABASE_DB_CA_CERT_BASE64:-}" ]; then
    echo "SUPABASE_DB_CA_CERT_BASE64 must contain the Supabase database CA certificate." >&2
    exit 1
fi
runtime_dir=/tmp/runtime
printf '%s' "$SUPABASE_DB_CA_CERT_BASE64" | base64 --decode > "$runtime_dir/supabase-ca.crt"
unset SUPABASE_DB_CA_CERT_BASE64
chmod 0600 "$runtime_dir/supabase-ca.crt"
if ! openssl x509 -in "$runtime_dir/supabase-ca.crt" -noout >/dev/null 2>&1; then
    rm -f "$runtime_dir/supabase-ca.crt"
    echo "Supabase database CA certificate is invalid or unreadable." >&2
    exit 1
fi
export DB_SSLROOTCERT="$runtime_dir/supabase-ca.crt"

# Keep the hosted demo constrained, but allow explicitly configured capabilities.
# Every feature gate and per-provider gate fails closed when unset. Provider
# licensing checks in Laravel remain a separate, mandatory authorization layer.
export APP_ENV=production
export APP_DEBUG=false
export HOSTED_DEMO_MODE=true
export HOSTED_DEMO_EMAIL_ENABLED="${HOSTED_DEMO_EMAIL_ENABLED:-false}"
export HOSTED_DEMO_SCHEDULING_ENABLED="${HOSTED_DEMO_SCHEDULING_ENABLED:-false}"
export HOSTED_DEMO_UPLOADS_ENABLED="${HOSTED_DEMO_UPLOADS_ENABLED:-false}"
export HOSTED_DEMO_MARKET_FEEDS_ENABLED="${HOSTED_DEMO_MARKET_FEEDS_ENABLED:-false}"
export HOSTED_DEMO_AI_ENABLED="${HOSTED_DEMO_AI_ENABLED:-false}"
export HOSTED_DEMO_AI_ADULTS_ONLY="${HOSTED_DEMO_AI_ADULTS_ONLY:-false}"
export AI_ENABLED="${AI_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_GOLD_API_ENABLED="${HOSTED_DEMO_PROVIDER_GOLD_API_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_ECB_ENABLED="${HOSTED_DEMO_PROVIDER_ECB_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_FRANKFURTER_ENABLED="${HOSTED_DEMO_PROVIDER_FRANKFURTER_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_AGMARKNET_ENABLED="${HOSTED_DEMO_PROVIDER_AGMARKNET_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_COINGECKO_ENABLED="${HOSTED_DEMO_PROVIDER_COINGECKO_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_BINANCE_ENABLED="${HOSTED_DEMO_PROVIDER_BINANCE_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_FINNHUB_ENABLED="${HOSTED_DEMO_PROVIDER_FINNHUB_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_TWELVE_DATA_ENABLED="${HOSTED_DEMO_PROVIDER_TWELVE_DATA_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_ALPHA_VANTAGE_ENABLED="${HOSTED_DEMO_PROVIDER_ALPHA_VANTAGE_ENABLED:-false}"
export HOSTED_DEMO_PROVIDER_RSS_NEWS_ENABLED="${HOSTED_DEMO_PROVIDER_RSS_NEWS_ENABLED:-false}"
export MARKETS_ALLOW_AUTH_EVALUATION=false
export MARKETS_COMMERCIAL_LICENSES_VERIFIED="${MARKETS_COMMERCIAL_LICENSES_VERIFIED:-false}"
export MARKETS_ALLOW_COINGECKO_NONCOMMERCIAL="${MARKETS_ALLOW_COINGECKO_NONCOMMERCIAL:-false}"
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

sed "s/\${PORT}/$port/g" /etc/nginx/render.conf.template > /tmp/runtime/nginx.conf
php artisan config:cache

# A trusted operator can run a one-off Artisan task using the same runtime image,
# e.g. `docker run IMAGE artisan migrate --force`; the web container remains the default.
if [ "${1:-}" = "artisan" ]; then
    shift
    exec php artisan "$@"
fi

nginx -t -c /tmp/runtime/nginx.conf
if [ "${1:-}" = "validate" ]; then
    exit 0
fi
exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/render.conf
