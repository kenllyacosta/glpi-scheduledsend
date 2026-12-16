<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use Calendar;
use Entity;
use Session;
use InvalidArgumentException;
use RuntimeException;

/** Entity-local policy. No implicit inheritance or new grants on upgrade. */
final class EntitySettings
{
    public const TABLE = 'glpi_plugin_scheduledsend_entitysettings';
    public const MANAGE = 8192;

    public static function defaults(): array
    {
        return [
            'enabled' => true,
            'attachments_enabled' => false,
            'retry_limit' => 3,
            'retry_delay' => 300,
            'calendar_id' => 0,
            'max_pending_days' => 365,
            'change_policy' => 'suspend',
        ];
    }

    /** Static installation DDL only; no user-controlled identifiers or values. */
    public static function install(): bool
    {
        global $DB;
        if ($DB->tableExists(self::TABLE)) {
            return true;
        }
        return $DB->doQuery('CREATE TABLE IF NOT EXISTS `' . self::TABLE . '` (
            `entities_id` int unsigned NOT NULL,
            `enabled` tinyint unsigned NOT NULL DEFAULT 1,
            `attachments_enabled` tinyint unsigned NOT NULL DEFAULT 0,
            `retry_limit` tinyint unsigned NOT NULL DEFAULT 3,
            `retry_delay` int unsigned NOT NULL DEFAULT 300,
            `calendar_id` int unsigned NOT NULL DEFAULT 0,
            `max_pending_days` smallint unsigned NOT NULL DEFAULT 365,
            `change_policy` varchar(16) NOT NULL DEFAULT \'suspend\',
            PRIMARY KEY (`entities_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci') !== false;
    }

    public static function forEntity(int $entityId): array
    {
        global $DB;
        if ($entityId < 0 || !$DB->tableExists(self::TABLE)) {
            throw new RuntimeException('Settings unavailable.');
        }
        foreach ($DB->request(['FROM' => self::TABLE, 'WHERE' => ['entities_id' => $entityId], 'LIMIT' => 1]) as $row) {
            return self::normalize($row);
        }
        return self::defaults();
    }

    private static function number(mixed $value, int $min, int $max): int
    {
        $n = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($n === false) {
            throw new InvalidArgumentException('Invalid settings value.');
        }
        return $n;
    }

    public static function normalize(array $data): array
    {
        $enabled = self::number($data['enabled'] ?? null, 0, 1);
        $attachments = self::number($data['attachments_enabled'] ?? null, 0, 1);
        $policy = $data['change_policy'] ?? '';
        if (!in_array($policy, ['suspend', 'cancel', 'publish'], true)) {
            throw new InvalidArgumentException('Invalid change policy.');
        }
        return [
            'enabled' => (bool)$enabled,
            'attachments_enabled' => (bool)$attachments,
            'retry_limit' => self::number($data['retry_limit'] ?? null, 0, 3),
            'retry_delay' => self::number($data['retry_delay'] ?? null, 60, 3600),
            'calendar_id' => self::number($data['calendar_id'] ?? null, 0, 2147483647),
            'max_pending_days' => self::number($data['max_pending_days'] ?? null, 1, 365),
            'change_policy' => $policy,
        ];
    }

    public static function canManage(int $entityId): bool
    {
        if (
            $entityId < 0 || !Access::admin() || !Access::allowed(READ | self::MANAGE)
            || !Session::haveAccessToEntity($entityId)
        ) {
            return false;
        }
        $entity = new Entity();
        return $entity->getFromDB($entityId) && $entity->can($entityId, UPDATE);
    }

    /** A configured calendar can only be from this entity or a recursive ancestor. */
    public static function calendar(int $calendarId, int $entityId): Calendar
    {
        $calendar = new Calendar();
        if ($calendarId < 1 || !$calendar->getFromDB($calendarId)) {
            throw new RuntimeException('Calendar unavailable.');
        }
        $owner = (int)$calendar->fields['entities_id'];
        $ancestors = array_map('intval', getAncestorsOf('glpi_entities', $entityId));
        if ($owner !== $entityId && (!(bool)($calendar->fields['is_recursive'] ?? false) || !in_array($owner, $ancestors, true))) {
            throw new RuntimeException('Calendar outside entity scope.');
        }
        return $calendar;
    }

    public static function save(int $entityId, array $input): void
    {
        global $DB;
        if (!self::canManage($entityId)) {
            throw new RuntimeException('Forbidden.');
        }
        $data = self::normalize($input);
        if ($data['calendar_id'] > 0) {
            $calendar = self::calendar($data['calendar_id'], $entityId);
            if (!$calendar->can($calendar->getID(), READ) || !$calendar->hasAWorkingDay()) {
                throw new RuntimeException('Calendar unavailable.');
            }
        }
        $data['enabled'] = (int)$data['enabled'];
        $data['attachments_enabled'] = (int)$data['attachments_enabled'];
        $where = ['entities_id' => $entityId];
        $exists = count($DB->request(['FROM' => self::TABLE, 'WHERE' => $where])) > 0;
        $success = $exists ? $DB->update(self::TABLE, $data, $where) : $DB->insert(self::TABLE, $where + $data);
        if (!$success) {
            throw new RuntimeException('Settings could not be saved.');
        }
    }
}
