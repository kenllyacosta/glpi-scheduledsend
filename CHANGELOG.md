# Changelog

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
