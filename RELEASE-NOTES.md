# ScheduledSend v0.9.0-rc.1 — Release Candidate

First public candidate from ASOTECH, combining the 0.2/0.3/0.4 roadmap. Target: GLPI 12.0.3 with PHP 8.3 and MariaDB 10.11.

## Highlights
- Native rich text; public/private scheduled follow-ups and tasks, public solutions.
- Time zones, native work calendars/holidays, entity policies, safe retry limits and manual reconciliation.
- Metadata-only reports, dashboard, CSV audit exports and scoped permissions.
- Optional public file attachments, mandatory local scan, opt-in by entity.
- Conservative additive migration from 0.1.1.

## QA and limitations
Laboratory evidence covers migration/reinstall, concurrency, notification privacy, interrupted transactions and post-commit durability, retries, HTTP ACL/CSRF/XSS, entity calendars and public document access. A named external cron published a follow-up one second after its due time; the three expected recipient emails were captured exactly once. The aggregate Mailpit count was inconclusive (mailbox modified during the test); no blanket claim of notification exactly-once is made.

Open: native solution notification parity (native CLI control crashed after its solution persisted; cause not yet established), positive private task notification control, global scheduler acceptance, full attachment-negative HTTP matrix, visual/accessibility review, RC backup restoration in a clone, code quality/static analysis/dependency review and coverage measurement. Do not infer production readiness from the prerelease.

The initial laboratory baseline hashes are preserved. Any CI-generated formatting correction is token-verified and recorded against the baseline; the final archive still needs targeted laboratory acceptance. See docs/CI-QUALITY.md.

## Installation
Use the separately attached runtime archive with the `scheduledsend/` root and verify its SHA-256. Do not install GitHub's automatic source-code archive. For upgrade, take a coherent backup of database, code, file storage and configuration; test on a clone and never uninstall or downgrade code alone. See README and installation guide. Keep attachments disabled for the initial pilot; scheduled solutions are not part of its authorized scope. Marketplace approval and stable 1.0.0 are separate decisions.
