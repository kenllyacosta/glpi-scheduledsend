# Changelog

## 1.2.1

- Disable the legacy report menu provider so it cannot recreate a sidebar entry; reports remain available in the plugin portal with their existing permissions.
- Add regression coverage for the disabled legacy menu and permission-aware internal reports tab.

## 1.2.0

- Reorganize Ticket and Change creation/edit forms by content, scheduling and advanced settings; conditional public visibility, duration, approver, attachments and mention editor.
- Display the selected local date/preset and IANA zone; exact due time remains server-calculated. Show task duration in HH:MM:SS alongside the canonical validated seconds.
- Add a permission-aware ScheduledSend configuration portal with Configuration, Reports, Reconciliation and Cron status; remove sidebar report registration, retain native entity/profile tabs and legacy report/CSV URLs.
- Group settings and rights, collapse editable scheduled-item details, preserve existing entity defaults and all server-side policies.
- No schema, rights, worker or UTC semantics changes compared with the 1.1.2 baseline. Promotion requires the documented release gate and exact package validation.

## 1.1.2

- Convert exactly seven plugin-owned UTC DATETIME columns to TIMESTAMP using native GLPI Migration.
- Reject unsupported historical values before timestamp DDL; verify full ordered rows before and after conversion.
- Keep plugin reads, due/retry comparisons, writes and reports in UTC without modifying GLPI/PHP user timezone.
- Preserve existing IDs, nullability, indexes, rights, entity settings and cron configuration.
- Require strict SQL mode and explicit timestamp defaults. One-year scheduling remains subject to the conservative 2038 limit.
- Native CI and isolated LAB migration/reinstallation and functional regression completed; manual UI and reverse cross-type test remain unconfirmed. Prior unchanged-scope evidence and non-repeated checks are documented in the QA closure.

## 1.1.1

- Native installed-plugin logo and matching vector/catalog assets; include the root PNG in both verified distribution archives and the runtime manifest.
- Use native GLPI Migration for additive schema changes; retain the exact historical field definitions and transaction locking.
- Add disposable GLPI/MariaDB migration and clean-install gates and Marketplace catalog, public downloads and code-review workflows.

## 1.1.0

- Native Ticket and Change scheduling: follow-ups, tasks, public solutions and individual approval requests.
- Native public rich-text @mentions with current actor and permission checks.
- Plugin-directory repository URL and configuration link to the active entity, subject to native authorization.
- Additive migration, preserved settings and historical data, entity isolation and recovery; RC2 native QA and operator clone acceptance documented.
- Publish verified stable runtime archives through GitHub Actions. Marketplace review remains separate.

## 1.1.0-rc.2 — candidate (lab only)

- Integrate ScheduledSend into Support → Changes (native GLPI Change).
- Use distinct native ChangeTask and ChangeValidation and polymorphic follow-ups and solutions.
- Add typed parent identity and additive changes_id column; existing ticket data and audit history retain their original IDs and fields.
- Scope edit/cancel, recovery, mentions, reports and audit to the exact parent type and entity.
- Keep the stable release gate unchanged; full native Change and Ticket regression is still required.

## 1.1.0-rc.1 — candidate (lab only)
- Native rich-text @mentions and scheduled individual approval requests, with revalidation at publication.
- Preserve existing solution scheduling, migration and entity/profile configuration.
- Complete Marketplace preparation checklist and catalog draft.
- Requires native laboratory acceptance; this is not a stable release.

## 1.0.0
- Fresh installation: grant all ScheduledSend rights to native GLPI Super-Admin profiles with native configuration update permission, and register the automatic action as Scheduled/CLI (60 s, batch 20). All other profiles remain denied by default.
- Preserve existing rights and cron settings on upgrades/reinstall, including intentionally disabled tasks; no OS cron modifications.
- Versioned GitHub Actions release assets (ZIP, tar.gz and SHA-256), gated on CI.
- Document direct tagged-repository installation, startup, upgrade and rollback.
- Historical RC QA remains preserved; see the release notes for open integration and acceptance checks.

## 0.9.0-rc.1
- Combines 0.2/0.3/0.4 roadmap increments in one RC: typed scheduling, native calendars, configuration per entity, bounded retries, public attachments, dashboard, reports and audit export.
- Server-side field validation and draft retention on invalid input; permissions, ownership, privacy and entity isolation.
- Additive migration and controlled reconciliation; no automatic retry after uncertain publication.
- Laboratory baseline retained; CI quality correction and format-only verification required before packaging. New runtime hashes require targeted laboratory regression. See RELEASE-NOTES.md.

## 0.1.1 (development baseline)
- Rich-text native editor, localized interface labels, per-send IANA zone with UTC storage and DST validation.
- Manual reconciliation and separate permissions, diagnostic cron indicator, additive legacy migration.

## 0.1.0 (development baseline)
- Initial scheduling of follow-ups, owner permissions, UTC queue, auditing and native cron.
