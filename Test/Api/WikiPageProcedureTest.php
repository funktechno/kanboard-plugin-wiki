<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
require_once __DIR__ . '/../ControllerTestTrait.php';

use KanboardTests\units\Base;
use Kanboard\Auth\DatabaseAuth;
use Kanboard\Core\Plugin\Loader;
use Kanboard\Core\Security\AuthenticationManager;
use Kanboard\Model\ProjectModel;
use Kanboard\Plugin\Wiki\Api\Procedure\WikiPageProcedure;

class WikiPageProcedureTest extends Base
{
    use AssertMultipleTrait;
    use ControllerTestTrait;

    private $procedure;
    private $projectModel;

    protected function setUp(): void
    {
        parent::setUp();

        $plugin = new Loader($this->container);
        $plugin->scan();

        $authManager = new AuthenticationManager($this->container);
        $authManager->register(new DatabaseAuth($this->container));

        $_SESSION['user'] = array('id' => 1, 'username' => 'admin', 'role' => 'app-admin');

        $this->procedure = new WikiPageProcedure($this->container);
        $this->projectModel = new ProjectModel($this->container);
    }

    protected function tearDown(): void
    {
        $this->removeStorage();
        parent::tearDown();
    }

    /**
     * Projects and users of ControllerTestTrait, with the API methods and their roles registered
     */
    private function setUpApiProjects()
    {
        $this->container['api'] = new \JsonRPC\Server('{}');
        $plugin = new \Kanboard\Plugin\Wiki\Plugin($this->container);
        $plugin->initialize();
        $this->setUpProjects();
    }

    public function testCreateReadUpdateAndConflictResponses()
    {
        $this->assertEquals(1, $this->projectModel->create(array('name' => 'API Project')));

        $created = $this->procedure->createWikiPage(1, array(
            'title' => 'Runbook',
            'content' => 'Initial',
        ));

        $this->assertMultiple(
            fn() => $this->assertTrue($created['ok']),
            fn() => $this->assertEquals('Runbook', $created['data']['title']),
            fn() => $this->assertEquals(1, $created['data']['revision']),
        );

        $read = $this->procedure->getWikiPage($created['data']['id']);
        $this->assertMultiple(
            fn() => $this->assertTrue($read['ok']),
            fn() => $this->assertEquals('Initial', $read['data']['content']),
        );

        $updated = $this->procedure->updateWikiPage($created['data']['id'], 1, array(
            'content' => 'Updated',
        ));
        $this->assertMultiple(
            fn() => $this->assertTrue($updated['ok']),
            fn() => $this->assertEquals(2, $updated['data']['revision']),
        );

        $conflict = $this->procedure->updateWikiPage($created['data']['id'], 1, array(
            'content' => 'Stale',
        ));
        $this->assertMultiple(
            fn() => $this->assertFalse($conflict['ok']),
            fn() => $this->assertEquals('revision_conflict', $conflict['error']['code']),
            fn() => $this->assertEquals(2, $conflict['error']['details']['currentRevision']),
        );
    }

    public function testListSearchAndRevisionResponses()
    {
        $this->assertEquals(1, $this->projectModel->create(array('name' => 'Search Project')));
        $created = $this->procedure->createWikiPage(1, array(
            'title' => 'Deployment Notes',
            'content' => 'Blue green deployment',
        ));
        $this->assertTrue($created['ok']);

        $listed = $this->procedure->getWikiPages(1);
        $search = $this->procedure->searchWikiPages(1, 'green');
        $revisions = $this->procedure->getWikiPageRevisions($created['data']['id']);
        $this->assertMultiple(
            fn() => $this->assertTrue($listed['ok']),
            fn() => $this->assertEquals(1, $listed['data']['pagination']['total']),
            fn() => $this->assertTrue($search['ok']),
            fn() => $this->assertEquals('Deployment Notes', $search['data']['pages'][0]['title']),
            fn() => $this->assertTrue($revisions['ok']),
            fn() => $this->assertEquals(1, $revisions['data']['pagination']['total']),
        );
    }

    public function testArchiveAndRestorePage()
    {
        $this->setUpApiProjects();
        $page = $this->procedure->createWikiPage(1, array('title' => 'Runbook', 'content' => 'x'))['data'];

        $archived = $this->procedure->archiveWikiPage($page['id'], $page['revision']);
        $hidden = $this->procedure->getWikiPages(1);
        $listed = $this->procedure->getWikiPages(1, array('include_archived' => true));
        $restored = $this->procedure->restoreWikiPage($page['id'], $archived['data']['revision']);

        $this->assertMultiple(
            fn() => $this->assertTrue($archived['data']['archived']),
            fn() => $this->assertSame(0, $hidden['data']['pagination']['total']),
            fn() => $this->assertSame(1, $listed['data']['pagination']['total']),
            fn() => $this->assertFalse($restored['data']['archived']),
            fn() => $this->assertSame(1, $this->procedure->getWikiPages(1)['data']['pagination']['total']),
        );
    }

