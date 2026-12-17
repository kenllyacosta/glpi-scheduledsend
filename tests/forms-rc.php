<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }

require_once __DIR__.'/fixtures/RichText.php';
require_once __DIR__.'/../src/Policy.php';
require_once __DIR__.'/../src/Forms.php';
require_once __DIR__.'/../src/Content.php';
require_once __DIR__.'/../src/Drafts.php';
require_once __DIR__.'/../src/FormInput.php';
require_once __DIR__.'/../src/I18n.php';

use GlpiPlugin\Scheduledsend\Drafts;
use GlpiPlugin\Scheduledsend\FormInput;
use GlpiPlugin\Scheduledsend\I18n;
use GlpiPlugin\Scheduledsend\Policy;

if (!class_exists('CommonITILObject')) { class CommonITILObject {} }
if (!class_exists('Ticket')) { class Ticket extends CommonITILObject {} }
if (!class_exists('Change')) { class Change extends CommonITILObject {} }

$n = 0;
function formCheck(bool $ok, string $label): void
{
    global $n;
    if (!$ok) { throw new RuntimeException('FAIL '.$label); }
    ++$n; echo "PASS $label\n";
}

$settings = [
    'enabled'=>true, 'retry_limit'=>3, 'retry_delay'=>300, 'change_policy'=>'suspend', 'max_pending_days'=>365,
];
$_SESSION = [];
$scope = Drafts::scope(4, 0, 2, 4);
$foreign = Drafts::scope(4, 1, 2, 4);
$change = Drafts::scope(4, 0, 2, 4, 'Change');
$nonce = Drafts::nonce($scope);
formCheck(!Drafts::consume($change, $nonce), 'same ID Change cannot consume Ticket nonce');
$nonce = Drafts::nonce($change);
formCheck(Drafts::consume($change, $nonce), 'Change nonce in correct scope accepted');
$nonce = Drafts::nonce($scope);
formCheck(!Drafts::consume($foreign, $nonce), 'nonce entity scope');
formCheck(!Drafts::consume($scope, $nonce), 'rejected nonce cannot be reused');
$nonce = Drafts::nonce($scope);
formCheck(Drafts::consume($scope, $nonce), 'first form submission accepted');
formCheck(!Drafts::consume($scope, $nonce), 'duplicate form submission denied');
formCheck(!Drafts::consume($scope, ['malformed']), 'nonce array denied');
$nonce = Drafts::nonce($scope);
$_SESSION['scheduledsend_form_nonces'][$nonce]['time'] = time() - 3600;
formCheck(!Drafts::consume($scope, $nonce), 'expired nonce denied');

$values = ['body'=>'<p>Safe draft.</p>', 'preset'=>'custom','due'=>''];
Drafts::store($scope, 'create', null, $values, ['due'=>'Enter the date and time.']);
formCheck(Drafts::pull($change) === null, 'same ID Change cannot pull Ticket draft');
Drafts::store($change, 'create', null, $values, ['due'=>'Enter the date and time.']);
formCheck(Drafts::pull($scope) === null, 'same ID Ticket cannot pull Change draft');
Drafts::store($scope, 'create', null, $values, ['due'=>'Enter the date and time.']);
formCheck(Drafts::pull($foreign) === null, 'draft inaccessible after entity switch');
Drafts::store($scope, 'edit', ['id'=>17,'revision'=>2], $values, ['due'=>'Enter the date and time.']);
$draft = Drafts::pull($scope);
formCheck($draft !== null && $draft['id'] === 17 && $draft['revision'] === 2 && $draft['values'] === $values, 'authorized revision-bound draft restored');
formCheck(Drafts::pull($scope) === null, 'draft consumed once');

$valid = [
    'body_format'=>'html', 'body'=>'<p><strong>Prueba</strong></p>', 'kind'=>'followup',
    'private'=>'1','task_duration'=>'0','change_policy'=>'suspend','max_retries'=>'0',
    'retry_delay'=>'300','preset'=>'hour','zone'=>'UTC',
];
$input = new FormInput($valid, null, $settings);
$input->checkDate(new Ticket(), $settings);
formCheck(!$input->errors(), 'valid followup');
$changeInput = new FormInput($valid, null, $settings);
$changeInput->checkDate(new Change(), $settings);
formCheck(!$changeInput->errors() && $changeInput->fields()['kind'] === 'followup', 'native Change accepted by date validator');
formCheck($input->fields()['kind'] === 'followup' && $input->fields()['body_format'] === 'html', 'normalized fields');

