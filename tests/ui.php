<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
require_once __DIR__ . '/../src/Policy.php';
require_once __DIR__ . '/../src/Forms.php';
require_once __DIR__ . '/../src/ItemRef.php';
require_once __DIR__ . '/../src/I18n.php';

use GlpiPlugin\Scheduledsend\Forms;
use GlpiPlugin\Scheduledsend\I18n;
use GlpiPlugin\Scheduledsend\ItemRef;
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
    } catch (InvalidArgumentException | RuntimeException) {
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


$_SESSION = [];
$_POST = ['ticket' => '42'];
$ticketRef = Forms::itemRef();
ssUiCheck($ticketRef->type, 'Ticket', 'legacy Ticket POST type');
ssUiCheck($ticketRef->id, 42, 'legacy parent POST numeric id');
$_POST['itemtype'] = 'Change';
$changeRef = Forms::itemRef();
ssUiCheck($changeRef->type, 'Change', 'explicit Change POST type');
ssUiCheck($changeRef->id, 42, 'Change parent POST numeric id');
$_POST['ss_token'] = Forms::token($ticketRef);
ssUiCheck(Forms::verify($ticketRef), true, 'valid Ticket scoped CSRF');
ssUiCheck(Forms::verify($changeRef), false, 'same ID Change cannot reuse Ticket CSRF');
ssUiCheck(Forms::verify(ItemRef::of('Ticket', 43)), false, 'different Ticket ID cannot reuse CSRF');
ssUiCheck(Forms::verify(ItemRef::of('Change', 43)), false, 'different parent type and ID cannot reuse CSRF');
ssUiCheck(Forms::verify(), false, 'scoped token rejected for generic profile settings');
$_POST['ss_token'] = Forms::token($changeRef);
ssUiCheck(Forms::verify($changeRef), true, 'valid Change scoped CSRF');
ssUiCheck(Forms::verify($ticketRef), false, 'same ID Ticket cannot reuse Change CSRF');
$_POST['ss_token'] = Forms::token();
ssUiCheck(Forms::verify(), true, 'unscoped token still valid for profile settings');
ssUiCheck(Forms::verify($changeRef), false, 'generic token rejected for Change mutation');
foreach (['Problem', 'change', '', ['Change'], null, 'stdClass'] as $forged) {
    $_POST['itemtype'] = $forged;
    ssUiReject(fn () => Forms::itemRef(), 'non-allowlisted parent rejected');
}
$_POST = ['itemtype' => 'Change', 'ticket' => ['42']];
ssUiReject(fn () => Forms::itemRef(), 'array parent ID rejected');
foreach (['ticket_tab' => 4, 'recovery_tab' => 1] as $name => $count) {
    $template = file_get_contents(__DIR__ . '/../templates/' . $name . '.html.twig');
    ssUiCheck(substr_count($template, 'name="itemtype" value="{{ itemtype }}"'), $count, $name . ' binds all parent POSTs to itemtype');
}

echo "PASS $checks UI helper checks\n";
