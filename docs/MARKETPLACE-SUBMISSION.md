# ScheduledSend v1.1.1 — GLPI catalog and Marketplace submission

**Stable release published and verified by GitHub Actions. Community listing and integrated Marketplace review are external, pending until confirmed by GLPI.**

| Field | Value |
|---|---|
| Name / key | ScheduledSend / scheduledsend |
| Author | ASOTECH |
| License | GPL-3.0-or-later |
| Repository | https://github.com/kenllyacosta/glpi-scheduledsend |
| Stable release | https://github.com/kenllyacosta/glpi-scheduledsend/releases/tag/v1.1.1 |
| Installable archive | https://github.com/kenllyacosta/glpi-scheduledsend/releases/download/v1.1.1/scheduledsend-1.1.1.tar.gz |
| SHA-256 manifest | https://github.com/kenllyacosta/glpi-scheduledsend/releases/download/v1.1.1/scheduledsend-1.1.1.sha256 |
| Catalog XML | https://raw.githubusercontent.com/kenllyacosta/glpi-scheduledsend/main/catalog/scheduledsend.xml |
| Support | https://github.com/kenllyacosta/glpi-scheduledsend/issues |
| Compatibility | GLPI 12.0.3; PHP >=8.3; native lab PHP 8.3/MariaDB 10.11 |
| Release validation | https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50204736435 |

ScheduledSend lets authorized agents schedule follow-ups, tasks, solutions and individual approval requests for Tickets and Changes. It uses native public rich-text mentions, GLPI automatic actions and entity-scoped access, audit and recovery. Optional public attachments require ClamAV. No GLPI core changes.

Supporting documents: [Final QA](QA-1.1.1.md), [screenshots](MARKETPLACE-SCREENSHOTS.md), [installation](INSTALLATION.md), [rollback](ROLLBACK.md), [security policy](../SECURITY.md), [database review](MARKETPLACE-DB-REVIEW.md).

## Sequence

1. Sign in/register at https://plugins.glpi-project.org/ and submit the raw XML descriptor. Teclib reviews and activates the community listing.
2. Once the listing is active, send the review request to glpi@teclib.com. Initial scope: on-premises integrated Marketplace. Cloud certification is not asserted.
3. Record the actual listing URL, submission and review outcomes. Monitor vulnerabilities and maintain releases.

## Email template — send after community listing is active

Subject: ScheduledSend v1.1.1 — GLPI Marketplace review (on-premises)

Hello GLPI team,

ASOTECH would like to request technical review of ScheduledSend, a GPL-3.0-or-later plugin for scheduled follow-ups, tasks, public solutions and individual approval requests in GLPI Tickets and Changes. It uses native public mentions, automatic actions and entity-scoped controls. Optional public attachments require ClamAV.

Repository: https://github.com/kenllyacosta/glpi-scheduledsend
Catalog listing: [insert actual active listing URL]
Verified release: https://github.com/kenllyacosta/glpi-scheduledsend/releases/tag/v1.1.1
Supported GLPI version: 12.0.3; PHP >=8.3.

The repository contains final scoped QA, CI, screenshots, installation/rollback documentation and our security policy. We would appreciate guidance on a supported native API for the two transaction-scoped locking reads described in docs/MARKETPLACE-DB-REVIEW.md. We request on-premises technical review; any Cloud eligibility and optional ClamAV implications can be assessed separately.

Thank you,
ASOTECH

Reference: https://glpi-developer-documentation.readthedocs.io/en/latest/plugins/tutorial.html#publishing-your-plugin
