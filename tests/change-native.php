<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * Tests native Change adapter mappings and input construction with isolated doubles.
 * This suite does not prove native DB persistence, email delivery or actual GLPI ACL.
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

use GlpiPlugin\Scheduledsend\Access;
use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\ItemRef;

const READ = 1;
const CREATE = 4;

abstract class CommonITILObject
{
    public array $fields = ['entities_id' => 8, 'status' => 1];
    public function getID(): int
    {
        return 31;
    }
    public function getClosedStatusArray(): array
    {
        return [6, 13, 14];
    }
    public function getSolvedStatusArray(): array
    {
        return [5, 7];
    }
}
final class Ticket extends CommonITILObject
{
}
final class Change extends CommonITILObject
{
}
final class Planning
{
    public const TODO = 1;
}
final class Session
{
    public static bool $private = true;
    public static function getLoginUserID(): int
    {
        return 42;
    }
    public static function haveRight(string $name, int $right): bool
    {
        return self::$private && in_array($name, ['task', 'followup'], true) && $right === 8;
    }
}
abstract class NativeItem
{
    public static string $class;
    public static array $checked;
    public static bool $allow = true;
    public function can(int $id, int $right, array &$input): bool
    {
        self::$checked = $input;
        self::$class = static::class;
        return $id === -1 && $right === CREATE && self::$allow;
    }
}
final class ITILFollowup extends NativeItem
{
    public const SEEPUBLIC = 4;
    public const SEEPRIVATE = 8;
}
final class ITILSolution extends NativeItem
{
}
final class TicketTask extends NativeItem
{
    public const SEEPUBLIC = 4;
    public const SEEPRIVATE = 8;
}
final class ChangeTask extends NativeItem
{
}
final class Ticket_Ticket
{
    // If a Change solution hits Ticket linkage logic, this test must fail.
    public static function getLinkedTo(string $itemtype, int $id): array
    {
        throw new LogicException('Change solution consulted Ticket duplicate relations.');
    }
}
final class NativeChangeTestDB
{
    public function request(array $criteria): array
    {
        if ($criteria['FROM'] === EntitySettings::TABLE) {
            return []; // default entity policy
        }
        throw new LogicException('Unexpected query in native input test.');
    }
    public function tableExists(string $table): bool
    {
        return $table === EntitySettings::TABLE;
    }
}

require_once __DIR__.'/../src/Policy.php';
require_once __DIR__.'/../src/EntitySettings.php';
require_once __DIR__.'/../src/ItemRef.php';
require_once __DIR__.'/../src/Access.php';

$DB = new NativeChangeTestDB();
$checks = 0;
function verifyChange(bool $valid, string $description): void
{
    global $checks;
    if (!$valid) {
        throw new RuntimeException('FAIL ' . $description);
    }
    ++$checks;
    echo "PASS $description\n";
}
function rejectChange(callable $call, string $description): void
{
    try {
        $call();
    } catch (RuntimeException | InvalidArgumentException) {
        verifyChange(true, $description);
        return;
    }
    throw new RuntimeException('FAIL unexpected acceptance: ' . $description);
}

$change = new Change();
$ref = ItemRef::fromItem($change);
verifyChange($ref->storage() === ['itemtype'=>'Change','tickets_id'=>0,'changes_id'=>31], 'Change typed parent');
verifyChange(ItemRef::fromRow(['tickets_id'=>'31'])->storage() === ['itemtype'=>'Ticket','tickets_id'=>31,'changes_id'=>0],
    'legacy Ticket typed parent remains supported');
verifyChange($ref->actorTable() === 'glpi_changes_users' && $ref->foreignKey() === 'changes_id' && $ref->table() === 'glpi_changes',
    'Change parent and actor table allowlist');
verifyChange($ref->nativeWhere('task') === ['changes_id'=>31] && $ref->nativeWhere('solution') === ['itemtype'=>'Change','items_id'=>31],
    'Change native relationship criteria');
foreach ([
    ['itemtype'=>'Change','tickets_id'=>31,'changes_id'=>31],
    ['itemtype'=>'Ticket','tickets_id'=>31,'changes_id'=>31],
    ['itemtype'=>'Change','tickets_id'=>31],
    ['itemtype'=>'Ticket','tickets_id'=>0,'changes_id'=>31],
    ['itemtype'=>'User','tickets_id'=>31],
    ['itemtype'=>null,'tickets_id'=>31],
    ['tickets_id'=>'031'],
    ['tickets_id'=>null],
    ['tickets_id'=>[31]],
    ['tickets_id'=>4294967296],
] as $i => $row) {
    rejectChange(fn() => ItemRef::fromRow($row), 'malformed parent #'.$i);
}
rejectChange(fn() => Access::nativeClass('task', 'User'), 'native class mapping whitelist');
rejectChange(fn() => Access::nativeClass('User', 'Change'), 'native kind mapping whitelist');

foreach ([0, 1] as $private) {
    $followup = ['itemtype'=>'Change','items_id'=>31,'is_private'=>$private,'users_id'=>42];
    verifyChange(Access::publication($change, ['kind'=>'followup','is_private'=>$private]) === $followup
        && NativeItem::$checked === $followup && NativeItem::$class === ITILFollowup::class, 'native Change followup privacy '.$private);
    $task = ['changes_id'=>31,'is_private'=>$private,'users_id'=>42,'actiontime'=>600,'state'=>Planning::TODO];
    verifyChange(Access::publication($change, ['kind'=>'task','is_private'=>$private,'task_duration'=>600]) === $task
        && NativeItem::$checked === $task && NativeItem::$class === ChangeTask::class, 'native Change task privacy '.$private);
}
$solution = ['itemtype'=>'Change','items_id'=>31,'users_id'=>42,'_disable_auto_assign'=>true];
verifyChange(Access::publication($change, ['kind'=>'solution','is_private'=>0]) === $solution
    && NativeItem::$checked === $solution && NativeItem::$class === ITILSolution::class, 'native Change solution without Ticket side effects');
Session::$private = false;
rejectChange(fn() => Access::publication($change, ['kind'=>'task','is_private'=>1]), 'private Change task requires native private permission');
NativeItem::$allow = false;
rejectChange(fn() => Access::publication($change, ['kind'=>'solution','is_private'=>0]), 'native Change solution ACL denial propagated');
$change->fields['status'] = 14;
rejectChange(fn() => Access::publication($change, ['kind'=>'followup','is_private'=>0]), 'canceled Change never publishes');
echo "PASS $checks isolated Change adapter checks\n";
