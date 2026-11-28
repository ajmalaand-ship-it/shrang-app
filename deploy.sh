#!/bin/bash
cd /home/shrang/laravel-app
daily_log="storage/logs/laravel-$(date +%F).log"
if [ -e "$daily_log" ]; then
    log_owner="$(stat -c '%U:%G' "$daily_log")"
    if [ "$log_owner" != "shrang:shrang" ] || ! runuser -u shrang -- test -w "$daily_log"; then
        echo "WARNING: $daily_log must be owned by shrang:shrang and writable by shrang (current owner: $log_owner)." >&2
    fi
else
    echo "WARNING: $daily_log does not exist yet; verify storage/logs is writable by shrang before deployment." >&2
fi
git pull origin main
php artisan config:clear
php artisan cache:clear
php artisan view:clear
php artisan route:clear
systemctl restart shrang-worker
echo "Deploy complete. Worker restarted."
