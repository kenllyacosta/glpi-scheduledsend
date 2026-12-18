# Final QA acceptance — ScheduledSend v1.1.1

The stable v1.1.0 QA evidence is retained in QA-1.1.0-FINAL.md; it is not a new test run against this candidate. The original candidate plan and results are retained below, followed by the final release decision. Production deployment is a separate controlled operation.

## Automated gates

- PHP 8.3/8.4 lint, regression tests and dependency audit; PHPStan with exact GLPI 12.0.3 and PHPCS.
- Real GLPI 12.0.3 + disposable MariaDB 10.11: migration of synthetic historical records, audit and entity settings, legacy Ticket identity/defaults, Change identity, idempotent rerun.
- Validate runtime manifest, two deterministic installable archives, catalog XML, public stable release hashes and raw query inventory; report additional GLPI-specific formatting.

## Targeted isolated lab

1. Create VM snapshot and database/runtime backups. Record exact candidate archive checksums and installed version. Use only the isolated lab with Mailpit and pause GLPI's scheduler during the migration; ensure no pending or uncertain messages.
2. Upgrade from actual v1.1.0 without uninstalling; compare messages/events/rights/entity settings and existing scheduler configuration before/after. Reinstall and verify idempotence; test a fresh install as well. Preserve older evidence and do not overwrite backups.
3. Verify Ticket and Change views, native mentions/approval, publication without duplicate effects, and configuration/repository links and logo. Repeat targeted concurrency/fault tests if transactional code changes.
4. Capture genuine screenshots using the capture checklist. Verify rollback on an isolated clone.
5. Review GLPI style report and remaining lock guidance; complete external catalog and Marketplace review independently.

Do not label pending manual checks as PASS or use a green CI run as Marketplace approval. Promote only the exact verified commit by a reviewed stable-version change; never overwrite an existing stable tag or assets.


## Recorded regression results — 2026-12-17

Candidate commit: `8d9c74d4016f80a896de341347bc175d1c140b1a`. The maintainer supplied isolated laboratory output from the original Ticket run and its continuation. The consolidated SHA-256 verification reported all files OK; raw private lab backups, addresses and logs remain in the lab.

| Check | Result |
|---|---|
| [Validation and release workflow #50](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/49971110058) | PASS: PHP 8.3/8.4, lint, policy, dependency audit, PHPStan, PHPCS, real migration/idempotence with disposable MariaDB and both packages. Release intentionally skipped (RC). |
| [Marketplace technical review workflow #5](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/49971109794) | PASS: catalog/URL/asset checksum checks for the existing stable version; advisory GLPI style report generated. Not external approval. |
| Upgrade and reinstall evidence | PASS, previous evidence reverified, not rerun. |
| Ticket regression | PASS, including comparative native/scheduled approval answer and notification parity in continuation. |
| Change regression | PASS, including automatic named cron, native/scheduled approval answer and notification parity. |
| No early publication, privacy, mentions, ACL, revocation, edits/cancellation, native parity, five-repeat idempotence | PASS in applicable functional cases. |
| Cross-type tokens | Ticket-to-Change negative case PASS; Change-to-Ticket homonymous-ID case PENDING in this run (no safe matching fixture). |
| Mail queue, no deliverable/uncertain states, temporary cron removed, runtime/history and prior evidence preserved | PASS. |
| Logo and metadata | Native homepage/version and readable PNG PASS; actual browser presentation and screenshots PENDING. |
| Visual TinyMCE, Ticket/Change forms, installed-plugin links and scheduler view | PENDING manual candidate evidence. |
| Permanent general cron, clone restoration, fault/race and attachment/report/calendar regression | NOT REPEATED in this targeted run; previous QA retained, not new candidate acceptance. |
| Fresh isolated plugin install and candidate rollback | No separate lab confirmation supplied; CI includes disposable native installation/migration testing. |
| External Marketplace and locking API compliance review | PENDING. |

The earlier assertion “No unique validation_answer for original author” stopped the Ticket suite after its native control. The continuation compared actual native role-based notification behavior, preserved and delivered only the two original synthetic queue records, and verified new authenticated native/scheduled approvals and exact notification parity. The failure remains historical evidence, not an unconditional notification-recipient rule.

Overall `QA-111-FUNCTIONAL=PASS`; this does not waive the remaining manual acceptance and external review gates. Do not include raw laboratory logs or backups in the public repository or catalog.

## Final acceptance for v1.1.1 — 2026-12-17 (America/Santo_Domingo)

**Decision: accepted for stable release, subject to all mandatory Actions gates passing on the final main commit.** The maintainer expressly approved stable publication and use of previous passing evidence for unchanged components, with the limitations below. This is not an external Marketplace approval or evidence of a production deployment.

| Final acceptance control | Result and source |
|---|---|
| Ticket and Change native visual mentions | PASS, maintainer confirmation of keyboard selection in both objects; the supplied Ticket #125 screenshot shows the real TinyMCE suggestions, restricted to the two active synthetic participants. No real data is included. |
| Visual QA fixture verification and cleanup | PASS (maintainer attestation of both `check` and `cleanup`; raw logs retained in lab, not independently fetched). |
| Ticket and Change scheduling forms | PASS, maintainer-provided screenshots of both native contexts. |
| Cron configuration | Observed Scheduled/CLI, 60-second frequency and zero consecutive errors in lab screenshot and SQL output; previously approved permanent cron test on RC2. The candidate's named daemon cron was executed successfully. |
| Configuration link and homepage | PASS for authenticated configuration endpoint (303, destination 200, unauthorized requester 403) and native homepage metadata in candidate automated QA. Installed-plugin screenshot illustrates the former v1.1.0 branding; not proof of the v1.1.1 card. Candidate logo file and homepage checks passed. |
| Bidirectional typed-token isolation | Candidate Ticket-to-Change PASS; reverse direction not repeated. Accepted prior RC2-close evidence (both HMAC directions 403, four positive cases, nine mutation checks and unchanged data/queue) for unchanged typing and authorization code. |
| Recovery, restore, global cron, concurrency, attachments, reporting and calendars | Prior RC2 evidence retained and accepted for unchanged paths (including maintainer-attested isolated clone restore and global cron). No claim that the candidate reran these tests. Candidate-specific full clone restore not rerun; require a verified backup and controlled deployment. |
| Migration and install | Candidate upgrade/reinstall evidence passed. Native migration and fresh-install jobs passed in [PR #11 run #57](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50192531153) using disposable GLPI/MariaDB; real restore of a v1.1.1 production backup not claimed. |
| Static and packaging gates | [PR #11 run #57](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50192531153): checks 8.3/8.4, quality, native migration, native fresh install, package all PASS; release intentionally skipped on PR. [Technical review #12](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50192531122): both jobs PASS. A new mandatory CI run is required after this documentation commit. |

The candidate-to-stable runtime comparison changes only the version constant in setup.php and its manifest entry. The prior RC2-to-candidate comparison changes native migration definitions/installer and plugin metadata/configuration integration; the typed-token, authorization and Worker paths are unchanged. Migration changes are covered by native migration, fresh-install and upgrade/reinstall verification; they are not represented as a new clone-restore test.

**Remaining external/operational items:** final stable release verification, catalog listing and Teclib technical review (including the two documented transaction locking reads), and separate controlled production upgrade. Keep evidence and credentials private. Never uninstall to upgrade or force a retry of an uncertain delivery.

Acceptance: **QA closed for stable promotion with documented inherited evidence and limited retest scope**. Earlier pending entries above describe the status at the time of those runs; the final disposition is this section.
