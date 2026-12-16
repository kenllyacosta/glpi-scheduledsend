<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CalendarSegment;
use DateTimeImmutable;
use InvalidArgumentException;
use RuntimeException;
use CommonITILObject;

/**
 * Next working DAY opening, interpreted in the explicitly selected scheduling zone.
 * Native calendar segments and holidays; bounded search avoids unbounded loops.
 */
final class CalendarSchedule
{
    public static function due(string $preset, string $zone, CommonITILObject $ticket, ?string $custom = null): string
    {
        if ($preset !== 'business') {
            return Policy::due($preset === 'custom' ? ($custom ?? '') : $preset, null, $zone);
        }
        $entityId = (int)$ticket->fields['entities_id'];
        $settings = EntitySettings::forEntity($entityId);
        if (!$settings['enabled'] || !$settings['calendar_id']) {
            throw new InvalidArgumentException('No business calendar configured.');
        }
        $calendar = EntitySettings::calendar($settings['calendar_id'], $entityId);
        if (!$calendar->hasAWorkingDay()) {
            throw new RuntimeException('No working hours.');
        }
        $tz = Policy::zone($zone);
        $now = new DateTimeImmutable('now', $tz);
        return self::nextOpening(
            $now,
            static fn(DateTimeImmutable $day): bool => $calendar->isHoliday($day->format('Y-m-d')),
            static fn(int $weekday): mixed => CalendarSegment::getFirstWorkingHour($calendar->getID(), $weekday),
            static fn(int $weekday, string $time): bool => CalendarSegment::isAWorkingHour($calendar->getID(), $weekday, $time),
            $settings['max_pending_days']
        );
    }

    /** Pure policy given calendar adapters, usable without GLPI. */
    public static function nextOpening(DateTimeImmutable $now, callable $holiday, callable $first, callable $isWorking, int $limit = 365): string
    {
        $limit = max(1, min(365, $limit));
        for ($n = 1; $n <= $limit; ++$n) {
            $day = $now->modify('+' . $n . ' days')->setTime(0, 0);
            $weekday = (int)$day->format('w');
            if ($holiday($day)) {
                continue;
            }
            $start = $first($weekday);
            if (!is_string($start) || !preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]:[0-5][0-9]$/D', $start)) {
                continue;
            }
            // Do not round across a segment's closing time or DST gap/fold.
            if (substr($start, -2) !== '00' || !$isWorking($weekday, $start)) {
                continue;
            }
            try {
                return Policy::due($day->format('Y-m-d') . 'T' . substr($start, 0, 5), $now, $now->getTimezone()->getName());
            } catch (InvalidArgumentException) {
                continue;
            }
        }
        throw new InvalidArgumentException('No valid working-day opening within the allowed horizon.');
    }
}
