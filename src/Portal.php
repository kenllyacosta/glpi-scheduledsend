<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

/** Shared navigation; controllers still authorize the selected page and every mutation. */
final class Portal
{
    public static function tabs(int $entity): array
    {
        global $CFG_GLPI;
        $root = $CFG_GLPI['root_doc'] . '/plugins/scheduledsend';
        $tabs = [];
        if (EntitySettings::canManage($entity)) {
            $tabs['general'] = ['label' => I18n::t('Configuration'), 'url' => $root . '/config?tab=general', 'icon' => 'ti ti-settings'];
        }
        if (Access::allowed(READ)) {
            $tabs['reports'] = ['label' => I18n::t('Reports'), 'url' => $root . '/report', 'icon' => 'ti ti-chart-bar'];
        }
        if (Recovery::allowed()) {
            $tabs['recovery'] = ['label' => I18n::t('Reconciliation'), 'url' => $root . '/config?tab=recovery', 'icon' => 'ti ti-history'];
        }
        if (Access::admin()) {
            $tabs['diagnostics'] = ['label' => I18n::t('Cron status'), 'url' => $root . '/config?tab=diagnostics', 'icon' => 'ti ti-heartbeat'];
        }
        return $tabs;
    }
}