    public function testRestoreRevision()
    {
        $this->setUpApiProjects();
        $page = $this->procedure->createWikiPage(1, array('title' => 'Runbook', 'content' => 'First'))['data'];
        $this->procedure->updateWikiPage($page['id'], 1, array('content' => 'Second'));

        $missing = $this->procedure->restoreWikiPageRevision($page['id'], 2, 9);
        $stale = $this->procedure->restoreWikiPageRevision($page['id'], 1, 1);
        $restored = $this->procedure->restoreWikiPageRevision($page['id'], 2, 1);

        $this->assertMultiple(
            fn() => $this->assertSame('not_found', $missing['error']['code']),
            fn() => $this->assertSame('revision_conflict', $stale['error']['code']),
            fn() => $this->assertSame('First', $restored['data']['content']),
            fn() => $this->assertSame(3, $restored['data']['revision']),
        );
    }

    public function testInvalidPagesAreRejected()
    {
        $this->setUpApiProjects();
        $invalid = array(
            array('content' => 'no title'),
            array('title' => '  ', 'content' => 'x'),
            array('title' => str_repeat('x', 256), 'content' => 'x'),
            array('title' => 'Runbook', 'content' => array('x')),
        );

        foreach ($invalid as $page) {
            $this->assertSame('validation_failed', $this->procedure->createWikiPage(1, $page)['error']['code']);
        }
        $this->assertSame('not_found', $this->procedure->createWikiPage(99, array('title' => 'x', 'content' => 'x'))['error']['code']);
        $this->assertSame(0, $this->procedure->getWikiPages(1)['data']['pagination']['total']);
    }

    public function testFileUploadDownloadAndRemove()
    {
        $this->setUpApiProjects();
        $this->useStorage();
        $page = $this->procedure->createWikiPage(1, array('title' => 'Runbook', 'content' => 'x'))['data'];

        $file = $this->procedure->createWikiPageFile($page['id'], '../../notes.txt', base64_encode('Some notes'))['data'];
        $listed = $this->procedure->getWikiPageFiles($page['id']);
        $downloaded = $this->procedure->downloadWikiPageFile($file['id']);
        $invalid = $this->procedure->createWikiPageFile($page['id'], 'notes.txt', 'not base64!');
        $removed = $this->procedure->removeWikiPageFile($file['id']);

        $this->assertMultiple(
            fn() => $this->assertSame('notes.txt', $file['name']),
            fn() => $this->assertSame(array('notes.txt'), array_column($listed['data']['files'], 'name')),
            fn() => $this->assertSame('Some notes', base64_decode($downloaded['data']['blob'])),
            fn() => $this->assertSame('validation_failed', $invalid['error']['code']),
            fn() => $this->assertTrue($removed['ok']),
            fn() => $this->assertSame('not_found', $this->procedure->downloadWikiPageFile($file['id'])['error']['code']),
        );
    }

    public function testAccessByProjectRole()
    {
        $this->setUpApiProjects();
        $page = $this->procedure->createWikiPage(1, array('title' => 'Runbook', 'content' => 'First'))['data'];
        $id = $page['id'];
        $writes = array(
            fn() => $this->procedure->updateWikiPage($id, 1, array('content' => 'Changed')),
            fn() => $this->procedure->archiveWikiPage($id, 1),
            fn() => $this->procedure->restoreWikiPageRevision($id, 1, 1),
            fn() => $this->procedure->createWikiPageFile($id, 'a.txt', base64_encode('a')),
        );

        $this->loginAs($this->viewer);
        $this->assertSame('First', $this->procedure->getWikiPage($id)['data']['content']);
        $this->assertTrue($this->procedure->getWikiPageRevisions($id)['ok']);
        foreach ($writes as $write) {
            $this->assertSame('not_found', $write()['error']['code']);
        }

        $this->loginAs($this->outsider);
        $this->assertSame('not_found', $this->procedure->getWikiPage($id)['error']['code']);
        $this->assertSame('not_found', $this->procedure->getWikiPageRevisions($id)['error']['code']);
        foreach ($writes as $write) {
            $this->assertSame('not_found', $write()['error']['code']);
        }

        $this->expectException('JsonRPC\Exception\AccessDeniedException');
        $this->procedure->getWikiPages(1);
    }

    public function testJsonRpcRegistrationExposesOnlyPublicWikiProcedures()
    {
        $this->assertEquals(1, $this->projectModel->create(array('name' => 'Dispatch Project')));

        $this->container['api'] = new \JsonRPC\Server('{}');
        $plugin = new \Kanboard\Plugin\Wiki\Plugin($this->container);
        $plugin->initialize();
        $handler = $this->container['api']->getProcedureHandler();
        $listed = $handler->executeProcedure('getWikiPages', array('project_id' => 1));

        $this->assertTrue($listed['ok']);

        $this->expectException('BadFunctionCallException');
        $handler->executeProcedure('changeArchiveState', array(
            'pageId' => 1,
            'expectedRevision' => 1,
            'archived' => true,
            'method' => 'getWikiPage',
        ));
    }
}
