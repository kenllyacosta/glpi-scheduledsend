# ScheduledSend v1.1.0-rc.2 — laboratory candidate

Extends the native ticket scheduling candidate to **Support → Changes** in GLPI 12.0.3. Public/private follow-ups and tasks, public solutions and individual approval requests use native GLPI objects subject to current permissions and entity. The plugin does not change GLPI core. Existing ticket messages, events, rights and scheduled action settings are preserved by additive schema migration.

**Not a stable release.** RC1 native HTTP, publications and historical integrity passed in the ASOTECH laboratory, the first mail checker incorrectly expected only the mentioned actor although the native and scheduled controls included the same QA administrator; actual Mailpit delivery and repetition remain pending. RC2 must pass fresh installation/upgrade, native Change and Ticket parity, mentions, approval responses, visual/UI and ACL, cron, fault/reconciliation, real restoration, and package validation before the stable release gate is changed. Follow [QA-1.1.0-RC2.md](docs/QA-1.1.0-RC2.md).

Do not use this candidate on production tickets or changes. This artifact is not approved by GLPI Marketplace.
