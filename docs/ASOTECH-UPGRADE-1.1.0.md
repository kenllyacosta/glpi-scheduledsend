# ASOTECH — controlled upgrade from existing ScheduledSend to 1.1.0

Use the tagged stable release only after its Actions release job is green and the exact package has passed the staging smoke in [final QA](QA-1.1.0-FINAL.md). Intended for GLPI 12.0.3 and the existing manually installed plugin; never uninstall. Commands below assume the previously verified ASOTECH layout, Ubuntu, www-data and local MariaDB. If any actual path, service, version, cron or identity differs, stop and adapt. No claim of zero downtime: a controlled maintenance window with no concurrent writers is required for coherent backup and safe code/schema replacement. Apache and MariaDB need not be stopped; arrange temporary application maintenance/access restriction independently.

## 1. SSH, stage and verify (no production changes)

```bash
cd /var/www/glpi
sudo -u www-data php bin/console --version
sudo -u www-data php bin/console plugin:list
sudo systemctl is-active apache2 mariadb cron

GLPI=/var/www/glpi
VERSION=1.1.0
WORKDIR=$(mktemp -d "$HOME/scheduledsend-upgrade.${VERSION}.XXXXXX")
(
    set -euo pipefail
    cd "$WORKDIR"
    git clone --depth 1 --branch "v$VERSION" \
      https://github.com/kenllyacosta/glpi-scheduledsend.git source
    cd source
    git rev-parse HEAD
    sha256sum -c RUNTIME-SHA256SUMS
    mkdir "$WORKDIR/scheduledsend"
    git archive HEAD setup.php hook.php src templates docs LICENSE README.md CHANGELOG.md SECURITY.md CONTRIBUTING.md RELEASE-NOTES.md RUNTIME-SHA256SUMS |
      tar -xf - -C "$WORKDIR/scheduledsend"
    cd "$WORKDIR/scheduledsend"
    grep -Fx "const PLUGIN_SCHEDULEDSEND_VERSION = '1.1.0';" setup.php
    sha256sum -c RUNTIME-SHA256SUMS
    find . -type f -name '*.php' -print0 | xargs -0 -r -n1 php -l
)
```

Compare the SHA printed by git to the successful stable release run. Stop if any command failed. Verify the download assets separately via [INSTALLATION.md](INSTALLATION.md) if using the ZIP instead. Do not copy the full checkout.

```bash
cd "$GLPI"
DB=$(sudo -u www-data php -r '
require "vendor/autoload.php";
$GLOBALS["kernel"] = new \Glpi\Kernel\Kernel();
$GLOBALS["kernel"]->boot();
global $DB;
echo $DB->doQuery("SELECT DATABASE() AS db")->fetch_assoc()["db"];
')
printf 'DB=%s\n' "$DB"
sudo mariadb "$DB" -e "
SELECT directory,version,state FROM glpi_plugins WHERE directory='scheduledsend';
SELECT id,tickets_id,kind,state,attempts,due_utc,reason
FROM glpi_plugin_scheduledsend_messages
WHERE state IN ('pending','retry_wait','processing','suspended');
SELECT id,name,state,mode,frequency,lastrun,next_run,error_count
FROM glpi_crontasks WHERE name='scheduledsendpublish';
SELECT profiles_id,rights FROM glpi_profilerights WHERE name='plugin_scheduledsend';
"
sudo crontab -u www-data -l
```

Confirm production identity, review all pending/suspended/uncertain sends with their owners, especially overdue pre-upgrade rows. Do not publish, cancel, edit or delete them automatically. Wait until no worker/request is active. If the plugin was already disabled, keep it disabled throughout upgrade. Stop if there is an unresolved processing row. Pause the existing scheduler safely during the window (not the entire cron daemon unless needed/approved), ensure no other scheduler or concurrent administrator/HTTP writer can use GLPI, and preserve the pre-existing schedule for later restoration. The GLPI maintenance and scheduler procedures are environment-specific; confirm they are effective instead of relying on deactivation alone.

## 2. Back up and verify (after controlling concurrent writes)

Confirm DB is glpi_db and actual config/data paths match the previously verified deployment. Use an approved coherent snapshot/backup and verified restore procedure, including external config, encryption keys and files. The following creates an additional private recoverable backup; secure the backup storage and check free space. Never publish it.

