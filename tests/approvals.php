<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

declare(strict_types=1);

// Isolated doubles of the specific native APIs. Real GLPI/DB/mail behavior is not asserted here.
if (PHP_SAPI !== 'cli') {
    exit;
}

use GlpiPlugin\Scheduledsend\Access;
use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\Repository;

const READ = 1;
const CREATE = 4;

final class Session
{
    public static int $validationRights = 0;
    public static bool $entityAccess = true;
    public static function haveRight(string $name, int $right): bool
    {
        return $name === TicketValidation::$rightname && (self::$validationRights & $right) === $right;
    }
    public static function haveAccessToEntity(int $entity): bool
    {
        return self::$entityAccess && $entity === 4;
    }
    public static function getLoginUserID(): int
    {
        return 5;
    }
}

final class Ticket
{
    public const INCIDENT_TYPE = 1;
    public const DEMAND_TYPE = 2;
    public array $fields = ['type'=>self::INCIDENT_TYPE, 'entities_id'=>4, 'status'=>1];
    public function getID(): int
    {
        return 8;
    }
    public function getClosedStatusArray(): array
    {
        return [6];
    }
    public function getSolvedStatusArray(): array
    {
        return [5];
    }
}

final class User
{
    public static bool $valid = true;
    public static function isValidUserForEntity(int $user, int|array $entity): bool
    {
        return self::$valid && $user === 42 && $entity === 4;
    }
}

final class ValidationStep
{
    public static int $id = 17;
    public static function getDefault(): self
    {
        return new self();
    }
    public function getID(): int
    {
        return self::$id;
    }
}

final class TicketValidation
{
    public static string $rightname = 'ticketvalidation';
    public const CREATEINCIDENT = 2048;
    public const CREATEREQUEST = 1024;
    public const VALIDATEINCIDENT = 8192;
    public const VALIDATEREQUEST = 4096;
    public const WAITING = 2;
    public static bool $create = true;
    public static bool $view = true;
    public static array $checked = [];
    public static function getTable(): string
    {
        return 'glpi_ticketvalidations';
    }
    public function can(int $id, int $right, array &$input): bool
    {
        self::$checked = $input;
        return self::$create && $id === -1 && $right === CREATE;
    }
    public static function canView(): bool
    {
        return self::$view;
    }
}

/** Explicit direct/recursive same-entity marker for testing query scope propagation. */
function getEntitiesRestrictCriteria(string $table, string $field, int $entity, bool $recursive): array
{
    if ($table !== 'glpi_profiles_users' || $field !== '' || !$recursive || $entity !== 4) {
        return [];
    }
    return ['OR'=>['glpi_profiles_users.entities_id'=>4,
        ['glpi_profiles_users.is_recursive'=>1, 'glpi_profiles_users.entities_id'=>[0,2]]]];
}

final class ApprovalTestDatabase
{
    public int $recipientRights = TicketValidation::VALIDATEINCIDENT;
    public int $grantEntity = 4;
    public bool $grantRecursive = false;
    public bool $waiting = false;
    public array $writes = [];

    public function request(array $criteria): array
    {
        $where = $criteria['WHERE'];
        if ($criteria['FROM'] === EntitySettings::TABLE) {
            return []; // default policy
        }
        if ($criteria['FROM'] === 'glpi_profiles_users') {
            if (
                $where['glpi_profiles_users.users_id'] !== 42
                || $where['glpi_profilerights.name'] !== TicketValidation::$rightname
                || $where['glpi_profilerights.rights'][0] !== '&'
                || !isset($criteria['INNER JOIN']['glpi_profilerights']['ON'])
                || !isset($where['OR']['glpi_profiles_users.entities_id'])
                || $where['OR']['glpi_profiles_users.entities_id'] !== 4
                || $where['OR'][0] !== ['glpi_profiles_users.is_recursive'=>1, 'glpi_profiles_users.entities_id'=>[0,2]]
            ) {
                throw new LogicException('Unscoped recipient query');
            }
            $grant = $this->grantEntity === 4 || ($this->grantRecursive && in_array($this->grantEntity, [0,2], true));
            return $grant && ($this->recipientRights & $where['glpi_profilerights.rights'][1]) > 0 ? [['id'=>6]] : [];
        }
        if ($criteria['FROM'] === 'glpi_ticketvalidations') {
            if (isset($where['status'])) {
                if ($where !== ['tickets_id'=>8, 'itemtype_target'=>User::class, 'items_id_target'=>42, 'status'=>TicketValidation::WAITING]) {
                    throw new LogicException('Incorrect pending approval scope');
                }
                return $this->waiting ? [['id'=>99]] : [];
            }
            if ($where !== ['tickets_id'=>8]) {
                throw new LogicException('Wrong native approval baseline');
            }
            return [['id'=>321]];
        }
        throw new LogicException('Unexpected DB query');
    }

    public function tableExists(string $table): bool
    {
        return $table === EntitySettings::TABLE;
    }
}

