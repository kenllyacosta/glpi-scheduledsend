<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CommonDBTM;
use CommonGLPI;
use Glpi\Application\View\TemplateRenderer;
use Ticket;
use Change;

final class RecoveryTab extends CommonDBTM
{
    public static string $rightname = Access::RIGHT;
    public static function canView(): bool
    {
        return Recovery::allowed();
    }
    public static function getTypeName($nb = 0)
    {
        return I18n::t('Reconciliation');
    }
    public function getTabNameForItem(CommonGLPI $item, $withtemplate = 0)
    {
        if (!($item instanceof Ticket || $item instanceof Change) || $withtemplate) {
            return '';
        }
        try {
            $ref = ItemRef::fromItem($item);
            Recovery::ticket($ref->id, $ref->type);
        } catch (\Throwable) {
            return '';
        }
        return self::createTabEntry(I18n::t('Reconciliation'), 0, null, 'ti ti-clipboard-check');
    }

    public static function displayTabContentForItem(CommonGLPI $item, $tabnum = 1, $withtemplate = 0)
    {
        if (!($item instanceof Ticket || $item instanceof Change) || $withtemplate) {
            return false;
        }
        try {
            $ref = ItemRef::fromItem($item);
            $ticket = Recovery::ticket($ref->id, $ref->type);
        } catch (\Throwable) {
            return false;
        }
        CronHealth::render();
        $rows = [];
        foreach ((new Repository())->interrupted($ref->id, (int)$ticket->fields['entities_id'], $ref->type) as $row) {
            if (!Access::canReadRow($row, $ticket)) {
                continue;
            }
            // Only render explicitly authorized metadata, never retained body/attachments.
            $rows[] = [
                'id' => (int)$row['id'], 'revision' => (int)$row['revision'],
                'state' => $row['state'], 'state_text' => I18n::state($row['state']),
                'kind_text' => I18n::t(match ($row['kind'] ?? 'followup') {
                    'task' => 'Task',
                    'solution' => 'Solution',
                    'approval' => 'Approval request',
                    default => 'Follow-up',
                }),
                'author' => (int)$row['users_id'], 'attempts' => (int)$row['attempts'],
                'updated' => $row['updated_utc'], 'reason' => I18n::reason($row['reason']),
                'reviewed_by' => $row['reviewed_by'], 'reviewed_utc' => $row['reviewed_utc'],
                'reference' => $row['reviewed_native_id'] ?? $row['reviewed_followup_id'],
                'can_reference' => true,
            ];
        }
        $keys = ['Interrupted sends','Publication cannot be retried automatically.','Author ID','Attempts','Last update (UTC)','Reason','Reviewed by','Native item ID','Review outcome','Publication not confirmed','Publication found','I have reviewed the item and notifications and understand this will never retry the send.','Review and close without retry','No interrupted sends'];
        TemplateRenderer::getInstance()->display('@scheduledsend/recovery_tab.html.twig', [
            'rows' => $rows, 'labels' => array_combine($keys, array_map([I18n::class,'t'], $keys)),
            'action_url' => Forms::url(), 'token' => Forms::token($ref), 'ticket' => $ref->id, 'itemtype' => $ref->type,
        ]);
        return true;
    }
}
