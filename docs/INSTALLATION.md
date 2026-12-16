# Install / upgrade
Target GLPI 12.0.3, PHP 8.3 (DOM, fileinfo, mysqli), MariaDB 10.11. Use the official release asset with root `scheduledsend/`, not the automatic source archive. Compare the provided checksum with the downloaded archive and run `sha256sum -c RUNTIME-SHA256SUMS` inside the extracted folder. Run PHP lint before use.

1. Verify versions, native GLPI system requirements, actual web root, file/config storage, rights and existing plugin locations (plugins/marketplace). Ensure no duplicate installation.
2. Back up database, code, external configuration, encryption keys and document storage; test recovery in a clone. Stop GLPI scheduler(s), concurrent web/API/automation writes in a maintenance window, verify no running task. Do not pause unrelated services unnecessarily.
3. Fresh installation only: copy the technical folder to plugins/scheduledsend, using read-only code ownership for the web account. From GLPI root, with the actual web-service account and authorized native administrator:
   ```bash
   sudo -u www-data php bin/console plugin:install scheduledsend --username=glpi
   sudo -u www-data php bin/console plugin:activate scheduledsend
   sudo -u www-data php bin/console plugin:list
   ```
   Replace the administrator name if different. For existing installations use the upgrade procedure below. Verify version and native automatic action after activation. It is disabled by default on fresh install. Do not blindly rerun an interrupted install.
4. Grant selected profile rights and configure entity settings. Native GLPI profile and entity rights still apply. See ADMIN-GUIDE.md. Pilot only after staging acceptance; keep attachments disabled and avoid scheduled solutions.
5. Configure native `scheduledsendpublish` as Scheduled/CLI, 60 s, batch 20, with regular GLPI external scheduler. Check existing cron first, no duplicates. Verify one due message, native object, expected notification audience, zero duplicates and cron logs.
 
## Upgrade
From the tested 0.1.1 baseline: validate a clone first; take backup, pause schedulers and ensure no pending/retry/processing/uncertain rows before cutover (resolve without blind requeue). Export data digests over existing columns, all audit events and existing permissions before and after. Deactivate the plugin, move its directory out of the served tree, install the new directory, then run `plugin:install scheduledsend --username=glpi --force` from GLPI root, check schema and data/permission digests, then activate. Verify cron settings before resuming. No uninstall, no destructive SQL. Do not upgrade an unknown version using this path. Restore compatible snapshots, not just old code; see ROLLBACK.md.

Reference: https://help.glpi-project.org/documentation/cli and https://help.glpi-project.org/documentation/modules/configuration/plugins.
