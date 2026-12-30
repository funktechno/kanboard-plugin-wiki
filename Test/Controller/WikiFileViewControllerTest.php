<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
require_once __DIR__ . '/../ControllerTestTrait.php';

use Kanboard\Core\Controller\PageNotFoundException;
use Kanboard\Model\ProjectModel;
use Kanboard\Plugin\Wiki\Model\WikiFileModel;
use Kanboard\Plugin\Wiki\Model\WikiModel;
use KanboardTests\units\Base;

/**
 * Attachments for project users (WikiFileViewController) and for visitors of a public wiki (WikiPublicFileController)
 */
class WikiFileViewControllerTest extends Base
{
    use AssertMultipleTrait;
    use ControllerTestTrait;

    private $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProjects();
        $this->useStorage();

        $wikiModel = new WikiModel($this->container);
        $wikiFileModel = new WikiFileModel($this->container);
        $wiki_id = $wikiModel->createpage(1, 'Runbook', 'content');
        $this->file = array('file_id' => $wikiFileModel->uploadContent($wiki_id, 'notes.md', base64_encode('Some **notes**')));
        $this->assertEquals(1, $this->file['file_id']);
    }

    protected function tearDown(): void
    {
        $this->removeStorage();
        parent::tearDown();
    }

    public function testProjectUsersOpenTheFile()
    {
        $this->loginAs($this->viewer);
        $download = $this->get('WikiFileViewController', 'download', $this->file);
        $preview = $this->get('WikiFileViewController', 'show', $this->file);

        $this->assertMultiple(
            fn() => $this->assertSame('Some **notes**', $download->body),
            fn() => $this->assertStringContainsString('notes.md', $download->headers['Content-Disposition']),
            fn() => $this->assertStringContainsString('<p>Some <strong>notes</strong></p>', $preview->body),
        );
    }

    public function testOtherUsersAreRefused()
    {
        foreach (array('show', 'image', 'browser', 'thumbnail', 'download') as $action) {
            $this->loginAs($this->outsider);
            $this->assertForbidden(fn() => $this->get('WikiFileViewController', $action, $this->file));
            $this->assertForbidden(fn() => $this->get('WikiFileViewController', $action, $this->file + array('project_id' => 2)));
            $this->logout();
            $this->assertForbidden(fn() => $this->get('WikiFileViewController', $action, $this->file));
        }
    }

    public function testMissingFileIsNotFound()
    {
        $this->expectException(PageNotFoundException::class);
        $this->get('WikiFileViewController', 'show', array('file_id' => 999));
    }

    public function testPublicFilesNeedTheSettingAndTheProjectToken()
    {
        $projectModel = new ProjectModel($this->container);
        $this->assertTrue($projectModel->enablePublicAccess(1));
        $this->assertTrue($projectModel->enablePublicAccess(2));
        $params = $this->file + array('token' => $projectModel->getById(1)['token']);
        $otherToken = $this->file + array('token' => $projectModel->getById(2)['token']);
        $this->logout();

        // public attachments are off by default
        $this->assertForbidden(fn() => $this->get('WikiPublicFileController', 'download', $params));

        $this->saveConfig(array('wiki_public_attachments' => 1));
        $this->assertSame('Some **notes**', $this->get('WikiPublicFileController', 'download', $params)->body);
        $this->assertForbidden(fn() => $this->get('WikiPublicFileController', 'download', $this->file));
        $this->assertForbidden(fn() => $this->get('WikiPublicFileController', 'download', $otherToken));
        $this->assertForbidden(fn() => $this->get('WikiPublicFileController', 'show', $params));
    }
}
