#!/bin/bash
set -e

echo "[entrypoint] Creating directory symlinks..."
# Treat each destination as the link itself, even if it already points to a directory.
# Following that directory would create public/theme/theme and a fake Moodle plugin.
ln -sfnT /var/www/html/learning/public/theme /var/www/html/learning/theme
ln -sfnT /var/www/html/learning/public/pix /var/www/html/learning/pix
echo "[entrypoint] Symlinks created."

echo "[entrypoint] Clearing Moodle theme & template caches..."
rm -rf /var/moodledata/localcache/*
rm -rf /var/moodledata/cache/*
echo "[entrypoint] Cache folders deleted."

echo "[entrypoint] Running Moodle CLI cache purge..."
su -s /bin/bash -c "/usr/local/bin/php /var/www/html/learning/admin/cli/purge_caches.php" www-data || true
echo "[entrypoint] CLI cache purge complete."

echo "[entrypoint] Starting Apache..."
exec apache2-foreground
