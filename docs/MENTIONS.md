# Native GLPI mentions (1.1.0 candidate)

ScheduledSend uses the GLPI 12.0.3 native rich-text user-mention autocomplete and canonical mention spans. It does not create a separate notification channel. The selected users are checked again when the author submits or edits, and in the preserved author context immediately before publication. Saving or editing does not invoke `UserMention::handleUserMentions` or create native notifications. Only native addition of the published item can raise GLPI's configured `user_mention` event.

## Scope and security

- Public follow-ups, public tasks and solutions only. Private content and approval requests reject actual native mention markup. Typing plain `@text` remains ordinary text.
- The author's GLPI profile must enable mentions and the global notifications setting must be enabled. Both GLPI full and restricted modes are limited by ScheduledSend to already existing direct ticket user actors (requester, assigned user or observer). The native browser picker is restricted accordingly; the server enforces eligibility independently of this UI.
- The mentioned user must be active, not deleted/system, and hold a qualifying ticket visibility grant in the current ticket entity or a recursive ancestor. Follow-ups and tasks also require native public/privileged visibility in **the same eligible profile**. Group-only, new observers, users outside the entity, and grants spread across unrelated profiles are intentionally not accepted. GLPI's native handler can auto-add a mentioned user as a ticket observer, so we do not allow mentioning non-actors.
- Mention IDs and markup are rejected unless canonical; one occurrence per recipient, maximum 20 recipients, no active markup in the label. The display name is normalized from the eligible native User record. If native GLPI cannot extract precisely the same IDs, the send is rejected rather than silently stripping a mention.
- If a recipient has been removed, lost entity/visibility access, or the author lost the mention setting before publication, the send is not published; current publication conditions and normal worker recovery apply. The worker also uses a transaction-scope locking read of the exact direct actor links (static SQL, positive typed IDs), and requires agreement with the transaction snapshot to avoid GLPI auto-adding an actor concurrently removed. Broader concurrent profile, entity grant, notification-settings or account revocations are not proven race-proof; keep those administrative changes outside sensitive publication windows and qualify concurrency separately before production.
- This does not guarantee mail delivery: configure GLPI's `user_mention` notification, its template, target and channel first. Native ordinary follow-up/task/solution notifications may coexist with the mention event. Those distinct events are not duplicates. ScheduledSend never manually re-raises either event.

## Laboratory acceptance (GLPI 12.0.3 + Mailpit)

Use an isolated test ticket, fake addresses, Mailpit bound to loopback, and a known test user with the proper native mention notification configuration. Use separate tickets for independent cases, or let each publication complete before setting the next baseline. Verify native behavior with a manually added public follow-up containing a mention first. If the native control test does not deliver the intended event, resolve GLPI settings before evaluating ScheduledSend.

1. Public follow-up: existing active requester A and technician B, both in the entity; as authorized author select A via `@` in the native editor. Schedule in the future. Verify neither timeline nor email contains the unique QA marker before the due time. Publish automatically, verify exactly one native follow-up with intact mention and link, unchanged ticket actor list, and the expected configured `user_mention` event for A (plus the ordinary follow-up event as configured). Run the scheduled and queued-notification actions repeatedly; no additional native follow-ups or duplicate copies of the same event should appear.
2. Repeat for a public task and a solution. These may change ticket status and timeline; use fresh test tickets. Check notification templates of each event independently of appearance in the timeline.
3. Edit before the due time and replace A's mention by B, or delete the actual mention span. No early notification; only the final selected native mention should trigger when the item is published. Repeat with plain `@A` typed without selecting a native suggestion; no mention event expected.
4. Negative: private follow-up/task, approval request, forged ID of user outside the entity, actor without native timeline visibility, removed actor, disabled user, author profile mention setting disabled. Reject at form submission where applicable, or suspend/reject before native add after the condition changes. No native item, no mention notification, and no observer addition. Restore test grants and settings afterward.
5. In a lab with PHP's DOM and SimpleXML extensions and GLPI booted, run the native sanitizer/parser smoke below. This does not substitute for the end-to-end Mailpit and multi-user tests.

```bash
cd /var/www/glpi
sudo -u www-data php -r '
require "vendor/autoload.php";
(new \Glpi\Kernel\Kernel())->boot();
require_once "plugins/scheduledsend/src/Policy.php";
require_once "plugins/scheduledsend/src/Content.php";
$html = \GlpiPlugin\Scheduledsend\Content::sanitize("<p>Hello <span contenteditable=\"false\" data-user-mention=\"true\" data-user-id=\"42\">@QA &amp; Test</span></p>");
if (\GlpiPlugin\Scheduledsend\Content::mentions($html) !== [42 => "@QA & Test"] || \Glpi\RichText\UserMention::getUserIdsFromUserMentions($html) !== [42]) { exit(1); }
echo "PASS native markup and parser parity (no notification was sent)\n";
'
```

The tests in `tests/mentions.php` are isolated test-double checks of markup and eligibility policy; they do not boot native GLPI or send email. Run these via `composer qa` in a PHP 8.3+ development environment. Approval and private mentions require dedicated native privacy/integration acceptance before any future extension.
