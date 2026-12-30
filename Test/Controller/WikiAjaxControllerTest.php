<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
require_once __DIR__ . '/../ControllerTestTrait.php';

use Kanboard\Plugin\Wiki\Model\WikiModel;
use KanboardTests\units\Base;

class WikiAjaxControllerTest extends Base
{
    use AssertMultipleTrait;
    use ControllerTestTrait;

    private $wikiModel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProjects();
        $this->wikiModel = new WikiModel($this->container);

        // pages 1 to 3 in project 1, page 4 in project 2
        foreach (array(array(1, 'One'), array(1, 'Two'), array(1, 'Three'), array(2, 'Foreign <b>')) as $page) {
            $this->wikiModel->createpage($page[0], $page[1], 'content');
        }
    }

    /**
     * The request Asset/Javascript/wiki.js sends when a page is dropped
     */
    private function ajax($action, array $values, array $params = array(), array $server = array())
    {
        $request = new RequestWithBody(
            $this->container,
            $server + array('REQUEST_METHOD' => 'POST', 'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'CONTENT_TYPE' => 'application/json'),
            $params + array('project_id' => 1, 'csrf_token' => $this->container['token']->getReusableCSRFToken())
        );
        $request->body = json_encode($values);

        return $this->runAction('WikiAjaxController', $action, $request);
    }

    private function titles($parent_id = null)
    {
        return array_column($this->wikiModel->getWikiPagesByParentId(1, $parent_id), 'title');
    }

    public function testReorder()
    {
        $response = $this->ajax('reorder', array('src_wiki_id' => 3, 'target_wiki_id' => 1));

        $this->assertMultiple(
            fn() => $this->assertSame(200, $response->status),
            fn() => $this->assertSame(array('Three', 'One', 'Two'), $this->titles()),
        );
    }

    public function testReorderByIndexMovesThePageUnderAParent()
    {
        $response = $this->ajax('reorder_by_index', array('src_wiki_id' => 3, 'index' => 1, 'parent_id' => 1));

        $this->assertMultiple(
            fn() => $this->assertSame(200, $response->status),
            fn() => $this->assertSame(array('One', 'Two'), $this->titles()),
            fn() => $this->assertSame(array('Three'), $this->titles(1)),
        );
    }

    public function testPagesOfOtherProjectsAreRefused()
    {
        $this->assertForbidden(fn() => $this->ajax('reorder', array('src_wiki_id' => 4, 'target_wiki_id' => 1)));
        $this->assertForbidden(fn() => $this->ajax('reorder', array('src_wiki_id' => 1, 'target_wiki_id' => 4)));
        $this->assertForbidden(fn() => $this->ajax('reorder_by_index', array('src_wiki_id' => 4, 'index' => 1)));
        $this->assertForbidden(fn() => $this->ajax('reorder_by_index', array('src_wiki_id' => 1, 'index' => 1, 'parent_id' => 4)));

        $this->assertSame(array('One', 'Two', 'Three'), $this->titles());
    }

    public function testInvalidRequestsAreRefused()
    {
        foreach (array('reorder', 'reorder_by_index') as $action) {
            $values = array('src_wiki_id' => 3, 'target_wiki_id' => 1, 'index' => 1);
            $this->assertForbidden(fn() => $this->ajax($action, $values, array('csrf_token' => 'wrong')));
            $this->assertForbidden(fn() => $this->ajax($action, $values, array('project_id' => 0)));
            $this->assertForbidden(fn() => $this->ajax($action, $values, array(), array('HTTP_X_REQUESTED_WITH' => '')));
            $this->assertForbidden(fn() => $this->ajax($action, array('src_wiki_id' => 3)));
        }

        $this->assertSame(array('One', 'Two', 'Three'), $this->titles());
    }

    public function testSuggestOnlyListsPagesOfTheUsersProjects()
    {
        $member = json_decode($this->get('WikiAjaxController', 'suggest', array('search' => ''))->body, true);
        $this->loginAs($this->outsider);
        $outsider = json_decode($this->get('WikiAjaxController', 'suggest', array('search' => ''))->body, true);
        $noMatch = json_decode($this->get('WikiAjaxController', 'suggest', array('search' => '1'))->body, true);

        $this->assertMultiple(
            fn() => $this->assertEqualsCanonicalizing(array('1', '2', '3'), array_column($member, 'value')),
            fn() => $this->assertSame(array(array('value' => '4', 'html' => 'wiki:4 Foreign &lt;b&gt; <small>Other project</small>')), $outsider),
            fn() => $this->assertSame(array(), $noMatch),
        );
    }
}
