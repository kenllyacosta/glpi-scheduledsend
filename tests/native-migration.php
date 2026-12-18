<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * Native GLPI/MariaDB integration. Only run inside the dedicated disposable CI DB.
 */
declare(strict_types=1);

use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\Repository;
use GlpiPlugin\Scheduledsend\UtcDatabase;
use GlpiPlugin\Scheduledsend\TimestampMigration;

$root = getenv('GLPI_ANALYSIS_ROOT');
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || $root === false
    || !is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Only the isolated GitHub Actions native database job is allowed.');
}
chdir($root);
require $root . '/vendor/autoload.php';
$GLOBALS['kernel'] = new \Glpi\Kernel\Kernel();
$GLOBALS['kernel']->boot();
global $DB;
if (GLPI_VERSION !== '12.0.3' || $DB->dbdefault !== 'scheduledsend_ci'
    || $DB->dbuser !== 'scheduledsend_ci') {
    throw new RuntimeException('Unexpected native CI database or GLPI version.');
}

require dirname(__DIR__) . '/setup.php';
require dirname(__DIR__) . '/src/Repository.php';
require dirname(__DIR__) . '/src/EntitySettings.php';
require dirname(__DIR__) . '/src/UtcDatabase.php';
require dirname(__DIR__) . '/src/TimestampMigration.php';
require dirname(__DIR__) . '/src/Policy.php';
require dirname(__DIR__) . '/src/ItemRef.php';
require dirname(__DIR__) . '/src/Attachments.php';

function nativeCheck(bool $condition, string $label): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $label);
    }
    echo 'PASS ' . $label . PHP_EOL;
}

function snapshot(string $table, ?array $columns = null): array
{
    global $DB;
    $criteria = ['FROM' => $table, 'ORDER' => $table === EntitySettings::TABLE ? 'entities_id' : 'id'];
    if ($columns !== null) {
        $criteria['SELECT'] = $columns;
    }
    $rows = [];
    foreach ($DB->request($criteria) as $row) {
        $rows[] = $row;
    }
    return $rows;
}

foreach ([Repository::TABLE, Repository::AUDIT, EntitySettings::TABLE] as $table) {
    nativeCheck(!$DB->tableExists($table, false), 'CI database has no prior plugin table ' . $table);
}
foreach (Repository::schema() as $ddl) {
    nativeCheck($DB->doQuery(str_replace('timestamp', 'datetime', $ddl)) === true, 'create historical base table');
}
$historical = new \Migration('1.1.1');
$historical->addField(Repository::TABLE, 'reviewed_utc', 'datetime DEFAULT NULL');
$historical->addField(Repository::TABLE, 'next_attempt_utc', 'datetime DEFAULT NULL');
$historical->executeMigration();
nativeCheck(EntitySettings::install(), 'native entity settings creation');
$legacy = [
    'id' => 1, 'tickets_id' => 8, 'entities_id' => 0, 'users_id' => 2, 'profiles_id' => 4,
    'body' => base64_encode('Synthetic CI fixture only'), 'is_private' => 1, 'state' => 'cancelled',
    'due_utc' => '2026-12-01 12:00:00', 'created_utc' => '2026-12-01 10:00:00',
    'updated_utc' => '2026-12-01 11:00:00',
    'published_utc' => '2026-12-01 11:01:00', 'reviewed_utc' => '2026-12-01 11:02:00',
    'next_attempt_utc' => null, 'ticket_date_mod' => '2026-12-01 10:00:00',
];
nativeCheck($DB->insert(Repository::TABLE, $legacy), 'legacy synthetic row inserted');
nativeCheck($DB->insert(Repository::AUDIT, [
    'messages_id' => 1, 'entities_id' => 0, 'users_id' => 2, 'event' => 'created',
    'at_utc' => '2026-12-01 10:00:00',
]), 'legacy synthetic audit inserted');
nativeCheck($DB->insert(EntitySettings::TABLE, ['entities_id' => 0, 'enabled' => 0]), 'existing entity settings seeded');

