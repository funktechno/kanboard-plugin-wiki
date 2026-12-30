<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
use KanboardTests\units\Base;
use Kanboard\Core\Plugin\Loader;
use Kanboard\Plugin\Wiki\Helper\WikiHelper;

class WikiHelperTest extends Base
{
    use AssertMultipleTrait;

    /**
     * @var Plugin
     */
    protected $plugin;

    protected function setUp(): void
    {
        parent::setUp();

        $plugin = new Loader($this->container);
        $plugin->scan();
    }

    public function testRenderChildren(){
        $helper = new WikiHelper($this->container);
        $children = array(
            0=> array(
                'id'=> '5',
                'title'=> 'Page 1a',
                'ordercolumn' => '0',
                'children'=> array()
            )
        );

        $project = array(
            'id'=> '1',
        );

        $htmlResult = $helper->renderChildren($children, 1, $project, 0, false);
        $this->assertMultiple(
            fn() => $this->assertStringContainsString('<ul data-parent-id="1"', $htmlResult, 'htmlResult should contain <ul data-parent-id="1"'),
            fn() => $this->assertStringContainsString('<li class="wikipage" data-project-id="1" data-page-id="5"', $htmlResult, 'htmlResult should contain <li class="wikipage" data-project-id="1" data-page-id="5"'),
        );
    }

    public function testRenderChildrenEscapesTitles(){
        $helper = new WikiHelper($this->container);
        $children = array(
            array('id' => '5', 'title' => '50% done <b>x</b>', 'ordercolumn' => '0', 'children' => array()),
        );

        $htmlResult = $helper->renderChildren($children, 1, array('id' => '1'), 0, false);
        $this->assertMultiple(
            fn() => $this->assertStringContainsString('50% done &lt;b&gt;x&lt;/b&gt;', $htmlResult),
            fn() => $this->assertStringNotContainsString('<b>x</b>', $htmlResult),
        );
    }

    /**
     * Page 1 with subpage 2, which has subpage 3; page 4 beside page 1
     */
    private function tree()
    {
        $page = fn($id, $parent_id, array $children) => array(
            'id' => $id, 'title' => 'Page ' . $id, 'parent_id' => $parent_id, 'ordercolumn' => 1, 'children' => $children,
        );

        return array($page(1, null, array($page(2, 1, array($page(3, 2, array()))))), $page(4, null, array()));
    }

    public function testRenderChildrenOnAPublicPageIsReadOnly(){
        $helper = new WikiHelper($this->container);
        $project = array('id' => 1, 'token' => 'abc');
        $editable = $helper->renderChildren($this->tree(), 0, $project, 3, false);
        $public = $helper->renderChildren($this->tree(), 0, $project, 3, true);

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('action=edit', $editable),
            fn() => $this->assertStringContainsString('action=confirm', $editable),
            fn() => $this->assertStringNotContainsString('action=edit', $public),
            fn() => $this->assertStringNotContainsString('action=confirm', $public),
            fn() => $this->assertStringNotContainsString('sortable-handle', $public),
            fn() => $this->assertSame(4, substr_count($public, 'action=detail_readonly&amp;plugin=wiki&amp;token=abc')),
            fn() => $this->assertStringContainsString('<li class="wikipage selected" data-project-id="1" data-page-id="3"', $public),
        );
    }

    public function testGenerateIndentedChildren(){
        $helper = new WikiHelper($this->container);
        $parents = $helper->generateIndentedChildren($this->tree(), false, 0, 2);
        $all = $helper->generateIndentedChildren($this->tree());
        $subpages = $helper->generateIndentedChildren($this->tree(), false, 1, 0, -1, true);

        $this->assertMultiple(
            // a page cannot be moved below itself, so its whole subtree is left out
            fn() => $this->assertSame(array('', 1, 4), array_keys($parents)),
            fn() => $this->assertSame(array('', 1, 2, 3, 4), array_keys($all)),
            fn() => $this->assertGreaterThan(substr_count($all[1], '&nbsp;'), substr_count($all[2], '&nbsp;')),
            fn() => $this->assertSame(array(2), array_keys($subpages)),
        );
    }
}