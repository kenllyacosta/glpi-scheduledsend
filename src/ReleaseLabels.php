<?php

/** SPDX-License-Identifier: GPL-3.0-or-later */

namespace GlpiPlugin\Scheduledsend;

/** New administrative labels, separate from the existing ticket UI catalog. */
final class ReleaseLabels
{
    private const LABELS = [
        'View authorized sends of other authors' => ['Consultar envíos autorizados de otros autores', 'Consulter les envois autorisés d’autres auteurs'],
        'View audit and export' => ['Consultar y exportar auditoría', 'Consulter et exporter les audits'],
        'Manage entity settings' => ['Administrar configuración por entidad', 'Gérer les paramètres par entité'],
        'Entity scheduling policy' => ['Política de programación por entidad', 'Politique de planification par entité'],
        'Enable scheduled sends' => ['Habilitar envíos programados', 'Activer les envois programmés'],
        'Enable public attachments (local scanner required)' => ['Habilitar adjuntos públicos (requiere escáner local)', 'Activer les pièces jointes publiques (analyseur local requis)'],
        'Maximum safe retries' => ['Máximo de reintentos seguros', 'Nombre maximal de tentatives sûres'],
        'Retry interval (seconds)' => ['Intervalo de reintento (segundos)', 'Intervalle de nouvelle tentative (secondes)'],
        'Maximum pending days' => ['Máximo de días pendientes', 'Nombre maximal de jours en attente'],
        'GLPI calendar ID (0 = none)' => ['ID de calendario GLPI (0 = ninguno)', 'ID du calendrier GLPI (0 = aucun)'],
        'Default policy when ticket changes' => ['Política predeterminada ante cambios en el ticket', 'Politique par défaut lors de modifications du ticket'],
        'Suspend' => ['Suspender', 'Suspendre'],
        'Cancel' => ['Cancelar', 'Annuler'],
        'Publish if otherwise eligible' => ['Publicar si cumple las demás condiciones', 'Publier si les autres conditions sont remplies'],
        'Policy applies to this entity only. Risky changes always block delivery.' => ['Política exclusiva de esta entidad. Los cambios de riesgo siempre bloquean el envío.', 'Politique limitée à cette entité. Les changements à risque bloquent toujours l’envoi.'],
        'Save settings' => ['Guardar configuración', 'Enregistrer les paramètres'],
        'Settings saved.' => ['Configuración guardada.', 'Paramètres enregistrés.'],
        'Settings rejected. Check values and permissions.' => ['Configuración rechazada. Revise valores y permisos.', 'Paramètres refusés. Vérifiez les valeurs et autorisations.'],
    ];
    public static function get(string $key): string
    {
        $lang = strtolower(substr((string)($_SESSION['glpilanguage'] ?? 'en'), 0, 2));
        $i = match ($lang) {
            'es' => 0, 'fr' => 1, default => null
        };
        return $i !== null ? (self::LABELS[$key][$i] ?? I18n::t($key)) : I18n::t($key);
    }
    public static function settings(): array
    {
        $keys = array_merge(array_keys(self::LABELS), ['Scheduling', 'Privacy and attachments', 'Retry policy', 'Entity settings apply only to this entity.']);
        return array_combine($keys, array_map([self::class, 'get'], $keys));
    }
}
