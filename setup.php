<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

use GlpiPlugin\Scheduledsend\TicketTab;
use GlpiPlugin\Scheduledsend\ProfileTab;
use GlpiPlugin\Scheduledsend\RecoveryTab;
use GlpiPlugin\Scheduledsend\EntityTab;
use GlpiPlugin\Scheduledsend\ReportMenu;

const PLUGIN_SCHEDULEDSEND_VERSION = '1.1.2-rc.1';
function plugin_init_scheduledsend(): void
{
    global $PLUGIN_HOOKS;
    $PLUGIN_HOOKS['csrf_compliant']['scheduledsend'] = true;
    if (Plugin::isPluginActive('scheduledsend')) {
        $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::CONFIG_PAGE]['scheduledsend'] = 'config';
        Plugin::registerClass(TicketTab::class, ['addtabon' => [Ticket::class, Change::class]]);
        Plugin::registerClass(ProfileTab::class, ['addtabon' => [Profile::class]]);
        Plugin::registerClass(RecoveryTab::class, ['addtabon' => [Ticket::class, Change::class]]);
        Plugin::registerClass(EntityTab::class, ['addtabon' => [Entity::class]]);
        $PLUGIN_HOOKS[\Glpi\Plugin\Hooks::MENU_TOADD]['scheduledsend'] = ['plugins' => ReportMenu::class];
    }
}
function plugin_version_scheduledsend(): array
{
    return [
        'name' => 'ScheduledSend', 'version' => PLUGIN_SCHEDULEDSEND_VERSION,
        'author' => 'ASOTECH', 'license' => 'GPL-3.0-or-later',
        'homepage' => 'https://github.com/kenllyacosta/glpi-scheduledsend',
        'requirements' => ['glpi' => ['min' => '12.0.3', 'max' => '12.0.4'], 'php' => ['min' => '8.3']],
    ];
}
function plugin_scheduledsend_check_prerequisites(): bool
{
    return version_compare(PHP_VERSION, '8.3', '>=') && GLPI_VERSION === '12.0.3';
}
function plugin_scheduledsend_check_config($verbose = false): bool
{
    return true;
}
