<?php
/** SPDX-License-Identifier: GPL-3.0-or-later */
// Isolated policy and markup tests. Test doubles are not native GLPI integration evidence.
namespace Glpi\RichText {
    final class UserMention
    {
        public const USER_MENTION_FULL = 1;
        public const USER_MENTION_RESTRICTED = 2;
        public static bool $badParser = false;
        public static function getUserIdsFromUserMentions(string $content): array
        {
            if (self::$badParser) {
                return [];
            }
            preg_match_all('/data-user-mention="true" data-user-id="([0-9]+)"/', $content, $matches);
            return array_map('intval', $matches[1]);
        }
    }
}
namespace GlpiPlugin\Scheduledsend {
    final class Access { public static function profile(): int { return 7; } }
}
namespace {
    if (PHP_SAPI !== 'cli') { exit; }
    use Glpi\RichText\UserMention;
    use GlpiPlugin\Scheduledsend\Content;
    use GlpiPlugin\Scheduledsend\Mentions;

    abstract class CommonITILObject {}
    final class Ticket extends CommonITILObject {
        public const READALL = 4;
        public const READMY = 8;
        public const READASSIGN = 16;
        public static $rightname = 'ticket';
        public function getID(): int { return 10; }
        public function getEntityID(): int { return 5; }
    }
    final class Change extends CommonITILObject {
        public const READALL = 4;
        public const READMY = 8;
        public static $rightname = 'change';
        public function getID(): int { return 10; }
        public function getEntityID(): int { return 5; }
    }
    final class ITILFollowup {
        public const SEEPUBLIC = 4;
        public const SEEPRIVATE = 8;
        public static $rightname = 'followup';
    }
    final class TicketTask {
        public const SEEPUBLIC = 4;
        public const SEEPRIVATE = 8;
        public static $rightname = 'task';
    }
    final class CommonITILActor { public const REQUESTER = 1; public const ASSIGN = 2; public const OBSERVER = 3; }
    final class Session { public static function haveAccessToEntity($entity): bool { return $entity === 5; } }
    final class Profile {
        public static int $mode = 2;
        public array $fields;
        public static function getById($id): self {
            $p = new self(); $p->fields = ['use_mentions' => self::$mode]; return $p;
        }
    }
    final class User {
        public static bool $active = true;
        public static function isValidUserForEntity($id, $entity): bool { return self::$active && $id === 17 && $entity === 5; }
        public function getFromDB($id): bool { return $id === 17; }
        public function getFriendlyName(): string { return 'QA & Usuario'; }
    }
    function getEntitiesRestrictCriteria(...$args): array { return ['glpi_profiles_users.entities_id' => 5]; }
    final class MentionDB {
        public bool $actor = true;
        public bool $changeActor = false;
        public bool $changeRead = false;
        public bool $split = false;
        public bool $wrongScope = false;
        public function request(array $query): array {
            return match ($query['FROM']) {
                'glpi_tickets_users' => $this->actor ? [['users_id' => 17, 'type' => CommonITILActor::REQUESTER]] : [],
                'glpi_changes_users' => ($query['WHERE']['changes_id'] ?? 0) === 10 && $this->changeActor
                    ? [['users_id' => 17, 'type' => CommonITILActor::ASSIGN]] : [],
                'glpi_profiles_users' => !$this->wrongScope ? ($this->split ? [['profiles_id' => 12], ['profiles_id' => 13]] : [['profiles_id' => 12]]) : [],
                'glpi_profilerights' => $this->split
                    ? ($query['WHERE']['profiles_id'] === 12 ? [['name'=>'ticket','rights'=>Ticket::READMY]] : [['name'=>'followup','rights'=>ITILFollowup::SEEPUBLIC]])
                    : [['name'=>'ticket','rights'=>Ticket::READMY],['name'=>'change','rights'=>$this->changeRead ? Change::READMY : 0],
                        ['name'=>'followup','rights'=>ITILFollowup::SEEPUBLIC],['name'=>'task','rights'=>TicketTask::SEEPUBLIC]],
                default => throw new RuntimeException('Unexpected test query.'),
            };
        }
    }
    require __DIR__.'/fixtures/RichText.php';
    require __DIR__.'/../src/Policy.php';
    require __DIR__.'/../src/Content.php';
    require __DIR__.'/../src/ItemRef.php';
    require __DIR__.'/../src/Mentions.php';
    $DB = new MentionDB();
    $CFG_GLPI = ['use_notifications' => 1];
    $ticket = new Ticket();
    $count = 0;
    function check($actual, $expected, string $name): void {
        global $count;
        if ($actual !== $expected) { throw new RuntimeException('FAIL '.$name.': '.var_export($actual, true)); }
        ++$count; echo "PASS $name\n";
    }
    function rejects(callable $fn, string $name): void {
        try { $fn(); } catch (InvalidArgumentException) { check(true, true, $name); return; }
        throw new RuntimeException('FAIL unexpected success: '.$name);
    }
    $html = '<p>Hola <span contenteditable="false" data-user-mention="true" data-user-id="17" onclick="bad()">@Fake</span></p>';
    $safe = Content::sanitize($html);
    check(Content::mentions($safe), [17=>'@Fake'], 'canonical native mention');
    check(str_contains($safe, 'onclick'), false, 'event handler removed');
    check(Content::withoutMentions($safe), '<p>Hola @Fake</p>', 'invalid draft retains plain label without user ID');
    check(Content::mentions(Content::sanitize('<p>example@example.invalid @manual</p>')), [], 'plain at sign is not a mention');
    check(Content::mentions(Content::editorValue(['body'=>base64_encode($html),'body_format'=>'text'])), [], 'legacy text never triggers mentions');
    foreach ([
        '<span data-user-id="17">@Name</span>',
        '<span data-user-mention="false" data-user-id="17">@Name</span>',
        '<a data-user-mention="true" data-user-id="17">@Name</a>',
        '<span data-user-mention="true" data-user-id="0">@Name</span>',
        '<span data-user-mention="true" data-user-id="017">@Name</span>',
        '<span data-user-mention="true" data-user-id="17junk">@Name</span>',
        '<span data-user-mention="true" data-user-id="9999999999">@Name</span>',
        '<span data-user-mention="true" data-user-id="17"><b>@Name</b></span>',
        '<span data-user-mention="true" data-user-id="17">Fake</span>',
        '<span data-user-mention="true" data-user-id="17">@</span>',
        '<span data-user-mention="true" data-user-id="17" contenteditable="true">@Name</span>',
        $html . $html,
    ] as $i=>$invalid) {
        rejects(fn()=>Content::sanitize($invalid), 'malformed/duplicate mention '.$i);
    }
    $many = '';
    for ($i=1; $i<=21; ++$i) { $many .= '<span data-user-mention="true" data-user-id="'.$i.'">@Name</span> '; }
    rejects(fn()=>Content::sanitize($many), 'bounded mention count');
    foreach (['followup','task','solution'] as $kind) {
        check(Content::mentions(Mentions::assertEligible($ticket, $safe, $kind, false)), [17=>'@QA & Usuario'], 'canonical recipient label on '.$kind);
    }
    check(Mentions::options($ticket), ['enabled'=>true,'full'=>false,'users'=>[17]], 'native picker is restricted to existing actors');
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', true), 'private mention denied');
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'approval', false), 'approval mention denied');
    $DB->actor = false;
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', false), 'actor removed while pending (no observer auto-add)');
    check(Mentions::options($ticket)['enabled'], false, 'picker no longer exposes removed actor');
    $DB->actor = true;
    User::$active = false;
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', false), 'inactive recipient denied');
    User::$active = true;
    $DB->split = true;
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', false), 'split grants deny visibility');
    $DB->split = false;
    $DB->wrongScope = true;
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', false), 'no scoped grant');
    $DB->wrongScope = false;
    Profile::$mode = 0;
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', false), 'profile mentions revoked');
    check(Mentions::options($ticket)['enabled'], false, 'picker disabled with profile');
    Profile::$mode = 1;
    check(Mentions::options($ticket)['full'], false, 'full native mention mode still restricted');
    $CFG_GLPI['use_notifications'] = 0;
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', false), 'notifications disabled');
    $CFG_GLPI['use_notifications'] = 1;
    UserMention::$badParser = true;
    rejects(fn()=>Mentions::assertEligible($ticket, $safe, 'followup', false), 'native parser mismatch rejected');
    check(Mentions::assertEligible($ticket, '<p>Plain</p>', 'approval', true), '<p>Plain</p>', 'no mention does not affect other messages');
    UserMention::$badParser = false;
    // Keep parent relations and visibility segregated even with identical IDs.
    $change = new Change();
    check(Mentions::options($change)['enabled'], false, 'Ticket actor with same ID not exposed on Change');
    rejects(fn()=>Mentions::assertEligible($change, $safe, 'task', false), 'Ticket-only actor denied on Change');
    $DB->changeActor = true;
    rejects(fn()=>Mentions::assertEligible($change, $safe, 'followup', false), 'Change actor with Ticket-only read right denied');
    $DB->changeRead = true;
    check(Mentions::options($change), ['enabled'=>true,'full'=>false,'users'=>[17]], 'native Change picker scoped to Change actors');
    foreach (['followup','task','solution'] as $kind) {
        check(Content::mentions(Mentions::assertEligible($change, $safe, $kind, false)), [17=>'@QA & Usuario'], 'Change mention '.$kind);
    }
    rejects(fn()=>Mentions::assertEligible($change, $safe, 'task', true), 'private Change mention denied');
    rejects(fn()=>Mentions::assertEligible($change, $safe, 'approval', false), 'Change approval mention denied');
    $DB->changeActor = false;
    rejects(fn()=>Mentions::assertEligible($change, $safe, 'task', false), 'Change actor revoked before publication');
    echo "PASS $count isolated mention checks\n";
}
