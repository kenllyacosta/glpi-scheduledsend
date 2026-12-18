<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

/**
 * Fresh install defaults and upgrade isolation, using the actual plugin hook
 * and schema methods. Run in a separate PHP process, without booting GLPI.
 */
declare(strict_types=1);

use GlpiPlugin\Scheduledsend\Access;
use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\InstallDefaults;
use GlpiPlugin\Scheduledsend\Repository;
use GlpiPlugin\Scheduledsend\Worker;

const READ = 1;
const UPDATE = 2;
const CREATE = 4;
const DELETE = 8;

// The native integration job exercises the actual DDL and session preflight.
final class InstallUtcDatabase
{
    public static function assertCompatible(): void {}
}
final class InstallTimestampMigration
{
    public static function migrate(): bool { return true; }
}
class_alias(InstallUtcDatabase::class, \GlpiPlugin\Scheduledsend\UtcDatabase::class);
class_alias(InstallTimestampMigration::class, \GlpiPlugin\Scheduledsend\TimestampMigration::class);

final class InstallDatabase
{
    public array $tables = [];
    public array $fields = [];
    public array $indexes = [];
    public bool $failMigration = false;
    public array $profiles = [
        ['id' => 4, 'name' => 'Primary administrator', 'interface' => 'central'],
        ['id' => 42, 'name' => 'Ops Root', 'interface' => 'central'],
        ['id' => 9, 'name' => 'Super-Admin', 'interface' => 'central'],
        ['id' => 7, 'name' => 'Profile operator', 'interface' => 'central'],
        ['id' => 8, 'name' => 'Config operator', 'interface' => 'central'],
        ['id' => 2, 'name' => 'Requester', 'interface' => 'helpdesk'],
        ['id' => 3, 'name' => 'Technician', 'interface' => 'central'],
    ];
    public array $rights = [];
    public ?array $task = null;
    public array $events = [];
    public ?string $failTable = null;
    public ?int $failUserProfile = null;
    public bool $failCron = false;

    public function __construct()
    {
        foreach ([4, 42, 9, 7, 8, 2, 3] as $id) {
            $this->rights[] = ['profiles_id' => $id, 'name' => 'profile',
                'rights' => in_array($id, [4, 42, 7, 2], true) ? READ | UPDATE : READ];
            $this->rights[] = ['profiles_id' => $id, 'name' => 'config',
                'rights' => in_array($id, [4, 42, 9, 8, 2], true) ? READ | UPDATE : READ];
        }
    }

    public function tableExists(string $table, bool $usecache = true): bool
    {
        $this->events[] = ['exists', $table, $usecache];
        return isset($this->tables[$table]);
    }

    public function fieldExists(string $table, string $field, bool $usecache = true): bool
    {
        return isset($this->fields[$table][$field]);
    }

    public function request(array $criteria): array
    {
        $this->events[] = ['select', $criteria];
        $rows = match ($criteria['FROM']) {
            'glpi_profiles' => $this->profiles,
            'glpi_profilerights' => $this->rights,
            default => throw new RuntimeException('Unexpected SELECT'),
        };
        $rows = array_values(array_filter($rows, static function (array $row) use ($criteria): bool {
            foreach (($criteria['WHERE'] ?? []) as $column => $value) {
                if (is_array($value) ? !in_array($row[$column], $value, true) : $row[$column] !== $value) {
                    return false;
                }
            }
            return true;
        }));
        return isset($criteria['LIMIT']) ? array_slice($rows, 0, $criteria['LIMIT']) : $rows;
    }

    public function doQuery(string $sql): bool
    {
        if (!preg_match('/^(CREATE TABLE IF NOT EXISTS|ALTER TABLE) `([a-z_]+)`/i', $sql, $match)) {
            throw new RuntimeException('Unexpected DDL');
        }
        $this->events[] = ['ddl', $match[2]];
        if ($match[2] === $this->failTable) {
            return false;
        }
        if ($match[1] === 'CREATE TABLE IF NOT EXISTS') {
            $this->tables[$match[2]] = true;
        } elseif (!isset($this->tables[$match[2]])) {
            throw new RuntimeException('ALTER before CREATE');
        }
        return true;
    }

