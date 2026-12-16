<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
/** Isolated contract tests. Run separately: php tests/reports-rc.php. Never load in GLPI. */
namespace GlpiPlugin\Scheduledsend {
    final class Access
    {
        public static bool $read = true;
        public static bool $admin = false;
        public static int $extra = 0;
        public static bool $private = false;
        public static bool $approval = false;

        public static function allowed(int $rights): bool
        {
            return self::$read && ((READ | self::$extra) & $rights) === $rights;
        }
        public static function admin(): bool { return self::$admin; }
        public static function user(): int { return 7; }
        public static function canReadRow(array $row, ?object $ticket = null): bool
        {
            return $row['kind'] === 'approval'
                ? self::$approval && $ticket !== null && !(bool)$row['is_private']
                : !(bool)$row['is_private'] || self::$private;
        }
        public static function ticket(int $id, int $right): object
        {
            if ($id === 13 || $right !== READ) {
                throw new \RuntimeException('Denied.');
            }
            return (object)['fields' => ['entities_id' => $id === 14 ? 2 : 0]];
        }
    }
    final class Repository
    {
        public const TABLE = 'messages';
        public const AUDIT = 'events';
    }
}
namespace {
    use GlpiPlugin\Scheduledsend\Access;
    use GlpiPlugin\Scheduledsend\ReportFilter;
    use GlpiPlugin\Scheduledsend\Reports;

    const READ = 1;
    final class Session
    {
        public static function haveAccessToEntity(int $entity): bool
        {
            return $entity === 0;
        }
    }

    final class ReportFixtureDb
    {
        public function __construct(private array $messages, private array $events) {}
        public function request(array $query): iterable
        {
            if (in_array('body', $query['SELECT'], true) || in_array('*', $query['SELECT'], true)) {
                throw new \LogicException('Metadata-only SELECT contract broken.');
            }
            $data = $query['FROM'] === 'messages' ? $this->messages : $this->events;
            usort($data, static fn ($a, $b) => $b['id'] <=> $a['id']);
            $data = array_values(array_filter($data, fn ($row) => $this->matches($query['WHERE'], $row)));
            foreach (array_slice($data, 0, $query['LIMIT']) as $row) {
                yield array_intersect_key($row, array_flip($query['SELECT']));
            }
        }
        private function matches(array $where, array $row): bool
        {
            foreach ($where as $key => $value) {
                if (is_int($key)) {
                    if (!$this->matches($value, $row)) { return false; }
                    continue;
                }
                $actual = $row[$key] ?? null;
                if (is_array($value)) {
                    if (count($value) === 2 && in_array($value[0], ['<','<=','>='], true)) {
                        $matched = match ($value[0]) {
                            '<' => $actual < $value[1],
                            '<=' => $actual <= $value[1],
                            '>=' => $actual >= $value[1],
                        };
                    } else {
                        $matched = in_array($actual, $value, true);
                    }
                    if (!$matched) { return false; }
                } elseif ($actual !== $value) {
                    return false;
                }
            }
            return true;
        }
    }

    require_once dirname(__DIR__).'/src/ReportFilter.php';
    require_once dirname(__DIR__).'/src/Reports.php';

