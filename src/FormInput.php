<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use InvalidArgumentException;
use CommonITILObject;

/** Collect field-specific validation outcomes without persisting unsafe POST data. */
final class FormInput
{
    private array $errors = [];
    private array $values = [];
    private ?array $options = null;
    private ?string $due = null;
    private ?string $originalCreated = null;

    public function __construct(array $post, ?array $row, array $settings)
    {
        $this->originalCreated = is_string($row['created_utc'] ?? null) ? $row['created_utc'] : null;
        // Identity and visibility of existing sends cannot be edited.
        $this->values = [
            'kind' => $row !== null ? (string)($row['kind'] ?? 'followup') : self::bounded($post, 'kind', 'followup'),
            'private' => $row !== null ? (string)$row['is_private'] : self::bounded($post, 'private', ''),
            'task_duration' => self::bounded($post, 'task_duration', '0'),
            'approval_approver_id' => $row !== null ? (string)($row['approval_approver_id'] ?? 0)
                : self::bounded($post, 'approval_approver_id', '0'),
            'change_policy' => self::bounded($post, 'change_policy', (string)$settings['change_policy']),
            'max_retries' => self::bounded($post, 'max_retries', '0'),
            'retry_delay' => self::bounded($post, 'retry_delay', (string)$settings['retry_delay']),
            'preset' => self::bounded($post, 'preset', 'custom'),
            'due' => self::bounded($post, 'due', ''),
            'zone' => self::bounded($post, 'zone', Policy::ZONE),
            'body' => '',
        ];
        if (($post['body_format'] ?? null) !== 'html') {
            $this->errors['body'] = 'Reload the editor before sending.';
        } elseif (($post['body'] ?? '') === '') {
            $this->errors['body'] = 'Enter a message.';
        } elseif (!is_string($post['body'] ?? null) || strlen($post['body']) > Policy::MAX_BYTES) {
            $this->errors['body'] = 'Message is invalid, empty or too long.';
        } else {
            try {
                $this->values['body'] = Content::sanitize($post['body']);
            } catch (InvalidArgumentException) {
                $this->errors['body'] = 'Message is invalid, empty or too long.';
            }
        }
        // Validate options independently from date/body so the user sees all errors.
        if (!in_array($this->values['kind'], ['followup', 'task', 'solution', 'approval'], true)) {
            $this->errors['kind'] = 'Choose a valid content type.';
        }
        if (
            !in_array($this->values['private'], ['0', '1'], true)
            || (in_array($this->values['kind'], ['solution', 'approval'], true) && $this->values['private'] !== '0')
        ) {
            $this->errors['private'] = 'Choose visibility; solutions and approval requests must be public.';
        }
        if (!in_array($this->values['change_policy'], ['suspend','cancel','publish'], true)) {
            $this->errors['change_policy'] = 'Choose a valid ticket-change policy.';
        }
        if ($this->values['kind'] !== 'task') {
            $this->values['task_duration'] = '0';
        } elseif (!self::integerIn($this->values['task_duration'], 0, 86400)) {
            $this->errors['task_duration'] = 'Task duration must be between 0 and 86400 seconds.';
        }
        if ($this->values['kind'] !== 'approval') {
            $this->values['approval_approver_id'] = '0';
        } elseif (!self::integerIn($this->values['approval_approver_id'], 1, 4294967295)) {
            $this->errors['approval_approver_id'] = 'Choose one eligible approver.';
        }
        if (!self::integerIn($this->values['max_retries'], 0, (int)$settings['retry_limit'])) {
            $this->errors['max_retries'] = 'Retry count exceeds the entity limit.';
        }
        if (!self::integerIn($this->values['retry_delay'], (int)$settings['retry_delay'], 3600)) {
            $this->errors['retry_delay'] = 'Choose a valid retry delay.';
        }
        if (!array_intersect_key($this->errors, array_flip(['kind','private','task_duration','approval_approver_id','change_policy','max_retries','retry_delay']))) {
            try {
                $this->options = Policy::scheduleOptions([
                    'kind' => $this->values['kind'], 'is_private' => $this->values['private'],
                    'task_duration' => $this->values['task_duration'], 'approval_approver_id' => $this->values['approval_approver_id'],
                    'change_policy' => $this->values['change_policy'],
                    'max_retries' => $this->values['max_retries'], 'retry_delay' => $this->values['retry_delay'],
                ]);
            } catch (InvalidArgumentException) {
                $this->errors['kind'] = 'Invalid combination of content and publication options.';
            }
        }
        try {
            Policy::zone($this->values['zone']);
        } catch (InvalidArgumentException) {
            $this->errors['zone'] = 'Choose a valid time zone.';
        }
        if (!in_array($this->values['preset'], ['custom','hour','tomorrow','workday','business'], true)) {
            $this->errors['preset'] = 'Choose a valid scheduling option.';
        } elseif ($this->values['preset'] === 'custom' && $this->values['due'] === '') {
            $this->errors['due'] = 'Enter the date and time.';
        }
    }

    public function checkDate(CommonITILObject $ticket, array $settings): void
    {
        if (array_intersect_key($this->errors, array_flip(['zone','preset','due']))) {
            return;
        }
        try {
            $this->due = Forms::scheduleDue($this->values['preset'], $this->values['zone'], $this->values['due'], $ticket);
            $dueTimestamp = (new \DateTimeImmutable($this->due, new \DateTimeZone('UTC')))->getTimestamp();
            $now = time();
            $base = $this->originalCreated === null ? $now
                : (new \DateTimeImmutable($this->originalCreated, new \DateTimeZone('UTC')))->getTimestamp();
            if ($dueTimestamp <= $now || $dueTimestamp > $base + (int)$settings['max_pending_days'] * 86400) {
                $this->errors['due'] = 'Choose a future date within the entity scheduling limit.';
            }
        } catch (InvalidArgumentException | \RuntimeException) {
            $this->errors['due'] = $this->values['preset'] === 'business'
                ? 'No available working time. Check the entity calendar.'
                : 'Choose a valid future date (not ambiguous).';
        }
    }

    private static function bounded(array $post, string $name, string $default): string
    {
        // Distinguish omitted legacy defaults from invalid/multi-valued fields.
        if (!array_key_exists($name, $post)) {
            return $default;
        }
        return is_string($post[$name]) && strlen($post[$name]) <= 64 && preg_match('//u', $post[$name]) === 1
            && !str_contains($post[$name], "\0") ? $post[$name] : '';
    }

    private static function integerIn(string $value, int $minimum, int $maximum): bool
    {
        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $minimum,'max_range' => $maximum]]) !== false;
    }

    public function errors(): array
    {
        return $this->errors;
    }
    public function values(): array
    {
        return $this->values;
    }
    public function fieldError(string $field, string $message): void
    {
        $this->errors[$field] = $message;
    }

    public function fields(): array
    {
        if ($this->errors || $this->options === null || $this->due === null) {
            throw new InvalidArgumentException('Invalid input.');
        }
        return $this->options + [
            'body' => base64_encode($this->values['body']),
            'body_format' => 'html',
            'schedule_zone' => $this->values['zone'],
            'due_utc' => $this->due,
            'next_attempt_utc' => null,
        ];
    }
}
