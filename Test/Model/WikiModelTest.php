<?php


require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
use KanboardTests\units\Base;
use Kanboard\Core\Plugin\Loader;
use Kanboard\Plugin\Wiki\Model\WikiModel;
use Kanboard\Model\ProjectModel;
use Kanboard\Core\Controller\PageNotFoundException;
use Kanboard\Core\Controller\AccessForbiddenException;
use Kanboard\Core\Security\AuthenticationManager;
use Kanboard\Auth\DatabaseAuth;

class WikiModelTest extends Base
{
    use AssertMultipleTrait;

    /**
     * @var Plugin
     */
    protected $plugin;
    private $wikiModel;
    private $db;

    protected function setUp(): void
    {
        parent::setUp();

        $plugin = new Loader($this->container);
        $plugin->scan();
        
        $authManager = new AuthenticationManager($this->container);
        $authManager->register(new DatabaseAuth($this->container));

        $_SESSION['user'] = array('id' => 1, 'username' => 'test', 'role' => 'app-admin');

        // $this->db = $this->createMock(Base::class);
        $this->wikiModel = new WikiModel($this->container);
        
        // $this->wikiModel = new WikiModel($this->container);
    }

    public function testCreation()
    {
        $projectModel = new ProjectModel($this->container);

        $this->assertEquals($projectModel->create(array('name' => 'UnitTest')), 1, 'Failed to create project');

        $project = $projectModel->getById(1);

        // $this->wikiModel = new WikiModel($this->container);
        // create wiki pages

        $titleValue = "Security";
        $contentValue = "Some content";
        $this->assertMultiple(
            fn() => $this->assertEquals(1, $this->wikiModel->createpage($project['id'], $titleValue, $contentValue, '2015-01-01'), 'Failed to a create wiki page on project'),
            fn() => $this->assertEquals(2, $this->wikiModel->createpage($project['id'], "Conventions", 'More content'), 'Failed to an additional create wiki page on project'),
            // grab editions for first wiki page
            fn() => $this->assertEmpty($this->wikiModel->getEditions(1)),
        );

        $values = [
            'title' => $titleValue,
            'content' => $contentValue,
        ];

        // create wiki page edition
        $this->assertTrue($this->container['userSession']->isLogged(), 'Failed to login');

        // result is not a consistent 1. is this true or id for new edition?
        $createEditionResult = $this->wikiModel->createEdition($values, 1, 1);
        // $this->assertEquals($this->wikiModel->createEdition($values, 1, 1), 1, 'Failed to create wiki edition');

        $editions = $this->wikiModel->getEditions(1);
        $this->assertMultiple(
            fn() => $this->assertNotEmpty($editions, 'Failed to get wiki editions'),
            fn() => $this->assertEquals('Security', $editions[0]['title']),
            fn() => $this->assertEquals('Some content', $editions[0]['content']),
        );
    }

    public function testReOrder(){

        $projectModel = new ProjectModel($this->container);

        $this->assertEquals($projectModel->create(array('name' => 'reorder')), 1, 'Failed to create project');

        $project = $projectModel->getById(1);

        // $this->wikiModel = new WikiModel($this->container);

        // create wiki pages
        $this->assertMultiple(
            fn() => $this->assertEquals(1, $this->wikiModel->createpage($project['id'], "Home", "", '2015-01-01'), 'Failed to a create wiki page home on project'),
            ...array_map(
                fn($i) => fn() => $this->assertEquals($i, $this->wikiModel->createpage($project['id'], "Page ". $i, ""), 'Failed to a create wiki page '. $i . ' on project'),
                range(2, 5)
            )
        );

        // reorder
        $this->wikiModel->reorderPages($project['id'], 5, 3);
        // expected by id
        $expectedColumnOrders = [1,2,4,5,3];

        $wikiPages = $this->wikiModel->getWikipages($project['id']);
        $this->assertMultiple(
            fn() => $this->assertEquals(count($expectedColumnOrders), count($wikiPages), 'expected column order count doesn\'t match pages'),
            ...array_map(
                fn($page) => fn() => $this->assertEquals($expectedColumnOrders[$page['id']-1], $page['ordercolumn'], 'Failed to reorder page id:'. $page['id']),
                $wikiPages
            )
        );
    }

