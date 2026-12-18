<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * Inspect a real native installation on an isolated CI-only database.
 */
declare(strict_types=1);

$root = getenv('GLPI_ANALYSIS_ROOT');
if (PHP_SAPI !== 'cli' || getenv('GITHUB_ACTIONS') !== 'true' || $root === false
    || !is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Only the isolated native fresh-install CI job is permitted.');
}
chdir($root);
require $root . '/vendor/autoload.php';
$GLOBALS['kernel'] = new \Glpi\Kernel\Kernel();
$GLOBALS['kernel']->boot();
global $DB;
if (GLPI_VERSION !== '12.0.3' || $DB->dbdefault !== 'scheduledsend_fresh_ci'
    || $DB->dbuser !== 'scheduledsend_fresh_ci') {
    throw new RuntimeException('Wrong native GLPI or test database identity.');
}

function freshCheck(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException('FAIL ' . $message);
    }
    echo 'PASS ' . $message . PHP_EOL;
}

freshCheck(\Plugin::isPluginActive('scheduledsend'), 'plugin active after native CLI installation');
require_once $root . '/plugins/scheduledsend/setup.php';
$registered = iterator_to_array($DB->request([
    'FROM' => 'glpi_plugins', 'WHERE' => ['directory' => 'scheduledsend'],
]));
freshCheck(count($registered) === 1, 'plugin registered once by native installer');
freshCheck(array_values($registered)[0]['version'] === PLUGIN_SCHEDULEDSEND_VERSION, 'exact package version');
foreach (['glpi_plugin_scheduledsend_messages', 'glpi_plugin_scheduledsend_events',
          'glpi_plugin_scheduledsend_entitysettings'] as $table) {
    freshCheck($DB->tableExists($table, false), 'fresh native table ' . $table);
    freshCheck(count($DB->request(['FROM' => $table])) === 0, 'empty table ' . $table);
}

$privileged = array_map('intval', \Profile::getSuperAdminProfilesId());
$authorized = 0;
$ordinary = 0;
foreach ($DB->request(['FROM' => 'glpi_profiles', 'SELECT' => ['id']]) as $profile) {
    $id = (int)$profile['id'];
    $native = iterator_to_array($DB->request([
        'FROM' => 'glpi_profilerights', 'WHERE' => ['profiles_id' => $id, 'name' => 'config'],
    ]));
    $config = (int)(array_values($native)[0]['rights'] ?? 0);
    $expected = in_array($id, $privileged, true) && ($config & UPDATE) === UPDATE ? 15375 : 0;
    $rows = iterator_to_array($DB->request([
        'FROM' => 'glpi_profilerights',
        'WHERE' => ['profiles_id' => $id, 'name' => 'plugin_scheduledsend'],
    ]));
    freshCheck(count($rows) === 1 && (int)array_values($rows)[0]['rights'] === $expected, 'native profile defaults ' . $id);
    $authorized += (int)($expected !== 0);
    $ordinary += (int)($expected === 0);
}
freshCheck($authorized > 0 && $ordinary > 0, 'positive and denied profile defaults tested');
$tasks = iterator_to_array($DB->request([
    'FROM' => 'glpi_crontasks', 'WHERE' => ['name' => 'scheduledsendpublish'],
]));
freshCheck(count($tasks) === 1, 'exactly one native automatic action');
$task = array_values($tasks)[0];
freshCheck((int)$task['mode'] === \CronTask::MODE_EXTERNAL && (int)$task['state'] === \CronTask::STATE_WAITING, 'scheduled CLI mode');
freshCheck((int)$task['frequency'] === 60 && (int)$task['param'] === 20, 'frequency 60, batch 20');
freshCheck((int)$task['hourmin'] === 0 && (int)$task['hourmax'] === 24, 'full native execution window');

foreach (\GlpiPlugin\Scheduledsend\TimestampMigration::COLUMNS as $table => $columns) {
    foreach ($columns as $column => $nullable) {
        $field = $DB->getField($table, $column, false);
        freshCheck($field['Type'] === 'timestamp' && $field['Null'] === ($nullable ? 'YES' : 'NO')
            && $field['Default'] === null && $field['Extra'] === '', 'fresh timestamp ' . $column);
    }
}
