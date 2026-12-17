<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * Native GLPI/MariaDB integration. Only run inside the dedicated disposable CI DB.
 */
declare(strict_types=1);

use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\Repository;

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
    nativeCheck($DB->doQuery($ddl) === true, 'create historical base table');
}
nativeCheck(EntitySettings::install(), 'native entity settings creation');
$legacy = [
    'id' => 1, 'tickets_id' => 8, 'entities_id' => 0, 'users_id' => 2, 'profiles_id' => 4,
    'body' => base64_encode('Synthetic CI fixture only'), 'is_private' => 1, 'state' => 'cancelled',
    'due_utc' => '2026-12-01 12:00:00', 'created_utc' => '2026-12-01 10:00:00',
    'updated_utc' => '2026-12-01 11:00:00', 'ticket_date_mod' => '2026-12-01 10:00:00',
];
nativeCheck($DB->insert(Repository::TABLE, $legacy), 'legacy synthetic row inserted');
nativeCheck($DB->insert(Repository::AUDIT, [
    'messages_id' => 1, 'entities_id' => 0, 'users_id' => 2, 'event' => 'created',
    'at_utc' => '2026-12-01 10:00:00',
]), 'legacy synthetic audit inserted');
nativeCheck($DB->insert(EntitySettings::TABLE, ['entities_id' => 0, 'enabled' => 0]), 'existing entity settings seeded');

$oldFields = array_keys($DB->listFields(Repository::TABLE, false));
$oldRows = snapshot(Repository::TABLE, $oldFields);
$oldAudit = snapshot(Repository::AUDIT);
$oldSettings = snapshot(EntitySettings::TABLE);
nativeCheck(Repository::migrate(), 'native Migration executes additive fields and keys');
nativeCheck(snapshot(Repository::TABLE, $oldFields) === $oldRows, 'all legacy columns and values unchanged');
nativeCheck(snapshot(Repository::AUDIT) === $oldAudit, 'audit unchanged');
nativeCheck(snapshot(EntitySettings::TABLE) === $oldSettings, 'entity settings unchanged');
$row = snapshot(Repository::TABLE)[0];
nativeCheck($row['itemtype'] === 'Ticket' && (int)$row['changes_id'] === 0, 'legacy typed identity default Ticket/0');
nativeCheck($row['body_format'] === 'text' && $row['schedule_zone'] === 'America/Santo_Domingo', 'legacy body and zone defaults');
nativeCheck($row['kind'] === 'followup' && (int)$row['max_retries'] === 0, 'legacy kind and retry defaults');
nativeCheck(strtolower($DB->getField(Repository::TABLE, 'reviewed_utc', false)['Type']) === 'datetime',
    'preserved DATETIME rather than TIMESTAMP');
nativeCheck(str_contains(strtolower($DB->getField(Repository::TABLE, 'changes_id', false)['Type']), 'unsigned'),
    'preserved unsigned ID');
foreach (Repository::migrationIndexes() as $name => $columns) {
    nativeCheck(isIndex(Repository::TABLE, $name), 'native index exists: ' . $name);
}
$change = array_replace($legacy, ['id' => 2, 'tickets_id' => 0, 'changes_id' => 8, 'itemtype' => 'Change']);
nativeCheck($DB->insert(Repository::TABLE, $change), 'typed Change row inserted');
$schema = $DB->listFields(Repository::TABLE, false);
$rows = snapshot(Repository::TABLE);
nativeCheck(Repository::migrate(), 'native migration idempotent');
nativeCheck(snapshot(Repository::TABLE) === $rows, 'Ticket and Change rows unchanged on reinstall');
nativeCheck($DB->listFields(Repository::TABLE, false) === $schema, 'schema unchanged on reinstall');
nativeCheck(snapshot(Repository::AUDIT) === $oldAudit && snapshot(EntitySettings::TABLE) === $oldSettings,
    'audit and settings unchanged on reinstall');
echo "PASS native GLPI 12.0.3 migration against disposable MariaDB\n";
