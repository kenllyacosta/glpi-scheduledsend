<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use DateTimeImmutable;
use DateTimeZone;
use LengthException;
use RuntimeException;
use Session;

/**
 * Read-only reporting. Never select body/file payloads or use pre-ACL SQL aggregates.
 * Apply the same row-level parent/entity/privacy checks to HTML, metrics, audit and export.
 */
final class Reports
{
    public const VIEW_ALL = 2048;
    public const AUDIT = 4096;
    public const MAX_ROWS = 10000;
    public const MAX_EVENTS = 20000;
    private const BATCH = 250;

    public const SEND_COLUMNS = [
        'id', 'tickets_id', 'entities_id', 'users_id', 'kind', 'state',
        'is_private', 'created_utc', 'due_utc', 'updated_utc', 'published_utc', 'next_attempt_utc',
        'attempts', 'followup_id', 'native_id', 'reason', 'itemtype', 'changes_id',
    ];
    public const EVENT_COLUMNS = ['id','messages_id','entities_id','users_id','event','at_utc'];

    public static function canViewAll(): bool
    {
        return Access::allowed(READ | self::VIEW_ALL) && Access::admin();
    }

    public static function canAudit(): bool
    {
        return Access::allowed(READ | self::AUDIT) && Access::admin();
    }

    public static function activeEntities(): array
    {
        $entities = [];
        foreach (($_SESSION['glpiactiveentities'] ?? []) as $entity) {
            if (
                (is_int($entity) || (is_string($entity) && ctype_digit($entity)))
                && (int)$entity >= 0 && Session::haveAccessToEntity((int)$entity)
            ) {
                $entities[(int)$entity] = (int)$entity;
            }
        }
        return array_values($entities);
    }

    /** @return list<array<string, mixed>> */
    public function sends(array $filters): array
    {
        if (
            !Access::allowed(READ)
            || ($filters['scope'] === 'all' && !self::canViewAll())
            || ($filters['mode'] === 'audit' && !self::canAudit())
        ) {
            throw new RuntimeException('Forbidden.');
        }
        $entities = self::activeEntities();
        if (!$entities) {
            return [];
        }
        global $DB;
        $owner = Access::user();
        $all = $filters['scope'] === 'all';
        $where = ReportFilter::criteria($filters, $entities, $owner, $all);
        $result = [];
        $cursor = null;
        $parentCache = [];
        do {
            $batchWhere = $where;
            if ($cursor !== null) {
                $batchWhere[] = ['id' => ['<', $cursor]];
            }
            $count = 0;
            foreach (
                $DB->request([
                'FROM' => Repository::TABLE,
                'SELECT' => self::SEND_COLUMNS,
                'WHERE' => $batchWhere,
                'ORDER' => ['id DESC'],
                'LIMIT' => self::BATCH,
                ]) as $row
            ) {
                ++$count;
                $cursor = (int)$row['id'];
                if (!$this->canRead($row, $owner, $all, $entities, $parentCache)) {
                    continue;
                }
                // Limit only authorized rows; invisible rows never contribute to a metric,
                // pagination total, export or processing-limit disclosure.
                if (count($result) >= self::MAX_ROWS) {
                    throw new LengthException('Narrow filters.');
                }
                $result[] = self::normalizeSend($row);
            }
        } while ($count === self::BATCH);
        if ($filters['sort'] === 'oldest') {
            $result = array_reverse($result);
        } elseif ($filters['sort'] === 'due') {
            usort($result, static fn($a, $b) => strcmp($a['due_utc'], $b['due_utc']) ?: ($a['id'] <=> $b['id']));
        }
        return $result;
    }

