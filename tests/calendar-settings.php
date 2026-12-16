<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') { exit; }

require_once __DIR__.'/../src/Policy.php';
require_once __DIR__.'/../src/CalendarSchedule.php';
require_once __DIR__.'/../src/EntitySettings.php';

use GlpiPlugin\Scheduledsend\{CalendarSchedule, EntitySettings};

function expect(mixed $actual, mixed $expected, string $label): void
{
    if ($actual !== $expected) { throw new RuntimeException('FAIL '.$label); }
    echo 'PASS '.$label.PHP_EOL;
}
function invalid(callable $action, string $label): void
{
    try { $action(); } catch (InvalidArgumentException) { echo 'PASS '.$label.PHP_EOL; return; }
    throw new RuntimeException('FAIL '.$label);
}

$week = static fn(int $day): ?string => $day >= 1 && $day <= 5 ? '08:30:00' : null;
$working = static fn(int $day, string $time): bool => $day >= 1 && $day <= 5 && $time === '08:30:00';
$now = new DateTimeImmutable('2026-12-18 14:00:00', new DateTimeZone('America/Santo_Domingo'));
expect(CalendarSchedule::nextOpening($now, static fn($day) => false, $week, $working), '2026-12-21 12:30:00', 'calendar Friday to Monday');
expect(CalendarSchedule::nextOpening($now, static fn($day) => $day->format('Y-m-d') === '2026-12-21', $week, $working), '2026-12-22 12:30:00', 'calendar skips holiday');
invalid(fn()=>CalendarSchedule::nextOpening($now, static fn($day)=>true, $week, $working, 4), 'calendar bounded no opening');
invalid(fn()=>CalendarSchedule::nextOpening($now, static fn($day)=>false, $week, static fn($d,$t)=>false, 4), 'calendar rejects outside segment');
$settings = EntitySettings::defaults();
expect($settings['attachments_enabled'], false, 'attachments opt-in');
expect($settings['change_policy'], 'suspend', 'default conservative policy');
$input = ['enabled'=>'1','attachments_enabled'=>'0','retry_limit'=>'2','retry_delay'=>'600','calendar_id'=>'0','max_pending_days'=>'365','change_policy'=>'cancel'];
expect(EntitySettings::normalize($input)['retry_limit'], 2, 'settings valid limit');
foreach (['retry_limit'=>'4','retry_delay'=>'1','calendar_id'=>'-1','max_pending_days'=>'0','change_policy'=>'unknown','attachments_enabled'=>'2'] as $key=>$bad) {
    invalid(fn()=>EntitySettings::normalize(array_replace($input,[$key=>$bad])), 'invalid setting '.$key);
}
echo "PASS settings and calendar checks\n";