```bash
test "$DB" = glpi_db || { echo "Unexpected database; stop."; exit 1; }
BACKUP=$(sudo mktemp -d /root/scheduledsend-before-1.1.0.XXXXXX)
echo "$BACKUP"
sudo bash -s -- "$DB" "$BACKUP" <<'BACKUP_SCRIPT'
set -euo pipefail
umask 077
db=$1
dir=$2
test "$db" = glpi_db
test -d /etc/glpi
test -d /var/lib/glpi/files
test -d /var/www/glpi/plugins/scheduledsend
mariadb-dump --single-transaction --quick --routines --triggers --events "$db" | gzip -c > "$dir/glpi_db.sql.gz"
gzip -t "$dir/glpi_db.sql.gz"
tar -czf "$dir/glpi-files-and-plugin.tar.gz" -C / etc/glpi var/lib/glpi/files var/www/glpi/plugins/scheduledsend
tar -tzf "$dir/glpi-files-and-plugin.tar.gz" >/dev/null
cd "$dir"
sha256sum glpi_db.sql.gz glpi-files-and-plugin.tar.gz > SHA256SUMS
sha256sum -c SHA256SUMS
BACKUP_SCRIPT
```

Record complete baseline digests for historical columns of messages, events, entity settings, profile rights and cron settings (not volatile timestamps). Store privately. Schema adds typed identity fields when upgrading from older releases; compare old columns exactly, not SELECT * if new columns are added. Stop on any backup/invariant failure.

## 3. Replace only the runtime and run additive upgrade

If currently enabled, deactivate ScheduledSend via native CLI while the scheduler is paused, verify it is disabled; do not uninstall. If already inactive, no further deactivation required. In the controlled window:

```bash
(
    set -euo pipefail
    cd "$GLPI"
    sudo test -d "$GLPI/plugins/scheduledsend"
    sudo test ! -L "$GLPI/plugins/scheduledsend"
    sudo test ! -e "$GLPI/marketplace/scheduledsend"
    sudo test ! -L "$GLPI/marketplace/scheduledsend"
    sudo test ! -e "$BACKUP/previous-runtime"
    (cd "$WORKDIR/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS)
    sudo cp -a "$WORKDIR/scheduledsend" "$WORKDIR/new-runtime"
    sudo chown -R root:www-data "$WORKDIR/new-runtime"
    sudo find "$WORKDIR/new-runtime" -type d -exec chmod 0755 {} +
    sudo find "$WORKDIR/new-runtime" -type f -exec chmod 0644 {} +
    (cd "$WORKDIR/new-runtime"; sha256sum -c RUNTIME-SHA256SUMS)
    sudo mv "$GLPI/plugins/scheduledsend" "$BACKUP/previous-runtime"
    sudo mv "$WORKDIR/new-runtime" "$GLPI/plugins/scheduledsend"
    (cd "$GLPI/plugins/scheduledsend"; sha256sum -c RUNTIME-SHA256SUMS)
    sudo -u www-data php bin/console plugin:install scheduledsend --username=glpi --force
    sudo -u www-data php bin/console plugin:list
)
```

If either move or installation failed, stop; do not reactivate/force cron. Consult [ROLLBACK.md](ROLLBACK.md). Only before a schema write is confirmed can a code-only rollback be considered safe. Never restore DB over a live instance without checking concurrent writes and the approved recovery plan.

## 4. Verify and consciously resume

```bash
sudo mariadb "$DB" -e "
SELECT directory,version,state FROM glpi_plugins WHERE directory='scheduledsend';
SELECT itemtype,kind,state,COUNT(*) AS cantidad
FROM glpi_plugin_scheduledsend_messages GROUP BY itemtype,kind,state;
SELECT id,itemtype,tickets_id,changes_id FROM glpi_plugin_scheduledsend_messages
WHERE NOT ((itemtype='Ticket' AND tickets_id>0 AND changes_id=0)
       OR (itemtype='Change' AND changes_id>0 AND tickets_id=0));
SELECT COUNT(*) AS eventos FROM glpi_plugin_scheduledsend_events;
SELECT profiles_id,rights FROM glpi_profilerights WHERE name='plugin_scheduledsend';
SELECT id,name,state,mode,frequency,param,hourmin,hourmax,lastrun,next_run,error_count
FROM glpi_crontasks WHERE name='scheduledsendpublish';
SELECT id,itemtype,tickets_id,changes_id,kind,state,attempts,due_utc,reason
FROM glpi_plugin_scheduledsend_messages
WHERE state IN ('pending','retry_wait','processing','suspended');
"
```

Require version 1.1.0, zero invalid typed identities, preserved historical digests/rights/settings and reviewed queue. Activation is intentionally separate: only after operator approval of all pending deliveries, run `sudo -u www-data php /var/www/glpi/bin/console plugin:activate scheduledsend`, verify plugin list, check the native configuration/repository links and enabled entity policies. Restore only the prior intended scheduler (no duplicate cron entry; no --force). Keep any previously intentionally disabled task/profile unchanged unless explicitly authorized. Check last/next run and errors after normal cron, monitor real notifications without creating test messages on customer tickets. If the old plugin or schedule was intentionally disabled, leave it that way pending approval. End maintenance only after validation and retain backup.
