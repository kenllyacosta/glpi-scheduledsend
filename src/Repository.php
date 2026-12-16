<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use RuntimeException;

final class Repository
{
    public const TABLE = 'glpi_plugin_scheduledsend_messages';
    public const AUDIT = 'glpi_plugin_scheduledsend_events';
    public static function schema(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `tickets_id` int unsigned NOT NULL,
                `entities_id` int unsigned NOT NULL,
                `users_id` int unsigned NOT NULL,
                `profiles_id` int unsigned NOT NULL,
                `body` mediumtext NOT NULL,
                `is_private` tinyint unsigned NOT NULL,
                `state` varchar(16) NOT NULL,
                `due_utc` datetime NOT NULL,
                `created_utc` datetime NOT NULL,
                `updated_utc` datetime NOT NULL,
                `published_utc` datetime DEFAULT NULL,
                `ticket_date_mod` varchar(32) NOT NULL,
                `last_followup_id` int unsigned NOT NULL DEFAULT 0,
                `followup_id` int unsigned DEFAULT NULL,
                `attempts` int unsigned NOT NULL DEFAULT 0,
                `revision` int unsigned NOT NULL DEFAULT 0,
                `reason` varchar(64) NOT NULL DEFAULT \'\',
                PRIMARY KEY (`id`), KEY `due` (`state`,`due_utc`,`id`),
                KEY `owner_ticket` (`users_id`,`tickets_id`,`entities_id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
            'CREATE TABLE IF NOT EXISTS `' . self::AUDIT . '` (
                `id` int unsigned NOT NULL AUTO_INCREMENT,
                `messages_id` int unsigned NOT NULL,
                `entities_id` int unsigned NOT NULL,
                `users_id` int unsigned NOT NULL,
                `event` varchar(32) NOT NULL,
                `at_utc` datetime NOT NULL,
                PRIMARY KEY (`id`), KEY `message` (`messages_id`,`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    }
    /** Add columns only; MariaDB 10.11 supports idempotent ADD COLUMN IF NOT EXISTS. */
    public static function migrations(): array
    {
        return [
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `body_format` varchar(8) NOT NULL DEFAULT 'text'",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `schedule_zone` varchar(64) NOT NULL DEFAULT 'America/Santo_Domingo'",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `reviewed_by` int unsigned DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `reviewed_utc` datetime DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `reviewed_followup_id` int unsigned DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `kind` varchar(16) NOT NULL DEFAULT 'followup'",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `native_id` int unsigned DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `approval_approver_id` int unsigned NOT NULL DEFAULT 0",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `last_native_id` int unsigned NOT NULL DEFAULT 0",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `reviewed_native_id` int unsigned DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `task_duration` int unsigned NOT NULL DEFAULT 0",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `change_policy` varchar(16) NOT NULL DEFAULT 'suspend'",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `max_retries` tinyint unsigned NOT NULL DEFAULT 0",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `retry_delay` int unsigned NOT NULL DEFAULT 60",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `next_attempt_utc` datetime DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `attachments` mediumtext DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD COLUMN IF NOT EXISTS `attachments_summary` text DEFAULT NULL",
            "ALTER TABLE `" . self::TABLE . "` ADD INDEX IF NOT EXISTS `due_retry` (`state`,`next_attempt_utc`,`due_utc`,`id`)",
        ];
    }
    /** A DB-session advisory lock spans the durable claim and the native publication. */
    public function withMessageLock(int $id, callable $operation): bool
    {
        global $DB;
        if ($id < 1) {
            throw new RuntimeException('Invalid message ID.');
        }
        // Official GLPI DB API prefixes the lock name with the database name.
        $key = 'scheduledsend:' . $id;
        if (!$DB->getLock($key)) {
            return false;
        }
        try {
            return (bool)$operation();
        } finally {
            $DB->releaseLock($key);
        }
    }

    /**
     * GLPI 12.0.3's DBmysqlIterator has no locking-read criteria.
     * This static statement is intentionally retained: the native ticket row must
     * remain locked from the latest business-condition check until publication commits.
     * Caller must begin the transaction first (DBmysql::isInTransaction is private).
     * Only a validated integer identifier is supplied, never a user SQL fragment.
     */
    public function lockTicket(int $id): bool
    {
        global $DB;
        if ($id < 1) {
            throw new RuntimeException('Invalid ticket lock identifier.');
        }
        try {
            $result = $DB->doQuery('SELECT id FROM glpi_tickets WHERE id = ' . $id . ' FOR UPDATE');
        } catch (\Throwable $error) {
            // Inspect DB errno immediately; the subsequent rollback clears the driver error.
            if (
                ($error instanceof \mysqli_sql_exception || $error instanceof \Glpi\Exception\Database\QueryException)
                && in_array((int)$DB->errno(), [1205, 1213], true)
            ) {
                throw new TransientLockFailure('Ticket lock contention.', 0, $error);
            }
            throw $error;
        }
        if (!$result instanceof \mysqli_result) {
            throw new RuntimeException('Ticket lock unavailable.');
        }
        try {
            return (bool)$result->fetch_assoc();
        } finally {
            $result->free();
        }
    }
    public function interrupted(int $ticket, int $entity): iterable
    {
        global $DB;
        return $DB->request([
            'FROM' => self::TABLE,
            'SELECT' => [
                'id','tickets_id','entities_id','users_id','is_private','kind','state','attempts',
                'updated_utc','revision','reason','reviewed_by','reviewed_utc','reviewed_native_id','reviewed_followup_id',
            ],
            'WHERE' => [
                'tickets_id' => $ticket, 'entities_id' => $entity,
                'state' => ['processing', 'failed', 'reconciled'],
            ],
            'ORDER' => ['id DESC'], 'LIMIT' => 50,
        ]);
    }
    public function interruptedOverview(array $entities): iterable
    {
        global $DB;
        if (!$entities) {
            return [];
        }
        return $DB->request(['FROM' => self::TABLE, 'SELECT' => ['id','tickets_id','entities_id','users_id','is_private','kind','state','updated_utc'],
            'WHERE' => ['entities_id' => array_values($entities), 'state' => ['processing','failed']],
            'ORDER' => ['updated_utc','id'], 'LIMIT' => 100]);
    }
    public function find(int $id): ?array
    {
        global $DB;
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['id' => $id]]) as $row) {
            return $row;
        }
        return null;
    }
    public function listOwn(int $ticket, int $entity, int $user, int $offset = 0): iterable
    {
        global $DB;
        return $DB->request([
            'FROM' => self::TABLE,
            'SELECT' => [
                'id','tickets_id','entities_id','users_id','kind','state','is_private','due_utc','published_utc',
                'next_attempt_utc','schedule_zone','attempts','revision','reason','native_id','followup_id',
                'body','body_format','change_policy','task_duration','max_retries','retry_delay','attachments_summary',
                'approval_approver_id',
            ],
            'WHERE' => ['tickets_id' => $ticket, 'entities_id' => $entity, 'users_id' => $user],
            'ORDER' => ['id DESC'], 'LIMIT' => 25, 'START' => $offset,
        ]);
    }
    public function due(int $limit): array
    {
        global $DB;
        $rows = [];
        $now = Policy::now();
        $where = [
            'due_utc' => ['<=', $now],
            'OR' => [
                ['state' => 'pending'],
                ['state' => 'retry_wait', 'next_attempt_utc' => ['<=', $now]],
            ],
        ];
        foreach (
            $DB->request([
            'FROM' => self::TABLE, 'SELECT' => ['id','state','due_utc','next_attempt_utc'], 'WHERE' => $where,
            'ORDER' => ['due_utc', 'id'], 'LIMIT' => max(1, min(100, $limit)),
            ]) as $row
        ) {
            if (Policy::isDue($row, $now)) {
                $rows[] = $row;
            }
        }
        return $rows;
    }

    public function lastFollowup(int $ticket): int
    {
        return $this->lastNative($ticket, 'followup');
    }

    public function lastNative(int $ticket, string $kind): int
    {
        global $DB;
        $where = match ($kind) {
            'task', 'approval' => ['tickets_id' => $ticket],
            'solution', 'followup' => ['itemtype' => 'Ticket', 'items_id' => $ticket],
            default => throw new RuntimeException('Invalid content type.'),
        };
        $table = match ($kind) {
            'task' => 'glpi_tickettasks',
            'approval' => 'glpi_ticketvalidations',
            'solution' => 'glpi_itilsolutions',
            'followup' => 'glpi_itilfollowups',
        };
        foreach ($DB->request(['FROM' => $table, 'SELECT' => ['id'], 'WHERE' => $where, 'ORDER' => ['id DESC'], 'LIMIT' => 1]) as $row) {
            return (int)$row['id'];
        }
        return 0;
    }

    public static function nativeBaseline(array $row): int
    {
        return ($row['kind'] ?? 'followup') === 'followup'
            ? max((int)($row['last_native_id'] ?? 0), (int)($row['last_followup_id'] ?? 0))
            : (int)($row['last_native_id'] ?? 0);
    }
    public function create(array $data): int
    {
        global $DB;
        $data = array_replace($data, Policy::scheduleOptions($data));
        $data['attachments_summary'] = empty($data['attachments']) ? null
            : json_encode(Attachments::metadata($data['attachments']), JSON_THROW_ON_ERROR);
        $data['last_native_id'] = $data['kind'] === 'followup'
            ? (int)($data['last_followup_id'] ?? 0)
            : $this->lastNative((int)$data['tickets_id'], (string)$data['kind']);
        $data['state'] = 'pending';
        $data['created_utc'] = $data['updated_utc'] = Policy::now();
        $DB->beginTransaction();
        try {
            if (!$DB->insert(self::TABLE, $data)) {
                throw new RuntimeException('Cannot insert message.');
            }
            $id = (int)$DB->insertId();
            if ($id < 1) {
                throw new RuntimeException('Cannot create message.');
            }
            $this->audit($id, (int)$data['entities_id'], (int)$data['users_id'], 'created');
            $DB->commit();
            return $id;
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
    }
    public function transition(array $row, string $to, array $fields, int $actor, string $event): bool
    {
        global $DB;
        $DB->beginTransaction();
        try {
            $changed = $this->transitionInTransaction($row, $to, $fields, $actor, $event);
            $DB->commit();
            return $changed;
        } catch (\Throwable $e) {
            $DB->rollBack();
            throw $e;
        }
    }
    /** Caller owns the transaction, including any native GLPI add(). */
    public function transitionInTransaction(array $row, string $to, array $fields, int $actor, string $event): bool
    {
        global $DB;
        if (!Policy::permits($row['state'], $to)) {
            return false;
        }
        // A user POST cannot move a claimed row back to a publishable/cancelled state.
        if (
            $row['state'] === 'processing' && $to === 'cancelled'
            && ($actor !== 0 || $event !== 'cancelled_changed')
        ) {
            return false;
        }
        if (
            $to === 'retry_wait' && ($actor !== 0 || $event !== 'retry_scheduled'
            || ($fields['reason'] ?? '') !== 'transient_lock' || empty($fields['next_attempt_utc']))
        ) {
            return false;
        }
        if ($row['state'] === 'pending' && $to === 'pending') {
            // A different native message type cannot replace an existing draft.
            if (isset($fields['kind']) && $fields['kind'] !== ($row['kind'] ?? 'followup')) {
                return false;
            }
            if (
                isset($fields['approval_approver_id'])
                && (int)$fields['approval_approver_id'] !== (int)($row['approval_approver_id'] ?? 0)
            ) {
                return false;
            }
            $fields = array_replace($fields, Policy::scheduleOptions(array_replace($row, $fields)));
            if ($event === 'edited' || $event === 'rescheduled') {
                $kind = $row['kind'] ?? 'followup';
                $fields['last_native_id'] = $kind === 'followup'
                    ? (int)($fields['last_followup_id'] ?? $row['last_followup_id'])
                    : $this->lastNative((int)$row['tickets_id'], $kind);
            }
        }
        if (in_array($to, ['published', 'cancelled'], true)) {
            $fields['attachments'] = null;
            $fields['attachments_summary'] = null;
        }
        if ($to !== 'retry_wait') {
            $fields['next_attempt_utc'] = null;
        }
        if (
            !$DB->update(
                self::TABLE,
                ['state' => $to, 'updated_utc' => Policy::now(), 'revision' => (int)$row['revision'] + 1] + $fields,
                ['id' => (int)$row['id'], 'state' => $row['state'], 'revision' => (int)$row['revision']]
            )
        ) {
            throw new RuntimeException('Cannot update message.');
        }
        $changed = $DB->getAffectedRows() === 1;
        if ($changed) {
            $this->audit((int)$row['id'], (int)$row['entities_id'], $actor, $event);
        }
        return $changed;
    }
    private function audit(int $id, int $entity, int $actor, string $event): void
    {
        global $DB;
        if (!$DB->insert(self::AUDIT, ['messages_id' => $id, 'entities_id' => $entity, 'users_id' => $actor, 'event' => $event, 'at_utc' => Policy::now()])) {
            throw new RuntimeException('Cannot write audit event.');
        }
    }
}
