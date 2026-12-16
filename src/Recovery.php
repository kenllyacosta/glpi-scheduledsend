<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use RuntimeException;
use Ticket;

/** An operator records a review, never a claim of exactly-once delivery or an automatic retry. */
final class Recovery
{
    public static function allowed(): bool
    {
        return Access::admin() && Access::allowed(READ | Access::RECOVER);
    }

    public static function ticket(int $id): Ticket
    {
        if (!self::allowed()) {
            throw new RuntimeException('Forbidden');
        }
        return Access::ticket($id, READ | Access::RECOVER);
    }

    /** Metadata only, restricted by active entity and native ticket visibility. */
    public static function renderOverview(): void
    {
        if (!self::allowed()) {
            return;
        }
        global $CFG_GLPI;
        $entities = array_filter(
            array_map('intval', array_values($_SESSION['glpiactiveentities'] ?? [])),
            static fn(int $id): bool => \Session::haveAccessToEntity($id)
        );
        $rows = [];
        foreach ((new Repository())->interruptedOverview($entities) as $row) {
            try {
                $ticket = self::ticket((int)$row['tickets_id']);
            } catch (\Throwable) {
                continue;
            }
            if ((int)$ticket->fields['entities_id'] !== (int)$row['entities_id'] || !Access::canReadRow($row, $ticket)) {
                continue;
            }
            $rows[] = [
                'href' => $CFG_GLPI['root_doc'] . '/front/ticket.form.php?id=' . (int)$row['tickets_id'],
                'ticket' => (int)$row['tickets_id'], 'id' => (int)$row['id'],
                'state' => I18n::state($row['state']), 'updated' => $row['updated_utc'],
            ];
        }
        TemplateRenderer::getInstance()->display('@scheduledsend/recovery_overview.html.twig', [
            'rows' => $rows, 'title' => I18n::t('Interrupted sends'),
            'empty' => I18n::t('No interrupted sends'),
        ]);
    }

    public static function review(int $ticketId, int $id, string $revision, string $outcome, string $reference): bool
    {
        if (!in_array($outcome, ['not_confirmed', 'seen'], true)) {
            throw new RuntimeException('Invalid review');
        }
        self::ticket($ticketId);
        $repository = new Repository();
        return $repository->withMessageLock($id, function () use ($repository, $ticketId, $id, $revision, $outcome, $reference): bool {
            $ticket = self::ticket($ticketId);
            $row = $repository->find($id);
            if (
                !$row || !Access::canReadRow($row, $ticket) || (int)$row['tickets_id'] !== $ticketId
                || (int)$row['entities_id'] !== (int)$ticket->fields['entities_id']
                || (string)$row['revision'] !== $revision || !in_array($row['state'], ['processing', 'failed'], true)
            ) {
                throw new RuntimeException('Not eligible for review.');
            }
            // Require native task recovery first. In-flight claims are additionally protected by the DB lock.
            $task = new CronTask();
            if (
                !$task->getFromDBbyName(Worker::class, 'scheduledsendpublish')
                || (int)$task->fields['state'] === CronTask::STATE_RUNNING
            ) {
                throw new RuntimeException('Automatic action running or unavailable.');
            }
            $reviewed = null;
            $kind = $row['kind'] ?? 'followup';
            if ($outcome === 'seen') {
                $reviewed = Forms::positive($reference);
                $class = Access::nativeClass($kind);
                $native = new $class();
                if (
                    $reviewed <= Repository::nativeBaseline($row) || !$native->getFromDB($reviewed)
                    || !$native->can($reviewed, READ)
                    || (int)$native->fields['users_id'] !== (int)$row['users_id']
                ) {
                    throw new RuntimeException('Invalid publication reference.');
                }
                $correctParent = in_array($kind, ['task', 'approval'], true)
                    ? (int)$native->fields['tickets_id'] === $ticketId
                    : $native->fields['itemtype'] === Ticket::class && (int)$native->fields['items_id'] === $ticketId;
                $correctVisibility = in_array($kind, ['solution', 'approval'], true)
                    ? !(bool)$row['is_private']
                    : (int)$native->fields['is_private'] === (int)$row['is_private'];
                $correctApprover = $kind !== 'approval' || (
                    (int)($row['approval_approver_id'] ?? 0) > 0
                    && $native->fields['itemtype_target'] === \User::class
                    && (int)$native->fields['items_id_target'] === (int)$row['approval_approver_id']
                );
                if (!$correctParent || !$correctVisibility || !$correctApprover) {
                    throw new RuntimeException('Invalid publication reference.');
                }
            } elseif ($reference !== '') {
                throw new RuntimeException('Unexpected reference.');
            }

            // Preserve the original body and audit. The optional native ID is an operator's reference,
            // not an authoritative delivery linkage. Never send/requeue or alter original followup_id.
            return $repository->transition($row, 'reconciled', [
                'reason' => $outcome === 'seen'
                    ? ($kind === 'followup' ? 'reconciled_followup_seen' : 'reconciled_native_seen')
                    : 'reconciled_not_retried',
                'reviewed_by' => Access::user(), 'reviewed_utc' => Policy::now(),
                'reviewed_followup_id' => $kind === 'followup' ? $reviewed : null,
                'reviewed_native_id' => $reviewed,
            ], Access::user(), 'reconciled');
        });
    }
}
