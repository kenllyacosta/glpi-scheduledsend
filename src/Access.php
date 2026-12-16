<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use Session;
use CommonITILObject;
use Change;
use ChangeValidation;
use Ticket;
use ITILFollowup;
use ITILSolution;
use TicketTask;
use TicketValidation;
use ValidationStep;
use Planning;
use Ticket_Ticket;
use User;
use RuntimeException;

final class Access
{
    public const RIGHT = 'plugin_scheduledsend';
    public const RECOVER = 1024;
    public static function profile(): int
    {
        return (int)($_SESSION['glpiactiveprofile']['id'] ?? 0);
    }
    public static function user(): int
    {
        return (int)Session::getLoginUserID();
    }
    public static function rights(int $profile): int
    {
        global $DB;
        foreach ($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => $profile, 'name' => self::RIGHT]]) as $row) {
            return (int)$row['rights'];
        }
        return 0;
    }
    public static function allowed(int $right): bool
    {
        return \Plugin::isPluginActive('scheduledsend') && self::user() > 0 && self::profile() > 0
            && !Session::isCron() && !Session::isInventory() && !Session::isRightChecksDisabled()
            && Session::getCurrentInterface() === 'central' && (self::rights(self::profile()) & $right) === $right;
    }
    /** Original Ticket API for existing callers and older QA tooling. */
    public static function ticket(int $id, int $right): Ticket
    {
        $item = self::item(ItemRef::of(Ticket::class, $id), $right);
        if (!$item instanceof Ticket) {
            throw new RuntimeException('Invalid ticket reference.');
        }
        return $item;
    }

    public static function item(ItemRef $ref, int $right): CommonITILObject
    {
        $ticket = $ref->type === Ticket::class ? new Ticket() : new Change();
        $id = $ref->id;
        if (
            !self::allowed($right) || $id < 1 || !$ticket->getFromDB($id) || (int)$ticket->fields['is_deleted'] !== 0
            || !Session::haveAccessToEntity((int)$ticket->fields['entities_id']) || !$ticket->can($id, READ)
        ) {
            throw new RuntimeException('Access denied or ITIL item unavailable.');
        }
        return $ticket;
    }
    /** Legacy callers keep the original follow-up API. */
    public static function followup(Ticket $ticket, bool $private): array
    {
        return self::publication($ticket, ['kind' => 'followup', 'is_private' => (int)$private]);
    }

    /** Native class for each supported scheduled publication. Never derive an arbitrary class from input. */
    public static function nativeClass(string $kind, string $type = Ticket::class): string
    {
        return ItemRef::of($type, 1)->nativeClass($kind);
    }

    /** Validate current permissions and build the exact native input, never accepting client-supplied native fields. */
    public static function publication(CommonITILObject $ticket, array $row): array
    {
        $ref = ItemRef::fromItem($ticket);
        if (
            array_key_exists('itemtype', $row) || array_key_exists('tickets_id', $row) || array_key_exists('changes_id', $row)
        ) {
            if (ItemRef::fromRow($row)->storage() !== $ref->storage()) {
                throw new RuntimeException('Publication parent mismatch.');
            }
        }
        $options = Policy::scheduleOptions($row);
        $kind = $options['kind'];
        $private = $options['is_private'] === 1;
        $settings = EntitySettings::forEntity((int)$ticket->fields['entities_id']);
        if (
            !$settings['enabled']
            || in_array((int)$ticket->fields['status'], array_merge($ticket->getClosedStatusArray(), $ticket->getSolvedStatusArray()), true)
            || ($private && !self::privateAllowed($kind))
        ) {
            throw new RuntimeException('ITIL item not eligible.');
        }
        // Native solution publication can also solve and send a solution to duplicate-linked tickets.
        // Do not support that additional scope from a scheduled message.
        if ($kind === 'solution' && $ticket instanceof Ticket) {
            foreach (Ticket_Ticket::getLinkedTo(Ticket::class, $ticket->getID()) as $link) {
                if ((int)$link['link'] === Ticket_Ticket::DUPLICATE_WITH) {
                    throw new RuntimeException('Duplicate-linked tickets are not eligible for a scheduled solution.');
                }
            }
        }
        $input = match ($kind) {
            'followup' => [
                'itemtype' => $ref->type, 'items_id' => $ref->id,
                'is_private' => (int)$private, 'users_id' => self::user(),
            ],
            'task' => [
                $ref->foreignKey() => $ref->id, 'is_private' => (int)$private,
                'users_id' => self::user(), 'actiontime' => $options['task_duration'], 'state' => Planning::TODO,
            ],
            'approval' => self::approvalInput($ticket, $options['approval_approver_id']),
            'solution' => [
                'itemtype' => $ref->type, 'items_id' => $ref->id, 'users_id' => self::user(),
                '_disable_auto_assign' => true,
            ],
        };
        $class = $ref->nativeClass($kind);
        $check = $input;
        if (!(new $class())->can(-1, CREATE, $check)) {
            throw new RuntimeException('Publication permission denied.');
        }
        return $input;
    }

    /** TicketValidation::canCreateItem() has an inherited fallback; require the exact ticket-type right. */
    public static function canRequestApproval(CommonITILObject $ticket): bool
    {
        $ref = ItemRef::fromItem($ticket);
        if ($ref->type === Change::class) {
            // CommonITILValidation::getCreateRights() is CREATE for ChangeValidation.
            return Session::haveRight(ChangeValidation::$rightname, CREATE);
        }
        $right = match ((int)$ticket->fields['type']) {
            Ticket::INCIDENT_TYPE => TicketValidation::CREATEINCIDENT,
            Ticket::DEMAND_TYPE => TicketValidation::CREATEREQUEST,
            default => 0,
        };
        return $right !== 0 && Session::haveRight(TicketValidation::$rightname, $right);
    }

    /** The same right used by GLPI's native ticket approval recipient dropdown. */
    public static function approvalRecipientRight(CommonITILObject $ticket): string
    {
        $ref = ItemRef::fromItem($ticket);
        if ($ref->type === Change::class) {
            return 'validate';
        }
        return match ((int)$ticket->fields['type']) {
            Ticket::INCIDENT_TYPE => 'validate_incident',
            Ticket::DEMAND_TYPE => 'validate_request',
            default => throw new RuntimeException('Invalid ticket type.'),
        };
    }

    /**
     * User::isValidUserForEntity checks active dates, deletion, system user and entity access.
     * Require a matching VALIDATE grant scoped to that same entity, not a right in another entity.
     */
    public static function approvalRecipientAllowed(CommonITILObject $ticket, int $approver): bool
    {
        global $DB;
        $ref = ItemRef::fromItem($ticket);
        $entity = (int)$ticket->fields['entities_id'];
        $right = $ref->type === Change::class ? ChangeValidation::VALIDATE : match ((int)$ticket->fields['type']) {
            Ticket::INCIDENT_TYPE => TicketValidation::VALIDATEINCIDENT,
            Ticket::DEMAND_TYPE => TicketValidation::VALIDATEREQUEST,
            default => 0,
        };
        if (
            $approver < 1 || $right === 0 || !Session::haveAccessToEntity($entity)
            || !User::isValidUserForEntity($approver, $entity)
        ) {
            return false;
        }
        $scope = getEntitiesRestrictCriteria('glpi_profiles_users', '', $entity, true);
        if (!$scope) {
            // A missing restriction must never widen the recipient search.
            return false;
        }

        return count($DB->request([
            'FROM' => 'glpi_profiles_users',
            'SELECT' => ['glpi_profiles_users.id'],
            'INNER JOIN' => [
                'glpi_profilerights' => ['ON' => [
                    'glpi_profiles_users' => 'profiles_id', 'glpi_profilerights' => 'profiles_id',
                ]],
            ],
            'WHERE' => [
                'glpi_profiles_users.users_id' => $approver,
                'glpi_profilerights.name' => $ref->type === Change::class ? ChangeValidation::$rightname : TicketValidation::$rightname,
                'glpi_profilerights.rights' => ['&', $right],
            ] + $scope,
            'LIMIT' => 1,
        ])) > 0;
    }

    private static function approvalInput(CommonITILObject $ticket, int $approver): array
    {
        global $DB;
        $ref = ItemRef::fromItem($ticket);
        if (!self::canRequestApproval($ticket) || !self::approvalRecipientAllowed($ticket, $approver)) {
            throw new RuntimeException('Approval permission or recipient unavailable.');
        }
        $waiting = $DB->request([
            'FROM' => $ref->type === Change::class ? ChangeValidation::getTable() : TicketValidation::getTable(),
            'SELECT' => ['id'],
            'WHERE' => [
                $ref->foreignKey() => $ref->id, 'itemtype_target' => User::class,
                'items_id_target' => $approver, 'status' => TicketValidation::WAITING,
            ],
            'LIMIT' => 1,
        ]);
        if (count($waiting) !== 0) {
            throw new RuntimeException('An approval request for this user is already waiting.');
        }
        // Use the currently configured native default step; never accept template/step or status from POST.
        $step = ValidationStep::getDefault()->getID();
        if ($step < 1) {
            throw new RuntimeException('Default approval step unavailable.');
        }
        return [
            $ref->foreignKey() => $ref->id, 'itemtype_target' => User::class,
            'items_id_target' => $approver, '_validationsteps_id' => $step,
            'users_id' => self::user(),
        ];
    }

    private static function privateAllowed(string $kind): bool
    {
        return match ($kind) {
            'followup' => Session::haveRight('followup', ITILFollowup::SEEPRIVATE),
            'task' => Session::haveRight('task', TicketTask::SEEPRIVATE),
            default => false,
        };
    }

    /** Row visibility is additive to current ticket read and ownership/privileged queue access checks. */
    public static function canReadRow(array $row, ?CommonITILObject $ticket = null): bool
    {
        try {
            $ref = ItemRef::fromRow($row);
            if (
                $ticket !== null && (ItemRef::fromItem($ticket)->storage() !== $ref->storage()
                || (int)$ticket->fields['entities_id'] !== (int)($row['entities_id'] ?? -1))
            ) {
                return false;
            }
        } catch (RuntimeException) {
            return false;
        }
        $kind = $row['kind'] ?? 'followup';
        if (!in_array($kind, ['followup', 'task', 'solution', 'approval'], true)) {
            return false;
        }
        if ((bool)$row['is_private']) {
            return self::privateAllowed($kind);
        }
        // The native validation tab is restricted beyond global canView() for validate-only profiles.
        // Use current ticket, entity and the exact creation right even for owner/report/recovery metadata.
        if ($kind === 'approval') {
            return $ticket !== null
                && Session::haveAccessToEntity((int)$ticket->fields['entities_id'])
                && self::canRequestApproval($ticket)
                && ($ref->type === Change::class ? ChangeValidation::canView() : TicketValidation::canView());
        }
        if ((int)$row['users_id'] === self::user()) {
            return true;
        }
        return match ($kind) {
            'followup' => Session::haveRight('followup', ITILFollowup::SEEPUBLIC),
            'task' => Session::haveRight('task', TicketTask::SEEPUBLIC),
            'solution' => ITILSolution::canView(),
        };
    }

    public static function admin(): bool
    {
        return \Plugin::isPluginActive('scheduledsend') && self::user() > 0 && !Session::isCron() && !Session::isRightChecksDisabled()
            && Session::getCurrentInterface() === 'central' && Session::haveRight('profile', UPDATE) && Session::haveRight('config', UPDATE);
    }
    public static function asAuthor(array $row, callable $operation): mixed
    {
        $previous = $_SESSION;
        try {
            if (Session::isRightChecksDisabled()) {
                throw new RuntimeException('Unsafe right context.');
            }
            $user = new User();
            if (
                !$user->getFromDB((int)$row['users_id']) || !$user->isActive() || (int)$user->fields['is_deleted'] !== 0
                || (!empty($user->fields['begin_date']) && $user->fields['begin_date'] > date('Y-m-d H:i:s'))
                || (!empty($user->fields['end_date']) && $user->fields['end_date'] <= date('Y-m-d H:i:s'))
            ) {
                throw new RuntimeException('Author unavailable.');
            }
            // No web login, token or credentials. Rebuild a narrow in-process context from the database.
            $_SESSION = ['glpiID' => (int)$row['users_id'], 'glpiname' => $user->fields['name'],
                'glpidefault_entity' => (int)$row['entities_id'], 'glpi_currenttime' => date('Y-m-d H:i:s'),
                'glpi_use_mode' => Session::NORMAL_MODE, 'glpilanguage' => $previous['glpilanguage'] ?? 'en_GB',
                'glpiset_solution_tech' => false,
                'glpi_plugins' => $previous['glpi_plugins'] ?? [], 'MESSAGE_AFTER_REDIRECT' => []];
            $profile = (int)$row['profiles_id'];
            $entity = (int)$row['entities_id'];
            Session::initEntityProfiles((int)$row['users_id']);
            // Explicitly check recursive grants: changeActiveEntities alone is not sufficient.
            $grants = $_SESSION['glpiprofiles'][$profile]['entities'] ?? [];
            $ancestors = getAncestorsOf('glpi_entities', $entity);
            $valid = false;
            foreach ($grants as $grant) {
                if ((int)$grant['id'] === $entity || ((int)$grant['is_recursive'] === 1 && in_array((int)$grant['id'], array_map('intval', $ancestors), true))) {
                    $valid = true;
                }
            }
            if (!$valid) {
                throw new RuntimeException('Author entity access revoked.');
            }
            Session::changeProfile($profile);
            if (!Session::changeActiveEntities($entity, false) || self::profile() !== $profile || !self::allowed(CREATE | READ)) {
                throw new RuntimeException('Author profile revoked.');
            }
            return $operation();
        } finally {
            $_SESSION = $previous;
        }
    }
}