    public function insert(string $table, array $row): bool
    {
        $this->events[] = ['insert', $table, $row];
        if ($table !== 'glpi_profilerights' || $row['name'] !== Access::RIGHT) {
            throw new RuntimeException('Unexpected insert');
        }
        if ($this->request(['FROM' => $table, 'WHERE' => [
            'profiles_id' => $row['profiles_id'], 'name' => $row['name'],
        ]])) {
            throw new RuntimeException('Cannot overwrite an existing right');
        }
        if ($row['profiles_id'] === $this->failUserProfile) {
            return false;
        }
        $this->rights[] = $row;
        return true;
    }
}

// Model the native Migration contract; the real class is exercised in the
// separate native migration integration test against a disposable database.
function isIndex(string $table, string $name): bool
{
    global $DB;
    return isset($DB->indexes[$table][$name]);
}

final class Migration
{
    private array $fields = [];
    private array $indexes = [];

    public function __construct(string $version)
    {
        if ($version !== PLUGIN_SCHEDULEDSEND_VERSION) {
            throw new RuntimeException('Unexpected migration version');
        }
    }

    public function addField(string $table, string $field, string $definition): bool
    {
        global $DB;
        if (!$DB->tableExists($table, false)) {
            throw new RuntimeException('Missing table');
        }
        if ($DB->fieldExists($table, $field, false)) {
            return false;
        }
        $this->fields[$table][$field] = $definition;
        return true;
    }

    public function addKey(string $table, array $columns, string $name): void
    {
        if (!isIndex($table, $name)) {
            $this->indexes[$table][$name] = $columns;
        }
    }

    public function executeMigration(): void
    {
        global $DB;
        if ($DB->failMigration) {
            return;
        }
        foreach ($this->fields as $table => $fields) {
            foreach ($fields as $field => $definition) {
                $DB->events[] = ['native-add-field', $field];
                $DB->fields[$table][$field] = $definition;
            }
        }
        foreach ($this->indexes as $table => $indexes) {
            foreach ($indexes as $name => $columns) {
                $DB->events[] = ['native-add-key', $name];
                $DB->indexes[$table][$name] = $columns;
            }
        }
    }
}

final class Profile
{
    public static function getSuperAdminProfilesId(): array
    {
        global $DB;
        $DB->events[] = ['native-super-admins'];
        // Model GLPI 12.0.3's central interface + native profile UPDATE rule.
        $ids = [];
        foreach ($DB->profiles as $profile) {
            foreach ($DB->rights as $right) {
                if ($profile['interface'] === 'central' && $right['profiles_id'] === $profile['id']
                    && $right['name'] === 'profile' && ($right['rights'] & UPDATE) === UPDATE) {
                    $ids[] = $profile['id'];
                }
            }
        }
        return $ids;
    }
}

final class ProfileRight
{
    public static function cleanAllPossibleRights(): void
    {
        global $DB;
        $DB->events[] = ['rights-cache'];
    }
}

final class CronTask
{
    public const STATE_DISABLE = 0;
    public const STATE_WAITING = 1;
    public const MODE_EXTERNAL = 2;

    public function getFromDBbyName(string $itemtype, string $name): bool
    {
        global $DB;
        $DB->events[] = ['task-exists', $itemtype, $name];
        return $DB->task !== null && $DB->task['itemtype'] === $itemtype && $DB->task['name'] === $name;
    }

    public static function register(string $itemtype, string $name, int $frequency, array $options = []): bool
    {
        global $DB;
        $DB->events[] = ['register'];
        if ($DB->task !== null) {
            throw new RuntimeException('Cannot overwrite an existing cron task');
        }
        if ($DB->failCron) {
            return false;
        }
        $DB->task = ['itemtype' => $itemtype, 'name' => $name, 'frequency' => $frequency] + $options;
        return true;
    }
}

require_once __DIR__ . '/../src/Repository.php';
require_once __DIR__ . '/../src/Access.php';
require_once __DIR__ . '/../src/Reports.php';
require_once __DIR__ . '/../src/EntitySettings.php';
require_once __DIR__ . '/../src/InstallDefaults.php';
require_once __DIR__ . '/../hook.php';
require_once __DIR__ . '/../setup.php';

