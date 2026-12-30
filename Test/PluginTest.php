<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/AssertMultipleTrait.php';
require_once __DIR__ . '/ControllerTestTrait.php';
use KanboardTests\units\Base;
use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Wiki\Plugin;

class PluginTest extends Base
{
    use AssertMultipleTrait;
    use ControllerTestTrait;

    public function testPlugin()
    {
        $plugin = new Plugin($this->container);
        $this->assertMultiple(
            fn() => $this->assertSame(null, $plugin->initialize()),
            fn() => $this->assertSame(null, $plugin->onStartup()),
            fn() => $this->assertNotEmpty($plugin->getPluginName()),
            fn() => $this->assertNotEmpty($plugin->getPluginDescription()),
            fn() => $this->assertNotEmpty($plugin->getPluginAuthor()),
            fn() => $this->assertNotEmpty($plugin->getPluginVersion()),
            fn() => $this->assertNotEmpty($plugin->getPluginHomepage()),
        );
    }

    public function testProjectAccessByRole()
    {
        $this->setUpProjects();
        $read = array(
            'WikiController' => array('show', 'detail', 'editions'),
            'WikiFileViewController' => array('show', 'image', 'browser', 'thumbnail', 'download'),
        );
        $write = array(
            'WikiController' => array('create', 'save', 'edit', 'update', 'confirm', 'remove', 'confirm_restore', 'restore', 'confirm_purge', 'purge'),
            'WikiAjaxController' => array('reorder', 'reorder_by_index'),
            'WikiFileController' => array('create', 'save', 'screenshot', 'confirm', 'remove'),
        );
        $expected = array(
            array($this->member, true, true),
            array($this->viewer, true, false),
            array($this->outsider, false, false),
        );

        $checks = array();
        foreach ($expected as list($user_id, $canRead, $canWrite)) {
            foreach (array(array($read, $canRead), array($write, $canWrite)) as list($controllers, $allowed)) {
                foreach ($controllers as $controller => $actions) {
                    foreach ($actions as $action) {
                        $checks[] = function () use ($user_id, $controller, $action, $allowed) {
                            $this->loginAs($user_id);
                            $this->assertSame($allowed, $this->container['helper']->user->hasProjectAccess($controller, $action, 1), "user $user_id, $controller::$action");
                        };
                    }
                }
            }
        }

        $this->assertMultiple(...$checks);
    }

    public function testOnlyReadOnlyActionsArePublic()
    {
        $this->setUpProjects();
        $isPublic = fn($controller, $action) => $this->container['applicationAuthorization']->isAllowed($controller, $action, Role::APP_PUBLIC);

        $this->assertMultiple(
            fn() => $this->assertTrue($isPublic('WikiController', 'readonly')),
            fn() => $this->assertTrue($isPublic('WikiController', 'detail_readonly')),
            fn() => $this->assertTrue($isPublic('WikiPublicFileController', 'download')),
            fn() => $this->assertFalse($isPublic('WikiPublicFileController', 'show')),
            fn() => $this->assertFalse($isPublic('WikiController', 'detail')),
            fn() => $this->assertFalse($isPublic('WikiController', 'editions')),
            fn() => $this->assertFalse($isPublic('WikiController', 'update')),
            fn() => $this->assertFalse($isPublic('WikiAjaxController', 'suggest')),
            fn() => $this->assertFalse($isPublic('WikiFileViewController', 'download')),
        );
    }
}
