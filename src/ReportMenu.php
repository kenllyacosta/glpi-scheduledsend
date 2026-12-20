<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CommonGLPI;

/** Legacy class retained for compatibility; reports are accessed through Portal. */
final class ReportMenu extends CommonGLPI
{
    public static function canView(): bool
    {
        return false;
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
        return false;
    }
}