require_once __DIR__.'/../src/Policy.php';
require_once __DIR__.'/../src/Repository.php';
require_once __DIR__.'/../src/EntitySettings.php';
require_once __DIR__.'/../src/Access.php';

$DB = new ApprovalTestDatabase();
$ticket = new Ticket();
$row = ['kind'=>'approval','is_private'=>0,'approval_approver_id'=>42];
$count = 0;
function approvalCheck(bool $condition, string $description): void
{
    global $count;
    if (!$condition) {
        throw new RuntimeException('FAIL '.$description);
    }
    $count++;
    echo "PASS $description\n";
}
function approvalReject(callable $action, string $description): void
{
    try {
        $action();
    } catch (RuntimeException | InvalidArgumentException) {
        approvalCheck(true, $description);
        return;
    }
    throw new LogicException('Expected rejection: '.$description);
}

approvalReject(fn() => Access::publication($ticket, $row), 'creator without native approval right denied');
Session::$validationRights = TicketValidation::CREATEREQUEST;
approvalReject(fn() => Access::publication($ticket, $row), 'wrong ticket-type creator right denied');
Session::$validationRights = TicketValidation::CREATEINCIDENT;
$expected = ['tickets_id'=>8, 'itemtype_target'=>User::class, 'items_id_target'=>42, '_validationsteps_id'=>17, 'users_id'=>5];
approvalCheck(Access::publication($ticket, $row) === $expected && TicketValidation::$checked === $expected,
    'native input uses exact authorized user, author and default step only');
approvalCheck(Access::publication($ticket, $row + ['status'=>3,'_validationsteps_id'=>999,'users_id'=>999,'itemtype_target'=>'Group']) === $expected,
    'arbitrary native status/class/author/step ignored');
$DB->grantEntity = 6;
approvalReject(fn() => Access::publication($ticket, $row), 'right in unrelated entity denied');
$DB->grantEntity = 2;
approvalReject(fn() => Access::publication($ticket, $row), 'nonrecursive ancestor denied');
$DB->grantRecursive = true;
approvalCheck(Access::publication($ticket, $row) === $expected, 'recursive ancestor honored');
User::$valid = false;
approvalReject(fn() => Access::publication($ticket, $row), 'inactive/deleted/revoked recipient denied');
User::$valid = true;
$DB->recipientRights = TicketValidation::VALIDATEREQUEST;
approvalReject(fn() => Access::publication($ticket, $row), 'wrong recipient right denied');
$ticket->fields['type'] = Ticket::DEMAND_TYPE;
Session::$validationRights = TicketValidation::CREATEREQUEST;
approvalCheck(Access::publication($ticket, $row) === $expected, 'request approval rights honored');
$DB->waiting = true;
approvalReject(fn() => Access::publication($ticket, $row), 'duplicate waiting native approval denied');
$DB->waiting = false;
Session::$entityAccess = false;
approvalReject(fn() => Access::publication($ticket, $row), 'author entity access lost');
Session::$entityAccess = true;
$ticket->fields['status'] = 5;
approvalReject(fn() => Access::publication($ticket, $row), 'solved ticket denied');
$ticket->fields['status'] = 6;
approvalReject(fn() => Access::publication($ticket, $row), 'closed ticket denied');
$ticket->fields['status'] = 1;
ValidationStep::$id = 0;
approvalReject(fn() => Access::publication($ticket, $row), 'missing native default step denied');
ValidationStep::$id = 17;
TicketValidation::$create = false;
approvalReject(fn() => Access::publication($ticket, $row), 'native create ACL denial respected');
TicketValidation::$create = true;
$metadata = $row + ['users_id'=>5,'tickets_id'=>8,'entities_id'=>4];
approvalCheck(Access::canReadRow($metadata, $ticket), 'owner approval metadata with exact current ticket native right');
approvalCheck(!Access::canReadRow($metadata), 'approval metadata requires the current authorized ticket');
approvalCheck(!Access::canReadRow(array_replace($metadata, ['entities_id'=>9]), $ticket), 'foreign approval metadata denied');
Session::$validationRights = TicketValidation::VALIDATEREQUEST;
approvalCheck(!Access::canReadRow($metadata, $ticket), 'validate-only profile cannot see scheduled approval metadata');
Session::$validationRights = TicketValidation::CREATEREQUEST;
TicketValidation::$view = false;
approvalCheck(!Access::canReadRow($metadata, $ticket), 'owner native approval read-right revocation respected');
approvalCheck(!Access::canReadRow(array_replace($metadata, ['is_private'=>1]), $ticket), 'unsupported private approval metadata refused');
approvalCheck((new Repository())->lastNative(8, 'approval') === 321, 'approval uses native ticketvalidation baseline');
approvalCheck($DB->writes === [], 'schedule-side checks never write native validation or notifications');

echo "PASS $count approval policy and native-contract doubles\n";
