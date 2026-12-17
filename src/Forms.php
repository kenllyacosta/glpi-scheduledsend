<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use DateTimeZone;
use InvalidArgumentException;

final class Forms
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function url(): string
    {
        global $CFG_GLPI;
        return $CFG_GLPI['root_doc'] . '/plugins/scheduledsend/action';
    }

    public static function token(?ItemRef $ref = null): string
    {
        $token = $_SESSION['scheduledsend_csrf'] ??= bin2hex(random_bytes(32));
        if (!is_string($token)) {
            throw new InvalidArgumentException('Invalid session token.');
        }
        return self::boundToken($token, $ref);
    }

    private static function boundToken(string $token, ?ItemRef $ref): string
    {
        return $ref === null ? $token
            : hash_hmac('sha256', 'scheduledsend:item:' . $ref->type . ':' . $ref->id, $token);
    }

    public static function hidden(string $name, mixed $value): string
    {
        return '<input type="hidden" name="' . self::e($name) . '" value="' . self::e($value) . '">';
    }

    public static function open(string $action): string
    {
        return '<form method="post" action="' . self::e(self::url()) . '">'
            . self::hidden('action', $action)
            . self::hidden('ss_token', self::token());
    }

    public static function verify(?ItemRef $ref = null): bool
    {
        return isset($_SESSION['scheduledsend_csrf'], $_POST['ss_token'])
            && is_string($_SESSION['scheduledsend_csrf'])
            && is_string($_POST['ss_token'])
            && hash_equals(self::boundToken($_SESSION['scheduledsend_csrf'], $ref), $_POST['ss_token']);
    }

    public static function positive(mixed $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw new InvalidArgumentException('Invalid ID.');
        }
        return $id;
    }

    public static function value(string $key): string
    {
        if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
            throw new InvalidArgumentException('Invalid field.');
        }
        return $_POST[$key];
    }

    /** Legacy ticket posts omit itemtype; Change always submits its explicit native type. */
    public static function itemRef(): ItemRef
    {
        $type = array_key_exists('itemtype', $_POST) ? self::value('itemtype') : 'Ticket';
        return ItemRef::of($type, self::positive($_POST['ticket'] ?? null));
    }

    /** Validate a submitted IANA zone before using it for date conversion. */
    public static function zone(): string
    {
        // Keep requests from existing clients compatible with the original default.
        $zone = array_key_exists('zone', $_POST) ? self::value('zone') : Policy::ZONE;
        return Policy::zone($zone)->getName();
    }

    public static function due(?\CommonITILObject $ticket = null): string
    {
        $preset = self::value('preset');
        return self::scheduleDue($preset, self::zone(), $preset === 'custom' ? self::value('due') : '', $ticket);
    }

    public static function scheduleDue(string $preset, string $zone, string $custom, ?\CommonITILObject $ticket): string
    {
        if (!in_array($preset, ['custom', 'hour', 'tomorrow', 'workday', 'business'], true)) {
            throw new InvalidArgumentException('Invalid preset.');
        }
        if ($preset === 'business') {
            if ($ticket === null) {
                throw new InvalidArgumentException('No item context.');
            }
            return CalendarSchedule::due($preset, $zone, $ticket, null);
        }
        return Policy::due($preset === 'custom' ? $custom : $preset, null, $zone);
    }

    public static function ticketUrl(int $id, string $tab, string $type = 'Ticket'): string
    {
        // GLPI 12.0.3 CommonGLPI::addStandardTab builds the
        // key ClassName . '$' . tab index (default 1). Ajax selects the
        // native Session::getActiveTab() value for the item type.
        $ref = ItemRef::of($type, $id);
        $class = match ($ref->type) {
            'Ticket' => \Ticket::class,
            'Change' => \Change::class,
        };
        \Session::setActiveTab($class, $tab . '$1');
        return $class::getFormURLWithID($ref->id);
    }

    public static function zoneChoices(): array
    {
        $zones = DateTimeZone::listIdentifiers();
        if (!in_array(Policy::ZONE, $zones, true)) {
            $zones[] = Policy::ZONE;
        }
        if (!in_array('UTC', $zones, true)) {
            $zones[] = 'UTC';
        }
        sort($zones, SORT_STRING);
        return $zones;
    }

    public static function formatDate(?string $utc, string $zone): string
    {
        if (!$utc) {
            return '—';
        }
        // convDateTime formats an already-local datetime according to GLPI preferences.
        return (string)\Html::convDateTime(Policy::local($utc, $zone), null, true);
    }
}
