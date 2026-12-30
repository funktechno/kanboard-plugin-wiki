<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
require_once __DIR__ . '/../ControllerTestTrait.php';

use Kanboard\Core\Security\Role;
use Kanboard\Plugin\Wiki\Model\WikiEditionStore;
use Kanboard\Plugin\Wiki\Model\WikiPageModel;
use KanboardTests\units\Base;

class ConfigControllerTest extends Base
{
    use AssertMultipleTrait;
    use ControllerTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProjects();
        $this->loginAs(1, Role::APP_ADMIN);
    }

    private function config($name)
    {
        $this->container['memoryCache']->flush();

        return $this->container['configModel']->get($name);
    }

    public function testSaveStoresTickedAndUntickedBoxes()
    {
        $this->post('ConfigController', 'save', array(), array('wiki_public_attachments' => 1));

        $this->assertMultiple(
            fn() => $this->assertEquals(0, $this->config('persistEditions')),
            fn() => $this->assertEquals(0, $this->config('wiki_public_access')),
            fn() => $this->assertEquals(1, $this->config('wiki_public_attachments')),
        );
    }

    public function testShowTicksTheSavedSettings()
    {
        $this->saveConfig(array('persistEditions' => 1, 'wiki_public_access' => 0));
        $html = $this->get('ConfigController', 'show')->body;

        $this->assertMultiple(
            fn() => $this->assertMatchesRegularExpression('/name="persistEditions"[^>]*checked/', $html),
            fn() => $this->assertDoesNotMatchRegularExpression('/name="wiki_public_access"[^>]*checked/', $html),
        );
    }

    public function testEditionsAreCompactedAndExpanded()
    {
        $pages = new WikiPageModel($this->container);
        $store = new WikiEditionStore($this->container);
        $text = str_repeat("A line that stays the same.\n", 20);
        $page = $pages->createPage(1, array('title' => 'Page', 'content' => $text . 'one'), 1);
        $pages->updatePage($page['id'], $page['revision'], array('content' => $text . 'two'), 1);
        $raw = fn() => $this->container['db']->table(WikiEditionStore::TABLE)->eq('edition', 2)->findOneColumn('content');

        $this->post('ConfigController', 'editions', array(), array('mode' => 'expand'));
        $expanded = $raw();
        $this->post('ConfigController', 'editions', array(), array('mode' => 'compact', 'csrf_token' => 'wrong'));
        $withoutToken = $raw();
        $this->post('ConfigController', 'editions', array(), array('mode' => 'compact'));
        $compacted = $raw();

        $this->assertMultiple(
            fn() => $this->assertSame($text . 'two', $expanded),
            fn() => $this->assertSame($expanded, $withoutToken),
            fn() => $this->assertLessThan(strlen($expanded), strlen($compacted)),
            fn() => $this->assertSame($text . 'two', $store->get($page['id'], 2)['content']),
        );
    }
}
