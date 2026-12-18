# ScheduledSend 1.1.2-rc.1 — acceptance gate

**Status:** pending native GitHub Actions and ASOTECH isolated LAB validation.
Keep 1.1.1 stable and the community catalog unchanged until acceptance.

## Scope and risk

The seven previously detected DATETIME columns are the six UTC fields in
glpi_plugin_scheduledsend_messages and at_utc in glpi_plugin_scheduledsend_events.
No core GLPI columns are migrated. MariaDB 10.11 TIMESTAMP has a conservative UTC
range 1970-01-01 00:00:01 through 2038-01-19 03:14:07. Values outside it, zero
dates and unexpected field definitions fail the migration. Strict SQL mode and
explicit timestamp defaults are mandatory; no implicit current timestamp or
ON UPDATE behavior. DDL auto-commits, may lock plugin tables, and is not a
transaction across both tables. Keep ScheduledSend inactive, the queue drained,
and the laboratory scheduler isolated during the upgrade. Do not run the
global GLPI timestamp migration or manually change dates.

## LAB procedure

1. Verify all Actions checks in the draft PR, then obtain the exact candidate
   tar.gz and SHA-256 from its candidate-runtime artifact, not from a stable tag.
2. Take a VM snapshot on the isolated lab. Confirm asotech-glpi-lab, glpi_lab,
   native ScheduledSend 1.1.1 active, local Mailpit, cron inactive, no deliverable
   or processing publications and no pending notification queue. The script
   intentionally refuses other environments or states.
3. On the lab, clone/checkout the exact tested commit. Run
   `sudo bash tools/qa-timestamp-lab.sh /absolute/path/scheduledsend-1.1.2-rc.1.tar.gz /absolute/path/scheduledsend-1.1.2-rc.1.sha256`.
   It checks the runtime, backs up the database and plugin, verifies all data
   using UTC data-only dump digests, tests exact schema and reinstall, and
   retains evidence and the previous runtime. It leaves general cron paused.
4. Review the resulting TSV and manifest. Never re-enable the plugin/task
   or restore files alone if a schema migration fails. Review partial DDL,
   and restore the consistent VM/database/runtime snapshot on LAB if necessary.
5. In fresh synthetic Ticket and Change objects, schedule a public follow-up
   with @mention, task, solution and approval (use independent objects for
   each kind). Verify no early or duplicate publication; run only the
   named ScheduledSend task using the native lab cron procedure after due.
   Check actual UTC due and published values under both UTC and Santo Domingo
   sessions; verify audit, reports/date filters, and Mailpit. Do not touch past
   QA fixtures or production. Retain screenshots, mail and native evidence.
6. Verify the GLPI native timestamp detector no longer selects these tables,
   and verify all original plugin rights/entity/task settings. Do not treat
   unrelated GRCManager schema differences as timestamp failure.
7. Only after LAB acceptance prepare stable 1.1.2, update the explicit release
   gate, publish through Actions, verify archive assets and update the catalog.
   Plan production separately and keep a tested rollback.
