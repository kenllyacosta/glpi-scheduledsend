# Independent review — 1.1.0-rc.1

Disposition: **accepted for isolated laboratory candidate only**. Not approved for production, stable promotion or Marketplace. Separate builders implemented approval requests and mentions; independent reviewer inspected native GLPI 12.0.3 source and the resulting code. No live database, GLPI session or mail delivery was executed by the reviewer.

## Findings and corrections

| Finding | Disposition |
|---|---|
| HIGH: approval metadata visibility using a global native approval right could expose unrelated ticket metadata to validate-only users. | Corrected: current authorized ticket/entity and exact native approval-creation right required even for owners. Report cache separates approval scope; forged private metadata denied. |
| HIGH: native GLPI mention handler can add an observer automatically; native direct actor deletion occurs before ticket date_mod update, so locking the ticket alone is insufficient. | Corrected for direct actor link: current scoped locking read must agree with the transaction snapshot; hold locks through native add/commit. Missing or changed actor, lock failure or deadlock fail closed before publication. Live race test pending. |
| HIGH: arbitrary native mention marker could bypass authorization or survive a failed draft. | Corrected: canonical span allowlist, native parser parity, unique bounded recipients, server-derived names, public-only content, direct actor and entity-scoped visibility authorization, recheck on schedule and at delivery, remove mention markers in failed drafts. |
| HIGH: native approval add accepts target input without the plugin's complete recipient scope tests. | Corrected in plugin: one user only, native ticket-type creator/validator rights, scoped current profile grant and active account, exact immutable target, existing waiting target denied, approval status/default step delegated to core. |
| Compatibility and integrity | Additive nullable/zero-default schema where needed, no uninstall, reuse durable claim/transaction/reconciliation, same native source code verified for APIs and parser. |

The reviewer identified no unresolved critical/high **static** finding in the changed paths after corrections. It does not certify all possible races or runtime/native outcomes. Broader concurrent account/rights/grant removal remains unqualified; live GLPI/Mailpit, two-connection fault tests, privacy, native solution/approval mail parity and restore are required. See QA-1.1.0.md.

Marketplace: mandatory GLPI framework-method requirement remains outstanding for explicit ticket/actor locking reads and migration ALTERs; static CREATE is illustrated in the official tutorial. Seek accepted supported locking approach, do not silently weaken concurrency. No external approval.
