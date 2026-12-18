<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class Policy
{
    public const ZONE = 'America/Santo_Domingo';
    public const MAX_BYTES = 32000;
    public static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }

    public static function zone(string $id): DateTimeZone
    {
        if (!in_array($id, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true) && $id !== "UTC") {
            throw new InvalidArgumentException("Invalid time zone.");
        }
        return new DateTimeZone($id);
    }
    public static function due(string $value, ?DateTimeImmutable $now = null, string $zone = self::ZONE): string
    {
        $zone = self::zone($zone);
        $now = ($now ?? new DateTimeImmutable('now'))->setTimezone($zone);
        $date = match ($value) {
            'hour' => $now->setTimestamp($now->getTimestamp() + 3600),
            'tomorrow' => $now->modify('tomorrow')->setTime(8, 0),
            'workday' => $now->modify('next weekday')->setTime(8, 0),
            default => DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, $zone),
        };
        if (
            !$date || (!in_array($value, ['hour', 'tomorrow', 'workday'], true) && $date->format('Y-m-d\TH:i') !== $value)
            || $date <= $now || $date > $now->modify('+1 year')
        ) {
            throw new InvalidArgumentException('Invalid future date (maximum one year).');
        }
        if (!in_array($value, ['hour', 'tomorrow', 'workday'], true)) {
            $timestamp = $date->getTimestamp();
            $transitions = $zone->getTransitions($timestamp - 86400, $timestamp + 86400);
            foreach ($transitions ?: [] as $index => $transition) {
                if ($index === 0) {
                    continue;
                }
                $delta = $transitions[$index - 1]['offset'] - $transition['offset'];
                if (
                    $delta > 0 && ($date->setTimestamp($timestamp + $delta)->format('Y-m-d\TH:i') === $value
                    || $date->setTimestamp($timestamp - $delta)->format('Y-m-d\TH:i') === $value)
                ) {
                    throw new InvalidArgumentException('Ambiguous local time.');
                }
            }
        }
        $utc = $date->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        if ($utc > '2038-01-19 03:14:07') {
            throw new InvalidArgumentException('Date exceeds supported timestamp range.');
        }
        return $utc;
    }
    public static function local(string $utc, string $zone = self::ZONE): string
    {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(self::zone($zone))->format('Y-m-d H:i:s');
    }
    public static function text(string $text): string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", $text));
        if ($text === '' || strlen($text) > self::MAX_BYTES || !preg_match('//u', $text) || str_contains($text, "\0")) {
            throw new InvalidArgumentException('Invalid message.');
        }
        return $text;
    }
    public static function html(string $text): string
    {
        return nl2br(htmlspecialchars(self::text($text), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), false);
    }
    /** Normalize only allowlisted scheduling options. Numeric POST values are canonical decimal integers. */
    public static function scheduleOptions(array $data): array
    {
        $kind = $data['kind'] ?? 'followup';
        $privacy = self::integer($data['is_private'] ?? 1, 0, 1, 'Visibility');
        $duration = self::integer($data['task_duration'] ?? 0, 0, 86400, 'Task duration');
        $approver = self::integer($data['approval_approver_id'] ?? 0, 0, 4294967295, 'Approver');
        $policy = $data['change_policy'] ?? 'suspend';
        $retries = self::integer($data['max_retries'] ?? 0, 0, 3, 'Retry limit');
        $delay = self::integer($data['retry_delay'] ?? 60, 60, 3600, 'Retry interval');
        if (!in_array($kind, ['followup', 'task', 'solution', 'approval'], true)) {
            throw new InvalidArgumentException('Invalid content type.');
        }
        if (!in_array($policy, ['suspend', 'cancel', 'publish'], true)) {
            throw new InvalidArgumentException('Invalid publication condition.');
        }
        if (in_array($kind, ['solution', 'approval'], true) && ($privacy !== 0 || $policy === 'publish')) {
            throw new InvalidArgumentException('Solutions and approval requests are public and require an unchanged ticket.');
        }
        if (($kind === 'approval') !== ($approver > 0)) {
            throw new InvalidArgumentException('Exactly one user approver is required for approval requests only.');
        }
        if ($kind !== 'task' && $duration !== 0) {
            throw new InvalidArgumentException('Task duration only applies to tasks.');
        }
        return [
            'kind' => $kind, 'is_private' => $privacy, 'task_duration' => $duration,
            'change_policy' => $policy, 'max_retries' => $retries, 'retry_delay' => $delay,
            'approval_approver_id' => $approver,
        ];
    }

    private static function integer(mixed $value, int $min, int $max, string $label): int
    {
        if (!is_int($value) && (!is_string($value) || !preg_match('/^(0|[1-9][0-9]*)$/D', $value))) {
            throw new InvalidArgumentException('Invalid ' . $label . '.');
        }
        $number = (int)$value;
        if ($number < $min || $number > $max) {
            throw new InvalidArgumentException('Invalid ' . $label . '.');
        }
        return $number;
    }

    public static function isDue(array $row, ?string $now = null): bool
    {
        $now ??= self::now();
        if (($row['due_utc'] ?? '') === '' || $row['due_utc'] > $now) {
            return false;
        }
        return ($row['state'] ?? '') === 'pending'
            || (($row['state'] ?? '') === 'retry_wait' && !empty($row['next_attempt_utc']) && $row['next_attempt_utc'] <= $now);
    }

    /** Only a confirmed, pre-publication lock error may enter the retry queue. */
    public static function retryAt(array $row, int $entityLimit, ?DateTimeImmutable $now = null): ?string
    {
        $options = self::scheduleOptions($row);
        $attempts = (int)($row['attempts'] ?? 0);
        if (
            ($row['state'] ?? '') !== 'processing' || $attempts < 1
            || $attempts > min($options['max_retries'], max(0, $entityLimit))
        ) {
            return null;
        }
        $now = ($now ?? new DateTimeImmutable('now'))->setTimezone(new DateTimeZone('UTC'));
        $retry = $now->modify('+' . $options['retry_delay'] . ' seconds')->format('Y-m-d H:i:s');
        return $retry <= '2038-01-19 03:14:07' ? $retry : null;
    }

    public static function permits(string $from, string $to): bool
    {
        return in_array($to, match ($from) {
            'pending' => ['pending', 'cancelled', 'processing'],
            'processing' => ['published', 'suspended', 'failed', 'reconciled', 'cancelled', 'retry_wait'],
            'retry_wait' => ['processing', 'cancelled', 'suspended'],
            'failed' => ['reconciled'],
            'suspended' => ['cancelled'],
            default => [],
        }, true);
    }
}
