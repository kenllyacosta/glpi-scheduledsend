# Capture real screenshots for the plugin catalog

Use an isolated GLPI 12.0.3 laboratory with the exact candidate package, synthetic users, entities and records, and Mailpit. Use the native browser, not a recreated interface. Capture PNG files with readable UI and consistent size (e.g. 1440×900). No real customer names, addresses, private content, tokens, browser profile or production host/IP. Crop or redact incidental sensitive details, not the functionality.

| File | Evidence |
|---|---|
| ticket-scheduling.png | Ticket scheduling tab, public/ITIL type, date/time and native editor |
| change-scheduling.png | Change scheduling and visible parent type |
| native-mentions.png | Real TinyMCE @ suggestion popup and selected synthetic recipient |
| approval-request.png | Scheduled individual approval form and selector |
| entity-settings.png | Authorized configuration and scheduler status |
| reports-audit.png | Metadata-only report and audit without private content |
| installed-plugin.png | Native logo, source link and configuration wrench; test both links |

Save reviewed images in catalog/screenshots/ and add their public raw URLs to the descriptor according to the GLPI catalog schema. Verify each actual URL/PNG after merge. Do not publish placeholder screenshot URLs. These images have not yet been captured.
