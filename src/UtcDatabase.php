<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use RuntimeException;

/** Only plugin-owned TIMESTAMP access may use this scope; native GLPI work must stay outside it. */
final class UtcDatabase
{
    private static function session(): array
    {
        global $DB;
        $result = $DB->doQuery(
            'SELECT @@session.time_zone AS zone, @@session.sql_mode AS mode,'
            . ' @@session.explicit_defaults_for_timestamp AS explicit_defaults'
        );
        if (!$result instanceof \mysqli_result) {
            throw new RuntimeException('Cannot read database session settings.');
        }
        try {
            return $result->fetch_assoc() ?? throw new RuntimeException('Missing database session settings.');
        } finally {
            $result->free();
        }
    }

    public static function assertCompatible(): void
    {
        $session = self::session();
        if (
            (int)$session['explicit_defaults'] !== 1
            || !array_intersect(['STRICT_TRANS_TABLES', 'STRICT_ALL_TABLES'], explode(',', $session['mode']))
        ) {
            throw new RuntimeException('ScheduledSend requires explicit timestamp defaults and strict SQL mode.');
        }
    }

    private static function setZone(string $zone): void
    {
        global $DB;
        // GLPI setTimezone() also changes PHP and user session state, and may be disabled.
        // Use one narrowly scoped SQL-only session setting instead, never SET GLOBAL.
        if ($DB->doQuery('SET SESSION time_zone = ' . $DB->quote($zone)) !== true) {
            throw new RuntimeException('Cannot set database session timezone.');
        }
    }

    public static function run(callable $operation): mixed
    {
        global $DB;
        $session = self::session();
        $original = (string)$session['zone'];
        if ($original === '+00:00') {
            return $operation();
        }
        self::setZone('+00:00');
        try {
            return $operation();
        } finally {
            try {
                self::setZone($original);
            } catch (\Throwable $error) {
                // Never let a native operation continue on a connection with an unknown timezone.
                $DB->close();
                throw new RuntimeException('Cannot restore original database timezone.', 0, $error);
            }
        }
    }

    /** Materialize while UTC is active; never yield native calls or lazy SQL outside the scope. */
    public static function rows(array $criteria): array
    {
        return self::run(static function () use ($criteria): array {
            global $DB;
            $rows = [];
            foreach ($DB->request($criteria) as $row) {
                $rows[] = $row;
            }
            return $rows;
        });
    }
}
