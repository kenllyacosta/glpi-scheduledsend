# Database compatibility review (GLPI 12.0.3)

Native database methods are required for plugins. See [GLPI database documentation](https://glpi-developer-documentation.readthedocs.io/en/latest/devapi/database/db.html) and the [plugin tutorial](https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/tutorial.html).

- Upgrade operations use GLPI's [Migration.php](https://github.com/glpi-project/glpi/blob/12.0.3/src/Migration.php): addField with full historical type definitions, addKey and executeMigration. Timestamp changes use native changeField with verified UTC values and full row digests. No backfill or deletion. Initial static CREATE DDL follows the tutorial pattern.
- Two scoped transactional locking reads remain: Repository::lockTicket and Mentions::lockActorRoles. They use validated numeric keys for the ticket and actor scope. Inspect [DBmysqlIterator](https://github.com/glpi-project/glpi/blob/12.0.3/src/DBmysqlIterator.php): no documented locking-read option was found in that version. A normal request would remove the lock and change race behavior. Do not use dummy UPDATE or SQL-fragment injection to imitate locking.
- Request Teclib's supported equivalent, or written confirmation of the scoped implementation, before asserting Marketplace DB compliance. If the lock mechanism changes, repeat native race, transaction, permission revocation, duplicate-prevention and SIGKILL recovery tests.
- CI maintains a narrow inventory of remaining raw statements; it does not grant a compliance exemption. PHP CodeSniffer and PHPStan remain required; additional GLPI-style review is reported separately.

Reviewer question: What is the supported GLPI 12.0.3 API for transactional SELECT FOR UPDATE of an ITIL parent and its actor rows, preserving atomic publication and fail-closed handling of concurrent actor changes? Static create-table DDL uses the documented installer pattern; additive upgrades use Migration. We seek explicit guidance, not a waiver assumed by the project.

UTC session isolation: GLPI 12.0.3 DBmysql::setTimezone also changes PHP and user
session state, and may no-op with timezone support disabled. UtcDatabase uses
exactly two audited session-only entry points (read settings and set the quoted
session time zone) with restoration in finally. This is not a global DB setting.
The supported alternative should be reviewed by Teclib; no Marketplace approval is implied.
