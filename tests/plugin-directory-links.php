<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * Isolated native navigation and authorization contract; no DB/session writes.
 */
declare(strict_types=1);

namespace Glpi\Plugin {
    class Hooks
    {
        public const CONFIG_PAGE = 'config_page';
        public const MENU_TOADD = 'menu_toadd';
        public const ADD_JAVASCRIPT = 'add_javascript';
    }
}
namespace Symfony\Component\HttpFoundation {
    class Response
    {
        public array $context = [];
        public function __construct(public string $content = '', public int $status = 200, public array $headers = []) {}
    }
    class RedirectResponse extends Response
    {
        public function __construct(public string $target, int $status = 302)
        {
            parent::__construct('', $status);
        }
    }
    class Request
    {
        public object $query;
        public function __construct(array $values = [])
        {
            $this->query = new class ($values) {
                public function __construct(private array $values) {}
                public function get($name, $default = null) { return $this->values[$name] ?? $default; }
            };
        }
    }
}
namespace Glpi\Controller {
    abstract class AbstractController
    {
        protected function render($template, $context, $response)
        {
            $response->content = $template;
            $response->context = $context;
            return $response;
        }
    }
}
namespace GlpiPlugin\Scheduledsend {
    class Access
    {
        public static bool $read = false;
        public static bool $admin = false;
        public static function allowed(int $right): bool { return $right === READ && self::$read; }
        public static function admin(): bool { return self::$admin; }
    }
    class EntitySettings
    {
        public static int $allowed = -1;
        public static function canManage(int $entity): bool { return $entity === self::$allowed; }
    }
    class EntityTab
    {
        public static function settingsContext(int $entity, bool $portal): array { return compact('entity', 'portal'); }
    }
    class Recovery
    {
        public static bool $review = false;
        public static function allowed(): bool { return Access::$admin && Access::$read && self::$review; }
        public static function overviewContext(): ?array { return self::allowed() ? ['rows' => []] : null; }
    }
    class CronHealth
    {
        public static function context(): ?array { return Access::$admin ? ['state' => 'Scheduled'] : null; }
    }
    class I18n
    {
        public static function t(string $value): string { return $value; }
    }
}
namespace {
    use Glpi\Plugin\Hooks;
    use GlpiPlugin\Scheduledsend\{Access, EntitySettings, Portal, Recovery};
    use GlpiPlugin\Scheduledsend\Controller\ConfigController;
    use Symfony\Component\HttpFoundation\{Request, RedirectResponse};

    define('READ', 1);
    class CommonGLPI {}
    class Plugin
    {
        public static bool $active = false;
        public static function isPluginActive(string $key): bool
        {
            return $key === 'scheduledsend' && self::$active;
        }
        public static function registerClass(string $class, array $options): void {}
    }
    class Session
    {
        public static int $entity = 0;
        public static bool $loggedIn = true;
        public static function checkLoginUser(): void
        {
            if (!self::$loggedIn) {
                throw new \RuntimeException('login required');
            }
        }
        public static function getActiveEntity(): int { return self::$entity; }
    }
    function checkLink(bool $ok, string $name): void
    {
        if (!$ok) {
            throw new \RuntimeException('FAIL link: ' . $name);
        }
        echo 'PASS link: ' . $name . PHP_EOL;
    }

    require dirname(__DIR__) . '/setup.php';
    require dirname(__DIR__) . '/src/Portal.php';
    require dirname(__DIR__) . '/src/ReportMenu.php';
    require dirname(__DIR__) . '/src/Controller/ConfigController.php';
    checkLink(plugin_version_scheduledsend()['homepage'] === 'https://github.com/kenllyacosta/glpi-scheduledsend', 'repository homepage');
    $PLUGIN_HOOKS = [];
    plugin_init_scheduledsend();
    checkLink(!isset($PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['scheduledsend']) && !isset($PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['scheduledsend']), 'inactive configuration and JS');
    Plugin::$active = true;
    plugin_init_scheduledsend();
    checkLink($PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['scheduledsend'] === 'config', 'active configuration hook');
    checkLink($PLUGIN_HOOKS[Hooks::ADD_JAVASCRIPT]['scheduledsend'] === ['js/schedule.js'], 'native JS asset');
    checkLink(!isset($PLUGIN_HOOKS[Hooks::MENU_TOADD]['scheduledsend']), 'no plugin sidebar');
    foreach ([false, true] as $read) {
        Access::$read = $read;
        checkLink(!\GlpiPlugin\Scheduledsend\ReportMenu::canView(), 'legacy sidebar disabled');
        checkLink(\GlpiPlugin\Scheduledsend\ReportMenu::getMenuContent() === false, 'legacy sidebar has no menu content');
        checkLink(isset(Portal::tabs(0)['reports']) === $read, 'internal reports tab follows read permission');
    }
    $controller = new ConfigController();
    $route = (new \ReflectionMethod($controller, '__invoke'))->getAttributes();
    checkLink(count($route) === 1 && $route[0]->getArguments() === ['/config', 'name' => 'scheduledsend_config', 'methods' => ['GET']], 'read-only config route');
    foreach (['' => 0, '/glpi' => 17] as $prefix => $entity) {
        $CFG_GLPI = ['root_doc' => $prefix];
        Session::$entity = EntitySettings::$allowed = $entity;
        Access::$read = Access::$admin = Recovery::$review = true;
        $response = $controller(new Request(['id' => 999]));
        checkLink($response->status === 200 && $response->context['panel'] === ['entity' => $entity, 'portal' => true], 'current entity, ignores forged id ' . $prefix);
        checkLink(array_keys($response->context['portal_tabs']) === ['general','reports','recovery','diagnostics'], 'admin tabs');
        checkLink($response->headers['Cache-Control'] === 'no-store, private', 'private cache policy');
        checkLink($controller(new Request(['tab' => 'diagnostics']))->status === 200, 'admin diagnostics');
        checkLink($controller(new Request(['tab' => 'recovery']))->status === 200, 'admin recovery');
        EntitySettings::$allowed = -1;
        Access::$admin = false;
        $response = $controller(new Request());
        checkLink($response instanceof RedirectResponse && $response->status === 303 && $response->target === $prefix . '/plugins/scheduledsend/report', 'report-only default and legacy URL');
        checkLink(array_keys(Portal::tabs($entity)) === ['reports'], 'report-only tab');
        foreach (['general','recovery','diagnostics','unknown'] as $tab) {
            checkLink($controller(new Request(['tab' => $tab]))->status === 403, 'report-only denied ' . $tab);
        }
        Access::$read = false;
        checkLink($controller(new Request())->status === 403, 'no authorized tabs');
    }
    Session::$loggedIn = false;
    try {
        $controller(new Request());
        throw new \LogicException('Anonymous request did not require login');
    } catch (\RuntimeException $e) {
        checkLink($e->getMessage() === 'login required', 'anonymous login required');
    }
}
