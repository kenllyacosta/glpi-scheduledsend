# Historical QA summary — 0.9.0-rc.1

For the later release see [1.1.0 final QA](QA-1.1.0-FINAL.md). Historical results below are intentionally unchanged.

**1.0.0 delta:** fresh-install permissions/cron defaults and distribution have changed. The prior evidence below is retained and must not be treated as a native integration test of the new release. CI executes the installation-policy tests and existing isolated suites. Check the exact 1.0.0 Actions run for the outcome. The operator confirmed installation and activation of RC1 and enabled its cron in production; the full final-artifact native regression is still required. The stable distribution does not claim completion of open scenarios.

Scope: GLPI 12.0.3 / PHP 8.3 / MariaDB 10.11, isolated ASOTECH lab; summarized from operator-supplied execution logs, not independently rerun in the packaging workspace. The original laboratory bytes are recorded in `QA-RUNTIME-BASELINE.sha256`. The CI repair may derive formatted PHP with the same non-whitespace token stream; `RUNTIME-SHA256SUMS` binds the current package. Verify the formatter evidence and rerun targeted laboratory regression on the final archive before production. The original QA evidence is historical, not a claim that reformatted bytes were already tested.

| Area | Evidence and disposition |
|---|---|
| Migration / reinstall | PASS: legacy message, audit and permission preservation; backup checksums; additive reinstall. |
| Baseline | PASS: real PHP lint; 318 enumerated logic checks plus settings/calendar (operator suite; not a coverage percentage). |
| Follow-ups | PASS: public/private native publication, no early publication, five repeat runs, concurrency; recipient privacy. |
| Tasks and solutions | PASS functional native publication, privacy for tasks, solved/closed state, no duplicates; notification gaps below. |
| Policies and retries | PASS: suspend/cancel/publish; solved/deleted blocks, author revocation; real lock timeouts, recovery and exhaustion. |
| Fault recovery | PASS tested interruption at claim/add/transition pre-commit for supported types; no durable native publication/queue/mail where expected for follow-ups; post-commit durability, no duplicates; reconciliation instead of blind retry. |
| Calendar | PASS real segments/holiday, next opening UTC, foreign calendar denied, invalid/DST dates blocked. |
| HTTP and ACL | PASS: distinct sessions, sibling entities, author/peer/admin/requester/read-only/revoked, 18 forged mutations, CSRF 403, rich-text sanitization, reports/audit/CSV scope, no-store, permissions and entity settings. |
| Attachments | PASS positive real multipart and SHA-verified public download authorized requester/author; outside-entity/anonymous denied, private rejected, pending not a document, clean/antivirus test signature at scanner, cancellation purge. Full negative multipart matrix pending. |
| Reports and cron health | PASS native report scopes/metadata, Twig recent/late/recovered status and invariants. |
| Public task notifications | PASS native/scheduled parity in queue and mail capture; five repeat runs. |
| Named OS cron | PASS publication 1 second after due, one attempt, one native follow-up, three captured distinct emails matching all three expected recipients. The original run remained FAIL because the global Mailpit count differed; mailbox removal was reported by operator as possible cause. Global counter remains inconclusive; targeted evidence supports functional result. |
| Private task notifications | PENDING positive control: both native and scheduled generated zero emails, so delivery parity is not demonstrated. |
| Public solution notifications | OPEN: native solution control PHP SIGSEGV after solution/ticket status persisted, no mail queue; no scheduled counterpart executed in that comparison. Cause unknown, do not retry the same ticket. |
| Other open gates | Visual TinyMCE/responsive/theme/translations/accessibility; full negative attachment multipart matrix; global permanent scheduler; fresh RC clone restore; real environment and load/SLA validation; CI PHPCS/PHPStan/audit, reviewed dependency lock, coverage and Marketplace. |

Original failures are retained, not overwritten: policy-publish search initially matched earlier public subject mail; independent markers in repeat confirmed privacy. Cron-health helper failure from missing global kernel was corrected in QA; real Twig render then passed. Initial ACL fixture setup and CSV-cache assertion failures were corrected in QA; final HTTP suite passed with frozen runtime. Named cron mail aggregate failure is not marked a complete suite pass.

Historical RC1 release disposition: prerelease candidate only. A limited production pilot requires approved change, verified backup/restore in staging, production scheduler/notification acceptance and least privilege. No scheduled solutions or attachments in initial pilot; no technical per-type switch, so trust and procedure control scope. Broad production rollout and Marketplace remain gated; no claim of zero defects, measured coverage, or end-to-end exactly-once across external mail/services.
