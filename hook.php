<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

use GlpiPlugin\Scheduledsend\Repository;
use GlpiPlugin\Scheduledsend\Worker;
use GlpiPlugin\Scheduledsend\Access;
use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\InstallDefaults;
use GlpiPlugin\Scheduledsend\UtcDatabase;

function plugin_scheduledsend_install(): bool
{
    global $DB;

    UtcDatabase::assertCompatible();

    // Classify the installation before creating any plugin table or right.
    // Even a partial historical installation is upgraded conservatively.
    $task = new CronTask();
    $hasScheduledTask = $task->getFromDBbyName(Worker::class, 'scheduledsendpublish');
    $fresh = InstallDefaults::isFresh($hasScheduledTask);
    $privileged = $fresh ? InstallDefaults::privilegedProfiles() : [];

    foreach (Repository::schema() as $sql) {
        if ($DB->doQuery($sql) === false) {
            return false;
        }
    }
    if (!Repository::migrate() || !EntitySettings::install()) {
        return false;
    }
    // Grant native administrative profiles on genuinely fresh installs only.
    // Existing rows (including zero rights) remain intact; missing upgrade-era rows deny by default.
    foreach ($DB->request(['FROM' => 'glpi_profiles', 'SELECT' => ['id']]) as $profile) {
        $where = ['profiles_id' => (int) $profile['id'], 'name' => Access::RIGHT];
        if (!count($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => $where]))) {
            $rights = isset($privileged[(int)$profile['id']]) ? InstallDefaults::allRights() : 0;
            if (!$DB->insert('glpi_profilerights', $where + ['rights' => $rights])) {
                return false;
            }
        }
    }
    ProfileRight::cleanAllPossibleRights();
    if (!$hasScheduledTask) {
        return CronTask::register(Worker::class, 'scheduledsendpublish', 60, [
            'mode' => CronTask::MODE_EXTERNAL,
            'allowmode' => CronTask::MODE_EXTERNAL,
            'state' => $fresh ? CronTask::STATE_WAITING : CronTask::STATE_DISABLE,
            'param' => 20,
            'hourmin' => 0,
            'hourmax' => 24,
        ]);
    }
    return true;
}
function plugin_scheduledsend_uninstall(): bool
{
    // Intentional data retention. Stop cron through native uninstall; manual purge documented.
    ProfileRight::deleteProfileRights([Access::RIGHT]);
    return true;
}
