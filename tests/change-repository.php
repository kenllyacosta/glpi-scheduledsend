<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

/** Isolated repository/identity contracts. No SQL or native GLPI operations. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

require_once __DIR__ . '/../src/ItemRef.php';
require_once __DIR__ . '/../src/Repository.php';
require_once __DIR__ . '/../src/Policy.php';
require_once __DIR__ . '/../src/Recovery.php';

use GlpiPlugin\Scheduledsend\ItemRef;
use GlpiPlugin\Scheduledsend\Repository;
use GlpiPlugin\Scheduledsend\Recovery;

// A real UTC scope is exercised against MariaDB in tests/native-migration.php.
final class TestUtcDatabase
{
    public static function run(callable $callback): mixed { return $callback(); }
    public static function rows(array $criteria): array
    {
        global $DB;
        return $DB->request($criteria);
    }
}
class_alias(TestUtcDatabase::class, \GlpiPlugin\Scheduledsend\UtcDatabase::class);

final class ParentTestDatabase
{
    public array $queries = [];
    public array $rows = [];
    public array $updates = [];
    public array $audits = [];
    public int $affected = 0;
    public function request(array $criteria): array
    {
        $this->queries[] = $criteria;
        if ($criteria['FROM'] === Repository::TABLE) {
            return array_values(array_filter($this->rows, static function (array $row) use ($criteria): bool {
                foreach ($criteria['WHERE'] as $key => $value) {
                    if (is_array($value) ? !in_array($row[$key], $value, true) : $row[$key] !== $value) {
                        return false;
                    }
                }
                return true;
            }));
        }
        $baseline = match ($criteria['FROM']) {
            'glpi_itilfollowups' => $criteria['WHERE']['itemtype'] === 'Ticket' ? 100 : 200,
            'glpi_itilsolutions' => $criteria['WHERE']['itemtype'] === 'Ticket' ? 110 : 210,
            'glpi_tickettasks' => 120,
            'glpi_changetasks' => 220,
            'glpi_ticketvalidations' => 130,
            'glpi_changevalidations' => 230,
            default => throw new RuntimeException('Unexpected native table'),
        };
        return [['id' => $baseline]];
    }
    public function update(string $table, array $fields, array $where): bool
    {
        if ($table !== Repository::TABLE) {
            throw new RuntimeException('Unexpected update table');
        }
        $this->updates[] = [$fields, $where];
        $this->affected = 0;
        foreach ($this->rows as &$row) {
            foreach ($where as $key => $value) {
                if ($row[$key] !== $value) {
                    continue 2;
                }
            }
            $row = array_replace($row, $fields);
            ++$this->affected;
        }
        return true;
    }
    public function getAffectedRows(): int
    {
        return $this->affected;
    }
    public function insert(string $table, array $data): bool
    {
        if ($table === Repository::AUDIT) {
            $this->audits[] = $data;
            return true;
        }
        throw new RuntimeException('Unexpected insert');
    }
    public function doQuery(string $query): never
    {
        $this->queries[] = $query;
        // Record the exact lock SQL but never pretend a database lock was acquired.
        throw new LogicException('Lock SQL captured');
    }
}

$count = 0;
function parentCheck(mixed $actual, mixed $expected, string $name): void
{
    global $count;
    if ($actual !== $expected) {
        throw new RuntimeException($name . ': expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
    ++$count;
    echo "PASS $name\n";
}

$DB = new ParentTestDatabase();
$repository = new Repository();
$ticket = ItemRef::of('Ticket', 8);
$change = ItemRef::of('Change', 8);
parentCheck($ticket->storage(), ['itemtype'=>'Ticket','tickets_id'=>8,'changes_id'=>0], 'legacy ticket identity');
parentCheck($change->storage(), ['itemtype'=>'Change','tickets_id'=>0,'changes_id'=>8], 'Change identity');
parentCheck(ItemRef::fromRow(['tickets_id'=>'8'])->storage(), $ticket->storage(), 'legacy rows require no data rewrite');
foreach ([
    ['itemtype'=>'Ticket','tickets_id'=>8,'changes_id'=>8],
    ['itemtype'=>'Change','tickets_id'=>8,'changes_id'=>8],
    ['itemtype'=>'Change','tickets_id'=>0,'changes_id'=>0],
    ['itemtype'=>'Problem','tickets_id'=>8,'changes_id'=>0],
    ['itemtype'=>'Ticket','tickets_id'=>0,'changes_id'=>8],
    ['itemtype'=>['Ticket'],'tickets_id'=>8,'changes_id'=>0],
] as $n => $bad) {
    try {
        ItemRef::fromRow($bad);
    } catch (RuntimeException|InvalidArgumentException) {
        parentCheck(true, true, 'invalid parent identity denied ' . $n);
        continue;
    }
    throw new RuntimeException('Invalid parent identity accepted: ' . $n);
}

foreach ([
    'followup' => [100,200,'glpi_itilfollowups','glpi_itilfollowups'],
    'solution' => [110,210,'glpi_itilsolutions','glpi_itilsolutions'],
    'task' => [120,220,'glpi_tickettasks','glpi_changetasks'],
    'approval' => [130,230,'glpi_ticketvalidations','glpi_changevalidations'],
] as $kind => [$legacyId,$changeId,$legacyTable,$changeTable]) {
    parentCheck($repository->lastNative(8, $kind), $legacyId, $kind . ' ticket baseline');
    parentCheck(end($DB->queries)['FROM'], $legacyTable, $kind . ' ticket table');
    parentCheck(end($DB->queries)['WHERE'], $ticket->nativeWhere($kind), $kind . ' ticket criteria');
    parentCheck($repository->lastNative(8, $kind, 'Change'), $changeId, $kind . ' Change baseline');
    parentCheck(end($DB->queries)['FROM'], $changeTable, $kind . ' Change table');
    parentCheck(end($DB->queries)['WHERE'], $change->nativeWhere($kind), $kind . ' Change criteria');
    parentCheck(Recovery::matchesNativeParent($change, $kind, $change->nativeWhere($kind)), true, $kind . ' recovery accepts exact Change parent');
    parentCheck(Recovery::matchesNativeParent($change, $kind, $ticket->nativeWhere($kind)), false, $kind . ' recovery rejects same-number ticket parent');
    parentCheck(Recovery::matchesNativeParent($ticket, $kind, $change->nativeWhere($kind)), false, $kind . ' recovery rejects same-number Change parent');
    parentCheck(Recovery::matchesNativeParent(ItemRef::of('Change', 9), $kind, $change->nativeWhere($kind)), false, $kind . ' recovery rejects different Change parent');
}
parentCheck($repository->lastFollowup(8), 100, 'legacy followup baseline');
parentCheck($repository->lastFollowup(8, 'Change'), 200, 'Change followup baseline');

foreach (['Ticket'=>'glpi_tickets','Change'=>'glpi_changes'] as $type => $table) {
    try {
        $repository->lockTicket(8, $type);
        throw new RuntimeException('Unexpected lock result');
    } catch (LogicException $error) {
        parentCheck(end($DB->queries), 'SELECT id FROM ' . $table . ' WHERE id = 8 FOR UPDATE', $type . ' row lock is scoped');
    }
}

$defaults = [
    'entities_id'=>4,'users_id'=>5,'state'=>'processing','revision'=>1,'kind'=>'followup',
    'last_followup_id'=>100,
];
$DB->rows = [
    $ticket->storage() + ['id'=>1] + $defaults,
    $change->storage() + ['id'=>2] + $defaults,
    $change->storage() + ['id'=>3,'entities_id'=>9] + $defaults,
    $change->storage() + ['id'=>4,'users_id'=>9] + $defaults,
];
parentCheck(array_column(iterator_to_array((function () use ($repository) {
    yield from $repository->interrupted(8, 4);
})()), 'id'), [1], 'ticket recovery never sees Changes');
parentCheck(array_column(iterator_to_array((function () use ($repository) {
    yield from $repository->interrupted(8, 4, 'Change');
})()), 'id'), [2,4], 'Change recovery never sees ticket or external entity');
parentCheck(array_column(iterator_to_array((function () use ($repository) {
    yield from $repository->listOwn(8, 4, 5, 0, 'Change');
})()), 'id'), [2], 'Change own list isolated by actor, entity and type');
parentCheck(array_column(iterator_to_array((function () use ($repository) {
    yield from $repository->listOwn(8, 4, 5);
})()), 'id'), [1], 'ticket own list never sees Change');
foreach (['itemtype'=>'Ticket','tickets_id'=>8,'changes_id'=>9] as $field => $value) {
    parentCheck($repository->transitionInTransaction($DB->rows[1], 'suspended', [$field=>$value], 0, 'suspended'), false, $field . ' immutable even through internal transition');
}
parentCheck(count($DB->updates), 0, 'forged identity never writes');
$forged = array_replace($DB->rows[1], $ticket->storage());
parentCheck($repository->transitionInTransaction($forged, 'suspended', [], 0, 'suspended'), false, 'CAS rejects same-number ticket identity on Change row');
parentCheck(count($DB->audits), 0, 'identity CAS mismatch writes no audit');
parentCheck($repository->transitionInTransaction($DB->rows[1], 'suspended', [], 0, 'suspended'), true, 'legitimate Change transition');
parentCheck($DB->rows[1]['state'], 'suspended', 'Change state changed');
parentCheck($DB->rows[0]['state'], 'processing', 'same-number ticket state unchanged');
parentCheck(count($DB->audits), 1, 'one legitimate audit');

$fields = Repository::migrationFields();
$ddl = implode("\n", $fields);
parentCheck($fields['itemtype'] === "varchar(16) NOT NULL DEFAULT 'Ticket'", true, 'itemtype defaults to Ticket without rewriting legacy rows');
parentCheck($fields['changes_id'] === 'int unsigned NOT NULL DEFAULT 0' , true, 'Change ID defaults to zero on legacy rows');
parentCheck(preg_match('/\b(DROP|UPDATE|DELETE|TRUNCATE)\b/i', $ddl), 0, 'no destructive migration or backfill');
echo "PASS $count ticket/Change repository contract checks\n";
