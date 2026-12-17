<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CommonITILActor;
use CommonITILObject;
use Change;
use Glpi\RichText\UserMention;
use InvalidArgumentException;
use ITILFollowup;
use Profile;
use Session;
use Ticket;
use TicketTask;
use User;

/** Native mentions are an authorization-bearing input, not merely presentation markup. */
final class Mentions
{
    private static function enabled(): bool
    {
        global $CFG_GLPI;
        if (!($CFG_GLPI['use_notifications'] ?? false) || Access::profile() < 1) {
            return false;
        }
        $profile = Profile::getById(Access::profile());
        return $profile instanceof Profile && in_array((int)($profile->fields['use_mentions'] ?? 0), [
            UserMention::USER_MENTION_FULL, UserMention::USER_MENTION_RESTRICTED,
        ], true);
    }

    /**
     * Native picker restricted to existing direct actors with current visibility in this entity.
     * The editor is shared across kinds; actual kind and visibility are enforced server-side.
     * The finite list is for UX only and never substitutes for authorization on submission.
     */
    public static function options(CommonITILObject $ticket): array
    {
        $data = ['enabled' => false, 'full' => false, 'users' => []];
        try {
            if (!self::enabled() || !Session::haveAccessToEntity($ticket->getEntityID())) {
                return $data;
            }
            $actors = self::roles($ticket);
            if (count($actors) > 200) {
                return $data;
            }
            foreach ($actors as $id => $roles) {
                if (self::recipientAllowed($ticket, $id, 'solution', $roles)) {
                    $data['users'][] = $id;
                }
            }
            $data['enabled'] = $data['users'] !== [];
        } catch (\Throwable) {
            // Missing core API, permissions or invalid database configuration: never show a broader picker.
            return ['enabled' => false, 'full' => false, 'users' => []];
        }
        return $data;
    }

    /**
     * Check again in the author's session at the moment of native publication.
     * The native handler will send its configured user_mention event; DO NOT invoke it here.
     * The handler auto-adds non-actors as observers, so this plugin never authorizes such recipients.
     */
    public static function assertEligible(CommonITILObject $ticket, string $html, string $kind, bool $private, bool $lockActor = false): string
    {
        $mentions = Content::mentions($html);
        self::assertNativeParity($html, array_keys($mentions));
        if ($mentions === []) {
            return $html;
        }
        if ($private || !in_array($kind, ['followup', 'task', 'solution'], true) || !self::enabled()) {
            throw new InvalidArgumentException('Mention is not allowed.');
        }
        $labels = [];
        foreach (array_keys($mentions) as $id) {
            $roles = self::roles($ticket, $id)[$id] ?? [];
            if ($lockActor) {
                // A GLPI actor deletion can occur before its ticket date_mod update. Lock
                // the existing direct relationship itself, and require agreement with the
                // transaction snapshot used by native UserMention's observer check.
                $current = self::lockActorRoles(ItemRef::fromItem($ticket), $id);
                sort($current);
                sort($roles);
                if ($current !== $roles) {
                    throw new InvalidArgumentException('Mention is not allowed.');
                }
            }
            if (!self::recipientAllowed($ticket, $id, $kind, $roles)) {
                throw new InvalidArgumentException('Mention is not allowed.');
            }
            $user = new User();
            if (!$user->getFromDB($id)) {
                throw new InvalidArgumentException('Mention is not allowed.');
            }
            $labels[$id] = $user->getFriendlyName();
        }
        // Canonical server-derived labels eliminate a forged editor name for an authorized ID.
        $html = Content::withMentionLabels($html, $labels);
        self::assertNativeParity($html, array_keys($mentions));
        return $html;
    }

