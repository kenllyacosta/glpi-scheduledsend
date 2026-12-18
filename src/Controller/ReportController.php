<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend\Controller;

use Glpi\Controller\AbstractController;
use GlpiPlugin\Scheduledsend\Access;
use GlpiPlugin\Scheduledsend\I18n;
use GlpiPlugin\Scheduledsend\Portal;
use GlpiPlugin\Scheduledsend\ReportFilter;
use GlpiPlugin\Scheduledsend\ReportLabels;
use GlpiPlugin\Scheduledsend\Reports;
use InvalidArgumentException;
use LengthException;
use Session;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReportController extends AbstractController
{
    #[Route('/report', name: 'scheduledsend_reports', methods: ['GET'])]
    public function __invoke(Request $request): Response
    {
        global $CFG_GLPI;
        Session::checkLoginUser();
        if (!Access::allowed(READ)) {
            return self::problem(403, 'Access denied.');
        }
        try {
            $filters = ReportFilter::parse($request->query->all());
        } catch (InvalidArgumentException) {
            return self::problem(400, 'Invalid filter. Check the values and dates.');
        }
        $viewAll = Reports::canViewAll();
        $auditAllowed = Reports::canAudit();
        if (
            ($filters['scope'] === 'all' && !$viewAll)
            || ($filters['mode'] === 'audit' && !$auditAllowed)
        ) {
            return self::problem(403, 'Access denied.');
        }
        $audit = $filters['mode'] === 'audit';
        try {
            $report = new Reports();
            $rows = $audit ? $report->events($filters) : $report->sends($filters);
            if ($filters['format'] === 'csv') {
                return new Response(Reports::csv($rows, $audit), 200, [
                    'Content-Type' => 'text/csv; charset=UTF-8',
                    'Content-Disposition' => 'attachment; filename="' . ($audit ? 'scheduledsend-audit.csv' : 'scheduledsend-sends.csv') . '"',
                    'X-Content-Type-Options' => 'nosniff',
                    'Cache-Control' => 'no-store, private',
                ]);
            }
            $result = Reports::page($rows, $filters['page']);
            $labels = ReportLabels::all();
            $kindLabels = [
                'followup' => $labels['Follow-up'],
                'task' => $labels['Task'],
                'solution' => $labels['Solution'],
                'approval' => $labels['Approval request'],
            ];
            $stateLabels = array_combine(ReportFilter::STATES, array_map(static fn($state) => $state === 'retry_wait' ? $labels['Waiting for retry'] : I18n::state($state), ReportFilter::STATES));
            if (!$audit) {
                foreach ($result['rows'] as &$row) {
                    $row['reason_text'] = I18n::reason($row['reason']);
                }
                unset($row);
            }
            $url = $CFG_GLPI['root_doc'] . '/plugins/scheduledsend/report';
            $page = $result['page'];
            $links = [
                'previous' => self::url($url, $filters, ['page' => max(1, $page - 1)]),
                'next' => self::url($url, $filters, ['page' => min($result['pages'], $page + 1)]),
                'csv' => self::url($url, $filters, ['format' => 'csv', 'page' => 1]),
                'audit' => self::url($url, $filters, ['mode' => 'audit', 'page' => 1]),
                'sends' => self::url($url, $filters, ['mode' => 'sends', 'page' => 1]),
            ];
            return $this->render('@scheduledsend/reports.html.twig', [
                'labels' => $labels,
                'portal_tabs' => Portal::tabs(Session::getActiveEntity()),
                'active_tab' => 'reports',
                'portal_title' => I18n::t('ScheduledSend'),
                'states' => $stateLabels,
                'kinds' => $kindLabels,
                'filters' => $filters,
                'url' => $url,
                'item_urls' => [
                    'Ticket' => $CFG_GLPI['root_doc'] . '/front/ticket.form.php?id=',
                    'Change' => $CFG_GLPI['root_doc'] . '/front/change.form.php?id=',
                ],
                'links' => $links,
                'allow_all' => $viewAll,
                'allow_audit' => $auditAllowed,
                'audit' => $audit,
                'result' => $result,
                'metrics' => $audit ? null : Reports::metrics($rows),
            ], new Response('', 200, ['Cache-Control' => 'no-store, private']));
        } catch (LengthException) {
            return self::problem(422, 'Selection exceeds the processing limit. Narrow your filters.');
        } catch (\Throwable) {
            return self::problem(500, 'Report could not be generated.');
        }
    }

    private static function url(string $url, array $filters, array $overrides): string
    {
        return $url . '?' . http_build_query($overrides + $filters, '', '&', PHP_QUERY_RFC3986);
    }

    private static function problem(int $status, string $message): Response
    {
        // Never return backend errors, raw SQL, customer data or user-supplied HTML.
        return new Response(ReportLabels::t($message), $status, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