    public function testReOrderByIndex(){

        $projectModel = new ProjectModel($this->container);

        $this->assertEquals($projectModel->create(array('name' => 'reorder')), 1, 'Failed to create project');

        $project = $projectModel->getById(1);

        // $this->wikiModel = new WikiModel($this->container);

        // create wiki pages
        $this->assertMultiple(
            fn() => $this->assertEquals(1, $this->wikiModel->createpage($project['id'], "Home", "", '2015-01-01'), 'Failed to a create wiki page home on project'),
            ...array_map(
                fn($i) => fn() => $this->assertEquals($i, $this->wikiModel->createpage($project['id'], "Page ". $i, ""), 'Failed to a create wiki page '. $i . ' on project'),
                range(2, 5)
            )
        );

        // make page 5 a child of home page
        $this->wikiModel->updatepage(array('id' => 5, 'parent_id' => 1, 'title' => 'Page 5', 'editions' => 1, 'content' => 'Some content'), 1, '2015-01-01');

        $childPage = $this->wikiModel->getWikipage(5);

        $this->assertMultiple(
            fn() => $this->assertEquals(5, $childPage['id']),
            fn() => $this->assertEquals(1, $childPage['parent_id']),
            fn() => $this->assertEquals('Page 5', $childPage['title']),
            fn() => $this->assertEquals('Some content', $childPage['content']),
        );

        // reorder
        $this->wikiModel->reorderPagesByIndex($project['id'], 4, 2, null);
        // expected by id
        $expectedColumnOrders = [1,3,4,2];

        $wikiPages = $this->wikiModel->getWikiPagesByParentId($project['id'], null);
        $this->assertMultiple(
            fn() => $this->assertEquals(count($expectedColumnOrders), count($wikiPages), 'expected column order count doesn\'t match pages'),
            ...array_map(
                fn($page) => fn() => $this->assertEquals($expectedColumnOrders[$page['id']-1], $page['ordercolumn'], 'Failed to reorder page id:'. $page['id']),
                $wikiPages
            )
        );
    }
    /*
    public function testGetEditionsReturnsArray()
    {
        $wikiId = 1;
        $expectedResult = [
            ['id' => 1, 'title' => 'My page', 'content' => 'Content of the page', 'edition' => 1]
        ];

        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKI_EDITION_TABLE)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('eq')
        //     ->with('wikipage_id', $wikiId)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('desc')
        //     ->with('edition')
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('findAll')
        //     ->willReturn($expectedResult);

        $result = $this->wikiModel->getEditions($wikiId);
        $this->assertEquals(json_encode($expectedResult), json_encode($result));
    }
        */
    public function testUpdatePageAsksForANewPositionOnlyWhenTheParentChanges()
    {
        $projectModel = new ProjectModel($this->container);
        $this->assertEquals(1, $projectModel->create(array('name' => 'UnitTest')));
        foreach (array('One', 'Two', 'Three') as $i => $title) {
            $this->assertEquals($i + 1, $this->wikiModel->createpage(1, $title, 'content'));
        }

        $this->wikiModel->updatepage(array('id' => 1, 'title' => 'One', 'content' => 'changed'), 2);
        $changed = $this->wikiModel->getWikipage(1);
        $this->wikiModel->updatepage(array('id' => 1, 'title' => 'One', 'content' => 'changed', 'parent_id' => 2), 3);
        $moved = $this->wikiModel->getWikipage(1);

        $this->assertMultiple(
            fn() => $this->assertSame('changed', $changed['content']),
            fn() => $this->assertEquals(1, $changed['ordercolumn']),
            fn() => $this->assertNull($changed['parent_id']),
            fn() => $this->assertEquals(2, $moved['parent_id']),
            fn() => $this->assertEquals(4, $moved['ordercolumn']),
            fn() => $this->assertSame(array('Two', 'Three'), array_column($this->wikiModel->getWikiPagesByParentId(1, null), 'title')),
        );
    }

    public function testPageChangesDispatchEvents()
    {
        $projectModel = new ProjectModel($this->container);
        $this->assertEquals(1, $projectModel->create(array('name' => 'UnitTest')));

        $events = array();
        foreach (array(WikiModel::EVENT_CREATE, WikiModel::EVENT_UPDATE, WikiModel::EVENT_DELETE) as $name) {
            $this->container['dispatcher']->addListener($name, function ($event) use ($name, &$events) {
                $events[] = array($name, $event['wiki']['title'], (int) $event['project']['id']);
            });
        }

        $wiki_id = $this->wikiModel->createpage(1, 'Runbook', 'content');
        $this->wikiModel->updatepage(array('id' => $wiki_id, 'title' => 'Runbook', 'content' => 'changed'), 2);
        $this->assertTrue($this->wikiModel->removepage($wiki_id));

        $this->assertSame(array(
            array(WikiModel::EVENT_CREATE, 'Runbook', 1),
            array(WikiModel::EVENT_UPDATE, 'Runbook', 1),
            array(WikiModel::EVENT_DELETE, 'Runbook', 1),
        ), $events);
    }

