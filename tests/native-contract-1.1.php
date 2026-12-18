<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * Native source/markup contract checks. Requires the exact GLPI dependency checkout.
 * No DB, kernel, email, user session or native writes: not an integration test.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$root = getenv('GLPI_ANALYSIS_ROOT');
if ($root === false || !is_file($root . '/vendor/autoload.php')) {
    throw new RuntimeException('Exact native GLPI checkout required.');
}
require $root . '/vendor/autoload.php';
if (!defined('GLPI_VERSION') || GLPI_VERSION !== '12.0.3') {
    throw new RuntimeException('Incorrect GLPI version.');
}

use Glpi\RichText\UserMention;

function nativeContract(bool $test, string $name): void
{
    if (!$test) {
        throw new RuntimeException('FAIL ' . $name);
    }
    echo 'PASS native contract: ' . $name . PHP_EOL;
}
nativeContract(is_subclass_of(TicketValidation::class, CommonITILValidation::class), 'native ticket validation class');
nativeContract(TicketValidation::$items_id === 'tickets_id', 'native validation parent field');
nativeContract(TicketValidation::$rightname === 'ticketvalidation', 'native validation right');
nativeContract(
    TicketValidation::CREATEINCIDENT !== TicketValidation::CREATEREQUEST
        && TicketValidation::VALIDATEINCIDENT !== TicketValidation::VALIDATEREQUEST,
    'ticket-type-specific approval rights'
);
nativeContract(is_callable([ValidationStep::class, 'getDefault']), 'native default validation step API');
nativeContract(is_callable([User::class, 'isValidUserForEntity']), 'native eligible user API');
nativeContract(is_callable([Profile::class, 'getById']), 'native profile API');
$span = '<span contenteditable="false" data-user-mention="true" data-user-id="17">@QA &amp; User</span>';
nativeContract(UserMention::getUserIdsFromUserMentions('<p>Hello ' . $span . '</p>') === [17], 'native mention parser');
nativeContract(UserMention::getUserIdsFromUserMentions('<p>@QA and qa@example.invalid</p>') === [], 'plain text is not a mention');
nativeContract(
    UserMention::getUserIdsFromUserMentions('<p>' . htmlspecialchars($span, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</p>') === [],
    'escaped mention markup is not a mention'
);

// Change support uses distinct native tasks/validations and the same polymorphic
// follow-up/solution classes. Refer to the exact GLPI checkout, not doubles.
nativeContract(is_subclass_of(Change::class, CommonITILObject::class), 'native change parent class');
nativeContract(is_subclass_of(ChangeTask::class, CommonITILTask::class), 'native change task class');
nativeContract(is_subclass_of(ChangeValidation::class, CommonITILValidation::class), 'native change validation class');
nativeContract(ChangeValidation::$items_id === 'changes_id', 'native change validation parent field');
nativeContract(ChangeValidation::$rightname === 'changevalidation', 'native change validation right');
nativeContract(ChangeValidation::VALIDATE !== CREATE, 'native change request/answer rights differ');
nativeContract(is_subclass_of(Change_User::class, CommonITILActor::class), 'native change actor relation');
nativeContract(is_subclass_of(ITILFollowup::class, CommonDBTM::class), 'polymorphic follow-up class');
nativeContract(is_subclass_of(ITILSolution::class, CommonDBTM::class), 'polymorphic solution class');

// The plugin directory configuration link and JS use native GLPI hooks.
nativeContract(defined(Glpi\Plugin\Hooks::class . '::CONFIG_PAGE'), 'native plugin configuration hook');
nativeContract(defined(Glpi\Plugin\Hooks::class . '::ADD_JAVASCRIPT'), 'native JavaScript hook');
nativeContract(is_callable([Session::class, 'getActiveEntity']), 'native active entity API');
nativeContract(is_callable([Session::class, 'setActiveTab']), 'native entity tab selection API');

nativeContract((new ReflectionMethod(Migration::class, 'addField'))->isPublic(), 'native additive field API');
nativeContract((new ReflectionMethod(Migration::class, 'addKey'))->isPublic(), 'native additive index API');
nativeContract((new ReflectionMethod(Migration::class, 'executeMigration'))->isPublic(), 'native migration execution API');
