#!/bin/sh
# Railway runs this before a new version goes live. If it fails, the old version stays up.
set -e
cd "$(dirname "$0")/.."
php bin/migrate.php
# Accounts can only be created once every migration is in place.
if [ -z "$MIGRATE_TO" ]; then
    php bin/create-admin.php
fi