    public function testGetSuggestions()
    {
        $projectModel = new ProjectModel($this->container);
        $projectModel->create(array('name' => 'Alpha'));
        $projectModel->create(array('name' => 'Beta'));
        $this->wikiModel->createpage(1, 'Zeta', '');
        $this->wikiModel->createpage(2, 'Other project', '');
        $this->wikiModel->createpage(1, 'Archived', '');
        $this->wikiModel->createpage(1, 'Alpha page', '');
        $this->container['db']->table(WikiModel::WIKITABLE)->eq('id', 3)->update(array('is_active' => 0));

        $this->assertMultiple(
            // only the given projects, active pages, sorted by project then title
            fn() => $this->assertSame(array('4', '1'), array_map('strval', array_column($this->wikiModel->getSuggestions(array(1)), 'id'))),
            fn() => $this->assertSame('Alpha', $this->wikiModel->getSuggestions(array(1))[0]['project_name']),
            fn() => $this->assertSame(array('1'), array_map('strval', array_column($this->wikiModel->getSuggestions(array(1, 2), '1'), 'id'))),
            fn() => $this->assertSame(array(), $this->wikiModel->getSuggestions(array())),
            fn() => $this->assertCount(1, $this->wikiModel->getSuggestions(array(1, 2), '', 1)),
        );
    }

    public function testCreatePageSavesCorrectly()
    {
        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKITABLE)
        //     ->willReturnSelf();

        // $this->db
        //     ->method('persist')
        //     ->willReturn(1);

        $result = $this->wikiModel->createpage(1, 'Test title', 'Test content');

        $this->assertEquals(false, $result);
    }
    /*
    public function testUpdatePageUpdatesCorrectly()
    {
        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKITABLE)
        //     ->willReturnSelf();

        // $this->db
        //     ->method('eq')
        //     ->with('id', 1)
        //     ->willReturnSelf();

        // $this->db
        //     ->method('update')
        //     ->willReturn(true);

        // $result = $this->wikiModel->updatepage(['title' => 'New Title', 'content' => 'New content', 'id' => 1], 1);

        // $this->assertEquals(1, $result);
    }

    public function testRemovePageRemovesCorrectly()
    {
        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKITABLE)
        //     ->willReturnSelf();

        // $this->db
        //     ->method('eq')
        //     ->with('id', 1)
        //     ->willReturnSelf();

        // $this->db
        //     ->method('remove')
        //     ->willReturn(true);
        /*
        $result = $this->wikiModel->removepage(1);

        $this->assertTrue($result);
        
    }

    public function testGetWikipageReturnsCorrectData()
    {
        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKITABLE)
        //     ->willReturnSelf();

        // $this->db
        //     ->method('columns')
        //     ->willReturnSelf();

        // $this->db
        //     ->method('eq')
        //     ->with('id', 1)
        //     ->willReturnSelf();

        $expected = ['id' => 1, 'title' => 'Test'];

        // $this->db
        //     ->method('findOne')
        //     ->willReturn($expected);
        /*
        $result = $this->wikiModel->getWikipage(1);

        $this->assertSame($expected, $result);
        
    }

    public function testGetLatestEditionReturnsArray()
    {
        $wikiId = 1;
        $expectedResult = ['id' => 1, 'title' => 'Page Title', 'edition' => 2];

        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKI_EDITION_TABLE)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('eq')
        //     ->with('wikipage_id', $wikiId)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('desc')
        //     ->with('edition')
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('findOne')
        //     ->willReturn($expectedResult);
        /*
        $result = $this->wikiModel->getLatestEdition($wikiId);
        $this->assertEquals($expectedResult, $result);
        
    }

    public function testRemovePageWithNonExistentIdReturnsFalse()
    {
        $wikiId = 999;

        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKITABLE)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('eq')
        //     ->with('id', $wikiId)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('remove')
        //     ->willReturn(false);
        /*
        $result = $this->wikiModel->removepage($wikiId);
        $this->assertFalse($result);
        
    }

    public function testGetWikipageThrowsPageNotFoundException()
    {
        // $this->db
        //     ->method('findOne')
        //     ->willReturn(null);
        /*
        $this->expectException(\Kanboard\Core\ExternalTask\NotFoundException::class);

        $this->wikiModel->getWiki();
        
    }

    public function testGetWikiPageThrowsPageNotFoundException2()
    {
        $this->expectException(PageNotFoundException::class);
        $wikiId = 999;

        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKITABLE)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('eq')
        //     ->with('id', $wikiId)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('findOne')
        //     ->willReturn(null);
        /*
        $this->wikiModel->getWikipage($wikiId);
        
    }

    public function testCreatePageWithValidData()
    {
        $project_id = 1;
        $title = 'New Page';
        $content = 'Content';
        $date = date('Y-m-d');
        $values = [
            'project_id' => $project_id,
            'title' => $title,
            'content' => $content,
            'date_creation' => $date,
            'ordercolumn' => 1
        ];

        // $this->db
        //     ->expects($this->once())
        //     ->method('table')
        //     ->with(WikiModel::WIKITABLE)
        //     ->willReturn($this->db);

        // $this->db
        //     ->expects($this->once())
        //     ->method('persist')
        //     ->with($values);
        /*
        $result = $this->wikiModel->createpage($project_id, $title, $content, $date);
        $this->assertNotNull($result);
        
    }
    */

    // Additional test cases can be defined here for each method
}