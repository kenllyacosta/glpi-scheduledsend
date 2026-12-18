# ASOTECH — controlled production upgrade to ScheduledSend 1.1.2

**Do not execute until the stable GitHub release and both archive hashes are verified.** Target: host `vmi3832166`, `/var/www/glpi`, database `glpi_db`, active manually installed ScheduledSend 1.1.1, GLPI 12.0.3. Rehearse this exact stable package in staging first, including visual local time/mentions and reverse cross-type ACL if feasible.

## 1. Approve and prepare the window

- Record an approved change, maintenance window, operator, verified recent recoverable VM/database/files/config snapshot and rollback decision owner. Keep sensitive backups private and copy them off-host.
- Verify Apache/MariaDB, current plugin version, site availability, free disk space and correct GLPI database. Review pending, processing, retry_wait, suspended and failed messages; do not discard, cancel, or force publication in order to pass.
- Freeze interactive writes to GLPI during migration using the approved maintenance/access procedure; exclude other API clients and workers. Pause **only the GLPI scheduler entry/timer** (including alternate schedulers and web cron), wait for active workers to exit. Do not stop Apache, MariaDB or the OS cron daemon. Record the exact prior schedule and restore it only after verification. If this cannot be guaranteed, do not proceed.

## 2. Obtain the immutable package

Run as the normal administrative user. Use an isolated local directory and the exact stable tag.

```bash
WORKDIR=$(mktemp -d "$HOME/scheduledsend-112.XXXXXX")
cd "$WORKDIR"
BASE=https://github.com/kenllyacosta/glpi-scheduledsend/releases/download/v1.1.2
for FILE in scheduledsend-1.1.2.tar.gz scheduledsend-1.1.2.zip scheduledsend-1.1.2.sha256; do
    curl --fail --location --retry 3 --output "$FILE" "$BASE/$FILE" || break
done
sha256sum -c scheduledsend-1.1.2.sha256
```

Do not continue unless both archives are OK; compare the checksum file to the verified release record. Obtain the production upgrade helper from the **same immutable v1.1.2 tag** (review the source before executing):

```bash
curl -fsSL https://raw.githubusercontent.com/kenllyacosta/glpi-scheduledsend/v1.1.2/tools/upgrade-asotech-112.sh -o upgrade-asotech-112.sh
bash -n upgrade-asotech-112.sh
sudo bash upgrade-asotech-112.sh "$WORKDIR"
```

The helper confirms the host/database/GLPI/plugin versions, verifies both archive digests, safe TAR paths and runtime hashes, records service/queue/schema state, requires explicit operator confirmation of the write freeze, scheduler isolation and verified snapshot, captures full SQL and runtime backups, performs the native install and compares UTC data-only digests and exact schema/rights/task settings before activation. The old runtime is retained outside GLPI. It does **not** run a global migration, modify scheduler configuration, uninstall, reset messages, or automatically restore a database. It does not test real tickets. If any check fails, keep access/scheduler isolated and review evidence; do not rerun blindly.

## 3. Acceptance and reopening

On success review the private evidence printed by the helper, including `resultados.tsv`, `before-columns.tsv`, `after-columns.tsv`, matching data digests and `SHA256SUMS`. Check that the UI migration warning for the plugin's two tables is gone (other warnings are separate), configuration link and reports work. Verify local time display with a QA user; use only approved synthetic objects and safe notification recipients. Confirm no unplanned queued mail or message publication. Resume the **original** GLPI scheduler configuration, restore normal access, confirm cron advances with error_count=0 across at least two intervals, check Apache/MariaDB/cron and site HTTP, and attach sanitized evidence to the change record. Never publish a real test notification without authorization.

## 4. Abort and rollback

If failure occurred before schema changes, preserve evidence and inspect the exact runtime/database registration. If DDL began, restoring only 1.1.1 code is unsafe: TIMESTAMP conversions auto-commit. Keep ScheduledSend inactive and the scheduler/access frozen. Preserve the failed runtime, schema and logs; restore a consistent pre-change VM/database/files/runtime checkpoint **first in an isolated clone** and reconcile any legitimate post-checkpoint changes or notifications before authorized production recovery. Do not automatically overwrite the live database, delete tables or retry uncertain messages. See [ROLLBACK.md](ROLLBACK.md).
