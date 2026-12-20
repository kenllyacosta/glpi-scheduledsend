# ScheduledSend 1.2.1 release gate

Decision: GO

Baseline: f759712f8f96190e86fea8825e2050b4c50722ab

Maintainer authorization: publish the sidebar report fix as a new release, requested in this session.

Scope: disable the legacy ReportMenu provider, retain internal portal reports and existing authorization, and add navigation regression coverage. No database migration or rights change.

Local validation: runtime manifest verified and git diff --check passed. PHP is unavailable locally. Automated PHP 8.3/8.4 checks, quality checks, native migration, native fresh installation and exact archive validation are mandatory dependencies of publication; this document does not claim they have already passed.

Publication is restricted to the explicit 1.2.0 to 1.2.1 transition on main. Existing tags and assets must never be overwritten. Update the catalog only after public assets are verified.
