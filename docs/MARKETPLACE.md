# GLPI Marketplace preparation — not submitted

The catalog and the in-product Marketplace are separate approval stages.
Reference: [GLPI plugin development tutorial](https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/tutorial.html#publishing-your-plugin).

## Readiness checklist

| Criterion | Status / evidence |
|---|---|
| Public Git repository and open-source license | GitHub kenllyacosta/glpi-scheduledsend; GPL-3.0-or-later. |
| Technical key and archive layout | `scheduledsend` key, `plugin_init_scheduledsend()` and single top-level `scheduledsend/` directory. CI verifies both exact runtime archives and SHA-256. |
| Published stable download | The descriptor advertises the [verified v1.2.0 stable release](https://github.com/kenllyacosta/glpi-scheduledsend/releases/tag/v1.2.0) and retains earlier stable releases. The pending-release marker has been removed. The Marketplace workflow checks the published archive hashes, version and tar layout. Do not list an unreleased candidate or use GitHub's automatic source archive. |
| Compatibility constraint | Exact `12.0.3` only, matching the native prerequisites; verify against current maintained GLPI releases before approval. Do not claim broad GLPI 12 compatibility without testing. |
| Catalog description | `catalog/scheduledsend.xml` is prepared for submission (not submitted) with actual repository details, logo, English/Spanish/French descriptions, exact stable version and download URL. It is **not an active listing**. Add real sanitized screenshots using [the capture checklist](MARKETPLACE-SCREENSHOTS.md) before submission. CI checks local XML and public links. |
| Templates, permissions, code quality | Twig UI, session/native ACL and CSRF checks; PHPStan and PHPCS gates in CI. See [final QA](QA-1.1.0-FINAL.md) for RC2 and the final delta. Review against GLPI-specific coding standards, not only PSR-12. |
| Native DB API | Runtime reads/writes use GLPI DBAL except explicit transaction-scoped locking reads. Upgrade fields and indexes use native Migration in 1.1.1; initial static table CREATE and two locking reads remain for review. GLPI requires framework database methods since version 11. See blocking item below. |
| End-to-end QA | RC2 native QA and isolated VMware acceptance reported in final QA; final-artifact link smoke, Marketplace install/update and formal localization/accessibility review remain separate. |
| External approval | Not requested, not granted. |

### Database API gap

Do not replace a locking read with a non-locking read or a dummy write to the native ticket table. In the verified GLPI 12.0.3 DBmysqlIterator source there is no locking-read criterion. The current static queries use validated integer IDs and transaction-scoped locks on the ticket and the direct mention actor rows. The actor lock compares the current rows to the transaction snapshot; a mismatch prevents publication, reducing the native automatic observer-add race. Broader concurrent account/profile/permission changes still require native acceptance. Static installation CREATE DDL is shown in the official tutorial. The new candidate replaces upgrade ALTER statements with native Migration methods and adds a disposable native database CI test. Obtain an explicit supported locking alternative or confirmation from Teclib' before Marketplace submission. Regression-test real contention and fault recovery if the lock mechanism changes. This is an outstanding technical review, not an exemption granted by GLPI.

See [database review](MARKETPLACE-DB-REVIEW.md), [candidate QA](QA-1.1.1.md) and [submission material](MARKETPLACE-SUBMISSION.md).

## Submission after acceptance

1. Freeze the validated stable tag and release assets; verify public downloads and the precise compatibility constraint. Prepare genuine lab screenshots in all supported workflows with synthetic data only.
2. Review the prepared `catalog/scheduledsend.xml` and verify the actual public release assets. Check that the raw file is XML, not a GitHub HTML page. Use the URL `https://raw.githubusercontent.com/kenllyacosta/glpi-scheduledsend/main/catalog/scheduledsend.xml` only once it exists.
3. Register/login on [GLPI Plugins Catalog](https://plugins.glpi-project.org/) and submit the raw XML URL. Await Teclib' catalog activation.
4. Once listed, request Marketplace technical review at **glpi@teclib.com**. Provide the catalog entry, project repository, verified public release, supported GLPI/PHP versions, security/QA evidence and disclosure of the DB locking concern. Marketplace on-premises and Cloud approval are separate, with stricter Cloud requirements.
5. After approval, test install and update through the actual Marketplace on an isolated GLPI instance. Do not place a second plugin copy alongside a manual installation. Verify data, configuration, ACL and scheduler retention.
6. Monitor security reports, maintain version compatibility, and submit updated metadata for subsequent releases.

No account registration, catalog submission or external email was executed by this project.
