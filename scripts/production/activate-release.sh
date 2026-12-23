#!/usr/bin/env bash
set -euo pipefail
umask 027

release=${1:?Berikan path absolut release yang sudah disiapkan.}
domain=${2:?Berikan domain aplikasi HTTPS.}
database=${3:?Berikan nama database aplikasi.}
mode=${4:-deploy}
base=/srv/aquacrab

[[ $EUID == 0 ]] || { echo 'Jalankan dengan sudo di server produksi.' >&2; exit 1; }
[[ "$mode" == deploy || "$mode" == rollback-compatible ]] || { echo 'Gunakan deploy atau rollback-compatible.' >&2; exit 1; }
[[ "$domain" =~ ^[A-Za-z0-9.-]+$ && "$database" =~ ^[A-Za-z0-9_]+$ ]] || exit 1
[[ -d "$release" ]] || exit 1
release=$(realpath -e -- "$release")
[[ "$(dirname -- "$release")" == "$base/releases" && "$release" =~ ^/srv/aquacrab/releases/[a-zA-Z0-9._-]+$ ]] || exit 1
[[ -f "$release/artisan" && -f "$release/vendor/autoload.php" && -L "$release/.env" ]] || exit 1
[[ "$(realpath -e "$release/.env")" == /etc/aquacrab/app.env ]] || exit 1
[[ -x /usr/local/sbin/aquacrab-backup && "$(stat -c '%U' /usr/local/sbin/aquacrab-backup)" == root ]] || exit 1

exec 9>/run/lock/aquacrab-deployment.lock
flock -n 9 || { echo 'Deployment AquaCrab sedang berjalan.' >&2; exit 1; }

old_release=''
if [[ -L "$base/current" ]]; then
    old_release=$(realpath -e -- "$base/current")
    [[ "$old_release" == "$base/releases/"* && "$old_release" != "$release" ]] || exit 1
fi

artisan() {
    local directory=$1
    shift
    ( cd "$directory"; runuser -u aquacrab -- /usr/bin/php8.4 artisan "$@" --no-interaction )
}

/usr/sbin/nginx -t
artisan "$release" config:clear
artisan "$release" app:check-production-readiness --domain="$domain" --database="$database"
install_url="https://$domain/"
install_hash=$(printf '%s' "$install_url" | sha256sum)
qrencode -o "$release/public/build/pwa-install-${install_hash%% *}.png" -s 6 -m 4 "$install_url"
chmod 0644 "$release/public/build/pwa-install-${install_hash%% *}.png"
artisan "$release" optimize

if [[ "$mode" == deploy ]]; then
    [[ -r /etc/aquacrab/migrate.env && -r /etc/aquacrab/mysql-backup.cnf ]] || exit 1
    systemd-run --quiet --wait --pipe --collect \
        --property=User=aquacrab-mqtt --property=Group=aquacrab --property=SupplementaryGroups=aquacrab-mqtt \
        --property=WorkingDirectory="$release" --property=EnvironmentFile=/etc/aquacrab/mqtt-ingest.env \
        --setenv=APP_CONFIG_CACHE=/run/aquacrab-mqtt-preflight.php \
        /usr/bin/php8.4 artisan app:check-production-readiness --mqtt --no-interaction
fi

if [[ -n "$old_release" ]]; then
    artisan "$old_release" down --retry=60
fi

systemctl stop aquacrab-mqtt.service aquacrab-queue.service aquacrab-schedule.timer aquacrab-schedule.service aquacrab-backup.timer aquacrab-backup.service

if [[ "$mode" == deploy ]]; then
    snapshot=$(/usr/local/sbin/aquacrab-backup "$database")
    printf 'Backup deployment: %s\n' "$snapshot"
    systemd-run --quiet --wait --pipe --collect \
        --property=User=aquacrab --property=Group=aquacrab --property=WorkingDirectory="$release" \
        --property=EnvironmentFile=/etc/aquacrab/migrate.env \
        --setenv=APP_CONFIG_CACHE=/run/aquacrab-migration-config.php \
        /usr/bin/php8.4 artisan migrate --force --no-interaction
fi

next_link="$base/.current-$$"
ln -s -- "$release" "$next_link"
mv -Tf -- "$next_link" "$base/current"

systemctl reload php8.4-fpm.service
artisan "$release" up
curl --fail --silent --show-error --max-time 10 --retry 3 --resolve "$domain:443:127.0.0.1" "https://$domain/ready"
printf '\n'

systemctl start aquacrab-mqtt.service aquacrab-queue.service aquacrab-schedule.timer aquacrab-backup.timer
systemctl is-active aquacrab-mqtt.service aquacrab-queue.service aquacrab-schedule.timer aquacrab-backup.timer
printf 'Release aktif: %s\n' "$release"
