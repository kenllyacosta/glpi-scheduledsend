<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../src/Policy.php';
require_once __DIR__ . '/../src/Forms.php';
require_once __DIR__ . '/../src/I18n.php';

use GlpiPlugin\Scheduledsend\Forms;
use GlpiPlugin\Scheduledsend\I18n;
use GlpiPlugin\Scheduledsend\Policy;

$checks = 0;
function ssUiCheck(mixed $actual, mixed $expected, string $label): void
{
    global $checks;
    if ($actual !== $expected) {
        throw new RuntimeException($label . ': unexpected result ' . var_export($actual, true));
    }
    ++$checks;
}
function ssUiReject(callable $test, string $label): void
{
    try {
        $test();
    } catch (InvalidArgumentException) {
        ssUiCheck(true, true, $label);
        return;
    }
    throw new RuntimeException($label . ': expected rejection');
}

foreach ([
    'en_GB' => 'Scheduled sends',
    'es_DO' => 'Envíos programados',
    'es_MX' => 'Envíos programados',
    'fr_FR' => 'Envois programmés',
    'fr_CA' => 'Envois programmés',
    'de_DE' => 'Scheduled sends',
] as $language => $expected) {
    $_SESSION = ['glpilanguage' => $language];
    ssUiCheck(I18n::t('Scheduled sends'), $expected, 'locale ' . $language);
}
$_SESSION = ['glpilanguage' => 'es_ES'];
ssUiCheck(I18n::state('reconciled'), 'Reconciliado', 'reconciled state');
ssUiCheck(I18n::reason('reconciled_not_retried'), 'Cerrado sin reintento.', 'reconciled reason');
ssUiCheck(I18n::t('Missing phrase'), 'Missing phrase', 'untranslated fallback');
$_POST = [];
ssUiCheck(Forms::zone(), Policy::ZONE, 'legacy default timezone');
$_POST = ['zone' => 'Europe/Paris'];
ssUiCheck(Forms::zone(), 'Europe/Paris', 'selected timezone');
$_POST = ['zone' => ['UTC']];
ssUiReject(fn () => Forms::zone(), 'timezone array');
$_POST = ['zone' => 'not-a-timezone'];
ssUiReject(fn () => Forms::zone(), 'invalid timezone');
ssUiCheck(in_array('UTC', Forms::zoneChoices(), true), true, 'UTC in timezone choices');
ssUiCheck(in_array(Policy::ZONE, Forms::zoneChoices(), true), true, 'default timezone in choices');
$_POST = ['preset' => 'invalid'];
ssUiReject(fn () => Forms::due(), 'invalid date preset');
$_SESSION = ['scheduledsend_csrf' => []];
$_POST = ['ss_token' => 'example'];
ssUiCheck(Forms::verify(), false, 'malformed session CSRF token');

echo "PASS $checks UI helper checks\n";
