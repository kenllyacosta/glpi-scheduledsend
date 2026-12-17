<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

/**
 * Short-lived, one-use form recovery. Drafts are never database messages,
 * never store attachments and are scoped to the authorized UI context.
 */
final class Drafts
{
    private const KEY = 'scheduledsend_form_draft';
    private const NONCES = 'scheduledsend_form_nonces';
    private const TTL = 900;

    public static function scope(int $ticket, int $entity, int $user, int $profile, string $type = 'Ticket'): array
    {
        return ['itemtype' => $type, 'ticket' => $ticket, 'entity' => $entity, 'user' => $user, 'profile' => $profile];
    }

    public static function store(array $scope, string $action, ?array $row, array $values, array $errors): void
    {
        if (!in_array($action, ['create', 'edit'], true)) {
            return;
        }
        // Only FormInput::values() may supply values; these have field-specific size
        // limits and already-sanitized HTML. Keep just one draft to bound session size.
        $_SESSION[self::KEY] = [
            'scope' => $scope, 'time' => time(), 'action' => $action,
            'id' => isset($row['id']) ? (int)$row['id'] : null,
            'revision' => isset($row['revision']) ? (int)$row['revision'] : null,
            'values' => $values, 'errors' => $errors,
        ];
    }

    public static function pull(array $scope): ?array
    {
        $draft = $_SESSION[self::KEY] ?? null;
        // A switch of user/profile/entity (or item type/ID) must never leak the old draft.
        unset($_SESSION[self::KEY]);
        if (
            !is_array($draft) || ($draft['scope'] ?? null) !== $scope
            || !is_int($draft['time'] ?? null) || $draft['time'] < time() - self::TTL
        ) {
            return null;
        }
        return $draft;
    }

    /** Prevent HTTP double-submit from creating two independent scheduled messages. */
    public static function nonce(array $scope): string
    {
        $nonce = bin2hex(random_bytes(24));
        $entries = self::validNonces();
        $entries[$nonce] = ['scope' => $scope, 'time' => time()];
        $_SESSION[self::NONCES] = array_slice($entries, -8, null, true);
        return $nonce;
    }

    public static function consume(array $scope, mixed $nonce): bool
    {
        if (!is_string($nonce) || !preg_match('/^[0-9a-f]{48}$/D', $nonce)) {
            return false;
        }
        $entries = self::validNonces();
        $valid = isset($entries[$nonce]) && ($entries[$nonce]['scope'] ?? null) === $scope;
        unset($entries[$nonce]);
        $_SESSION[self::NONCES] = $entries;
        return $valid;
    }

    private static function validNonces(): array
    {
        $entries = $_SESSION[self::NONCES] ?? [];
        if (!is_array($entries)) {
            return [];
        }
        return array_filter($entries, static fn ($entry): bool => is_array($entry)
            && is_int($entry['time'] ?? null) && $entry['time'] >= time() - self::TTL);
    }
}
