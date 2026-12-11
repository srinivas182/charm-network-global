#!/bin/sh
# Production containers (app, horizon, scheduler) start here: settings come from the .env file mounted
# read-only at /var/www/html/.env, so config, routes, views and events are cached on every start.
set -e
php artisan optimize >/dev/null
exec "$@"