    $checks = 0;
    function check($result, string $description): void
    {
        global $checks;
        if (!$result) { throw new RuntimeException('FAIL: '.$description); }
        ++$checks;
        echo 'PASS '.$description.PHP_EOL;
    }
    function rejects(callable $operation, string $exception, string $description): void
    {
        try {
            $operation();
        } catch (Throwable $e) {
            check($e instanceof $exception, $description);
            return;
        }
        check(false, $description);
    }
    $now = new DateTimeImmutable('2026-12-15T00:00:00Z');
    $base = [
        'id'=>1, 'tickets_id'=>11, 'users_id'=>7, 'entities_id'=>0,
        'kind'=>'followup', 'state'=>'published', 'is_private'=>0,
        'created_utc'=>'2026-12-14 00:00:00', 'due_utc'=>'2026-12-14 12:00:00',
        'updated_utc'=>'2026-12-14 12:02:00', 'published_utc'=>'2026-12-14 12:02:00',
        'next_attempt_utc'=>null, 'attempts'=>1, 'native_id'=>null, 'followup_id'=>55,
        'reason'=>'', 'body'=>'DO_NOT_EXPORT_CONFIDENTIAL_BODY',
    ];
    $merge = static fn ($data) => $data + $base;
    $DB = new ReportFixtureDb([
        $base,
        $merge(['id'=>2, 'tickets_id'=>13]), // unreadable ticket
        $merge(['id'=>3, 'tickets_id'=>14]), // moved ticket/entity mismatch
        $merge(['id'=>4, 'entities_id'=>2]), // entity outside active scope
        $merge(['id'=>5, 'is_private'=>1]), // private denied
        $merge(['id'=>6, 'kind'=>'task', 'users_id'=>9]), // foreign author
        $merge(['id'=>7, 'kind'=>'solution', 'state'=>'failed', 'published_utc'=>null]),
        $merge(['id'=>8, 'kind'=>'followup', 'state'=>'retry_wait', 'published_utc'=>null]),
    ], [
        ['id'=>11, 'messages_id'=>1, 'entities_id'=>0, 'users_id'=>0, 'event'=>'published', 'at_utc'=>'2026-12-14 12:02:00'],
        ['id'=>12, 'messages_id'=>1, 'entities_id'=>2, 'users_id'=>0, 'event'=>'published', 'at_utc'=>'2026-12-14 12:02:00'],
        ['id'=>13, 'messages_id'=>2, 'entities_id'=>0, 'users_id'=>7, 'event'=>'created', 'at_utc'=>'2026-12-14 12:02:00'],
        ['id'=>14, 'messages_id'=>6, 'entities_id'=>0, 'users_id'=>9, 'event'=>'created', 'at_utc'=>'2026-12-14 12:02:00'],
        ['id'=>15, 'messages_id'=>999, 'entities_id'=>0, 'users_id'=>7, 'event'=>'created', 'at_utc'=>'2026-12-14 12:02:00'],
    ]);
    $_SESSION['glpiactiveentities'] = ['0', 2, 'invalid'];
    check(Reports::activeEntities() === [0], 'active entity root included, unauthorized excluded');
    $filters = ReportFilter::parse([], $now);
    check($filters['from'] === '2026-11-16' && $filters['to'] === '2026-12-15', '30 day UTC default');
    check(ReportFilter::parse(['entity'=>'0'], $now)['entity'] === 0, 'root entity filter accepted');
    foreach ([
        ['state'=>'bad'], ['kind'=>'bad'], ['from'=>'2026-02-30'], ['from'=>'2024-01-01'],
        ['from'=>'2026-12-16'], ['ticket'=>['1']], ['author'=>'1 OR 1=1'],
        ['scope'=>'unknown'], ['format'=>'html<script>'], ['entity'=>'-1'],
        ['page'=>'0'], ['sort'=>'inject'], ['mode'=>['audit']],
    ] as $bad) {
        rejects(static fn() => ReportFilter::parse($bad, $now), InvalidArgumentException::class,
            'reject malformed '.key($bad));
    }

