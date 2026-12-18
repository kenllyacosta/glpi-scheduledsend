# Installation and upgrade — v1.2.0

The tagged commands below install v1.2.0 only after successful publication by GitHub Actions. Until then, use the latest verified stable release. See the [release gate](RELEASE-GATE-1.2.0.md), [candidate QA](QA-1.2.0-rc.1.md) and the [historical ASOTECH controlled upgrade example for v1.1.0](ASOTECH-UPGRADE-1.1.0.md).

Target: GLPI 12.0.3, PHP 8.3 (DOM, fileinfo, mysqli), MariaDB 10.11. Commands below assume Ubuntu, GLPI at `/var/www/glpi`, web user `www-data` and an authorized administrator named `glpi`; adapt these after inspecting your instance. Use a trusted shell account. No changes to GLPI core.

## 1. Preflight and backup

```bash
cd /var/www/glpi
sudo -u www-data php bin/console --version
sudo -u www-data php bin/console plugin:list
php -v
sudo crontab -u www-data -l
```

Confirm actual plugin directories (including Marketplace), database, external config, encryption keys, file/document storage, and the currently configured external scheduler. Back up the database, code and files coherently; verify restore on an isolated clone. Obtain a maintenance window for upgrade or when concurrent writers cannot be controlled. Fresh installation creates plugin tables and permission/action records; running it online is not a zero-downtime guarantee. Do not run regression or fault injection on production.

If ScheduledSend already exists, **use the upgrade section, not the fresh-install commands**.

## 2. Download verified release assets (recommended)

```bash
VERSION=1.2.0
BASE="https://github.com/kenllyacosta/glpi-scheduledsend/releases/download/v${VERSION}"
WORKDIR=$(mktemp -d)
(
    set -euo pipefail
    cd "$WORKDIR"
    for file in "scheduledsend-$VERSION.zip" "scheduledsend-$VERSION.tar.gz" "scheduledsend-$VERSION.sha256"; do
        curl --fail --silent --show-error --location --retry 3 "$BASE/$file" -o "$file"
    done
    sha256sum -c "scheduledsend-$VERSION.sha256"
    unzip -t "scheduledsend-$VERSION.zip"
    unzip -q "scheduledsend-$VERSION.zip"
    cd scheduledsend
    sha256sum -c RUNTIME-SHA256SUMS
    find . -name '*.php' -type f -print0 | xargs -0 -r -n1 php -l
)
```

Stop on any failure. Do not install GitHub's automatic **Source code** archive. The release assets are produced only after CI succeeds.

## 3. Alternative: install directly from the exact Git tag

No ZIP or Composer is required for this route. Use a fresh working directory outside GLPI. Confirm the tag/commit against the successful GitHub release workflow before proceeding.

```bash
VERSION=1.2.0
WORKDIR=$(mktemp -d)
(
    set -euo pipefail
    git clone --depth 1 --branch "v$VERSION" https://github.com/kenllyacosta/glpi-scheduledsend.git "$WORKDIR/source"
    cd "$WORKDIR/source"
    git rev-parse HEAD
    sha256sum -c RUNTIME-SHA256SUMS
    mkdir "$WORKDIR/scheduledsend"
    git archive HEAD setup.php hook.php logo.png src templates public docs LICENSE README.md CHANGELOG.md SECURITY.md CONTRIBUTING.md RELEASE-NOTES.md RUNTIME-SHA256SUMS |
        tar -xf - -C "$WORKDIR/scheduledsend"
    cd "$WORKDIR/scheduledsend"
    sha256sum -c RUNTIME-SHA256SUMS
    find . -name '*.php' -type f -print0 | xargs -0 -r -n1 php -l
)
```

The root `logo.png` and `public/` directory are included in the v1.2.0 runtime and manifest. The immutable v1.1.0 tag does not contain this root file. See [plugin branding](BRANDING.md).

Do not copy a full Git checkout (including .git or developer tools) into the GLPI plugin directory. The two routes above both produce a verified runtime in `$WORKDIR/scheduledsend`.

## 4. Fresh install and activation

Use only after confirming no existing ScheduledSend data, registration or other plugin folder anywhere in GLPI. Replace the administrator name when required. In a controlled window:

```bash
(
    set -euo pipefail
    sudo test ! -e /var/www/glpi/plugins/scheduledsend
    sudo test ! -L /var/www/glpi/plugins/scheduledsend
    sudo test ! -e /var/www/glpi/marketplace/scheduledsend
    sudo test ! -L /var/www/glpi/marketplace/scheduledsend
    sudo cp -a "$WORKDIR/scheduledsend" /var/www/glpi/plugins/
    sudo chown -R root:www-data /var/www/glpi/plugins/scheduledsend
    sudo find /var/www/glpi/plugins/scheduledsend -type d -exec chmod 0755 {} +
    sudo find /var/www/glpi/plugins/scheduledsend -type f -exec chmod 0644 {} +
    cd /var/www/glpi/plugins/scheduledsend
    sha256sum -c RUNTIME-SHA256SUMS
)
```

