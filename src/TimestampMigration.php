<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use DateTimeImmutable;
use DateTimeZone;
use RuntimeException;

final class TimestampMigration
{
    public const COLUMNS = [
        Repository::TABLE => [
            'due_utc' => false, 'created_utc' => false, 'updated_utc' => false,
            'published_utc' => true, 'reviewed_utc' => true, 'next_attempt_utc' => true,
        ],
        Repository::AUDIT => ['at_utc' => false],
    ];

    public static function valid(string $value): bool
    {
        // Conservative common range of MariaDB 10.11 and supported MySQL TIMESTAMP.
        if ($value < '1970-01-01 00:00:01' || $value > '2038-01-19 03:14:07') {
            return false;
        }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        return $date !== false && $date->format('Y-m-d H:i:s') === $value;
    }

    /** DDL auto-commits: preflight BOTH tables before changing either, then verify exact values. */
    public static function migrate(): bool
    {
        global $DB;
        UtcDatabase::assertCompatible();
        return UtcDatabase::run(static function () use ($DB): bool {
            $pending = self::pending();
            if ($pending === []) {
                return true;
            }
            // The operator must drain/isolate ScheduledSend before this offline plugin upgrade.
            if (count($DB->request(['FROM' => Repository::TABLE, 'WHERE' => ['state' => 'processing']])) !== 0) {
                throw new RuntimeException('Reconcile interrupted ScheduledSend publications before migration.');
            }
            $before = self::snapshot();
            $migration = new \Migration(PLUGIN_SCHEDULEDSEND_VERSION);
            foreach ($pending as [$table, $column, $nullable]) {
                $definition = $nullable ? 'timestamp NULL DEFAULT NULL' : 'timestamp NOT NULL';
                if (!$migration->changeField($table, $column, $column, $definition)) {
                    throw new RuntimeException('Cannot prepare ScheduledSend timestamp migration.');
                }
            }
            $migration->executeMigration();
            if (self::pending() !== [] || self::snapshot() !== $before) {
                throw new RuntimeException('ScheduledSend timestamp verification failed; keep plugin inactive and inspect backup.');
            }
            return true;
        });
    }

    private static function pending(): array
    {
        global $DB;
        $pending = [];
        foreach (self::COLUMNS as $table => $columns) {
            $fields = $DB->listFields($table, false);
            foreach ($columns as $column => $nullable) {
                $field = $fields[$column] ?? [];
                $type = strtolower((string)($field['Type'] ?? ''));
                if (
                    !in_array($type, ['datetime', 'timestamp'], true)
                    || ($field['Null'] ?? '') !== ($nullable ? 'YES' : 'NO')
                    || ($field['Default'] ?? null) !== null
                    || ($field['Extra'] ?? '') !== ''
                ) {
                    throw new RuntimeException('Unexpected ScheduledSend field definition: ' . $table . '.' . $column);
                }
                if ($type === 'datetime') {
                    $pending[] = [$table, $column, $nullable];
                }
            }
        }
        return $pending;
    }

    /** Bounded batches, ordered by immutable ID. Hash all values, including content and NULLs. */
    private static function snapshot(): array
    {
        global $DB;
        $digests = [];
        foreach (self::COLUMNS as $table => $columns) {
            $hash = hash_init('sha256');
            $cursor = 0;
            do {
                $count = 0;
                $batch = $DB->request([
                    'FROM' => $table,
                    'WHERE' => ['id' => ['>', $cursor]],
                    'ORDER' => ['id'],
                    'LIMIT' => 200,
                ]);
                foreach ($batch as $row) {
                    ++$count;
                    $cursor = (int)$row['id'];
                    foreach ($columns as $column => $nullable) {
                        $value = $row[$column];
                        if (($value === null && !$nullable) || ($value !== null && !self::valid((string)$value))) {
                            throw new RuntimeException(
                                'Unrepresentable UTC value in ' . $table . '.' . $column . ', ID ' . $cursor
                            );
                        }
                    }
                    ksort($row);
                    hash_update($hash, serialize($row));
                }
            } while ($count === 200);
            $digests[$table] = hash_final($hash);
        }
        return $digests;
    }
}
