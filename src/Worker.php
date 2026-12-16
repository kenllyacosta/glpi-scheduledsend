<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CronTask;
use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;
use Session;

final class Worker
{
    public static function cronInfo($name): array
    {
        return ['description' => I18n::t('Publish scheduled ticket items'), 'parameter' => I18n::t('Batch size (1–100)')];
    }

    public static function cronScheduledsendpublish(CronTask $task): int
    {
        if (PHP_SAPI !== 'cli' || !Session::isCron() || !\Plugin::isPluginActive('scheduledsend')) {
            return 0;
        }
        $repository = new Repository();
        $count = 0;
        foreach ($repository->due((int)($task->fields['param'] ?? 20)) as $row) {
            if (!\Plugin::isPluginActive('scheduledsend')) {
                break;
            }
            if (self::process($repository, $row)) {
                ++$count;
            }
        }
        $task->addVolume($count);
        return $count > 0 ? 1 : 0;
    }

    private static function process(Repository $repository, array $candidate): bool
    {
        return $repository->withMessageLock((int)$candidate['id'], function () use ($repository, $candidate): bool {
            $row = $repository->find((int)$candidate['id']);
            if (!$row || !Policy::isDue($row)) {
                return false;
            }
            return self::publish($repository, $row);
        });
    }

    private static function publish(Repository $repository, array $row): bool
    {
        $isRetry = $row['state'] === 'retry_wait';
        if (
            !Policy::isDue($row) || !$repository->transition($row, 'processing', [
            'attempts' => (int)$row['attempts'] + 1, 'reason' => '',
            ], 0, 'claimed')
        ) {
            return false;
        }
        $row['state'] = 'processing';
        ++$row['revision'];
        $row['attempts'] = (int)$row['attempts'] + 1;
        $row['next_attempt_utc'] = null;
        $enteredPublication = false;
        $transientLock = false;
        $cancelChanged = false;
        global $DB;
        $transaction = false;
        $commitStarted = false;

        try {
            $DB->beginTransaction();
            $transaction = true;

            // Reject malformed or cross-object parent references before touching native GLPI.
            $ref = ItemRef::fromRow($row);
            // This lock must succeed before any native write or attachment creation.
            try {
                $ticketExists = $repository->lockTicket($ref->id, $ref->type);
            } catch (TransientLockFailure $error) {
                $transientLock = true;
                throw $error;
            }
            if (!$ticketExists) {
                throw new RuntimeException('Parent unavailable.');
            }

            $id = Access::asAuthor($row, function () use ($repository, $row, $ref, $isRetry, &$enteredPublication, &$cancelChanged): int {
                $ticket = Access::item($ref, CREATE);
                if ((int)$ticket->fields['entities_id'] !== (int)$row['entities_id']) {
                    throw new RuntimeException('Parent entity changed.');
                }
                $settings = EntitySettings::forEntity((int)$row['entities_id']);
                if (!$settings['enabled'] || self::expired($row, $settings['max_pending_days'])) {
                    throw new RuntimeException('Scheduling disabled or expired.');
                }
                $options = Policy::scheduleOptions($row);
                if ($isRetry && (int)$row['attempts'] - 1 > min($options['max_retries'], $settings['retry_limit'])) {
                    throw new RuntimeException('Retry permission revoked.');
                }
                $kind = $options['kind'];

                // Validate open status, private access, native rights, approval recipient and solution constraints
                // before applying any optional policy for changed tickets.
                $input = Access::publication($ticket, $row);
                $changed = (string)$ticket->fields['date_mod'] !== (string)$row['ticket_date_mod']
                    || $repository->lastFollowup($ref->id, $ref->type) !== (int)$row['last_followup_id']
                    || $repository->lastNative($ref->id, $kind, $ref->type) !== Repository::nativeBaseline($row);
                if ($changed && $options['change_policy'] !== 'publish') {
                    $cancelChanged = $options['change_policy'] === 'cancel';
                    throw new RuntimeException('Ticket changed.');
                }
                $content = Mentions::assertEligible($ticket, Content::render($row), $kind, (bool)$row['is_private'], true);
                if ($content === '') {
                    throw new RuntimeException('Empty message.');
                }
                $input[$kind === 'approval' ? 'comment_submission' : 'content'] = $content;
                $prepared = empty($row['attachments']) ? [] : Attachments::prepare($row);
                $nativeClass = $ref->nativeClass($kind);
                $native = new $nativeClass();

                // The first potentially external side-effect is a native publication call.
                // From this point on never schedule an automatic retry, even if SQL rolls back.
                $enteredPublication = true;
                $id = $native->add($input);
                if (!$id) {
                    throw new RuntimeException('Native add unsuccessful.');
                }
                if ($prepared) {
                    Attachments::publish($ticket, $row, $native, $prepared);
                }
                return (int)$id;
            });

            $kind = $row['kind'] ?? 'followup';
            if (
                !$repository->transitionInTransaction($row, 'published', [
                'native_id' => $id,
                'followup_id' => $kind === 'followup' ? $id : null,
                'published_utc' => Policy::now(),
                'body' => '',
                'reason' => '',
                ], 0, 'published')
            ) {
                throw new RuntimeException('Claim lost.');
            }
            $commitStarted = true;
            $DB->commit();
            $transaction = false;
        } catch (\Throwable) {
            if (!$transaction) {
                // beginTransaction failed: a new transaction's state is not guaranteed.
                throw new RuntimeException('Publication transaction could not start.');
            }
            // A failure/ambiguity in rollback leaves the durable claim in processing
            // for an operator to reconcile; do not run another transaction blindly.
            if ($transaction) {
                try {
                    $DB->rollBack();
                    $transaction = false;
                } catch (\Throwable) {
                    // The connection may still have an open transaction. Stop the batch entirely.
                    throw new RuntimeException('Publication transaction rollback could not be confirmed.');
                }
            }
            if ($commitStarted) {
                // Commit may have reached the server even though its acknowledgment failed.
                // Stop processing other rows with this connection. The durable state decides
                // whether this claim is already published or needs reconciliation.
                throw new RuntimeException('Publication commit could not be confirmed.');
            }
            if ($enteredPublication) {
                $repository->transition($row, 'failed', ['reason' => 'publication_uncertain'], 0, 'failed');
                return true;
            }
            if ($transientLock) {
                $settings = EntitySettings::forEntity((int)$row['entities_id']);
                $next = $settings['enabled'] && !self::expired($row, $settings['max_pending_days'])
                    ? Policy::retryAt(array_replace($row, [
                        'retry_delay' => max((int)$row['retry_delay'], $settings['retry_delay']),
                    ]), $settings['retry_limit'])
                    : null;
                if ($next !== null) {
                    $repository->transition($row, 'retry_wait', [
                        'next_attempt_utc' => $next, 'reason' => 'transient_lock',
                    ], 0, 'retry_scheduled');
                    return true;
                }
                $repository->transition($row, 'suspended', ['reason' => 'retry_exhausted'], 0, 'suspended');
                return true;
            }
            if ($cancelChanged) {
                $repository->transition($row, 'cancelled', ['body' => '', 'reason' => 'ticket_changed'], 0, 'cancelled_changed');
                return true;
            }
            $repository->transition($row, 'suspended', ['reason' => 'precondition_failed'], 0, 'suspended');
        }
        return true;
    }

    private static function expired(array $row, int $maxDays): bool
    {
        $created = new DateTimeImmutable((string)$row['created_utc'], new DateTimeZone('UTC'));
        $expires = $created->modify('+' . max(1, $maxDays) . ' days')->format('Y-m-d H:i:s');
        return $expires < Policy::now();
    }
}