    /** @param array<string, \CommonITILObject|null> $parentCache */
    private function canRead(array $row, int $owner, bool $all, array $entities, array &$parentCache): bool
    {
        $entity = (int)$row['entities_id'];
        if (
            !in_array($entity, $entities, true)
            || (!$all && (int)$row['users_id'] !== $owner)
            || !in_array($row['kind'], ReportFilter::KINDS, true)
            || !in_array($row['state'], ReportFilter::STATES, true)
            || ($row['kind'] === 'approval' && (bool)$row['is_private'])
        ) {
            return false;
        }
        try {
            // Validate the persisted discriminated identity first: a Ticket and
            // a Change can have the same numerical ID, but are different ACLs.
            $ref = ItemRef::fromRow($row);
            $key = $entity . ':' . $ref->type . ':' . $ref->id;
            if (!array_key_exists($key, $parentCache)) {
                // Bound memoization for large reports.
                if (count($parentCache) >= 2048) {
                    $parentCache = [];
                }
                $parent = Access::item($ref, READ);
                $parentCache[$key] = (int)$parent->fields['entities_id'] === $entity ? $parent : null;
            }
            $parent = $parentCache[$key];
            // Parent visibility may be cached, never a row-dependent privacy
            // or approval decision. Every row checks native rights against its
            // exact parent; unknown types and moved parents fail closed.
            return $parent !== null && Access::canReadRow($row, $parent);
        } catch (\Throwable) {
            // Failure to load native parent/rights must never reveal the row.
            return false;
        }
    }

    private static function normalizeSend(array $row): array
    {
        // Keep exact exposed metadata contract; no model payload serialization.
        return [
            'id' => (int)$row['id'],
            'tickets_id' => (int)$row['tickets_id'],
            'entities_id' => (int)$row['entities_id'],
            'users_id' => (int)$row['users_id'],
            'kind' => (string)$row['kind'],
            'state' => (string)$row['state'],
            'is_private' => (int)$row['is_private'],
            'created_utc' => (string)$row['created_utc'],
            'due_utc' => (string)$row['due_utc'],
            'updated_utc' => (string)$row['updated_utc'],
            'published_utc' => $row['published_utc'] ?: null,
            'next_attempt_utc' => $row['next_attempt_utc'] ?: null,
            'attempts' => (int)$row['attempts'],
            // Older published follow-ups have only the legacy followup_id.
            'native_id' => (int)($row['native_id'] ?: $row['followup_id']) ?: null,
            'reason' => (string)$row['reason'],
            'itemtype' => ItemRef::fromRow($row)->type,
            'changes_id' => (int)($row['changes_id'] ?? 0),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function events(array $filters): array
    {
        // Recompute authorized selection inside the audit entry point; a caller
        // cannot inject a list of foreign message IDs.
        if (!self::canAudit()) {
            throw new RuntimeException('Forbidden.');
        }
        $sends = $this->sends($filters);
        $index = [];
        foreach ($sends as $row) {
            $index[$row['id']] = $row;
        }
        if (!$index) {
            return [];
        }
        global $DB;
        $events = [];
        foreach (array_chunk(array_keys($index), self::BATCH) as $ids) {
            $cursor = null;
            do {
                $where = ['messages_id' => $ids];
                if ($cursor !== null) {
                    $where['id'] = ['<', $cursor];
                }
                $count = 0;
                foreach (
                    $DB->request([
                    'FROM' => Repository::AUDIT,
                    'SELECT' => self::EVENT_COLUMNS,
                    'WHERE' => $where,
                    'ORDER' => ['id DESC'],
                    'LIMIT' => self::BATCH,
                    ]) as $row
                ) {
                    ++$count;
                    $cursor = (int)$row['id'];
                    $message = $index[(int)$row['messages_id']] ?? null;
                    // No orphan, cross-entity or mismatched audit event disclosure.
                    if (!$message || (int)$row['entities_id'] !== $message['entities_id']) {
                        continue;
                    }
                    if (count($events) >= self::MAX_EVENTS) {
                        throw new LengthException('Narrow filters.');
                    }
                    $events[] = [
                        'id' => $cursor,
                        'messages_id' => (int)$row['messages_id'],
                        'tickets_id' => $message['tickets_id'],
                        'entities_id' => (int)$row['entities_id'],
                        'users_id' => (int)$row['users_id'],
                        'event' => (string)$row['event'],
                        'at_utc' => (string)$row['at_utc'],
                        'itemtype' => $message['itemtype'],
                        'changes_id' => $message['changes_id'],
                    ];
                }
            } while ($count === self::BATCH);
        }
        usort($events, static fn($a, $b) => $filters['sort'] === 'oldest' ? ($a['id'] <=> $b['id']) : ($b['id'] <=> $a['id']));
        return $events;
    }

    /** Pure calculations receive only authorized rows from sends(). */
    public static function metrics(array $rows): array
    {
        $states = array_fill_keys(ReportFilter::STATES, 0);
        $authors = [];
        $entities = [];
        $late = $delaySeconds = $dated = 0;
        foreach ($rows as $row) {
            ++$states[$row['state']];
            self::group($authors, $row['users_id'], $row['state']);
            self::group($entities, $row['entities_id'], $row['state']);
            if ($row['state'] === 'published' && $row['published_utc']) {
                $published = self::utcTimestamp($row['published_utc']);
                $due = self::utcTimestamp($row['due_utc']);
                if ($published !== null && $due !== null) {
                    $delay = max(0, $published - $due);
                    $delaySeconds += $delay;
                    ++$dated;
                    if ($delay > 60) {
                        ++$late;
                    }
                }
            }
        }
        $attempted = $states['published'] + $states['failed'] + $states['reconciled'];
        return [
            'total' => count($rows),
            'states' => $states,
            'late' => $late,
            'average_delay' => $dated ? round($delaySeconds / $dated, 1) : null,
            'success_rate' => $attempted ? round(100 * $states['published'] / $attempted, 1) : null,
            'authors' => self::topGroups($authors),
            'entities' => self::topGroups($entities),
        ];
    }

    private static function utcTimestamp(string $value): ?int
    {
        $valueDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value, new DateTimeZone('UTC'));
        return $valueDate && $valueDate->format('Y-m-d H:i:s') === $value
            ? $valueDate->getTimestamp()
            : null;
    }

    private static function group(array &$groups, int $key, string $state): void
    {
        $group = $groups[$key] ?? ['id' => $key, 'total' => 0, 'published' => 0, 'pending' => 0, 'failed' => 0];
        ++$group['total'];
        if (in_array($state, ['published', 'pending', 'failed'], true)) {
            ++$group[$state];
        }
        $groups[$key] = $group;
    }

    private static function topGroups(array $groups): array
    {
        usort($groups, static fn($a, $b) => ($b['total'] <=> $a['total']) ?: ($a['id'] <=> $b['id']));
        return array_slice($groups, 0, 20);
    }

    public static function page(array $rows, int $page): array
    {
        $total = count($rows);
        $pages = max(1, (int)ceil($total / ReportFilter::PER_PAGE));
        $page = max(1, min($page, $pages));
        return [
            'rows' => array_slice($rows, ($page - 1) * ReportFilter::PER_PAGE, ReportFilter::PER_PAGE),
            'total' => $total,
            'pages' => $pages,
            'page' => $page,
        ];
    }

    /** Neutralize spreadsheet formula prefixes even after whitespace/control chars. */
    public static function csvCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        $value = (string)$value;
        if (
            preg_match('/^[\s\p{Z}\p{Cf}\p{Cc}]*[=+\-@＝＋－＠]/u', $value) === 1
            || preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1
            || preg_match('/^[\x00-\x1f]/', $value) === 1
            || preg_match('//u', $value) !== 1
        ) {
            return "'" . $value;
        }
        return $value;
    }

