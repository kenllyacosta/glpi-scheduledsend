# Targeted candidate acceptance — 1.1.1-rc.1

The stable v1.1.0 QA evidence is retained in QA-1.1.0-FINAL.md; it is not a new test run against this candidate. Record actual Actions run IDs and native lab evidence before promoting 1.1.1. No production deployment is requested.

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