nativeCheck($DB->doQuery("SET SESSION time_zone = '-04:00'") === true, 'non-UTC database session');
function zone(): string
{
    global $DB;
    return (string)$DB->doQuery('SELECT @@session.time_zone AS zone')->fetch_assoc()['zone'];
}
nativeCheck($DB->update(Repository::TABLE, ['due_utc' => '2040-01-01 00:00:00'], ['id' => 1]), 'seed unrepresentable historical date');
try {
    Repository::migrate();
    throw new LogicException('Expected range rejection');
} catch (RuntimeException $error) {
    nativeCheck(str_contains($error->getMessage(), 'Unrepresentable UTC value'), 'unsafe historical date rejected');
}
foreach (TimestampMigration::COLUMNS as $table => $columns) {
    foreach ($columns as $column => $nullable) {
        nativeCheck($DB->getField($table, $column, false)['Type'] === 'datetime', 'no partial conversion ' . $column);
    }
}
nativeCheck(zone() === '-04:00', 'timezone restored after failure');
nativeCheck($DB->update(Repository::TABLE, ['due_utc' => $legacy['due_utc']], ['id' => 1]), 'restore valid synthetic date');
$oldFields = array_keys($DB->listFields(Repository::TABLE, false));
$oldRows = UtcDatabase::run(fn() => snapshot(Repository::TABLE, $oldFields));
$oldAudit = UtcDatabase::run(fn() => snapshot(Repository::AUDIT));
$oldSettings = snapshot(EntitySettings::TABLE);
nativeCheck(Repository::migrate(), 'native Migration executes additive fields and keys');
nativeCheck(UtcDatabase::run(fn() => snapshot(Repository::TABLE, $oldFields)) === $oldRows, 'all legacy columns and values unchanged');
nativeCheck(UtcDatabase::run(fn() => snapshot(Repository::AUDIT)) === $oldAudit, 'audit unchanged');
nativeCheck(snapshot(EntitySettings::TABLE) === $oldSettings, 'entity settings unchanged');
$row = snapshot(Repository::TABLE)[0];
nativeCheck($row['itemtype'] === 'Ticket' && (int)$row['changes_id'] === 0, 'legacy typed identity default Ticket/0');
nativeCheck($row['body_format'] === 'text' && $row['schedule_zone'] === 'America/Santo_Domingo', 'legacy body and zone defaults');
nativeCheck($row['kind'] === 'followup' && (int)$row['max_retries'] === 0, 'legacy kind and retry defaults');
foreach (TimestampMigration::COLUMNS as $table => $columns) {
    foreach ($columns as $column => $nullable) {
        $field = $DB->getField($table, $column, false);
        nativeCheck($field['Type'] === 'timestamp' && $field['Null'] === ($nullable ? 'YES' : 'NO')
            && $field['Default'] === null && $field['Extra'] === '', 'exact timestamp definition ' . $column);
    }
}
nativeCheck(zone() === '-04:00', 'original timezone restored after migration');
$incompatible = [];
foreach ($DB->getTzIncompatibleTables(false) as $table) {
    $incompatible[] = $table['TABLE_NAME'];
}
nativeCheck(!array_intersect(array_keys(TimestampMigration::COLUMNS), $incompatible), 'native GLPI detector clears plugin tables');
$repository = new Repository();
nativeCheck($repository->find(1)['due_utc'] === $legacy['due_utc'], 'repository returns UTC, not local time');
nativeCheck(zone() === '-04:00', 'original timezone restored after repository read');
nativeCheck(str_contains(strtolower($DB->getField(Repository::TABLE, 'changes_id', false)['Type']), 'unsigned'),
    'preserved unsigned ID');
foreach (Repository::migrationIndexes() as $name => $columns) {
    nativeCheck(isIndex(Repository::TABLE, $name), 'native index exists: ' . $name);
}
$change = array_replace($legacy, ['id' => 2, 'tickets_id' => 0, 'changes_id' => 8, 'itemtype' => 'Change']);
nativeCheck(UtcDatabase::run(fn() => $DB->insert(Repository::TABLE, $change)), 'typed Change row inserted');
$future = array_replace($legacy, ['id' => 3, 'state' => 'pending',
    'due_utc' => gmdate('Y-m-d H:i:s', time() + 1800)]);
$due = array_replace($legacy, ['id' => 4, 'state' => 'pending',
    'due_utc' => gmdate('Y-m-d H:i:s', time() - 1800)]);
foreach ([$future, $due] as $fixture) {
    nativeCheck(UtcDatabase::run(fn() => $DB->insert(Repository::TABLE, $fixture)), 'UTC fixture inserted');
}
nativeCheck(array_column($repository->due(100), 'id') === [4], 'no early publication under non-UTC session');
nativeCheck($repository->transition($repository->find(4), 'cancelled', [], 2, 'cancelled'), 'native CAS and audit succeed');
nativeCheck($repository->due(100) === [], 'cancelled not due');
nativeCheck(zone() === '-04:00', 'zone restored after transaction and audit');
$history = UtcDatabase::rows(['FROM' => Repository::AUDIT, 'WHERE' => ['messages_id' => 4]]);
nativeCheck(count($history) === 1 && abs(strtotime($history[0]['at_utc'] . ' UTC') - time()) < 15,
    'audit timestamp UTC');
$newDraft = $future;
unset($newDraft['id'], $newDraft['published_utc'], $newDraft['reviewed_utc']);
$newID = $repository->create($newDraft);
$newRow = $repository->find($newID);
nativeCheck($newID > 4 && $newRow['due_utc'] === $future['due_utc']
    && abs(strtotime($newRow['created_utc'] . ' UTC') - time()) < 15, 'native create ID and UTC values');
nativeCheck(zone() === '-04:00', 'zone restored after message creation');
nativeCheck($repository->transition($newRow, 'cancelled', [], 2, 'cancelled'), 'synthetic created draft cancelled');
$oldAudit = UtcDatabase::run(fn() => snapshot(Repository::AUDIT));
$schema = $DB->listFields(Repository::TABLE, false);
$rows = UtcDatabase::run(fn() => snapshot(Repository::TABLE));
nativeCheck(Repository::migrate(), 'native migration idempotent');
nativeCheck(UtcDatabase::run(fn() => snapshot(Repository::TABLE)) === $rows, 'Ticket and Change rows unchanged on reinstall');
nativeCheck($DB->listFields(Repository::TABLE, false) === $schema, 'schema unchanged on reinstall');
nativeCheck(UtcDatabase::run(fn() => snapshot(Repository::AUDIT)) === $oldAudit && snapshot(EntitySettings::TABLE) === $oldSettings,
    'audit and settings unchanged on reinstall');
echo "PASS native GLPI 12.0.3 migration against disposable MariaDB\n";
