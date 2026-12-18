<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend\Controller;

use Glpi\Controller\AbstractController;
use GlpiPlugin\Scheduledsend\{EntitySettings, Forms, ReleaseLabels};
use Symfony\Component\HttpFoundation\{Request, Response, RedirectResponse};
use Symfony\Component\Routing\Attribute\Route;
use Session;

final class SettingsController extends AbstractController
{
    #[Route('/settings', name: 'scheduledsend_settings', methods: ['POST'])]
    public function __invoke(Request $request): Response
    {
        global $CFG_GLPI;
        Session::checkLoginUser();
        $entity = filter_var($_POST['entity_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if (!$request->isMethod('POST') || !Forms::verify() || $entity === false || !EntitySettings::canManage($entity)) {
            return new Response('Forbidden', 403);
        }
        try {
            // Only these fields are used by normalize(); unchecked checkboxes are explicit false.
            EntitySettings::save($entity, $_POST + ['enabled' => '0', 'attachments_enabled' => '0']);
            Session::addMessageAfterRedirect(ReleaseLabels::get('Settings saved.'));
        } catch (\Throwable) {
            Session::addMessageAfterRedirect(ReleaseLabels::get('Settings rejected. Check values and permissions.'), false, ERROR);
        }
        if (($_POST['return_to'] ?? null) === 'portal' && $entity === Session::getActiveEntity()) {
            return new RedirectResponse($CFG_GLPI['root_doc'] . '/plugins/scheduledsend/config?tab=general', 303);
        }
        return new RedirectResponse($CFG_GLPI['root_doc'] . '/front/entity.form.php?id=' . $entity, 303);
    }
}
