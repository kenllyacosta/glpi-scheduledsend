<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend\Controller;

use Glpi\Controller\AbstractController;
use GlpiPlugin\Scheduledsend\{CronHealth, EntityTab, I18n, Portal, Recovery};
use Session;
use Symfony\Component\HttpFoundation\{RedirectResponse, Request, Response};
use Symfony\Component\Routing\Attribute\Route;

final class ConfigController extends AbstractController
{
    #[Route('/config', name: 'scheduledsend_config', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        Session::checkLoginUser();
        $entity = Session::getActiveEntity();
        $tabs = Portal::tabs($entity);
        if ($tabs === []) {
            return new Response('Forbidden', 403);
        }
        $tab = $request->query->get('tab', array_key_first($tabs));
        if (!is_string($tab) || !isset($tabs[$tab])) {
            return new Response('Forbidden', 403);
        }
        if ($tab === 'reports') {
            return new RedirectResponse($tabs[$tab]['url'], 303);
        }
        $context = match ($tab) {
            'general' => EntityTab::settingsContext($entity, true),
            'recovery' => Recovery::overviewContext(),
            'diagnostics' => CronHealth::context(),
            default => null,
        };
        if ($context === null) {
            return new Response('Forbidden', 403);
        }
        return $this->render('@scheduledsend/portal.html.twig', [
            'portal_title' => I18n::t('ScheduledSend'),
            'portal_tabs' => $tabs,
            'active_tab' => $tab,
            'panel' => $context,
        ], new Response('', 200, ['Cache-Control' => 'no-store, private']));
    }
}