$checks = 0;
function checkInstall(bool $ok, string $description): void
{
    global $checks;
    if (!$ok) {
        fwrite(STDERR, "FAIL $description\n");
        exit(1);
    }
    $checks++;
    echo "PASS $description\n";
}

function pluginRights(InstallDatabase $db): array
{
    $result = [];
    foreach ($db->rights as $row) {
        if ($row['name'] === Access::RIGHT) {
            $result[$row['profiles_id']] = $row['rights'];
        }
    }
    ksort($result);
    return $result;
}

function recorded(InstallDatabase $db, string $event): array
{
    return array_values(array_filter($db->events, static fn(array $row): bool => $row[0] === $event));
}

function taskDefaults(int $state): array
{
    return [
        'itemtype' => Worker::class,
        'name' => 'scheduledsendpublish',
        'frequency' => 60,
        'mode' => CronTask::MODE_EXTERNAL,
        'allowmode' => CronTask::MODE_EXTERNAL,
        'state' => $state,
        'param' => 20,
        'hourmin' => 0,
        'hourmax' => 24,
    ];
}

const FULL_RIGHTS = 15375;
const ALL_ZERO = [2 => 0, 3 => 0, 4 => 0, 7 => 0, 8 => 0, 9 => 0, 42 => 0];

checkInstall(plugin_version_scheduledsend()['version'] === PLUGIN_SCHEDULEDSEND_VERSION, 'release version');
checkInstall(InstallDefaults::allRights() === FULL_RIGHTS, 'all eight rights');
$DB = new InstallDatabase();
$nativeRights = $DB->rights;
checkInstall(plugin_scheduledsend_install(), 'fresh install');
checkInstall($DB->fields[Repository::TABLE] === Repository::migrationFields(), 'exact additive native field definitions');
checkInstall($DB->indexes[Repository::TABLE] === Repository::migrationIndexes(), 'exact native indexes');
checkInstall(pluginRights($DB) === array_replace(ALL_ZERO, [4 => FULL_RIGHTS, 42 => FULL_RIGHTS]),
    'only central native administrators with both native UPDATE rights are granted all plugin rights');
checkInstall($DB->task === taskDefaults(CronTask::STATE_WAITING), 'fresh cron enabled with CLI and exact defaults');
checkInstall(array_slice($DB->rights, 0, count($nativeRights)) === $nativeRights, 'native rights untouched');
$eventKinds = array_column($DB->events, 0);
checkInstall(array_search('native-super-admins', $eventKinds, true) < array_search('ddl', $eventKinds, true),
    'privilege scope determined before DDL');
checkInstall(count(recorded($DB, 'native-super-admins')) === 1, 'native admin lookup exactly once');
checkInstall(count(recorded($DB, 'register')) === 1, 'task registered once');

// An administrator explicitly set to zero must remain zero, and an operator's
// explicitly assigned rights must not be reset. New profiles deny by default.
foreach ($DB->rights as &$right) {
    if ($right['name'] === Access::RIGHT && $right['profiles_id'] === 4) {
        $right['rights'] = 0;
    }
    if ($right['name'] === Access::RIGHT && $right['profiles_id'] === 3) {
        $right['rights'] = READ | CREATE;
    }
}
unset($right);
$DB->profiles[] = ['id' => 99, 'name' => 'New Admin', 'interface' => 'central'];
$DB->rights[] = ['profiles_id' => 99, 'name' => 'profile', 'rights' => UPDATE];
$DB->rights[] = ['profiles_id' => 99, 'name' => 'config', 'rights' => UPDATE];
$DB->task = array_replace($DB->task, ['state' => CronTask::STATE_DISABLE, 'frequency' => 123, 'param' => 8, 'hourmin' => 2]);
$originalRights = pluginRights($DB);
$originalTask = $DB->task;
$DB->events = [];
checkInstall(plugin_scheduledsend_install(), 'upgrade/reinstall');
checkInstall(!recorded($DB, 'native-add-field') && !recorded($DB, 'native-add-key'), 'native migration is a no-op after installation');
checkInstall(pluginRights($DB) === $originalRights + [99 => 0], 'historical and zero rights preserved; new rights default zero');
checkInstall($DB->task === $originalTask, 'intentionally disabled custom task unchanged');
checkInstall(!recorded($DB, 'register') && !recorded($DB, 'native-super-admins'), 'existing cron and permissions not reinitialized');

