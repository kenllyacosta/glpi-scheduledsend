<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CommonGLPI;
use CommonDBTM;
use Glpi\Application\View\TemplateRenderer;
use CommonITILObject;
use Ticket;
use Change;

final class TicketTab extends CommonDBTM
{
    public static string $rightname = Access::RIGHT;

    public static function canView(): bool
    {
        return Access::allowed(READ);
    }

    public static function getTypeName($nb = 0)
    {
        return I18n::t('Scheduled sends');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof Ticket || $item instanceof Change) || $withtemplate || !Access::allowed(READ)) {
            return '';
        }
        try {
            Access::item(ItemRef::fromItem($item), READ);
        } catch (\Throwable) {
            return '';
        }
        return self::createTabEntry(self::getTypeName(), 0, null, 'ti ti-clock');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!($item instanceof Ticket || $item instanceof Change) || $withtemplate) {
            return false;
        }
        try {
            $ticket = Access::item(ItemRef::fromItem($item), READ);
            $settings = EntitySettings::forEntity((int)$ticket->fields['entities_id']);
        } catch (\Throwable) {
            return false;
        }

        $entity = (int)$ticket->fields['entities_id'];
        $ref = ItemRef::fromItem($ticket);
        $ticketId = $ref->id;
        $scope = Drafts::scope($ticketId, $entity, Access::user(), Access::profile(), $ref->type);
        $draft = Drafts::pull($scope);
        $canCreate = $settings['enabled'] && Access::allowed(CREATE);
        $canRequestApproval = $canCreate && Access::canRequestApproval($ticket);
        $create = [
            'kind' => 'followup', 'private' => '1', 'task_duration' => '0', 'approval_approver_id' => '0',
            'change_policy' => $settings['change_policy'], 'max_retries' => '0',
            'retry_delay' => (string)$settings['retry_delay'], 'preset' => 'custom',
            'zone' => Policy::ZONE, 'due' => '', 'body' => '',
        ];
        $createErrors = [];
        if ($canCreate && ($draft['action'] ?? null) === 'create') {
            $create = array_replace($create, $draft['values']);
            $createErrors = self::translatedErrors($draft['errors']);
        }
        // Do not let a forged or stale draft ID prepopulate the native dropdown with an inaccessible user's name.
        try {
            if (
                (int)$create['approval_approver_id'] !== 0
                && (!$canRequestApproval || !Access::approvalRecipientAllowed($ticket, (int)$create['approval_approver_id']))
            ) {
                $create['approval_approver_id'] = '0';
                $createErrors['approval_approver_id'] = I18n::t('Choose one eligible approver.');
            }
        } catch (\Throwable) {
            $create['approval_approver_id'] = '0';
            $createErrors['approval_approver_id'] = I18n::t('Choose one eligible approver.');
        }

        $repo = new Repository();
        $rows = [];
        foreach ($repo->listOwn($ticketId, $entity, Access::user(), 0, $ref->type) as $row) {
            if (Access::canReadRow($row, $ticket)) {
                $rows[] = self::viewRow($ticket, $row, $settings, $draft);
            }
        }

        global $CFG_GLPI;
        $keys = [
            'Schedule a publication', 'Message', 'Visibility', 'Private', 'Public',
            'Scheduling', 'Advanced settings', 'Public only', 'Scheduling summary', 'Open ScheduledSend',
            'The exact date is calculated by the server when you schedule.',
            'Changing to a private message or approval removes mention links but retains their text.',
            'Time zone', 'Date and time', 'Quick schedule', 'Custom date and time',
            'In one hour', 'Tomorrow, 8:00 AM', 'Next weekday, 8:00 AM', 'Next business day opening',
            'Schedule send', 'Your scheduled sends', '25 most recent',
            'No scheduled sends to display.', 'Scheduled', 'Publication time',
            'Attempts', 'Published item ID', 'Edit and reschedule', 'Save changes',
            'Cancel send', 'Confirm cancellation', 'Content type', 'Follow-up', 'Task', 'Solution',
            'Approval request', 'Approver', 'Approver ID',
            'Task duration (seconds)', 'Item changes', 'Suspend if changed', 'Cancel if changed',
            'Publish if still eligible', 'Safe retries', 'Retry delay (seconds)', 'Retry scheduled',
            'Next retry', 'Publish on next cron', 'Confirm immediate publication',
            'The message remains private to its authorized author until publication.',
            'Choose an IANA time zone; the selected zone applies to the date and quick options.',
            'Publication cannot be retried automatically.',
            'Solutions and approval requests must be public and cannot ignore item changes.',
            'Solutions and approval requests must be public.',
            'Cancel and create a new send to change the approver.',
            'Choose an approver only for approval requests. The current native default approval step is used at publication.',
            'Approval requests do not support file attachments or mentions.',
            'Approval visibility follows native GLPI approval permissions.',
            'Retries apply only to proven transient failures before publication.',
            'Embedded images are not supported.',
            '@mentions are available only in public follow-ups, tasks and solutions, for existing authorized item actors.',
            'Attachments are available only for public messages.',
            'Attachments are disabled or the local scanner is unavailable.',
            'Up to 2 files, 2 MB total; PDF, text, PNG or JPEG. Files are linked at publication. Email attachments follow native behavior.',
            'Attachments cannot be replaced after scheduling.',
            'Scheduling is disabled for this entity.',
            'Attachments', 'Bytes', 'Please correct the following fields:',
        ];

        TemplateRenderer::getInstance()->display('@scheduledsend/ticket_tab.html.twig', [
            'action_url' => Forms::url(),
            'portal_url' => $CFG_GLPI['root_doc'] . '/plugins/scheduledsend/config',
            'token' => Forms::token($ref),
            'create_nonce' => $canCreate ? Drafts::nonce($scope) : '',
            'ticket' => $ticketId, 'itemtype' => $ref->type, 'zones' => Forms::zoneChoices(),
            'mention_options' => Mentions::options($ticket),
            'can_create' => $canCreate, 'enabled' => $settings['enabled'],
            'can_request_approval' => $canRequestApproval,
            'approval_right' => $canRequestApproval ? Access::approvalRecipientRight($ticket) : '',
            'entity' => $entity,
            'can_attach' => $canCreate && Attachments::available($entity),
            'calendar_enabled' => (int)$settings['calendar_id'] > 0,
            'retry_limit' => $settings['retry_limit'], 'retry_delay' => $settings['retry_delay'],
            'create_form' => $create, 'create_errors' => $createErrors,
            'rows' => $rows,
            'labels' => array_combine($keys, array_map([I18n::class, 't'], $keys)),
        ]);
        return true;
    }

    private static function translatedErrors(array $errors): array
    {
        return array_map([I18n::class, 't'], $errors);
    }

    private static function viewRow(CommonITILObject $ticket, array $row, array $settings, ?array $draft): array
    {
        $id = (int)$row['id'];
        $state = (string)$row['state'];
        $zone = Policy::zone((string)($row['schedule_zone'] ?? Policy::ZONE))->getName();
        $canEdit = $settings['enabled'] && $state === 'pending' && (int)$row['attempts'] === 0 && Access::allowed(UPDATE);
        $bodyHtml = '';
        $editorValue = '';
        $mentionsRemoved = false;
        if (!in_array($state, ['published', 'cancelled', 'reconciled'], true)) {
            try {
                $bodyHtml = Content::render($row);
                try {
                    $bodyHtml = Mentions::assertEligible($ticket, $bodyHtml, (string)($row['kind'] ?? 'followup'), (bool)$row['is_private']);
                } catch (\Throwable) {
                    // Do not hand unauthorized IDs to the native editor/mention refresh.
                    // The author may remove or replace a mention whose recipient is no longer eligible.
                    $stripped = Content::withoutMentions($bodyHtml);
                    $mentionsRemoved = $stripped !== $bodyHtml;
                    $bodyHtml = $stripped;
                }
                if ($canEdit) {
                    $editorValue = $bodyHtml;
                }
            } catch (\Throwable) {
                $bodyHtml = Forms::e(I18n::t('Message cannot be displayed.'));
                $canEdit = false;
            }
        }
        $kind = (string)($row['kind'] ?? 'followup');
        $form = [
            'kind' => $kind, 'private' => (string)$row['is_private'],
            'task_duration' => (string)($row['task_duration'] ?? 0),
            'approval_approver_id' => (string)($row['approval_approver_id'] ?? 0),
            'change_policy' => (string)($row['change_policy'] ?? 'suspend'),
            'max_retries' => (string)($row['max_retries'] ?? 0),
            'retry_delay' => (string)max((int)$settings['retry_delay'], (int)($row['retry_delay'] ?? 0)),
            'preset' => 'custom', 'zone' => $zone,
            'due' => str_replace(' ', 'T', substr(Policy::local((string)$row['due_utc'], $zone), 0, 16)),
            'body' => $editorValue,
        ];
        $errors = [];
        // The draft of an outdated revision must not be offered over a newer edit.
        if (
            $canEdit && ($draft['action'] ?? null) === 'edit' && ($draft['id'] ?? null) === $id
            && ($draft['revision'] ?? null) === (int)$row['revision']
        ) {
            $form = array_replace($form, $draft['values']);
            $errors = self::translatedErrors($draft['errors']);
        }
        if ($mentionsRemoved && $canEdit && !isset($errors['body'])) {
            $errors['body'] = I18n::t('Mentions are no longer eligible. Select authorized mentions again.');
        }
        $files = [];
        if (in_array($state, ['pending','processing','suspended','failed','retry_wait'], true)) {
            try {
                // The ticket list selects only a bounded summary, never the multi-MB
                // attachment payload. Summary is still untrusted database content.
                $summary = $row['attachments_summary'] ?? null;
                if (is_string($summary) && strlen($summary) <= 2048) {
                    $decoded = json_decode($summary, true, 4, JSON_THROW_ON_ERROR);
                    if (is_array($decoded) && array_is_list($decoded) && count($decoded) <= 2) {
                        foreach ($decoded as $file) {
                            if (
                                is_array($file) && is_string($file['name'] ?? null)
                                && strlen($file['name']) <= 255 && is_int($file['size'] ?? null)
                                && $file['size'] > 0 && $file['size'] <= Attachments::MAX_FILE_BYTES
                            ) {
                                $files[] = ['name' => $file['name'], 'size' => $file['size']];
                            }
                        }
                    }
                }
            } catch (\Throwable) {
                // Do not reveal corrupt payloads or scanner detail in the UI.
            }
        }

        return [
            'id' => $id, 'revision' => (int)$row['revision'], 'state' => $state,
            'state_text' => I18n::state($state),
            'kind_text' => I18n::t(match ($kind) {
            'task' => 'Task', 'solution' => 'Solution', 'approval' => 'Approval request', default => 'Follow-up'
            }),
            'badge_class' => match ($state) {
                'published' => 'bg-success text-white', 'cancelled','reconciled' => 'bg-secondary text-white',
                'failed' => 'bg-danger text-white', 'suspended','processing','retry_wait' => 'bg-warning text-dark',
                default => 'bg-info text-dark',
            },
            'reason_text' => I18n::reason((string)($row['reason'] ?? '')),
            'private' => (bool)$row['is_private'], 'zone' => $zone,
            'approver_id' => $kind === 'approval' ? (int)($row['approval_approver_id'] ?? 0) : 0,
            'due_text' => Forms::formatDate((string)$row['due_utc'], $zone),
            'published_text' => Forms::formatDate($row['published_utc'] ?? null, $zone),
            'retry_text' => Forms::formatDate($row['next_attempt_utc'] ?? null, $zone),
            'attempts' => (int)$row['attempts'],
            'native_id' => (int)($row['native_id'] ?? $row['followup_id'] ?? 0),
            'can_edit' => $canEdit,
            'can_publish_now' => $canEdit && Access::allowed(CREATE | UPDATE),
            'can_cancel' => in_array($state, ['pending','suspended','retry_wait'], true) && Access::allowed(DELETE),
            'form' => $form, 'errors' => $errors, 'body_html' => $bodyHtml, 'files' => $files,
        ];
    }
}