```bash
cd /var/www/glpi
sudo -u www-data php bin/console plugin:install scheduledsend --username=glpi
sudo -u www-data php bin/console plugin:activate scheduledsend
sudo -u www-data php bin/console plugin:list
```

Fresh install defaults: all eight permissions for native Super-Admin profiles with configuration-update rights; zero for other profiles; automatic action Scheduled/CLI, every 60 seconds, batch 20, hours 0–24. If installation is interrupted, stop and investigate (do not uninstall or blindly retry). A partial installation or later upgrade does not reset permissions or enable a disabled action.

## 5. Configure entity scope and start the native scheduler

- Administration → Profiles → Scheduled sends: grant only needed rights to pilot central profiles. Super-Admin defaults do not override native ACLs. Log out and back in after editing rights.
- Administration → Entities → Scheduled sends: explicitly enable/disable every relevant entity, including root; missing configuration defaults to enabled. Set a calendar if using next business day, suspend on ticket/change update, keep attachments disabled. Use only follow-ups initially; per-type switches are not implemented.
- Setup → Automatic actions → `scheduledsendpublish`: verify Scheduled, CLI, 60 seconds and intended batch/window. On upgrade existing settings are preserved and the operator can enable a previously disabled action explicitly.
- Check if the GLPI scheduler already exists; never create a duplicate.

```bash
sudo crontab -u www-data -l
sudo systemctl is-active cron
sudo grep -R -n 'front/cron.php' /etc/crontab /etc/cron.d 2>/dev/null
```

If no scheduler exists (including systemd timers, other users' cron entries or managed jobs), use `sudo crontab -u www-data -e` to add exactly one entry:

```cron
* * * * * /usr/bin/php /var/www/glpi/front/cron.php
```

GLPI's regular CLI task runs every minute. Never use permanent `--force`. ScheduledSend does not create or change OS cron. The dashboard shows disabled/recent/stale state. Verify with the actual GLPI database name (shown here as `glpi_db`):

```bash
sudo mariadb glpi_db -e "
SELECT id,name,state,mode,frequency,param,lastrun,next_run,error_count
FROM glpi_crontasks WHERE name='scheduledsendpublish';
SELECT state,COUNT(*) AS count FROM glpi_plugin_scheduledsend_messages GROUP BY state;"
```

For initial acceptance, schedule a private follow-up in an internal synthetic ticket in an isolated environment, wait for the real scheduler, confirm one native follow-up, expected recipient privacy, one attempt and no early or duplicate publication. Check the actual email audience. Complete a verified restore and native integration regression before enabling production use.

## 6. Upgrade from 1.1.2, 1.1.1, 1.1.1-rc.1, 1.1.0, 1.1.0-rc.1/rc.2, 1.0.0, 0.9.0-rc.1 or the laboratory 0.1.1 baseline

Test the exact new package on a clone first and back up code, configuration, encryption keys, DB and documents. Schedule a controlled window, pause ScheduledSend and relevant concurrent writers, wait for active processes to finish, and resolve pending/processing/uncertain messages without blind requeue. Do not uninstall, delete data, or run schema-changing commands against an unknown version. Preserve historical digests, rights and cron settings before changes.

Deactivate the old plugin using the native CLI, move the old runtime out of the served plugin directories into a private backup, copy the verified new runtime in its place with read-only code ownership. Then run:

```bash
cd /var/www/glpi
sudo -u www-data php bin/console plugin:install scheduledsend --username=glpi --force
sudo -u www-data php bin/console plugin:list
```

Verify additive schema, preexisting rows/events, profile grants and action settings against the backup before activating:

```bash
sudo -u www-data php bin/console plugin:activate scheduledsend
sudo -u www-data php bin/console plugin:list
```

Existing rights (including intentional zero grants) and cron settings (including disabled state) are preserved on an upgrade without uninstall. After uninstall or partial installation, missing grants default to zero and a missing action defaults to Disabled; removed settings cannot be reconstructed. To get the new fresh-install defaults on an existing installation, explicitly grant the required Super-Admin rights in the profile UI and set the action Scheduled/CLI in GLPI. Do not bypass native ACLs. Re-enable only intended tasks and integrations after validation. See [ROLLBACK.md](ROLLBACK.md); restoring an old database discards newer writes, and code-only downgrade with new rows is unsafe.

References: https://help.glpi-project.org/documentation/cli and https://help.glpi-project.org/documentation/modules/configuration/crontasks.
