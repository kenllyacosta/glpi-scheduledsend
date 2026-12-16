<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use Profile;

/** Fresh-install defaults only; historical grants and the native task are never reset. */
final class InstallDefaults
{
    public static function isFresh(bool $hasScheduledTask): bool
    {
        global $DB;
        return !$hasScheduledTask
            && !$DB->tableExists(Repository::TABLE, false)
            && !$DB->tableExists(Repository::AUDIT, false)
            && !$DB->tableExists(EntitySettings::TABLE, false)
            && count($DB->request([
                'FROM' => 'glpi_profilerights',
                'SELECT' => ['profiles_id'],
                'WHERE' => ['name' => Access::RIGHT],
                'LIMIT' => 1,
            ])) === 0;
    }

    /** Match GLPI's native super-admin definition and the additional Access::admin() config right. */
    public static function privilegedProfiles(): array
    {
        global $DB;
        $native = array_values(array_unique(array_map('intval', Profile::getSuperAdminProfilesId())));
        if ($native === []) {
            return [];
        }

        $privileged = [];
        $configRights = $DB->request([
            'FROM' => 'glpi_profilerights',
            'SELECT' => ['profiles_id', 'rights'],
            'WHERE' => [
                'profiles_id' => $native,
                'name' => 'config',
            ],
        ]);
        foreach ($configRights as $row) {
            $id = (int)$row['profiles_id'];
            if ($id > 0 && in_array($id, $native, true) && ((int)$row['rights'] & UPDATE) === UPDATE) {
                $privileged[$id] = true;
            }
        }

        return $privileged;
    }

    public static function allRights(): int
    {
        return READ | CREATE | UPDATE | DELETE | Access::RECOVER
            | Reports::VIEW_ALL | Reports::AUDIT | EntitySettings::MANAGE;
    }
}
