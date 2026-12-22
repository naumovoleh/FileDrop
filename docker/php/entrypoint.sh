#!/bin/sh
set -eu

# Native Linux bind mounts retain the checkout owner's UID. Docker Desktop
# can present the same checkout as owned by the current container user.
uid=$(stat -c %u /workspace)
if [ "$uid" -ne 0 ] && [ "$uid" -ne "$(id -u www-data)" ]; then
    usermod -o -u "$uid" www-data
    chown www-data /var/run/apache2 /var/lock/apache2
fi

# Only adjust Docker volumes, never the source tree or its parent directories.
for dir in /run/filedrop /run/broker /workspace/storage/app/private; do
    if mountpoint -q "$dir" && [ "$(stat -c %u "$dir")" -ne "$(id -u www-data)" ]; then
        chown -R www-data "$dir"
    fi
done

if [ "${1:-}" = apache2-foreground ]; then
    # Apache reopens the container log pipes through /dev/stdout and /dev/stderr.
    chown www-data /dev/stdout /dev/stderr
fi

exec setpriv --reuid=www-data --regid=www-data --clear-groups docker-php-entrypoint "$@"
