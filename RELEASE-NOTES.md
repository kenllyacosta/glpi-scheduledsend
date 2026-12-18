# ScheduledSend 1.1.2-rc.1 — laboratory candidate

No stable release or Marketplace promotion until the migration and laboratory checks pass.
The seven UTC fields in the messages/events tables are converted using GLPI Migration.
Migration is not a single rollback-able transaction: take a verified backup and isolate
the plugin before installation. Do not run GLPI's global migration:timestamps command.
See [QA-1.1.2.md](docs/QA-1.1.2.md) for the candidate procedure.
