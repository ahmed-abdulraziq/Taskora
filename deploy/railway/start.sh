#!/bin/sh
# Gets a new container ready, then hands over to Supervisor. Runs at every
# start: migrations and the demo data do nothing the second time.
set -eu

cd /app

artisan() {
    setpriv --reuid=www-data --regid=www-data --init-groups env HOME=/tmp php artisan "$@"
}

# The site's own address, unless the variables name another one.
if [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
    export APP_URL="${APP_URL:-https://$RAILWAY_PUBLIC_DOMAIN}"
    export REVERB_HOST="${REVERB_HOST:-$RAILWAY_PUBLIC_DOMAIN}"
fi

# Push notifications: the Firebase key file, as one line of base64.
if [ -n "${FIREBASE_CREDENTIALS_BASE64:-}" ]; then
    install -d -m 750 -g www-data /run/taskora
    printf '%s' "$FIREBASE_CREDENTIALS_BASE64" | base64 -d > /run/taskora/firebase.json
    chown root:www-data /run/taskora/firebase.json
    chmod 640 /run/taskora/firebase.json
    export FIREBASE_CREDENTIALS=/run/taskora/firebase.json
fi
unset FIREBASE_CREDENTIALS_BASE64

# Railway picks the port.
sed "s/__PORT__/${PORT:-8080}/" /etc/nginx/taskora.conf > /run/nginx.conf

# storage/app is the volume, and starts out empty and owned by root.
mkdir -p storage/app/private storage/app/public storage/logs \
    storage/framework/cache/data storage/framework/sessions storage/framework/views
chown -R www-data:www-data storage bootstrap/cache
ln -sfn /app/storage/app/public public/storage

# The database may still be starting on the first deploy.
tries=0
until artisan migrate --force; do
    tries=$((tries + 1))
    if [ "$tries" -ge 10 ]; then
        echo 'The database did not answer, or a migration failed (see above).' >&2
        exit 1
    fi
    sleep 5
done

if [ -n "${SEED_PASSWORD:-}" ]; then
    artisan db:seed --force
fi

artisan optimize

exec supervisord -c /etc/supervisor/supervisord.conf
