# ScheduledSend 1.1.2 — QA closure (2026-12-18)

**Decision:** automated candidate acceptance passed; owner directed stable promotion after disclosure of outstanding and historical-only controls. This is a scoped release decision, not an assertion that all manual or recovery scenarios passed on this candidate.

Candidate: `82e2663ea35c08ffd958d1bc9dc82ba348326d94`, [PR #12](https://github.com/kenllyacosta/glpi-scheduledsend/pull/12). Native [CI #67](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50213527095) and [Marketplace technical review #22](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50213527066) succeeded. Marketplace technical review is not listing approval.

| Evidence | Result |
| --- | --- |
| LAB migration and native reinstall: exactly seven TIMESTAMP fields; UTC row digests, nullability/defaults, settings and native detector | PASS |
| Verified full SQL/runtime backup and manifests; unchanged historical rows/settings | PASS |
| Runtime repair and continued QA; historical failed runs retained, candidate hashes unchanged | PASS |
| Ticket and Change HTTP config 303/200/403, ACL, mentions, tasks, solutions, approval requests and authenticated answers | PASS |
| SQL session UTC parity before/after due across five zones; DST, ambiguous/nonexistent time and 2038 policy | PASS |
| Real named GLPI publication action after due, no early delivery, Mailpit exact native parity, repeats without duplicates | PASS |
| CSV/audit filters, synthetic-user cleanup, historical data and evidence integrity | PASS |
| Ticket → Change cross-type token rejected with 403 and no writes | PASS |
| Change → Ticket cross-type token | PENDING — no safe homonymous fixture; RC2 bidirectional evidence historical only |
| UI local time/time zone, TinyMCE keyboard/autocomplete | PENDING — no new manual observation supplied |
| General scheduler, fault/race, attachments/calendar, clone restore | NOT-REPEATED — prior releases' scoped evidence only |

Migration evidence: `scheduledsend-qa-112.GzKrWF`. Continuation verifies earlier failed functional `scheduledsend-qa-112-functional.3z49x9`, Ticket `scheduledsend-qa-112-type.hMXIwf`, repair `scheduledsend-qa-112-repair.Epbf1Z`. Consolidated and Ticket/Change SHA256SUMS checks were all OK in the operator transcript (private transcript SHA-256 `a250725df24e8f5b39487fba260ed9dfdadd00b20d94c8fabbc496086df63278`). No database dump, personal information or private log is published. General cron stayed paused; named action used --force only after due for two waves (plus repetitions). No test of permanent scheduler recovery or simulated partial DDL interruption was repeated. The verified backup and code/schema recovery procedure remain mandatory.

Stable promotion changes version metadata, runtime manifest, release gate, catalog transition marker and documentation only. Functional PHP apart from the version constant is unchanged. Verify the stable archive on staging before production. Production is not part of this QA closure.

## Original candidate acceptance procedure (retained)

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
