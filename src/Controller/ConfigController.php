<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend\Controller;

use Entity;
use Glpi\Controller\AbstractController;
use GlpiPlugin\Scheduledsend\EntitySettings;
use GlpiPlugin\Scheduledsend\EntityTab;
use Session;
use Symfony\Component\HttpFoundation\{RedirectResponse, Response};
use Symfony\Component\Routing\Attribute\Route;

final class ConfigController extends AbstractController
{
    #[Route('/config', name: 'scheduledsend_config', methods: ['GET'])]
    public function __invoke(): Response
    {
        global $CFG_GLPI;

        Session::checkLoginUser();
        $entity = Session::getActiveEntity();
        if (!EntitySettings::canManage($entity)) {
            return new Response('Forbidden', 403);
        }

        // Reuse the existing native Entity tab instead of duplicating configuration.
        Session::setActiveTab(Entity::class, EntityTab::class . '$1');
        return new RedirectResponse($CFG_GLPI['root_doc'] . '/front/entity.form.php?id=' . $entity, 303);
    }
}
