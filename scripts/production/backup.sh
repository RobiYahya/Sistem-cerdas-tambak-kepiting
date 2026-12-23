#!/usr/bin/env bash
set -euo pipefail
umask 077

database=${1:?Berikan nama database AquaCrab.}
backup_root=${AQUACRAB_BACKUP_ROOT:-/srv/aquacrab/backups}
mysql_defaults=${AQUACRAB_BACKUP_MYSQL_DEFAULTS:-/etc/aquacrab/mysql-backup.cnf}

[[ "$database" =~ ^[[:alnum:]_]+$ ]] || { echo 'Nama database tidak valid.' >&2; exit 1; }
[[ -r "$mysql_defaults" ]] || { echo 'Konfigurasi backup MySQL tidak ditemukan.' >&2; exit 1; }

mkdir -p -- "$backup_root"
snapshot_dir=$(mktemp -d "$backup_root/$(date -u +%Y%m%dT%H%M%SZ).XXXXXXXX")
mysqldump --defaults-extra-file="$mysql_defaults" \
    --single-transaction --quick --no-tablespaces --set-gtid-purged=OFF --skip-column-statistics \
    -- "$database" | gzip > "$snapshot_dir/mysql.sql.gz"
gzip -t "$snapshot_dir/mysql.sql.gz"

(
    cd "$snapshot_dir"
    sha256sum mysql.sql.gz > SHA256SUMS
    touch COMPLETE
)
printf '%s\n' "$snapshot_dir"
