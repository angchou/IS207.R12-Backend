#!/usr/bin/env bash
set -euo pipefail

# Ensure local public storage symlink exists (fallback when Supabase Storage is not set)
php artisan storage:link --force || true

# Run idempotent schema migrations and seed default reference data
php artisan migrate --force
php artisan db:seed --force

# Cache configuration and routes for production performance
php artisan config:cache
php artisan route:cache

PORT="${PORT:-8000}"
exec php artisan serve --host=0.0.0.0 --port="${PORT}"
