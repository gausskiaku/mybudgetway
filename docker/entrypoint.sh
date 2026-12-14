#!/bin/sh
# MyBudgetWay — starts the app in Docker.
# Creates the secret keys on first start (kept in the "storage" volume),
# waits for the database, creates the tables, then starts the web server.
set -e
cd /var/www/html

# Database settings come from the same values as the MySQL container.
export DB_DATABASE="${DB_DATABASE:-$MYSQL_DATABASE}"
export DB_USERNAME="${DB_USERNAME:-$MYSQL_USER}"
export DB_PASSWORD="${DB_PASSWORD:-$MYSQL_PASSWORD}"
unset MYSQL_ROOT_PASSWORD

mkdir -p storage/app/public storage/app/private storage/framework/cache/data \
         storage/framework/sessions storage/framework/views storage/logs storage/app/docker
chown -R www-data:www-data storage bootstrap/cache

# Keep a value generated once in the storage volume.
keep() {
    file="storage/app/docker/$1"
    if [ ! -s "$file" ]; then
        printf '%s' "$2" > "$file"
        chmod 600 "$file"
        chown www-data:www-data "$file"
    fi
    cat "$file"
}

if [ -z "$APP_KEY" ]; then
    APP_KEY="$(keep app_key "base64:$(head -c 32 /dev/urandom | base64)")"
    export APP_KEY
fi
if [ -z "$INSTALL_TOKEN" ]; then
    INSTALL_TOKEN="$(keep install_token "$(head -c 64 /dev/urandom | base64 | tr -dc 'A-Za-z0-9' | head -c 48)")"
    export INSTALL_TOKEN
fi

# Same values for "docker compose exec app php artisan ...".
{
    echo "APP_KEY=$APP_KEY"
    echo "INSTALL_TOKEN=$INSTALL_TOKEN"
    echo "DB_DATABASE=$DB_DATABASE"
    echo "DB_USERNAME=$DB_USERNAME"
    echo "DB_PASSWORD=\"$DB_PASSWORD\""
} > .env
chown root:www-data .env
chmod 640 .env

# Wait for MySQL (up to 2 minutes).
i=0
until php -r 'try { new PDO("mysql:host=".getenv("DB_HOST").";port=".(getenv("DB_PORT") ?: 3306), getenv("DB_USERNAME"), getenv("DB_PASSWORD")); } catch (Throwable $e) { exit(1); }' 2>/dev/null; do
    i=$((i + 1))
    if [ "$i" -ge 60 ]; then
        echo "MyBudgetWay: la base de données ne répond pas / the database does not answer." >&2
        exit 1
    fi
    sleep 2
done

if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    su -s /bin/sh www-data -c "php artisan migrate --force --no-interaction"
    [ -L public/storage ] || php artisan storage:link --no-interaction >/dev/null 2>&1 || true

    if [ "${DEMO_DATA:-false}" = "true" ] && [ "$(php artisan tinker --execute='echo \App\Modules\Identity\Models\User::count();' 2>/dev/null | tail -n1)" = "0" ]; then
        su -s /bin/sh www-data -c "php artisan db:seed --force --no-interaction"
        echo "MyBudgetWay: données de démonstration ajoutées / demo data added (admin@demo.test / demo-password-1)."
    fi

    if [ ! -f storage/app/installed.lock ] && [ "$(php artisan tinker --execute='echo \App\Modules\Identity\Models\User::where("platform_role","admin")->count();' 2>/dev/null | tail -n1)" = "0" ]; then
        url="${APP_URL:-http://localhost:8080}"
        echo ""
        echo "=================================================================="
        echo " MyBudgetWay est prêt. Créez votre compte administrateur ici :"
        echo " MyBudgetWay is ready. Create your administrator account here:"
        echo ""
        echo "   ${url%/}/install/${INSTALL_TOKEN}"
        echo ""
        echo "=================================================================="
        echo ""
    fi
fi

exec "$@"
