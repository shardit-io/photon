#!/bin/sh

set -eu

cd /var/www

php artisan migrate --force
php artisan db:seed
