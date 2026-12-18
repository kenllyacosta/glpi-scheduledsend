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
                `due_utc` timestamp NOT NULL,
                `created_utc` timestamp NOT NULL,
                `updated_utc` timestamp NOT NULL,
                `published_utc` timestamp NULL DEFAULT NULL,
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
                `at_utc` timestamp NOT NULL,
                PRIMARY KEY (`id`), KEY `message` (`messages_id`,`id`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci',
        ];
    }
    /**
     * Exact historical field definitions. Migration::addField supports complete
     * definitions; preserve unsigned types, widths and defaults; UTC dates use TIMESTAMP.
     *
     * @return array<string, string>
     */
    public static function migrationFields(): array
    {
        return [
            'body_format' => "varchar(8) NOT NULL DEFAULT 'text'",
            'schedule_zone' => "varchar(64) NOT NULL DEFAULT 'America/Santo_Domingo'",
            'reviewed_by' => 'int unsigned DEFAULT NULL',
            'reviewed_utc' => 'timestamp NULL DEFAULT NULL',
            'reviewed_followup_id' => 'int unsigned DEFAULT NULL',
            'kind' => "varchar(16) NOT NULL DEFAULT 'followup'",
            'native_id' => 'int unsigned DEFAULT NULL',
            'approval_approver_id' => 'int unsigned NOT NULL DEFAULT 0',
            'last_native_id' => 'int unsigned NOT NULL DEFAULT 0',
            'reviewed_native_id' => 'int unsigned DEFAULT NULL',
            'task_duration' => 'int unsigned NOT NULL DEFAULT 0',
            'change_policy' => "varchar(16) NOT NULL DEFAULT 'suspend'",
            'max_retries' => 'tinyint unsigned NOT NULL DEFAULT 0',
            'retry_delay' => 'int unsigned NOT NULL DEFAULT 60',
            'next_attempt_utc' => 'timestamp NULL DEFAULT NULL',
            'attachments' => 'mediumtext DEFAULT NULL',
            'attachments_summary' => 'text DEFAULT NULL',
            'itemtype' => "varchar(16) NOT NULL DEFAULT 'Ticket'",
            'changes_id' => 'int unsigned NOT NULL DEFAULT 0',
        ];
    }

    /** @return array<string, list<string>> */
    public static function migrationIndexes(): array
    {
        return [
            'due_retry' => ['state', 'next_attempt_utc', 'due_utc', 'id'],
            'owner_change' => ['itemtype', 'changes_id', 'entities_id', 'users_id'],
        ];
    }

    /** Additive native GLPI migrations; no backfill, replacement or downgrade. */
    public static function migrate(): bool
    {
        global $DB;
        $migration = new \Migration(PLUGIN_SCHEDULEDSEND_VERSION);
        foreach (self::migrationFields() as $field => $definition) {
            $migration->addField(self::TABLE, $field, $definition);
        }
        foreach (self::migrationIndexes() as $name => $columns) {
            $migration->addKey(self::TABLE, $columns, $name);
        }
        $migration->executeMigration();

        // Do not create grants or a task unless the final schema is present.
        foreach (self::migrationFields() as $field => $definition) {
            if (!$DB->fieldExists(self::TABLE, $field, false)) {
                return false;
            }
        }
        foreach (self::migrationIndexes() as $name => $columns) {
            if (!isIndex(self::TABLE, $name)) {
                return false;
            }
        }
        return TimestampMigration::migrate();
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
     * This static statement is intentionally retained: the native parent row must
     * remain locked from the latest business-condition check until publication commits.
     * Caller must begin the transaction first (DBmysql::isInTransaction is private).
     * Parent table and identifier come from the fixed, validated ItemRef map.
     */
    public function lockTicket(int $id, string $type = 'Ticket'): bool
    {
        global $DB;
        $ref = ItemRef::of($type, $id);
        try {
            $result = $DB->doQuery('SELECT id FROM ' . $ref->table() . ' WHERE id = ' . $ref->id . ' FOR UPDATE');
        } catch (\Throwable $error) {
            // Inspect DB errno immediately; the subsequent rollback clears the driver error.
            if (
                ($error instanceof \mysqli_sql_exception || $error instanceof \Glpi\Exception\Database\QueryException)
                && in_array((int)$DB->errno(), [1205, 1213], true)
            ) {
                throw new TransientLockFailure('Parent lock contention.', 0, $error);
            }
            throw $error;
        }
        if (!$result instanceof \mysqli_result) {
            throw new RuntimeException('Parent lock unavailable.');
        }
        try {
            return (bool)$result->fetch_assoc();
        } finally {
            $result->free();
        }
    }
    public function interrupted(int $ticket, int $entity, string $type = 'Ticket'): iterable
    {
        return UtcDatabase::rows([
            'FROM' => self::TABLE,
            'SELECT' => [
                'id','itemtype','tickets_id','changes_id','entities_id','users_id','is_private','kind','state','attempts',
                'updated_utc','revision','reason','reviewed_by','reviewed_utc','reviewed_native_id','reviewed_followup_id',
            ],
            'WHERE' => ItemRef::of($type, $ticket)->criteria() + [
                'entities_id' => $entity, 'state' => ['processing', 'failed', 'reconciled'],
            ],
            'ORDER' => ['id DESC'], 'LIMIT' => 50,
        ]);
    }
    public function interruptedOverview(array $entities): iterable
    {
        if (!$entities) {
            return [];
        }
        return UtcDatabase::rows(['FROM' => self::TABLE, 'SELECT' => ['id','itemtype','tickets_id','changes_id','entities_id','users_id','is_private','kind','state','updated_utc'],
            'WHERE' => ['entities_id' => array_values($entities), 'state' => ['processing','failed']],
            'ORDER' => ['updated_utc','id'], 'LIMIT' => 100]);
    }
    public function find(int $id): ?array
    {
        foreach (UtcDatabase::rows(['FROM' => self::TABLE, 'WHERE' => ['id' => $id]]) as $row) {
            return $row;
        }
        return null;
    }
    public function listOwn(int $ticket, int $entity, int $user, int $offset = 0, string $type = 'Ticket'): iterable
    {
        return UtcDatabase::rows([
            'FROM' => self::TABLE,
            'SELECT' => [
                'id','itemtype','tickets_id','changes_id','entities_id','users_id','kind','state','is_private','due_utc','published_utc',
                'next_attempt_utc','schedule_zone','attempts','revision','reason','native_id','followup_id',
                'body','body_format','change_policy','task_duration','max_retries','retry_delay','attachments_summary',
                'approval_approver_id',
            ],
            'WHERE' => ItemRef::of($type, $ticket)->criteria() + ['entities_id' => $entity, 'users_id' => $user],
            'ORDER' => ['id DESC'], 'LIMIT' => 25, 'START' => $offset,
        ]);
    }
    public function due(int $limit): array
    {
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
            UtcDatabase::rows([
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

    public function lastFollowup(int $ticket, string $type = 'Ticket'): int
    {
        return $this->lastNative($ticket, 'followup', $type);
    }

    public function lastNative(int $ticket, string $kind, string $type = 'Ticket'): int
    {
        global $DB;
        $ref = ItemRef::of($type, $ticket);
        $where = $ref->nativeWhere($kind);
        $table = match ($ref->nativeClass($kind)) {
            \TicketTask::class => 'glpi_tickettasks',
            \ChangeTask::class => 'glpi_changetasks',
            \TicketValidation::class => 'glpi_ticketvalidations',
            \ChangeValidation::class => 'glpi_changevalidations',
            \ITILSolution::class => 'glpi_itilsolutions',
            \ITILFollowup::class => 'glpi_itilfollowups',
            default => throw new RuntimeException('Invalid native class.'),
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
        $ref = ItemRef::fromRow($data);
        $data = array_replace($data, $ref->storage(), Policy::scheduleOptions($data));
        $data['attachments_summary'] = empty($data['attachments']) ? null
            : json_encode(Attachments::metadata($data['attachments']), JSON_THROW_ON_ERROR);
        $data['last_native_id'] = $data['kind'] === 'followup'
            ? (int)($data['last_followup_id'] ?? 0)
            : $this->lastNative($ref->id, (string)$data['kind'], $ref->type);
        $data['state'] = 'pending';
        $data['created_utc'] = $data['updated_utc'] = Policy::now();
        $DB->beginTransaction();
        try {
            $id = UtcDatabase::run(static function () use ($DB, $data): int {
                if (!$DB->insert(self::TABLE, $data)) {
                    throw new RuntimeException('Cannot insert message.');
                }
                return (int)$DB->insertId();
            });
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
        // Never update a parent reference through a publication/edit/review transition.
        if (array_intersect_key($fields, array_flip(['itemtype', 'tickets_id', 'changes_id'])) !== []) {
            return false;
        }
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
                $ref = ItemRef::fromRow($row);
                $fields['last_native_id'] = $kind === 'followup'
                    ? (int)($fields['last_followup_id'] ?? $row['last_followup_id'])
                    : $this->lastNative($ref->id, $kind, $ref->type);
            }
        }
        if (in_array($to, ['published', 'cancelled'], true)) {
            $fields['attachments'] = null;
            $fields['attachments_summary'] = null;
        }
        if ($to !== 'retry_wait') {
            $fields['next_attempt_utc'] = null;
        }
        $changed = UtcDatabase::run(static function () use ($DB, $row, $to, $fields): bool {
            if (
                !$DB->update(
                    self::TABLE,
                    ['state' => $to, 'updated_utc' => Policy::now(), 'revision' => (int)$row['revision'] + 1] + $fields,
                    [
                        'id' => (int)$row['id'], 'state' => $row['state'], 'revision' => (int)$row['revision'],
                        // Include identity in the CAS predicate, even for malformed durable claims
                        // that the worker must mark suspended without publishing.
                        'itemtype' => (string)($row['itemtype'] ?? 'Ticket'),
                        'tickets_id' => (int)($row['tickets_id'] ?? 0),
                        'changes_id' => (int)($row['changes_id'] ?? 0),
                    ]
                )
            ) {
                throw new RuntimeException('Cannot update message.');
            }
            return $DB->getAffectedRows() === 1;
        });
        if ($changed) {
            $this->audit((int)$row['id'], (int)$row['entities_id'], $actor, $event);
        }
        return $changed;
    }
    private function audit(int $id, int $entity, int $actor, string $event): void
    {
        global $DB;
        UtcDatabase::run(static function () use ($DB, $id, $entity, $actor, $event): void {
            if (!$DB->insert(self::AUDIT, ['messages_id' => $id, 'entities_id' => $entity, 'users_id' => $actor, 'event' => $event, 'at_utc' => Policy::now()])) {
                throw new RuntimeException('Cannot write audit event.');
            }
        });
    }
}
