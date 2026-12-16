<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CommonGLPI;

/** Native menu specification; the controller repeats all access checks. */
final class ReportMenu extends CommonGLPI
{
    public static function canView(): bool
    {
        return Access::allowed(READ);
    }

    public static function getTypeName($nb = 0)
    {
        return ReportLabels::t('ScheduledSend reports');
    }

    public static function getIcon()
    {
        return 'ti ti-chart-bar';
    }

    public static function getMenuContent()
    {
        if (!self::canView()) {
            return false;
        }
        $page = '/plugins/scheduledsend/report';
        return [
            'title' => self::getMenuName(),
            'page' => $page,
            'icon' => self::getIcon(),
            'links' => ['search' => $page],
        ];
    }
}
