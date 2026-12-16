<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** A bounded, strictly typed selection. No raw search expressions enter DBAL. */
final class ReportFilter
{
    public const STATES = ['pending', 'processing', 'retry_wait', 'published', 'cancelled', 'failed', 'suspended', 'reconciled'];
    public const KINDS = ['followup', 'task', 'solution', 'approval'];
    public const ITEMTYPES = ['Ticket', 'Change'];
    public const PER_PAGE = 25;

    public static function parse(array $input, ?DateTimeImmutable $now = null): array
    {
        $now = ($now ?? new DateTimeImmutable())->setTimezone(new DateTimeZone('UTC'));
        $from = self::date(self::value($input, 'from', $now->modify('-29 days')->format('Y-m-d')));
        $to = self::date(self::value($input, 'to', $now->format('Y-m-d')));
        if ($from > $to || $from->diff($to)->days > 365) {
            throw new InvalidArgumentException('Invalid dates.');
        }

        $state = self::value($input, 'state', '');
        $kind = self::value($input, 'kind', '');
        $scope = self::value($input, 'scope', 'own');
        $mode = self::value($input, 'mode', 'sends');
        $format = self::value($input, 'format', 'html');
        $sort = self::value($input, 'sort', 'newest');
        $itemtype = self::value($input, 'itemtype', '');
        $ticket = self::id($input, 'ticket');
        $change = self::id($input, 'change');

        if (
            ($state !== '' && !in_array($state, self::STATES, true))
            || ($kind !== '' && !in_array($kind, self::KINDS, true))
            || ($itemtype !== '' && !in_array($itemtype, self::ITEMTYPES, true))
            || ($ticket !== null && ($change !== null || $itemtype === 'Change'))
            || ($change !== null && $itemtype === 'Ticket')
            || !in_array($scope, ['own', 'all'], true)
            || !in_array($mode, ['sends', 'audit'], true)
            || !in_array($format, ['html', 'csv'], true)
            || !in_array($sort, ['newest','oldest','due'], true)
        ) {
            throw new InvalidArgumentException('Invalid filter.');
        }

        return [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'state' => $state,
            'kind' => $kind,
            'scope' => $scope,
            'mode' => $mode,
            'format' => $format,
            'sort' => $mode === 'audit' && $sort === 'due' ? 'newest' : $sort,
            'message' => self::id($input, 'message'),
            'ticket' => $ticket,
            'change' => $change,
            'itemtype' => $itemtype,
            'author' => self::id($input, 'author'),
            'entity' => self::id($input, 'entity', true),
            'page' => self::id($input, 'page') ?? 1,
        ];
    }

    private static function value(array $input, string $key, string $default): string
    {
        $value = $input[$key] ?? $default;
        if (!is_string($value) || strlen($value) > 40) {
            throw new InvalidArgumentException('Invalid filter.');
        }
        return $value;
    }

    private static function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $value || $value < '1970-01-01' || $value > '9999-12-30') {
            throw new InvalidArgumentException('Invalid date.');
        }
        return $date;
    }

    private static function id(array $input, string $key, bool $allowZero = false): ?int
    {
        $value = self::value($input, $key, '');
        if ($value === '') {
            return null;
        }
        $id = filter_var($value, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $allowZero ? 0 : 1, 'max_range' => min(PHP_INT_MAX, 4294967295)],
        ]);
        if ($id === false) {
            throw new InvalidArgumentException('Invalid ID.');
        }
        return $id;
    }

    /** @param list<int> $entities */
    public static function criteria(array $filters, array $entities, int $owner, bool $all): array
    {
        $where = [
            'entities_id' => $entities,
            ['created_utc' => ['>=', $filters['from'] . ' 00:00:00']],
            ['created_utc' => ['<=', $filters['to'] . ' 23:59:59']],
        ];
        if (!$all) {
            $where['users_id'] = $owner;
        }
        // The old ticket parameter remains Ticket-only. Never match a
        // different native object by its coincidentally equal integer ID.
        if ($filters['ticket'] !== null) {
            $where[] = ItemRef::of('Ticket', $filters['ticket'])->criteria();
        } elseif (($filters['change'] ?? null) !== null) {
            $where[] = ItemRef::of('Change', $filters['change'])->criteria();
        } elseif (($filters['itemtype'] ?? '') !== '') {
            $where['itemtype'] = $filters['itemtype'];
        }
        foreach (['message' => 'id', 'author' => 'users_id', 'entity' => 'entities_id'] as $filter => $field) {
            if ($filters[$filter] !== null) {
                // Nested predicates avoid replacing the authoritative entity/owner scope.
                $where[] = [$field => $filters[$filter]];
            }
        }
        foreach (['state', 'kind'] as $filter) {
            if ($filters[$filter] !== '') {
                $where[$filter] = $filters[$filter];
            }
        }
        return $where;
    }
}