$blank = new FormInput(array_replace($valid, ['body'=>'','preset'=>'custom','due'=>'']), null, $settings);
$blank->checkDate(new Ticket(), $settings);
formCheck(isset($blank->errors()['body'], $blank->errors()['due']), 'empty fields errors together');

$unsafe = new FormInput(array_replace($valid, ['body'=>'<script>alert(1)</script>']), null, $settings);
formCheck(isset($unsafe->errors()['body']) && $unsafe->values()['body'] === '', 'unsafe message cannot enter session draft');

$badDate = new FormInput(array_replace($valid, ['preset'=>'custom','due'=>'1999-01-01T11:00']), null, $settings);
$badDate->checkDate(new Ticket(), $settings);
formCheck(isset($badDate->errors()['due']) && str_contains($badDate->values()['body'], 'Prueba'), 'future-date check preserves sanitized rich text');

$bad = new FormInput(array_replace($valid, ['zone'=>['UTC'],'max_retries'=>'4','retry_delay'=>'60']), null, $settings);
$bad->checkDate(new Ticket(), $settings);
formCheck(isset($bad->errors()['zone'],$bad->errors()['max_retries'],$bad->errors()['retry_delay']), 'multifield limits');

$solution = new FormInput(array_replace($valid, ['kind'=>'solution','private'=>'1']), null, $settings);
formCheck(isset($solution->errors()['private']), 'private solution prohibited');
$solution = new FormInput(array_replace($valid, ['kind'=>'solution','private'=>'0','change_policy'=>'publish']), null, $settings);
formCheck($solution->errors() !== [], 'solution cannot ignore ticket changes');
$task = new FormInput(array_replace($valid, ['kind'=>'task','task_duration'=>'600']), null, $settings);
$task->checkDate(new Ticket(), $settings);
formCheck(!$task->errors() && $task->fields()['task_duration'] === 600, 'task duration normalized');
$edited = new FormInput(array_replace($valid, ['kind'=>'followup','private'=>'1']), ['kind'=>'solution','is_private'=>0], $settings);
$edited->checkDate(new Ticket(), $settings);
formCheck(!$edited->errors() && $edited->fields()['kind'] === 'solution' && $edited->fields()['is_private'] === 0, 'tampered edit kind/visibility ignored and preserved');

$approval = new FormInput(array_replace($valid, ['kind'=>'approval','private'=>'0','approval_approver_id'=>'84']), null, $settings);
$approval->checkDate(new Ticket(), $settings);
formCheck(!$approval->errors() && $approval->fields()['approval_approver_id'] === 84, 'approval target normalized');
$approval = new FormInput(array_replace($valid, ['kind'=>'approval','private'=>'0']), null, $settings);
formCheck(isset($approval->errors()['approval_approver_id']), 'approval recipient required');
$approval = new FormInput(array_replace($valid, ['kind'=>'approval','private'=>'1','approval_approver_id'=>'84']), null, $settings);
formCheck(isset($approval->errors()['private']), 'private approval prohibited');
$approval = new FormInput(array_replace($valid, ['kind'=>'approval','private'=>'0','approval_approver_id'=>['84']]), null, $settings);
formCheck(isset($approval->errors()['approval_approver_id']), 'approval array recipient rejected');
$approval = new FormInput(array_replace($valid, ['kind'=>'approval','private'=>'0','approval_approver_id'=>'84','change_policy'=>'publish']), null, $settings);
formCheck($approval->errors() !== [], 'approval cannot ignore ticket changes');
$approval = new FormInput(array_replace($valid, ['kind'=>'followup','private'=>'1','approval_approver_id'=>'999']), [
    'kind'=>'approval','is_private'=>0,'approval_approver_id'=>84,
], $settings);
$approval->checkDate(new Ticket(), $settings);
formCheck(!$approval->errors() && $approval->fields()['kind'] === 'approval'
    && $approval->fields()['approval_approver_id'] === 84 && $approval->fields()['is_private'] === 0,
    'approval identity and recipient immutable on edit');

$input = new FormInput(array_replace($valid, ['preset'=>'tomorrow']), null, array_replace($settings,['max_pending_days'=>1]));
formCheck($input->errors() === [], 'horizon validation deferred to date calculation');

$_SESSION['glpilanguage'] = 'es_DO';
formCheck(I18n::state('retry_wait') === 'Reintento programado', 'retry state localized');
$_SESSION['glpilanguage'] = 'fr_FR';
formCheck(I18n::t('Enter a message.') === 'Saisissez un message.', 'validation localized');
echo "PASS $n RC form and draft checks\n";