foreach ([Repository::TABLE, Repository::AUDIT, EntitySettings::TABLE] as $table) {
    $DB = new InstallDatabase();
    $DB->tables[$table] = true;
    checkInstall(plugin_scheduledsend_install(), "partial install with existing $table");
    checkInstall(pluginRights($DB) === ALL_ZERO, "no grants when $table already exists");
    checkInstall($DB->task === taskDefaults(CronTask::STATE_DISABLE), "missing historical task defaults disabled ($table)");
}
$DB = new InstallDatabase();
$DB->rights[] = ['profiles_id' => 4, 'name' => Access::RIGHT, 'rights' => 0];
checkInstall(plugin_scheduledsend_install() && pluginRights($DB) === ALL_ZERO,
    'an existing zero right alone proves historical installation');
checkInstall($DB->task === taskDefaults(CronTask::STATE_DISABLE), 'partial installation with rights only disables missing task');

$DB = new InstallDatabase();
$DB->task = array_replace(taskDefaults(CronTask::STATE_WAITING), ['frequency' => 987, 'hourmax' => 5]);
$originalTask = $DB->task;
checkInstall(plugin_scheduledsend_install() && pluginRights($DB) === ALL_ZERO,
    'an existing task alone proves historical installation');
checkInstall($DB->task === $originalTask && !recorded($DB, 'register'), 'existing enabled task remains untouched');

$DB = new InstallDatabase();
$DB->failTable = Repository::AUDIT;
checkInstall(!plugin_scheduledsend_install() && pluginRights($DB) === [] && $DB->task === null,
    'DDL failure creates no grants or task');
checkInstall(isset($DB->tables[Repository::TABLE]), 'DDL failure can leave partial schema');
$DB->failTable = null;
checkInstall(plugin_scheduledsend_install() && pluginRights($DB) === ALL_ZERO
    && $DB->task === taskDefaults(CronTask::STATE_DISABLE), 'retry of partial DDL fail is conservative');

$DB = new InstallDatabase();
$DB->failMigration = true;
checkInstall(!plugin_scheduledsend_install() && pluginRights($DB) === [] && $DB->task === null,
    'missing migrated fields fail closed before grants/task');
$DB->failMigration = false;
checkInstall(plugin_scheduledsend_install() && pluginRights($DB) === ALL_ZERO
    && $DB->task === taskDefaults(CronTask::STATE_DISABLE), 'partial native migration retry stays conservative');

$DB = new InstallDatabase();
$DB->failTable = EntitySettings::TABLE;
checkInstall(!plugin_scheduledsend_install() && pluginRights($DB) === [] && $DB->task === null,
    'settings DDL failure prevents grants/task');

$DB = new InstallDatabase();
$DB->failUserProfile = 42;
checkInstall(!plugin_scheduledsend_install() && pluginRights($DB) === [4 => FULL_RIGHTS] && $DB->task === null,
    'profile insertion failure stops installer before registering task');
$DB->failUserProfile = null;
checkInstall(plugin_scheduledsend_install()
    && pluginRights($DB) === array_replace(ALL_ZERO, [4 => FULL_RIGHTS])
    && $DB->task === taskDefaults(CronTask::STATE_DISABLE), 'retry preserves partial grants without extending privileges');

$DB = new InstallDatabase();
$DB->failCron = true;
checkInstall(!plugin_scheduledsend_install() && $DB->task === null, 'cron registration failure is returned');
$originalRights = pluginRights($DB);
$DB->failCron = false;
checkInstall(plugin_scheduledsend_install() && pluginRights($DB) === $originalRights
    && $DB->task === taskDefaults(CronTask::STATE_DISABLE), 'retry after cron registration failure stays conservative');

$DB = new InstallDatabase();
$DB->rights = array_map(static function (array $right): array {
    if ($right['name'] === 'profile') {
        $right['rights'] = READ;
    }
    return $right;
}, $DB->rights);
checkInstall(plugin_scheduledsend_install() && pluginRights($DB) === ALL_ZERO,
    'no eligible native administrators means no automatic rights');
echo "PASS $checks fresh-install/upgrade checks\n";
