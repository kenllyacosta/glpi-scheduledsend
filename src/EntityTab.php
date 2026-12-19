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
        TemplateRenderer::getInstance()->display('@scheduledsend/entity_settings.html.twig', self::settingsContext((int)$item->getID()));
        return true;
    }

    public static function settingsContext(int $entityId, bool $portal = false): array
    {
        global $CFG_GLPI;
        if (!EntitySettings::canManage($entityId)) {
            throw new \RuntimeException('Forbidden');
        }
        return [
            'entity_id' => $entityId,
            'settings' => EntitySettings::forEntity($entityId),
            'token' => Forms::token(),
            'action_url' => $CFG_GLPI['root_doc'] . '/plugins/scheduledsend/settings',
            'labels' => ReleaseLabels::settings(),
            'portal' => $portal,
        ];
    }
}