    /** Write an authorized selection to a binary-safe UTF-8 CSV stream. */
    public static function csv(array $rows, bool $audit): string
    {
        $columns = $audit ? [
            'id', 'messages_id', 'tickets_id', 'entities_id', 'users_id', 'event', 'at_utc', 'itemtype', 'changes_id',
        ] : [
            'id', 'tickets_id', 'entities_id', 'users_id', 'kind', 'state', 'is_private', 'created_utc',
            'due_utc', 'updated_utc', 'published_utc', 'next_attempt_utc', 'attempts', 'native_id', 'reason', 'itemtype', 'changes_id',
        ];
        $stream = fopen('php://temp', 'w+b');
        if (!$stream) {
            throw new RuntimeException('Export unavailable.');
        }
        try {
            if (fputcsv($stream, $columns, ',', '"', '') === false) {
                throw new RuntimeException('Export unavailable.');
            }
            foreach ($rows as $row) {
                if (
                    fputcsv($stream, array_map(
                        static fn($key) => self::csvCell($row[$key] ?? null),
                        $columns,
                    ), ',', '"', '') === false
                ) {
                    throw new RuntimeException('Export unavailable.');
                }
            }
            rewind($stream);
            $csv = stream_get_contents($stream);
            if ($csv === false) {
                throw new RuntimeException('Export unavailable.');
            }
            return $csv;
        } finally {
            fclose($stream);
        }
    }
}
