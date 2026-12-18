<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CronTask;
use Glpi\Application\View\TemplateRenderer;
use RuntimeException;
use CommonITILObject;

/** An operator records a review, never a claim of exactly-once delivery or an automatic retry. */
final class Recovery
{
    public static function allowed(): bool
    {
        return Access::admin() && Access::allowed(READ | Access::RECOVER);
    }

    public static function ticket(int $id, string $type = 'Ticket'): CommonITILObject
    {
        if (!self::allowed()) {
            throw new RuntimeException('Forbidden');
        }
        return Access::item(ItemRef::of($type, $id), READ | Access::RECOVER);
    }

    /** Metadata only, restricted by active entity and native parent visibility. */
    public static function renderOverview(): void
    {
        $context = self::overviewContext();
        if ($context !== null) {
            TemplateRenderer::getInstance()->display('@scheduledsend/recovery_overview.html.twig', $context);
        }
    }

    public static function overviewContext(): ?array
    {
        if (!self::allowed()) {
            return null;
        }
        global $CFG_GLPI;
        $entities = array_filter(
            array_map('intval', array_values($_SESSION['glpiactiveentities'] ?? [])),
            static fn(int $id): bool => \Session::haveAccessToEntity($id)
        );
        $rows = [];
        foreach ((new Repository())->interruptedOverview($entities) as $row) {
            try {
                $ref = ItemRef::fromRow($row);
                $ticket = self::ticket($ref->id, $ref->type);
            } catch (\Throwable) {
                continue;
            }
            if ((int)$ticket->fields['entities_id'] !== (int)$row['entities_id'] || !Access::canReadRow($row, $ticket)) {
                continue;
            }
            $rows[] = [
                'href' => $CFG_GLPI['root_doc'] . '/front/' . strtolower($ref->type) . '.form.php?id=' . $ref->id,
                'ticket' => $ref->id, 'itemtype' => $ref->type, 'id' => (int)$row['id'],
                'parent_label' => $ticket::getTypeName(1) . ' #' . $ref->id,
                'state' => I18n::state($row['state']), 'updated' => $row['updated_utc'],
            ];
        }
        return [
            'rows' => $rows, 'title' => I18n::t('Interrupted sends'),
            'empty' => I18n::t('No interrupted sends'),
        ];
    }

    /** A shared native table is not proof of a shared parent; IDs may overlap. */
    public static function matchesNativeParent(ItemRef $ref, string $kind, array $nativeFields): bool
    {
        foreach ($ref->nativeWhere($kind) as $field => $value) {
            if (!isset($nativeFields[$field]) || (string)$nativeFields[$field] !== (string)$value) {
                return false;
            }
        }
        return true;
    }

    public static function review(
        int $ticketId,
        int $id,
        string $revision,
        string $outcome,
        string $reference,
        string $type = 'Ticket'
    ): bool {
        if (!in_array($outcome, ['not_confirmed', 'seen'], true)) {
            throw new RuntimeException('Invalid review');
        }
        $ref = ItemRef::of($type, $ticketId);
        self::ticket($ref->id, $ref->type);
        $repository = new Repository();
        return $repository->withMessageLock($id, function () use ($repository, $ref, $id, $revision, $outcome, $reference): bool {
            $ticket = self::ticket($ref->id, $ref->type);
            $row = $repository->find($id);
            if (
                !$row || ItemRef::fromRow($row)->storage() !== $ref->storage() || !Access::canReadRow($row, $ticket)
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
                $class = $ref->nativeClass($kind);
                $native = new $class();
                if (
                    $reviewed <= Repository::nativeBaseline($row) || !$native->getFromDB($reviewed)
                    || !$native->can($reviewed, READ)
                    || (int)$native->fields['users_id'] !== (int)$row['users_id']
                ) {
                    throw new RuntimeException('Invalid publication reference.');
                }
                $correctParent = self::matchesNativeParent($ref, $kind, $native->fields);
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
