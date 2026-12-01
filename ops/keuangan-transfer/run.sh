#!/usr/bin/env bash
# Private, one-off transfer of an audited local Finance copy. Run only after SFTP upload.
set -Eeuo pipefail
umask 0077
[[ $EUID == 0 ]] || { echo 'Run as root in the private uploaded directory.' >&2; exit 1; }
cd -- "$(dirname -- "$(readlink -f -- "$0")")"
[[ $(stat -c %u .) == 0 ]] || { echo 'Bundle must be owned by root.' >&2; exit 1; }
chmod 0700 .
for tool in php8.4 mysqldump gzip sha256sum flock curl systemctl; do command -v "$tool" >/dev/null; done
sha256sum --check --quiet SHA256SUMS
exec 9>/run/lock/siperp-release.lock
flock -n 9 || { echo 'Deployment is running; retry after it finishes.' >&2; exit 1; }
ACTIVE=$(readlink -f /var/www/siperp-deploy/current)
[[ $ACTIVE == /var/www/siperp-deploy/releases/* && -f $ACTIVE/api/artisan ]] || { echo 'Active SIPERP release not found.' >&2; exit 1; }
PHP=(/usr/bin/php8.4 -d memory_limit=256M -d display_errors=0)
"${PHP[@]}" transfer-keuangan.php plan "$ACTIVE/api" "$PWD" > preflight.json
chmod 0600 preflight.json
STATE=$("${PHP[@]}" -r '$p=json_decode(file_get_contents("preflight.json"),true,32,JSON_THROW_ON_ERROR); echo $p["state"];')
if [[ $STATE == complete ]]; then
  "${PHP[@]}" transfer-keuangan.php verify "$ACTIVE/api" "$PWD" > verification.json
  echo 'TRANSFER_ALREADY_COMPLETE: verified; no accounts or data duplicated.'
  exit 0
fi
[[ $STATE == fresh ]] || { echo 'Unexpected preflight state.' >&2; exit 1; }
STAMP=$(date -u +%Y%m%d%H%M%S)
BACKUP="$PWD/siperp-before-keuangan-$STAMP.sql.gz"
[[ ! -e $BACKUP ]] || { echo 'Backup name already exists.' >&2; exit 1; }
# The same online full-database backup method used by the installed release tooling.
mysqldump --single-transaction --quick --no-tablespaces --routines --triggers siperp | gzip > "$BACKUP"
chmod 0600 "$BACKUP"
gzip -t "$BACKUP"
BACKUP_SHA=$(sha256sum "$BACKUP" | cut -d ' ' -f 1)
echo "BACKUP_READY: $BACKUP"
[[ $(readlink -f /var/www/siperp-deploy/current) == "$ACTIVE" ]] || { echo 'Active release changed; refusing transfer.' >&2; exit 1; }
"${PHP[@]}" transfer-keuangan.php apply "$ACTIVE/api" "$PWD" preflight.json "$BACKUP" "$BACKUP_SHA" > receipt.json
"${PHP[@]}" transfer-keuangan.php verify "$ACTIVE/api" "$PWD" > verification.json
chmod 0600 receipt.json verification.json
curl -fsS --max-time 30 https://erp.lazsip.or.id/api/health
systemctl is-active siperp-worker
echo 'TRANSFER_COMPLETE: Finance data and SIP-1/SIP-2/SIP-3 verified; no service restart or old website change.'
