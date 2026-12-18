<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') { exit; }
require __DIR__.'/../src/Policy.php';
require __DIR__.'/fixtures/RichText.php';
require __DIR__.'/../src/Content.php';
require __DIR__.'/../src/Repository.php';
require __DIR__.'/../src/Forms.php';
use GlpiPlugin\Scheduledsend\Policy;
use GlpiPlugin\Scheduledsend\Forms;
use GlpiPlugin\Scheduledsend\Content;
use GlpiPlugin\Scheduledsend\Repository;

$count = 0;
function check(mixed $actual, mixed $expected, string $name): void {
    global $count;
    if ($actual !== $expected) { throw new RuntimeException($name . ' failed: ' . var_export($actual, true)); }
    ++$count;
    echo "PASS $name\n";
}
function rejects(callable $fn, string $name): void {
    try { $fn(); } catch (InvalidArgumentException) { check(true, true, $name); return; }
    throw new RuntimeException("Expected rejection: $name");
}
$now = new DateTimeImmutable('2026-12-18 14:00:00', new DateTimeZone(Policy::ZONE));
check(Policy::due('hour', $now), '2026-12-18 19:00:00', 'in one hour UTC');
check(Policy::due('tomorrow', $now), '2026-12-19 12:00:00', 'tomorrow 8am UTC');
check(Policy::due('workday', $now), '2026-12-21 12:00:00', 'Friday to Monday');
check(Policy::due('2026-12-18T14:01', $now), '2026-12-18 18:01:00', 'custom UTC');
check(Policy::local('2026-12-18 18:01:00'), '2026-12-18 14:01:00', 'local conversion');
foreach (['2026-12-18T14:00','2026-12-17T14:00','2027-02-30T15:00','2028-01-01T15:00','2026-12-18T25:00','not date','2026-12-18T14:01Z'] as $v) { rejects(fn() => Policy::due($v, $now), 'reject '.$v); }
check(Policy::text("  café\r\nhola  "), "café\nhola", 'normalize text');
check(Policy::html("<script>alert(1)</script>\n&"), "&lt;script&gt;alert(1)&lt;/script&gt;<br>\n&amp;", 'encode HTML');
foreach (['', '   ', str_repeat('a',32001), "\xff", "a\0b"] as $n => $v) { rejects(fn() => Policy::text($v), 'reject body '.$n); }
$states = ['pending','processing','published','cancelled','failed','suspended','reconciled','retry_wait'];
$valid = ['pending:pending','pending:processing','pending:cancelled','processing:published','processing:failed','processing:suspended','processing:reconciled','processing:retry_wait','processing:cancelled','retry_wait:processing','retry_wait:cancelled','retry_wait:suspended','failed:reconciled','suspended:cancelled'];
foreach ($states as $a) { foreach ($states as $b) { check(Policy::permits($a,$b), in_array("$a:$b",$valid,true), "state $a->$b"); } }
check(Forms::e('"<>&'), '&quot;&lt;&gt;&amp;', 'escape output');
check(Forms::positive('42'), 42, 'positive id');
foreach (['0','-1','1 OR 1=1',[],null] as $n => $v) { rejects(fn()=>Forms::positive($v), 'reject ID '.$n); }
$_SESSION=[]; $_POST=[];
check(Forms::verify(), false, 'CSRF missing');
$_POST['ss_token'] = Forms::token();
check(Forms::verify(), true, 'CSRF valid');
$_POST['ss_token'] = str_repeat('x',64);
check(Forms::verify(), false, 'CSRF incorrect');
$_POST['ss_token'] = [];
check(Forms::verify(), false, 'CSRF array');
$nyNow = new DateTimeImmutable('2027-01-01T00:00:00Z');
check(Policy::due('2027-01-03T12:00', $nyNow, 'America/New_York'), '2027-01-03 17:00:00', 'NY local to UTC');
check(Policy::local('2027-01-03 17:00:00', 'America/New_York'), '2027-01-03 12:00:00', 'UTC to NY');
rejects(fn() => Policy::due('2027-03-14T02:30', $nyNow, 'America/New_York'), 'DST spring gap');
rejects(fn() => Policy::due('2027-11-07T01:30', $nyNow, 'America/New_York'), 'DST ambiguous local time');
rejects(fn() => Policy::zone('+04:00'), 'IANA identifier required');
check(Content::editorValue(['body' => base64_encode('<b>text</b>')]), '&lt;b&gt;text&lt;/b&gt;', 'legacy plain text retains literal markup');
check(Content::sanitize('<p><strong>Bold</strong><em>Italic</em><u>Under</u></p>'), '<p><strong>Bold</strong><em>Italic</em><u>Under</u></p>', 'rich semantic formatting');
check(str_contains(Content::sanitize('<p><span style="text-decoration: underline;">texto</span></p>'), '<u>texto</u>'), true, 'editor CSS underline preserved semantically');
check(Content::sanitize('<p onclick="evil()">Hola</p>'), '<p>Hola</p>', 'event attributes stripped');
check(Content::sanitize('<a href="javascript:alert(1)">Click</a>'), '<a>Click</a>', 'script link stripped');
check(Content::sanitize('<a href="https://example.org/">Link</a>'), '<a href="https://example.org/" rel="noopener noreferrer">Link</a>', 'safe link');
check(Content::sanitize('<a href="http://user@example.org/">Unsafe</a>'), '<a>Unsafe</a>', 'credential-bearing link stripped');
check(str_contains(Content::sanitize('<table><tr><td colspan="2">X</td></tr></table>'), '<td colspan="2">X</td>'), true, 'table structure');
foreach (['<p>&nbsp;</p>', '<img src="https://example.org/pixel.png">', '<p>Hi<script>alert(1)</script></p>', '<p>Hi<iframe src="https://example.org/"></iframe></p>'] as $index => $value) {
    rejects(fn()=>Content::sanitize($value), 'reject rich text '.$index);
}
check(Content::editorValue(['body_format'=>'html','body'=>base64_encode('<p><b>Hola</b></p>')]), '<p><b>Hola</b></p>', 'HTML survives stored payload');
rejects(fn() => Policy::due('2038-01-20T12:00', new DateTimeImmutable('2038-01-01', new DateTimeZone('UTC')), 'UTC'), 'timestamp upper bound');
$ddl = implode("\n", Repository::migrationFields());
check(str_contains($ddl, "DEFAULT 'text'"), true, 'legacy default');
check(str_contains($ddl, "DEFAULT 'America/Santo_Domingo'"), true, 'legacy time zone');
check(preg_match('/\b(DROP|DELETE|TRUNCATE)\b/i', $ddl), 0, 'migration no destructive DDL');
check(Policy::permits('processing', 'pending'), false, 'no uncertain requeue');
check(Policy::permits('reconciled', 'pending'), false, 'no reconciled requeue');
echo "PASS $count checks\n";
