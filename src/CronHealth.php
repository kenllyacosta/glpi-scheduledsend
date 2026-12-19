<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

use CronTask;
use Glpi\Application\View\TemplateRenderer;

final class CronHealth
{
    public static function render(): void
    {
        $context = self::context();
        if ($context !== null) {
            TemplateRenderer::getInstance()->display('@scheduledsend/cron_health.html.twig', $context);
        }
    }

    public static function context(): ?array
    {
        if (!Access::admin()) {
            return null;
        }
        $task = new CronTask();
        $registered = $task->getFromDBbyName(Worker::class, 'scheduledsendpublish');
        $fields = $registered ? $task->fields : [];
        $state = match ((int)($fields['state'] ?? -1)) {
            CronTask::STATE_WAITING => 'Scheduled',
            CronTask::STATE_RUNNING => 'Running',
            default => 'Disabled',
        };
        $last = $fields['lastrun'] ?? null;
        $frequency = (int)($fields['frequency'] ?? 0);
        $stale = !$last || strtotime((string)$last) < time() - max(180, 3 * $frequency);
        return [
            'registered' => (bool)$registered,
            'title' => I18n::t('Cron status'),
            'unknown' => I18n::t('Not registered'),
            'state' => I18n::t($state),
            'healthy' => $registered && $state === 'Scheduled' && !$stale,
            'stale' => $registered && $state === 'Scheduled' && $stale,
            'stale_label' => I18n::t('No recent execution'),
            'metadata' => [
                I18n::t('Mode') => (int)($fields['mode'] ?? 0) === CronTask::MODE_EXTERNAL ? 'CLI' : 'GLPI',
                I18n::t('Last run') => $last ?: '—',
                I18n::t('Next run') => $fields['next_run'] ?? '—',
                I18n::t('Frequency (seconds)') => $frequency,
            ],
        ];
    }
}
