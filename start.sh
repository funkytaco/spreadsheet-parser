#!/bin/bash
set -e

# Create PHP-FPM runtime directory
mkdir -p /run/php-fpm
chown apache:apache /run/php-fpm

# Start PHP-FPM
php-fpm -D

# Start Apache in foreground
exec /usr/sbin/httpd -D FOREGROUND
