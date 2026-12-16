<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

use GlpiPlugin\Scheduledsend\Repository;
use GlpiPlugin\Scheduledsend\Worker;
use GlpiPlugin\Scheduledsend\Access;
use GlpiPlugin\Scheduledsend\EntitySettings;

function plugin_scheduledsend_install(): bool
{
    global $DB;
    foreach (array_merge(Repository::schema(), Repository::migrations()) as $sql) {
        if ($DB->doQuery($sql) === false) {
            return false;
        }
    }
    if (!EntitySettings::install()) {
        return false;
    }
    // Preserve pre-existing grants on repeated installation; grant nobody by default.
    foreach ($DB->request(['FROM' => 'glpi_profiles', 'SELECT' => ['id']]) as $profile) {
        $where = ['profiles_id' => (int) $profile['id'], 'name' => Access::RIGHT];
        if (!count($DB->request(['FROM' => 'glpi_profilerights', 'WHERE' => $where]))) {
            if (!$DB->insert('glpi_profilerights', $where + ['rights' => 0])) {
                return false;
            }
        }
    }
    ProfileRight::cleanAllPossibleRights();
    $task = new CronTask();
    if (!$task->getFromDBbyName(Worker::class, 'scheduledsendpublish')) {
        return CronTask::register(Worker::class, 'scheduledsendpublish', 60, [
            'mode' => CronTask::MODE_EXTERNAL, 'allowmode' => CronTask::MODE_EXTERNAL,
            'state' => CronTask::STATE_DISABLE, 'param' => 20,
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
