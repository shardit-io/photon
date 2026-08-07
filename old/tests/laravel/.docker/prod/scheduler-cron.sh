#!/bin/sh

set -eu

cat >/etc/cron.d/laravel-scheduler <<'EOF'
* * * * * www-data cd /var/www && php artisan schedule:run --no-interaction >> /proc/1/fd/1 2>> /proc/1/fd/2
EOF

chmod 0644 /etc/cron.d/laravel-scheduler

exec cron -f