    $reports = new Reports();
    $own = $reports->sends($filters);
    check(array_column($own, 'id') === [8,7,1], 'own scope respects ticket ACL, entity and privacy');
    check($own[2]['native_id'] === 55 && !isset($own[2]['body']), 'legacy native reference and metadata-only normalization');
    $all = ReportFilter::parse(['scope'=>'all'], $now);
    rejects(static fn() => $reports->sends($all), RuntimeException::class, 'unauthorized all denied');
    Access::$extra = Reports::VIEW_ALL;
    rejects(static fn() => $reports->sends($all), RuntimeException::class, 'explicit permission without admin denied');
    Access::$admin = true;
    $visible = $reports->sends($all);
    check(array_column($visible, 'id') === [8,7,6,1], 'all authorized metadata cross-owner when explicitly allowed');
    check($reports->sends(ReportFilter::parse(['author'=>'9'], $now)) === [], 'author filter cannot override own scope');
    check($reports->sends(ReportFilter::parse(['entity'=>'2'], $now)) === [], 'entity filter cannot override active scope');
    Access::$private = true;
    check(array_column($reports->sends($all), 'id') === [8,7,6,5,1], 'private authorized visible only with native private permission');
    Access::$private = false;
    check(array_column($reports->sends(ReportFilter::parse(['sort'=>'oldest'], $now)), 'id') === [1,7,8], 'oldest sorting');
    check(array_column($reports->sends(ReportFilter::parse(['state'=>'retry_wait'], $now)), 'id') === [8], 'retry state filter');

    $metrics = Reports::metrics($own);
    check($metrics['total'] === 3 && $metrics['states']['retry_wait'] === 1, 'metrics include authorized retry state and no unauthorized sends');
    check($metrics['late'] === 1 && $metrics['average_delay'] === 120.0, 'late and average delay computed in UTC');
    check($metrics['success_rate'] === 50.0, 'defined success denominator excludes pending and retry wait');
    check(Reports::page(array_fill(0, 30, ['id'=>1]), 999)['page'] === 2, 'pagination clamped to authorized rows');

    $audit = ReportFilter::parse(['scope'=>'all','mode'=>'audit'], $now);
    rejects(static fn() => $reports->events($audit), RuntimeException::class, 'audit explicit bit required');
    Access::$extra |= Reports::AUDIT;
    $events = $reports->events($audit);
    check(array_column($events, 'id') === [14,11], 'audit discards entity mismatch, orphan, unreadable-ticket event');
    $ownAudit = ReportFilter::parse(['mode'=>'audit'], $now);
    check(array_column($reports->events($ownAudit), 'id') === [11], 'audit own scope cannot leak foreign authors');
    Access::$read = false;
    rejects(static fn() => $reports->sends($filters), RuntimeException::class, 'base read permission required');
    Access::$read = true;

    foreach (['=1+1', '+cmd', '-1', '@formula', '＝cmd', '＋cmd', '－cmd', '＠cmd', '   =cmd', "\t=cmd", "\r=cmd", "\xc2\xa0=cmd", "\xe2\x80\x8b=cmd"] as $formula) {
        check(str_starts_with(Reports::csvCell($formula), "'"), 'CSV formula prefix neutralized');
    }
    check(Reports::csvCell('2026-12-14') === '2026-12-14', 'normal data preserved');
    $csvInput = $own;
    $csvInput[0]['reason'] = '=cmd()';
    $csvInput[0]['body'] = 'DO_NOT_EXPORT_CONFIDENTIAL_BODY';
    $csv = Reports::csv($csvInput, false);
    check(str_contains($csv, "'=cmd()") && !str_contains($csv, 'DO_NOT_EXPORT'), 'CSV whitelists columns and neutralizes formulas');
    check(str_contains(Reports::csv($events, true), 'messages_id'), 'audit CSV contract');
    $DB = new ReportFixtureDb([
        $merge(['id'=>20, 'kind'=>'approval']),
        $merge(['id'=>21, 'kind'=>'approval', 'is_private'=>1]),
        $merge(['id'=>22, 'kind'=>'approval', 'tickets_id'=>13]),
        $merge(['id'=>23, 'kind'=>'approval', 'tickets_id'=>14]),
        $merge(['id'=>24, 'kind'=>'followup']),
    ], []);
    $approvalFilter = ReportFilter::parse(['kind'=>'approval'], $now);
    check($reports->sends($approvalFilter) === [], 'approval report denies rows without current native creation right');
    Access::$approval = true;
    check(array_column($reports->sends($approvalFilter), 'id') === [20], 'approval filter respects current ticket ACL and denies private/cross-entity rows');
    echo "PASS $checks independent report tests\n";
}
