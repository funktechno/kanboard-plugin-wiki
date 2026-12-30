<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../ControllerTestTrait.php';

use Kanboard\Auth\DatabaseAuth;
use Kanboard\Core\Http\Request;
use Kanboard\Core\Plugin\Loader;
use Kanboard\Core\Security\AuthenticationManager;
use Kanboard\Core\Security\Role;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\UserModel;
use Kanboard\Plugin\Wiki\Controller\WikiFileController;
use Kanboard\Plugin\Wiki\Model\WikiFileModel;
use Kanboard\Plugin\Wiki\Model\WikiModel;
use KanboardTests\units\Base;

class WikiFileControllerTest extends Base
{
    use ControllerTestTrait;

    private $projectModel;
    private $userModel;
    private $wikiModel;

    protected function setUp(): void
    {
        parent::setUp();

        $plugin = new Loader($this->container);
        $plugin->scan();

        $authManager = new AuthenticationManager($this->container);
        $authManager->register(new DatabaseAuth($this->container));

        $this->projectModel = new ProjectModel($this->container);
        $this->userModel = new UserModel($this->container);
        $this->wikiModel = new WikiModel($this->container);
    }

    public function testAttachmentFormRequiresAccessToOwningProjectWhenProjectIdIsMissing()
    {
        $wikiId = $this->createPrivateWikiPage();
        $this->buildRequest(array('wiki_id' => $wikiId));
        $this->loginAsBobWithoutProjectAccess();

        $controller = new WikiFileController($this->container);

        $this->expectException('Kanboard\Core\Controller\AccessForbiddenException');
        $controller->create();
    }

    public function testRemoveOnlyDeletesFilesOfThePage()
    {
        $this->setUpProjects();
        $wikiFileModel = new WikiFileModel($this->container);
        $wiki_id = $this->wikiModel->createpage(1, 'Runbook', 'content');
        $other_id = $this->wikiModel->createpage(1, 'Other page', 'content');
        $file_id = $wikiFileModel->create($wiki_id, 'notes.txt', 'wikipages/notes', 5);
        $other_file_id = $wikiFileModel->create($other_id, 'other.txt', 'wikipages/other', 5);
        $page = array('project_id' => 1, 'wiki_id' => $wiki_id);

        $this->assertForbidden(fn() => $this->get('WikiFileController', 'remove', $page + array('file_id' => $file_id)));
        $this->assertForbidden(fn() => $this->get('WikiFileController', 'confirm', $page + array('file_id' => $other_file_id)));
        $this->confirmed('WikiFileController', 'remove', $page + array('file_id' => $other_file_id));
        $this->assertNotEmpty($wikiFileModel->getById($file_id));
        $this->assertNotEmpty($wikiFileModel->getById($other_file_id));

        $this->loginAs($this->viewer);
        $this->assertForbidden(fn() => $this->confirmed('WikiFileController', 'remove', $page + array('file_id' => $file_id)));

        $this->loginAs($this->member);
        $this->confirmed('WikiFileController', 'remove', $page + array('file_id' => $file_id));
        $this->assertEmpty($wikiFileModel->getById($file_id));
    }

    private function createPrivateWikiPage()
    {
        $this->assertEquals(1, $this->projectModel->create(array('name' => 'Private Project')));

        return $this->wikiModel->createpage(1, 'Private Runbook', 'Secret content');
    }

    private function loginAsBobWithoutProjectAccess()
    {
        $this->assertEquals(2, $this->userModel->create(array('username' => 'bob')));

        $_SESSION['user'] = array(
            'id' => 2,
            'role' => Role::APP_USER,
            'username' => 'bob',
        );
    }

    private function buildRequest(array $params)
    {
        $this->container['request'] = new Request($this->container, array('REQUEST_METHOD' => 'GET'), $params);
    }
}
