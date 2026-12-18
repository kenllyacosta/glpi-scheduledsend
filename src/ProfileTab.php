<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CommonGLPI;
use CommonDBTM;
use Profile;
use Glpi\Application\View\TemplateRenderer;

final class ProfileTab extends CommonDBTM
{
    public static string $rightname = 'profile';

    public static function canView(): bool
    {
        return Access::admin();
    }

    public static function getTypeName($nb = 0)
    {
        return I18n::t('Scheduled sends');
    }

    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        return $item instanceof Profile
            && !$withtemplate
            && Access::admin()
            && $item->can($item->getID(), UPDATE)
            ? self::createTabEntry(self::getTypeName(), 0, null, 'ti ti-clock')
            : '';
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!$item instanceof Profile || !Access::admin() || !$item->can($item->getID(), UPDATE) || $withtemplate) {
            return false;
        }
        $rights = Access::rights($item->getID());
        $entries = [];
        foreach (
            [
            READ => 'Read own sends',
            CREATE => 'Schedule sends',
            UPDATE => 'Edit and reschedule own sends',
            DELETE => 'Cancel own sends',
            Access::RECOVER => 'Reconcile interrupted sends',
            Reports::VIEW_ALL => 'View authorized sends of other authors',
            Reports::AUDIT => 'View audit and export',
            EntitySettings::MANAGE => 'Manage entity settings',
            ] as $bit => $label
        ) {
            $group = match ($bit) {
                Reports::VIEW_ALL, Reports::AUDIT => 'Reports',
                Access::RECOVER, EntitySettings::MANAGE => 'Administration',
                default => 'Publication',
            };
            $entries[I18n::t($group)][] = ['bit' => $bit, 'label' => ReleaseLabels::get($label), 'checked' => (bool)($rights & $bit)];
        }
        TemplateRenderer::getInstance()->display('@scheduledsend/profile_settings.html.twig', [
            'central' => $item->fields['interface'] === 'central',
            'groups' => $entries,
            'portal_tabs' => Portal::tabs(\Session::getActiveEntity()),
            'profile_id' => (int)$item->getID(),
            'action_url' => Forms::url(),
            'token' => Forms::token(),
            'title' => I18n::t('ScheduledSend permissions'),
            'not_central' => I18n::t('Only central-interface profiles are supported.'),
            'save' => I18n::t('Save permissions'),
        ]);
        return true;
    }
}
