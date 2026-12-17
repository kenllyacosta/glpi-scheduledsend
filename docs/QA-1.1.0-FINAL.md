# Release acceptance — ScheduledSend 1.1.0

ASOTECH, 2026-12-16 (Dominican Republic). Target GLPI 12.0.3, PHP 8.3, MariaDB 10.11. The following is a summary of operator-supplied laboratory results and attestations; raw private evidence and earlier failed runs remain in ASOTECH's laboratory, not in this public repository.

| Area | Disposition / basis |
|---|---|
| RC1 → RC2 additive migration | PASS — old rows/events, permissions and settings preserved; legacy identity Ticket/0, backup checksums. |
| Ticket and Change native scheduling | PASS — HTTP controls, follow-ups/tasks/solutions, individual approval requests and native approval response, eligible mentions; no early publications; revocation, cancellation/edit, negative authorization. |
| Notifications | PASS — native versus scheduled event/template/recipient multisets and Mailpit; five repeat executions. Earlier mismatch assertions retained; extra native admin/update notifications checked against native controls. Private notifications respect native behavior; do not infer mandatory delivery when both native and scheduled produce none. |
| Isolation, reports and calendars | PASS — RC2 closure, independent typed identities including coincident IDs, cross-entity access, reports/audit and native calendar restrictions. |
| Public attachments | PASS — RC2 closure, actual multipart, document access, antivirus and negative cases; private uploads not supported. |
| Automatic execution and recovery | PASS — real named cron without --force, recovery before/after commit, contention and revocation; uncertain sends reconciled, no automatic blind retry. |
| Visual | PASS (operator confirmation) — native Ticket and Change forms visually verified, including the requested UI validation. |
| Permanent global cron and complete backup restoration | PASS (operator confirmation) — both remaining tests successfully executed in an isolated VMware clone. Detailed logs not independently inspected here. |
| Integrity | PASS in prior suites — manifests and historical data retained; no production records used for QA. |
| Reinstall / deployment | Prior additive upgrade and preservation tests; exact final artifact must be smoke-tested in staging. Do not uninstall. |
| Plugin directory links (final delta) | PHP contract and exact GLPI symbol checks in CI: homepage, active hook, authorization and active-entity redirect. Real installed-link smoke test on final artifact remains necessary before production. |
| Distribution | CI must pass on the final main commit: PHP 8.3/8.4, PHPStan, PHPCS, Composer audit, native contracts, exact manifest and ZIP/tar.gz verification; published assets are verified again by the release job. |

**Disposition:** ASOTECH authorized stable publication after completion of the isolated clone tests. This is not a certification, a claim of independent execution of every test, or Marketplace approval. Historical RC2 evidence applies to that runtime; the final delta is the repository/configuration link integration and version metadata. Check the final GitHub Actions run and test the exact package in staging. No broad production acceptance, external SMTP exactly-once guarantee or all-platform compatibility is implied.

## Final artifact link smoke (staging)
1. In Setup → Plugins, confirm ScheduledSend 1.1.0 and the repository URL opens the actual public GitHub project.
2. With an entitled entity administrator (including root where allowed), click the plugin name: expect 303 to the native active entity form and the ScheduledSend tab, not an arbitrary entity. Repeat from an authorized sibling entity; application subdirectory prefixes must remain intact.
3. Use a separate logged-in account without the required plugin and native entity-update rights: direct GET to the configuration route returns 403. Anonymous access must require GLPI login. No settings are written by opening the link.
4. Archive sanitized screenshots/status and the exact release SHA-256. Keep the existing audit and backup evidence private.