    private static function assertNativeParity(string $html, array $ids): void
    {
        $previous = libxml_use_internal_errors(true);
        try {
            libxml_clear_errors();
            // Actual GLPI 12.0.3 parser used by CommonDBTM::post_addItem; avoid silently losing
            // mentions in content GLPI itself cannot parse. Empty/legacy bodies remain supported.
            if (UserMention::getUserIdsFromUserMentions($html) !== $ids) {
                throw new InvalidArgumentException('Mention could not be interpreted by GLPI.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** @return array<int, array<int, int>> Direct user IDs => ticket actor roles. */
    private static function roles(CommonITILObject $ticket, ?int $id = null): array
    {
        global $DB;
        $ref = ItemRef::fromItem($ticket);
        $where = [$ref->foreignKey() => $ref->id];
        if ($id !== null) {
            $where['users_id'] = $id;
        }
        $actors = [];
        foreach ($DB->request(['SELECT' => ['users_id', 'type'], 'FROM' => $ref->actorTable(), 'WHERE' => $where]) as $row) {
            $uid = (int)$row['users_id'];
            $role = (int)$row['type'];
            if ($uid > 0 && in_array($role, [CommonITILActor::REQUESTER, CommonITILActor::ASSIGN, CommonITILActor::OBSERVER], true)) {
                $actors[$uid][] = $role;
            }
        }
        return $actors;
    }

    /** Caller holds the Worker publication transaction and ticket row lock. */
    private static function lockActorRoles(ItemRef $ref, int $id): array
    {
        global $DB;
        if ($id < 1) {
            throw new InvalidArgumentException('Invalid mention target.');
        }
        // GLPI 12.0.3 DBmysqlIterator has no locking read. Only positive, typed
        // integer IDs are interpolated into a static statement; no input SQL fragments.
        $result = $DB->doQuery('SELECT type FROM ' . $ref->actorTable() . ' WHERE ' . $ref->foreignKey() . ' = '
            . $ref->id . ' AND users_id = ' . $id . ' FOR UPDATE');
        if (!$result instanceof \mysqli_result) {
            throw new InvalidArgumentException('Mention actor lock unavailable.');
        }
        $roles = [];
        try {
            while ($row = $result->fetch_assoc()) {
                $role = (int)$row['type'];
                if (in_array($role, [CommonITILActor::REQUESTER, CommonITILActor::ASSIGN, CommonITILActor::OBSERVER], true)) {
                    $roles[] = $role;
                }
            }
        } finally {
            $result->free();
        }
        return $roles;
    }

    private static function recipientAllowed(CommonITILObject $ticket, int $id, string $kind, array $roles): bool
    {
        global $DB;
        $ref = ItemRef::fromItem($ticket);
        $entity = $ticket->getEntityID();
        if ($roles === [] || !Session::haveAccessToEntity($entity) || !User::isValidUserForEntity($id, $entity)) {
            return false;
        }
        // Rights must all belong to one profile which is granted in the ticket entity,
        // or recursively from a parent. Do not union unrelated grants across profiles/entities.
        $scope = getEntitiesRestrictCriteria('glpi_profiles_users', '', $entity, true);
        if (!$scope) {
            return false;
        }
        $profiles = [];
        $grants = $DB->request([
            'SELECT' => ['glpi_profiles_users.profiles_id'],
            'FROM' => 'glpi_profiles_users',
            'WHERE' => ['glpi_profiles_users.users_id' => $id] + $scope,
        ]);
        foreach ($grants as $grant) {
            $profiles[(int)$grant['profiles_id']] = true;
        }
        $parentRight = $ref->type === Change::class ? Change::$rightname : Ticket::$rightname;
        foreach (array_keys($profiles) as $profile) {
            $rights = [];
            $profileRights = $DB->request([
                'SELECT' => ['name', 'rights'], 'FROM' => 'glpi_profilerights',
                'WHERE' => ['profiles_id' => $profile, 'name' => [$parentRight, ITILFollowup::$rightname, TicketTask::$rightname]],
            ]);
            foreach ($profileRights as $right) {
                $rights[$right['name']] = (int)$right['rights'];
            }
            if (self::canSeePublic($rights, $roles, $kind, $ref->type)) {
                return true;
            }
        }
        return false;
    }

    /** Least-privilege subset of native ticket and public item visibility. */
    public static function canSeePublic(array $rights, array $roles, string $kind, string $type = Ticket::class): bool
    {
        if ($type === Change::class) {
            // GLPI Change::canViewItem(): READMY applies to any direct actor.
            $change = $rights[Change::$rightname] ?? 0;
            $read = ($change & Change::READALL) !== 0
                || (($change & Change::READMY) !== 0
                    && (in_array(CommonITILActor::REQUESTER, $roles, true)
                        || in_array(CommonITILActor::OBSERVER, $roles, true)
                        || in_array(CommonITILActor::ASSIGN, $roles, true)));
        } elseif ($type === Ticket::class) {
            $ticket = $rights[Ticket::$rightname] ?? 0;
            $read = ($ticket & Ticket::READALL) !== 0
                || (($ticket & Ticket::READMY) !== 0 && (in_array(CommonITILActor::REQUESTER, $roles, true) || in_array(CommonITILActor::OBSERVER, $roles, true)))
                || (($ticket & Ticket::READASSIGN) !== 0 && in_array(CommonITILActor::ASSIGN, $roles, true));
        } else {
            return false;
        }
        if (!$read || $roles === []) {
            return false;
        }
        return match ($kind) {
            'followup' => (($rights[ITILFollowup::$rightname] ?? 0) & (ITILFollowup::SEEPUBLIC | ITILFollowup::SEEPRIVATE)) !== 0,
            'task' => (($rights[TicketTask::$rightname] ?? 0) & (TicketTask::SEEPUBLIC | TicketTask::SEEPRIVATE)) !== 0,
            'solution' => true,
            default => false,
        };
    }
}
