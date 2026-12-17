<?php

/** SPDX-License-Identifier: GPL-3.0-or-later
 * Isolated configuration-link contract; no native DB or session writes.
 */

declare(strict_types=1);

namespace Glpi\Plugin {
    class Hooks
    {
        public const CONFIG_PAGE = 'config_page';
        public const MENU_TOADD = 'menu_toadd';
    }
}
namespace Glpi\Controller {
    abstract class AbstractController {}
}
namespace Symfony\Component\HttpFoundation {
    class Response
    {
        public function __construct(public string $content = '', public int $status = 200) {}
    }
    class RedirectResponse extends Response
    {
        public function __construct(public string $target, int $status = 302)
        {
            parent::__construct('', $status);
        }
    }
}
namespace GlpiPlugin\Scheduledsend {
    class EntityTab {}
    class EntitySettings
    {
        public static int $allowed = -1;
        public static function canManage(int $entity): bool
        {
            return $entity === self::$allowed;
        }
    }
}
namespace {
    use Glpi\Plugin\Hooks;
    use GlpiPlugin\Scheduledsend\Controller\ConfigController;
    use GlpiPlugin\Scheduledsend\EntitySettings;
    use GlpiPlugin\Scheduledsend\EntityTab;
    use Symfony\Component\HttpFoundation\RedirectResponse;

    class Entity {}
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
        public static array $tabs = [];
        public static function checkLoginUser(): void
        {
            if (!self::$loggedIn) {
                throw new \RuntimeException('login required');
            }
        }
        public static function getActiveEntity(): int
        {
            return self::$entity;
        }
        public static function setActiveTab(string $itemtype, string $tab): void
        {
            self::$tabs[] = [$itemtype, $tab];
        }
    }
    function checkLink(bool $ok, string $name): void
    {
        if (!$ok) {
            throw new \RuntimeException('FAIL link: ' . $name);
        }
        echo 'PASS link: ' . $name . PHP_EOL;
    }

    require dirname(__DIR__) . '/setup.php';
    require dirname(__DIR__) . '/src/Controller/ConfigController.php';
    checkLink(plugin_version_scheduledsend()['homepage'] === 'https://github.com/kenllyacosta/glpi-scheduledsend', 'repository homepage');
    $PLUGIN_HOOKS = [];
    plugin_init_scheduledsend();
    checkLink(!isset($PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['scheduledsend']), 'inactive plugin does not expose configuration hook');
    Plugin::$active = true;
    plugin_init_scheduledsend();
    checkLink($PLUGIN_HOOKS[Hooks::CONFIG_PAGE]['scheduledsend'] === 'config', 'active configuration hook');
    $controller = new ConfigController();
    $route = (new \ReflectionMethod($controller, '__invoke'))->getAttributes();
    checkLink(count($route) === 1 && $route[0]->getName() === 'Symfony\\Component\\Routing\\Attribute\\Route'
        && $route[0]->getArguments() === ['/config', 'name' => 'scheduledsend_config', 'methods' => ['GET']], 'read-only route');
    foreach (['' => 0, '/glpi' => 17] as $prefix => $entity) {
        $CFG_GLPI = ['root_doc' => $prefix];
        Session::$entity = $entity;
        Session::$tabs = [];
        EntitySettings::$allowed = $entity;
        $_GET = ['id' => 999];
        $response = $controller();
        checkLink($response instanceof RedirectResponse && $response->status === 303
            && $response->target === $prefix . '/front/entity.form.php?id=' . $entity, 'authorized active entity and prefix ' . $prefix);
        checkLink(Session::$tabs === [[Entity::class, EntityTab::class . '$1']], 'native tab selected');
    }
    Session::$tabs = [];
    EntitySettings::$allowed = 18;
    checkLink($controller()->status === 403 && Session::$tabs === [], 'foreign or unauthorized entity denied without tab mutation');
    Session::$loggedIn = false;
    try {
        $controller();
        throw new \LogicException('Anonymous request did not require login');
    } catch (\RuntimeException $e) {
        checkLink($e->getMessage() === 'login required' && Session::$tabs === [], 'anonymous request requires login');
    }
}
