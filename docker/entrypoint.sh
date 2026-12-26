#!/bin/sh
# Settings arrive as environment variables from Kubernetes, so they are cached at start, not at build time.
set -e
php artisan config:cache
php artisan route:cache
exec docker-php-entrypoint "$@"
