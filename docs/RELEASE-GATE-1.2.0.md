# ScheduledSend 1.2.0 — release promotion gate

Decision: HOLD

Candidate: 0ac269d47ae280d58c4a8a02f9b3d916006b191c

The stable promotion branch is staged for validation only. No stable tag, public release or catalog update is authorized while HOLD remains. This public-facing record contains summarized results, not private laboratory data.

## Acceptance evidence

| Control | Status |
|---|---|
| Exact candidate CI (checks, quality, migration, fresh install, packaging) | PASS |
| Candidate runtime manifest; upgrade and preservation checks | PASS |
| Native Ticket and Change functional/authorization regression | PASS |
| Bidirectional HMAC rejection for homonymous Ticket and Change | PASS |
| TinyMCE eligible mention keyboard selection and non-actor exclusion, both types and themes | PASS |
| Draft text transfer with no structured mention after switching to private | PASS |
| Basic Enter/Tab and accessible names, both types and themes | PASS |
| Manual desktop/mobile visual acceptance | PENDING |
| Focus visibility, contrast and safe no-JavaScript behavior | PENDING |
| SQL backup restoration, 779 tables and 26 matching digest groups | PASS |
| Isolated restored GLPI kernel and HTTP login smoke | PENDING |
| Regular global scheduler (not forced), due-time and one publication | PENDING |
| Recovery and race/contention on current candidate | PENDING |
| Attachment/antivirus and calendar integration on current candidate | PENDING |
| Exact stable runtime package CI and staging verification | PENDING |
| Maintainer release approval | PENDING |

CI for the RC is recorded in [push run 50351292726](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50351292726) and [PR run 50351301724](https://github.com/kenllyacosta/glpi-scheduledsend/actions/runs/50351301724). Native results are operator-reported from the isolated laboratory. Historical results are not automatically transferred to the current candidate. SQL restoration is not a full backup of GLPI files or encryption keys.

## Promotion sequence

1. Complete every pending acceptance check, review evidence and update this gate with the results and maintainer approval. Preserve the exact candidate and all native QA evidence.
2. Merge the reviewed RC PR to main **with its original Git ancestry** (merge commit, not squash/rebase); confirm main is 1.2.0-rc.1 and all checks pass.
3. Review the stable preparation diff. Only the canonical version constant and its corresponding runtime manifest line may change relative to the accepted RC; other changes are release documentation, metadata and CI. Verify stable CI and staging package before recording `Decision: GO` here (replace the HOLD line; never add a second decision).
4. Merge the approved stable promotion into main in a separate push. The workflow requires main, exact repository, previous RC, RC ancestry, reviewed GO and unchanged executable runtime except the version constant. Do not merge the stable branch while HOLD remains. Verify the resulting immutable tag and all three published assets; never move a tag or overwrite an existing release.
5. Only after verified publication, add v1.2.0 to both identical catalog XML files, keep earlier verified entries, remove `catalog/pending-release.txt`, run the offline catalog checks and the public asset verification workflow. Marketplace approval is external and must not be presumed.

Production deployment is a separate controlled change; see [installation](INSTALLATION.md) and [rollback](ROLLBACK.md).
