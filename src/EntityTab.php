<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CommonDBTM;
use CommonGLPI;
use Entity;
use Glpi\Application\View\TemplateRenderer;

final class EntityTab extends CommonDBTM
{
    public static string $rightname = Access::RIGHT;
    public static function canView(): bool
    {
        return Access::admin() && Access::allowed(READ | EntitySettings::MANAGE);
    }
    public static function getTypeName($nb = 0)
    {
        return I18n::t('Scheduled sends');
    }
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return $item instanceof Entity && !$withtemplate && EntitySettings::canManage($item->getID())
            ? self::createTabEntry(self::getTypeName(), 0, null, 'ti ti-clock') : '';
    }
    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Entity || $withtemplate || !EntitySettings::canManage($item->getID())) {
            return false;
        }
        global $CFG_GLPI;
        TemplateRenderer::getInstance()->display('@scheduledsend/entity_settings.html.twig', [
            'entity_id' => (int)$item->getID(),
            'settings' => EntitySettings::forEntity($item->getID()),
            'token' => Forms::token(),
            'action_url' => $CFG_GLPI['root_doc'] . '/plugins/scheduledsend/settings',
            'labels' => ReleaseLabels::settings(),
        ]);
        return true;
    }
}
