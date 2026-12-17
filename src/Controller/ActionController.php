<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend\Controller;

use Glpi\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\Routing\Attribute\Route;
use Session;
use Plugin;
use Profile;
use ProfileRight;
use CommonITILObject;
use RuntimeException;
use GlpiPlugin\Scheduledsend\Access;
use GlpiPlugin\Scheduledsend\Content;
use GlpiPlugin\Scheduledsend\Mentions;
use GlpiPlugin\Scheduledsend\Attachments;
use GlpiPlugin\Scheduledsend\Drafts;
use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\FormInput;
use GlpiPlugin\Scheduledsend\Forms;
use GlpiPlugin\Scheduledsend\I18n;
use GlpiPlugin\Scheduledsend\ItemRef;
use GlpiPlugin\Scheduledsend\Policy;
use GlpiPlugin\Scheduledsend\Recovery;
use GlpiPlugin\Scheduledsend\RecoveryTab;
use GlpiPlugin\Scheduledsend\Reports;
use GlpiPlugin\Scheduledsend\Repository;
use GlpiPlugin\Scheduledsend\TicketTab;

final class ActionController extends AbstractController
{
    #[Route('/action', name: 'scheduledsend_action', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        global $CFG_GLPI;
        Session::checkLoginUser();
        if (!$request->isMethod('POST') || !Plugin::isPluginActive('scheduledsend')) {
            return new Response('Forbidden', 403);
        }
        $redirect = $CFG_GLPI['root_doc'] . '/front/central.php';
        $action = $_POST['action'] ?? '';
        // The per-item HMAC prohibits replaying a token for an equally numbered
        // Ticket/Change or another parent. The profile editor keeps its general session token.
        try {
            $ref = $action === 'profile' ? null : Forms::itemRef();
        } catch (\Throwable) {
            return new Response('Forbidden', 403);
        }
        if (!Forms::verify($ref)) {
            return new Response('Forbidden', 403);
        }
        try {
            if ($action === 'profile') {
                $redirect = self::saveProfile();
            } elseif ($action === 'reconcile') {
                Recovery::ticket($ref->id, $ref->type);
                $redirect = Forms::ticketUrl($ref->id, RecoveryTab::class, $ref->type);
                if (
                    Forms::value('confirm') !== '1'
                    || !Recovery::review($ref->id, Forms::positive($_POST['id'] ?? null), Forms::value('revision'), Forms::value('outcome'), Forms::value('reference'), $ref->type)
                ) {
                    throw new RuntimeException('Review refused.');
                }
                Session::addMessageAfterRedirect(I18n::t('Review saved.'));
            } else {
                // Establish native item/READ authorization before forming a redirect.
                // Invalid form inputs never navigate an authorized user away from their tab.
                $ticket = Access::item($ref, READ);
                $redirect = Forms::ticketUrl($ref->id, TicketTab::class, $ref->type);
                $right = match ($action) {
                    'create' => CREATE,
                    'edit', 'publish_now' => UPDATE,
                    'cancel' => DELETE,
                    default => throw new RuntimeException('Forbidden'),
                };
                $ticket = Access::item($ref, $right | READ);
                self::schedule($ticket, $action);
            }
        } catch (\Throwable) {
            // Do not expose exception text or retain drafts after an uncertain write.
            Session::addMessageAfterRedirect(I18n::t('Operation rejected. Check permissions, date and state.'), false, ERROR);
        }
        return new RedirectResponse($redirect, 303);
    }

    private static function saveProfile(): string
    {
        global $CFG_GLPI, $DB;
        $id = Forms::positive($_POST['profile'] ?? null);
        $profile = new Profile();
        if (!Access::admin() || !$profile->can($id, UPDATE) || $profile->fields['interface'] !== 'central') {
            throw new RuntimeException('Forbidden');
        }
        $rights = 0;
        foreach ([READ, CREATE, UPDATE, DELETE, Access::RECOVER, Reports::VIEW_ALL, Reports::AUDIT, EntitySettings::MANAGE] as $bit) {
            if (($_POST['right_' . $bit] ?? '') === '1') {
                $rights |= $bit;
            }
        }
        if (($rights & READ) === 0) {
            $rights = 0;
        }
        $where = ['profiles_id' => $id, 'name' => Access::RIGHT];
        $saved = count($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => $where]))
            ? $DB->update('glpi_profilerights', ['rights' => $rights], $where)
            : $DB->insert('glpi_profilerights', $where + ['rights' => $rights]);
        if (!$saved) {
            throw new RuntimeException('Cannot save profile rights.');
        }
        ProfileRight::cleanAllPossibleRights();
        Session::addMessageAfterRedirect(I18n::t('Permissions saved.'));
        return $CFG_GLPI['root_doc'] . '/front/profile.form.php?id=' . $id;
    }

    private static function schedule(CommonITILObject $ticket, string $action): void
    {
        $repo = new Repository();
        $ref = ItemRef::fromItem($ticket);
        $ticketId = $ref->id;
        $entity = (int)$ticket->fields['entities_id'];
        $scope = Drafts::scope($ticketId, $entity, Access::user(), Access::profile(), $ref->type);
        $row = null;
        if ($action !== 'create') {
            $row = self::findOwn($repo, $ticket);
        }
        if ($action === 'cancel') {
            if (
                Forms::value('confirm') !== '1'
                || !in_array($row['state'], ['pending','suspended','retry_wait'], true)
                || !$repo->transition($row, 'cancelled', ['body' => '', 'attachments' => null, 'next_attempt_utc' => null], Access::user(), 'cancelled')
            ) {
                throw new RuntimeException('Cancellation rejected.');
            }
            Session::addMessageAfterRedirect(I18n::t('Scheduled send saved.'));
            return;
        }
        $settings = EntitySettings::forEntity($entity);
        if (!$settings['enabled']) {
            throw new RuntimeException('Scheduling disabled.');
        }
        if ($action === 'publish_now') {
            // Never call native add() from HTTP. Mark a fresh pending row due;
            // the same cron checks and claim/lock/idempotency remain authoritative.
            if (
                !Access::allowed(CREATE | UPDATE | READ) || Forms::value('confirm') !== '1'
                || $row['state'] !== 'pending' || (int)$row['attempts'] !== 0
            ) {
                throw new RuntimeException('Cannot publish immediately.');
            }
            Access::publication($ticket, $row);
            if (!$repo->transition($row, 'pending', ['due_utc' => Policy::now(), 'next_attempt_utc' => null], Access::user(), 'publish_requested')) {
                throw new RuntimeException('Concurrent change.');
            }
            Session::addMessageAfterRedirect(I18n::t('Publication requested for the next automatic execution.'));
            return;
        }
        if ($action === 'create' && !Drafts::consume($scope, $_POST['create_nonce'] ?? null)) {
            Session::addMessageAfterRedirect(I18n::t('This form expired or was already submitted. Reload it.'), false, ERROR);
            return;
        }
        if ($action === 'edit' && ($row['state'] !== 'pending' || (int)$row['attempts'] !== 0)) {
            throw new RuntimeException('Cannot edit this send.');
        }

        $input = new FormInput($_POST, $row, $settings);
        $input->checkDate($ticket, $settings);
        $attachments = null;
        $fields = [];
        if (!$input->errors()) {
            $fields = $input->fields();
            // Provide an actionable recipient-field error; never persist a denied native operation.
            if (
                $fields['kind'] === 'approval' && Access::canRequestApproval($ticket)
                && !Access::approvalRecipientAllowed($ticket, $fields['approval_approver_id'])
            ) {
                $input->fieldError('approval_approver_id', 'Choose one eligible approver.');
            } else {
                Access::publication($ticket, $fields);
                try {
                    // Normalize mentions and validate the native actor constraints before any payload is stored.
                    $fields['body'] = base64_encode(Mentions::assertEligible(
                        $ticket,
                        Content::render($fields),
                        $fields['kind'],
                        (bool)$fields['is_private']
                    ));
                } catch (\InvalidArgumentException | RuntimeException) {
                    $input->fieldError('body', 'Mention not allowed. Select eligible recipients again.');
                }
            }
        }
        if (!$input->errors()) {
            if ($action === 'create') {
                try {
                    $files = $_FILES['attachments'] ?? [];
                    if (!is_array($files)) {
                        throw new RuntimeException('Invalid upload.');
                    }
                    // Approval attachments are not supported until native attachment/notification QA.
                    $attachments = Attachments::capture(
                        $files,
                        $entity,
                        (bool)$fields['is_private'] || $fields['kind'] === 'approval'
                    );
                } catch (\Throwable) {
                    // Capture happens before any message is created; no upload payload in session.
                    $input->fieldError('attachments', 'Attachments were rejected. Check visibility, file type, size and scanner availability.');
                }
            } elseif (isset($_FILES['attachments'])) {
                // Existing attachments are immutable on edit. Cancel and create a new message.
                $input->fieldError('attachments', 'Files cannot be replaced during editing.');
            }
        }
        if ($input->errors()) {
            // Never restore unverified native mention markers into the editor through a failed draft.
            $values = $input->values();
            if ($values['body'] !== '' && Content::mentions($values['body']) !== []) {
                $values['body'] = Content::withoutMentions($values['body']);
                $input->fieldError('mentions', 'Mention not allowed. Select eligible recipients again.');
            }
            Drafts::store($scope, $action, $row, $values, $input->errors());
            Session::addMessageAfterRedirect(I18n::t('Check the highlighted fields. Select attachments again if needed.'), false, ERROR);
            return;
        }

        if ($fields === []) {
            throw new RuntimeException('Missing validated fields.');
        }
        $fields += [
            'profiles_id' => Access::profile(),
            'ticket_date_mod' => (string)$ticket->fields['date_mod'],
            'last_followup_id' => $repo->lastFollowup($ticketId, $ref->type),
        ];
        if ($action === 'create') {
            // New attachments are staged as private plugin payload in the same row.
            $repo->create($fields + $ref->storage() + [
                'entities_id' => $entity, 'users_id' => Access::user(),
                'attachments' => $attachments,
            ]);
        } elseif (!$repo->transition($row, 'pending', $fields, Access::user(), 'edited')) {
            throw new RuntimeException('Concurrent change.');
        }
        Session::addMessageAfterRedirect(I18n::t('Scheduled send saved.'));
    }

    private static function findOwn(Repository $repo, CommonITILObject $ticket): array
    {
        $row = $repo->find(Forms::positive($_POST['id'] ?? null));
        if (
            !$row || !Access::canReadRow($row, $ticket) || (int)$row['users_id'] !== Access::user()
            || ItemRef::fromRow($row) != ItemRef::fromItem($ticket)
            || (int)$row['entities_id'] !== (int)$ticket->fields['entities_id']
            || (string)$row['revision'] !== Forms::value('revision')
        ) {
            throw new RuntimeException('Forbidden or outdated');
        }
        return $row;
    }
}
