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
use Ticket;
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
        if (!$request->isMethod('POST') || !Plugin::isPluginActive('scheduledsend') || !Forms::verify()) {
            return new Response('Forbidden', 403);
        }
        $redirect = $CFG_GLPI['root_doc'] . '/front/central.php';
        $action = $_POST['action'] ?? '';
        try {
            if ($action === 'profile') {
                $redirect = self::saveProfile();
            } elseif ($action === 'reconcile') {
                $ticketId = Forms::positive($_POST['ticket'] ?? null);
                Recovery::ticket($ticketId);
                $redirect = Forms::ticketUrl($ticketId, RecoveryTab::class);
                if (
                    Forms::value('confirm') !== '1'
                    || !Recovery::review($ticketId, Forms::positive($_POST['id'] ?? null), Forms::value('revision'), Forms::value('outcome'), Forms::value('reference'))
                ) {
                    throw new RuntimeException('Review refused.');
                }
                Session::addMessageAfterRedirect(I18n::t('Review saved.'));
            } else {
                $ticketId = Forms::positive($_POST['ticket'] ?? null);
                // Establish native ticket/READ authorization before forming a redirect.
                // Invalid form inputs never navigate an authorized user away from their tab.
                $ticket = Access::ticket($ticketId, READ);
                $redirect = Forms::ticketUrl($ticketId, TicketTab::class);
                $right = match ($action) {
                    'create' => CREATE,
                    'edit', 'publish_now' => UPDATE,
                    'cancel' => DELETE,
                    default => throw new RuntimeException('Forbidden'),
                };
                $ticket = Access::ticket($ticketId, $right | READ);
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

    private static function schedule(Ticket $ticket, string $action): void
    {
        $repo = new Repository();
        $ticketId = (int)$ticket->getID();
        $entity = (int)$ticket->fields['entities_id'];
        $scope = Drafts::scope($ticketId, $entity, Access::user(), Access::profile());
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
            'last_followup_id' => $repo->lastFollowup($ticketId),
        ];
        if ($action === 'create') {
            // New attachments are staged as private plugin payload in the same row.
            $repo->create($fields + [
                'tickets_id' => $ticketId, 'entities_id' => $entity, 'users_id' => Access::user(),
                'attachments' => $attachments,
            ]);
        } elseif (!$repo->transition($row, 'pending', $fields, Access::user(), 'edited')) {
            throw new RuntimeException('Concurrent change.');
        }
        Session::addMessageAfterRedirect(I18n::t('Scheduled send saved.'));
    }

    private static function findOwn(Repository $repo, Ticket $ticket): array
    {
        $row = $repo->find(Forms::positive($_POST['id'] ?? null));
        if (
            !$row || !Access::canReadRow($row, $ticket) || (int)$row['users_id'] !== Access::user()
            || (int)$row['tickets_id'] !== (int)$ticket->getID()
            || (int)$row['entities_id'] !== (int)$ticket->fields['entities_id']
            || (string)$row['revision'] !== Forms::value('revision')
        ) {
            throw new RuntimeException('Forbidden or outdated');
        }
        return $row;
    }
}
