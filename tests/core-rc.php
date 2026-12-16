<?php
/** SPDX-License-Identifier: GPL-3.0-or-later
 * Pure policy/schema tests only; they do not assert native GLPI behavior.
 */
if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__.'/../src/Policy.php';
require_once __DIR__.'/../src/ItemRef.php';
require_once __DIR__.'/../src/Repository.php';
require_once __DIR__.'/../src/Access.php';

use GlpiPlugin\Scheduledsend\Policy;
use GlpiPlugin\Scheduledsend\Repository;
use GlpiPlugin\Scheduledsend\Access;

$count = 0;
function rcCheck(mixed $actual, mixed $expected, string $name): void
{
    global $count;
    if ($actual !== $expected) {
        throw new RuntimeException($name.': expected '.var_export($expected, true).', got '.var_export($actual, true));
    }
    ++$count;
    echo "PASS $name\n";
}
function rcReject(callable $action, string $name): void
{
    try {
        $action();
    } catch (InvalidArgumentException) {
        rcCheck(true, true, $name);
        return;
    }
    throw new RuntimeException('Expected rejection: '.$name);
}

$defaults = Policy::scheduleOptions([]);
rcCheck($defaults, [
    'kind' => 'followup', 'is_private' => 1, 'task_duration' => 0,
    'change_policy' => 'suspend', 'max_retries' => 0, 'retry_delay' => 60,
    'approval_approver_id' => 0,
], 'conservative legacy defaults');
rcCheck(Policy::scheduleOptions([
    'kind' => 'task', 'is_private' => '1', 'task_duration' => '3600',
    'change_policy' => 'publish', 'max_retries' => '2', 'retry_delay' => '300',
]), [
    'kind' => 'task', 'is_private' => 1, 'task_duration' => 3600,
    'change_policy' => 'publish', 'max_retries' => 2, 'retry_delay' => 300,
    'approval_approver_id' => 0,
], 'task schedule options');
rcCheck(Policy::scheduleOptions(['kind' => 'solution', 'is_private' => 0])['kind'], 'solution', 'public solution');
rcCheck(Policy::scheduleOptions(['kind' => 'approval', 'is_private' => 0, 'approval_approver_id' => '42'])['approval_approver_id'], 42, 'approval with one user');
foreach ([
    ['kind' => 'approval', 'is_private' => 0],
    ['kind' => 'approval', 'is_private' => 1, 'approval_approver_id' => 42],
    ['kind' => 'approval', 'is_private' => 0, 'change_policy' => 'publish', 'approval_approver_id' => 42],
    ['kind' => 'approval', 'is_private' => 0, 'approval_approver_id' => [42]],
    ['kind' => 'approval', 'is_private' => 0, 'approval_approver_id' => '4294967296'],
    ['kind' => 'approval', 'is_private' => 0, 'approval_approver_id' => '-2'],
    ['kind' => 'approval', 'is_private' => 0, 'approval_approver_id' => '1e2'],
    ['kind' => 'task', 'approval_approver_id' => 42],
    ['kind' => 'Unknown'],
    ['kind' => ['followup']],
    ['is_private' => 2],
    ['is_private' => true],
    ['kind' => 'solution', 'is_private' => 1],
    ['kind' => 'solution', 'is_private' => 0, 'change_policy' => 'publish'],
    ['task_duration' => '1'],
    ['kind' => 'task', 'task_duration' => '86401'],
    ['kind' => 'task', 'task_duration' => '-1'],
    ['kind' => 'task', 'task_duration' => '1e3'],
    ['max_retries' => '4'],
    ['max_retries' => '-1'],
    ['max_retries' => '99999999999999999999999999999'],
    ['max_retries' => []],
    ['retry_delay' => 59],
    ['retry_delay' => 3601],
    ['change_policy' => 'force'],
] as $i => $input) {
    rcReject(fn() => Policy::scheduleOptions($input), 'reject options '.$i);
}

$now = new DateTimeImmutable('2026-12-15T22:00:00Z');
$due = ['state' => 'pending', 'due_utc' => '2026-12-15 21:59:00'];
rcCheck(Policy::isDue($due, '2026-12-15 22:00:00'), true, 'pending due');
rcCheck(Policy::isDue($due, '2026-12-15 21:58:00'), false, 'future due');
rcCheck(Policy::isDue(array_replace($due, ['state'=>'processing']), '2026-12-15 22:00:00'), false, 'processing never due');
rcCheck(Policy::isDue(array_replace($due, ['state'=>'reconciled']), '2026-12-15 22:00:00'), false, 'reconciled never due');
$waiting = array_replace($due, ['state'=>'retry_wait', 'next_attempt_utc'=>'2026-12-15 22:05:00']);
rcCheck(Policy::isDue($waiting, '2026-12-15 22:04:59'), false, 'retry wait not due');
rcCheck(Policy::isDue($waiting, '2026-12-15 22:05:00'), true, 'retry wait becomes due');
rcCheck(Policy::isDue(array_replace($waiting, ['next_attempt_utc'=>null]), '2026-12-15 22:05:00'), false, 'retry missing schedule not due');

