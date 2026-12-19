# QA candidate v1.2.0-rc.1 — Issue #14

**Status: pending native LAB acceptance.** Use only the isolated ASOTECH lab (host `asotech-glpi-lab`, database `glpi_lab`), GLPI 12.0.3, loopback Mailpit with no delivery/relay, verified VM snapshot and exclusive QA users. No production installation, stable tag or catalog update is authorized.

## Upgrade evidence

Obtain the `candidate-runtime` artifact from the successful GitHub Actions run for the exact candidate commit. Extract it in a new directory and verify both archive digests:

```bash
cd /path/to/candidate-runtime
sha256sum -c scheduledsend-1.2.0-rc.1.sha256
sudo bash /path/to/repository/tools/qa-ux-lab.sh \
    "$PWD/scheduledsend-1.2.0-rc.1.tar.gz" \
    "$PWD/scheduledsend-1.2.0-rc.1.sha256"
```

Pause and isolate the general LAB cron beforehand; ensure no worker is running, no deliverable/uncertain send exists and the notification queue is empty. The script refuses other hosts, databases, versions and non-isolated cron; it checks the old and new runtime manifests, seven UTC TIMESTAMP columns, full plugin history and rights/settings digests, verifies a backup, and uses native plugin install/activate. It leaves cron isolated and does not run any migration command. Never delete an uncertain message or restore only code after a failed upgrade. Review evidence and restore the verified VM snapshot if necessary. Historical suspended rows remain untouched.

## Visual and functional gates

Create dedicated synthetic Ticket and Change objects with active QA authors, actors/approvers and profiles. Never reuse deactivated fixtures or real objects. For every row document expected vs actual, screenshot filename, synthetic object ID, and PASS/FAIL. Do not use the stable release as evidence of the changed UI.

| Gate | Procedure and expected result |
|---|---|
| Navigation/admin | Installed plugins → ScheduledSend wrench: own configuration page, Configuration/Reports/Reconciliation/Cron status, no Plugins sidebar report item. Change active entity; settings must display that entity's values. Existing native entity/profile tabs still work. |
| Navigation/read-only | Existing central profile granted plugin READ, native access to QA Ticket/Change, no MANAGE/RECOVER/administration: open Scheduled sends → Open ScheduledSend → Reports; own authorized rows and CSV only. Direct general/recovery/diagnostics URLs and unauthorized report scope/audit/CSV must return 403. Without READ direct reports and CSV denied. |
| Follow-up | Type first, private by default, no approver/duration; public permits eligible @/attachments only when configured. Switch types, retain ordinary draft text, no early publication. |
| Task | Duration appears, seconds remain canonical, HH:MM:SS preview updates. Incompatible stale approver removed. Private/public policies unchanged. |
| Solution | Public forced; publish-if-changed not available; appropriate editor/attachment controls. Switch away restores safe private default. |
| Approval | Public forced; native approver list only, no attachments or mention selector; no publish-if-changed. No approver grants added. |
| Editor | Both item types: use real TinyMCE @ selector, arrows and Enter; change visibility/type and confirm content persists, structured mentions stripped only on incompatible transition; ensure one body is submitted. Exercise asynchronous tab reload and validation-error redisplay, including hidden/collapsed fields. |
| Scheduling | Switch presets/custom and IANA zone; custom time retained when toggling preset. Exact server-calculated scheduled local date/zone and UTC correspond. Test midnight, DST gap/overlap, invalid zone, bounds; verify no hidden invalid date blocks preset submission. |
| Edit/cancel | Existing kind, visibility and approver remain immutable. Edit body/date and cancel only own eligible pending sends; errors expand details and retain authorized inputs. |
| Attachment | Local scanner available/enabled: safe synthetic .txt, no file when private/approval or scanner disabled; multipart native link exactly once, reject prohibited file. |
| Reports/reconciliation | Clear/reset filters, CSV, UTC date filters, type/state IDs, authorized recovery metadata and action. No cross-entity content or recovery reasons revealed. |
| Backend regression | Test forged POST, cross-type token in both directions using synthetic matching IDs, revoked role/actor, all four native publication types, notifications and native approval answer parity, no early/double publication, audit. Use only isolated named worker after due; never enable global cron for this exercise without explicit isolation. |
| Accessibility | Desktop and narrow layout in both native themes; keyboard-only, open/close Advanced and edit details, error summary and focus; JS disabled must still permit safe valid submission and server rejection of incompatible combinations. |
| Configuration | Entity and profile only; settings grouped, unchanged rights, safe defaults. Entity policies are entity-specific; an absent row uses the existing defaults, not an inherited parent policy. No new default timezone setting is introduced. |

Capture screenshots: `01-plugin-navigation.png`, `02-config.png`, `03-report-only.png`, `04-reconciliation.png`, `05-cron.png`, `06-profile-rights.png`, `07-ticket-followup.png`, `08-ticket-task.png`, `09-change-solution.png`, `10-change-approval.png`, `11-mentions-keyboard.png`, `12-validation-errors.png`, `13-mobile-dark.png`. Obscure real usernames/hosts and sensitive content. Use only QA subjects and synthetic mail recipients.

## Evidence and gates

```bash
sudo bash -c '
DIR=$(ls -td /root/scheduledsend-qa-120.* | head -1)
cat "$DIR/resultados.tsv"
(cd "$DIR"; sha256sum -c SHA256SUMS)
'
```

CI checks isolated DOM state, PHP helper/native contracts, migrations and exact archives. Native GLPI browser integration (especially dual rich-text editors and dropdown IDs), actual report-only navigation, and functional publications must be confirmed in LAB. The upgrade script does not create test data or claim those results. The former 1.1.2 functional suite expects a 303 redirect to the native entity tab: it must be adapted to the new authorized 200 page, and its runtime/version checks updated before reuse. Record historical non-repeated fault recovery/clone restoration separately; do not mark them as newly executed.

Do not merge the draft PR, publish 1.2.0, change the stable catalog or deploy PRO until the candidate's LAB evidence and visual acceptance have been reviewed.