$retry = ['state' => 'processing', 'attempts' => 1, 'max_retries' => 2, 'retry_delay' => 300];
rcCheck(Policy::retryAt($retry, 3, $now), '2026-12-15 22:05:00', 'bounded first retry');
rcCheck(Policy::retryAt(array_replace($retry, ['attempts'=>2]), 3, $now), '2026-12-15 22:05:00', 'bounded last retry');
rcCheck(Policy::retryAt(array_replace($retry, ['attempts'=>3]), 3, $now), null, 'message retry limit');
rcCheck(Policy::retryAt($retry, 0, $now), null, 'entity retry limit zero');
rcCheck(Policy::retryAt(array_replace($retry, ['attempts'=>2]), 1, $now), null, 'entity limit cap');
rcCheck(Policy::retryAt(array_replace($retry, ['state'=>'failed']), 3, $now), null, 'uncertain failure not retried');
rcCheck(Policy::retryAt(array_replace($retry, ['state'=>'reconciled']), 3, $now), null, 'review not retried');
rcCheck(Policy::retryAt(array_replace($retry, ['attempts'=>0]), 3, $now), null, 'not claimed not retried');
rcCheck(Policy::permits('processing','retry_wait'), true, 'confirmed pre-publication retry state');
rcCheck(Policy::permits('processing','pending'), false, 'never requeue an uncertain claim');
rcCheck(Policy::permits('retry_wait','processing'), true, 'retry claim');
rcCheck(Policy::permits('retry_wait','cancelled'), true, 'cancel retry');
rcCheck(Policy::permits('retry_wait','published'), false, 'retry cannot skip claim');
rcCheck(Policy::permits('failed','retry_wait'), false, 'cannot automatically retry failed');
rcCheck(Policy::permits('reconciled','retry_wait'), false, 'cannot retry reviewed');

rcCheck(Repository::nativeBaseline(['last_followup_id'=>14]), 14, 'legacy baseline fallback');
rcCheck(Repository::nativeBaseline(['kind'=>'followup','last_native_id'=>0,'last_followup_id'=>17]), 17, 'migration legacy baseline');
rcCheck(Repository::nativeBaseline(['kind'=>'task','last_native_id'=>7,'last_followup_id'=>18]), 7, 'task baseline independent');
rcCheck(Repository::nativeBaseline(['kind'=>'solution','last_native_id'=>2,'last_followup_id'=>18]), 2, 'solution baseline independent');
rcCheck(Access::nativeClass('followup'), 'ITILFollowup', 'followup native class');
rcCheck(Access::nativeClass('task'), 'TicketTask', 'task native class');
rcCheck(Access::nativeClass('solution'), 'ITILSolution', 'solution native class');
rcCheck(Access::nativeClass('approval'), 'TicketValidation', 'approval native class');
rcCheck(Access::nativeClass('task','Change'), 'ChangeTask', 'Change task native class');
rcCheck(Access::nativeClass('approval','Change'), 'ChangeValidation', 'Change approval native class');
rcCheck(Repository::nativeBaseline(['kind'=>'approval','last_native_id'=>29,'last_followup_id'=>99]), 29, 'approval baseline independent');
try {
    Access::nativeClass('User');
    throw new LogicException('Expected invalid native class rejection');
} catch (RuntimeException) {
    rcCheck(true, true, 'arbitrary native class rejected');
}

$ddl = implode("\n", Repository::migrations());
foreach (['itemtype','changes_id','kind','approval_approver_id','native_id','last_native_id','reviewed_native_id','task_duration','change_policy','max_retries','retry_delay','next_attempt_utc','attachments','attachments_summary'] as $column) {
    rcCheck(str_contains($ddl, 'ADD COLUMN IF NOT EXISTS `'.$column.'`'), true, 'additive migration '.$column);
}
rcCheck(preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', $ddl), 0, 'RC schema migration non-destructive');
echo "PASS $count RC core checks\n";
