<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
require_once __DIR__ . '/../ControllerTestTrait.php';

use Kanboard\Model\ProjectModel;
use Kanboard\Model\TaskCreationModel;
use Kanboard\Plugin\Wiki\Model\WikiFileModel;
use Kanboard\Plugin\Wiki\Model\WikiModel;
use KanboardTests\units\Base;

class WikiControllerTest extends Base
{
    use AssertMultipleTrait;
    use ControllerTestTrait;

    private $wikiModel;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpProjects();
        $this->wikiModel = new WikiModel($this->container);
    }

    /**
     * Page saved through the form, so it has its first edition
     */
    private function createPage($title = 'Runbook', $content = 'First text')
    {
        $this->post('WikiController', 'save', array('project_id' => 1), array('title' => $title, 'content' => $content));
        $pages = $this->wikiModel->getWikipages(1);

        return (int) max(array_column($pages, 'id'));
    }

    private function updatePage($wiki_id, array $values)
    {
        return $this->post('WikiController', 'update', array('wiki_id' => $wiki_id), $values + array('id' => $wiki_id));
    }

    private function editionNumbers($wiki_id)
    {
        return array_column($this->wikiModel->getEditions($wiki_id), 'edition');
    }

    private function enablePublicAccess()
    {
        $projectModel = new ProjectModel($this->container);
        $this->assertTrue($projectModel->enablePublicAccess(1));

        return $projectModel->getById(1)['token'];
    }

    public function testSaveCreatesThePageAndItsFirstEdition()
    {
        $response = $this->post('WikiController', 'save', array('project_id' => 1), array('title' => 'Runbook', 'content' => 'First text', 'project_id' => 2));
        $page = $this->wikiModel->getWikipage(1);

        $this->assertMultiple(
            fn() => $this->assertArrayHasKey('Location', $response->headers),
            fn() => $this->assertSame('Runbook', $page['title']),
            fn() => $this->assertSame('First text', $page['content']),
            fn() => $this->assertEquals(1, $page['project_id'], 'the project comes from the URL, not from the form'),
            fn() => $this->assertEquals($this->member, $page['creator_id']),
            fn() => $this->assertSame(array(1), $this->editionNumbers(1)),
        );
    }

    public function testSaveWithoutTitleShowsTheFormAgain()
    {
        $response = $this->post('WikiController', 'save', array('project_id' => 1), array('title' => '', 'content' => 'Typed text'));

        $this->assertMultiple(
            fn() => $this->assertArrayNotHasKey('Location', $response->headers),
            fn() => $this->assertStringContainsString('form-errors', $response->body),
            fn() => $this->assertStringContainsString('Typed text', $response->body),
            fn() => $this->assertEmpty($this->wikiModel->getWikipages(1)),
        );
    }

    public function testSaveWithoutCSRFTokenCreatesNothing()
    {
        $this->post('WikiController', 'save', array('project_id' => 1), array('title' => 'Forged', 'content' => 'x', 'csrf_token' => 'wrong'));

        $this->assertEmpty($this->wikiModel->getWikipages(1));
    }

    public function testUpdateChangesThePageAndAddsAnEdition()
    {
        $wiki_id = $this->createPage();
        $response = $this->updatePage($wiki_id, array('title' => 'New title', 'content' => 'Second text'));
        $page = $this->wikiModel->getWikipage($wiki_id);
        $editions = $this->wikiModel->getEditions($wiki_id);

        $this->assertMultiple(
            fn() => $this->assertArrayHasKey('Location', $response->headers),
            fn() => $this->assertSame('New title', $page['title']),
            fn() => $this->assertSame('Second text', $page['content']),
            fn() => $this->assertEquals(2, $page['current_edition']),
            fn() => $this->assertSame(array(2, 1), array_column($editions, 'edition')),
            fn() => $this->assertSame(array('Second text', 'First text'), array_column($editions, 'content')),
        );
    }

    public function testUpdateWithoutTitleKeepsThePage()
    {
        $wiki_id = $this->createPage();
        $response = $this->updatePage($wiki_id, array('title' => '', 'content' => 'Second text'));

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('form-errors', $response->body),
            fn() => $this->assertSame('First text', $this->wikiModel->getWikipage($wiki_id)['content']),
            fn() => $this->assertSame(array(1), $this->editionNumbers($wiki_id)),
        );
    }

    public function testUpdateMovesThePageUnderAParentOfTheSameProjectOnly()
    {
        $parent_id = $this->createPage('Parent');
        $wiki_id = $this->createPage('Child');
        $foreign_id = $this->wikiModel->createpage(2, 'Foreign', 'x');

        $this->updatePage($wiki_id, array('title' => 'Child', 'content' => 'x', 'parent_id' => $parent_id));
        $this->assertEquals($parent_id, $this->wikiModel->getWikipage($wiki_id)['parent_id']);

        $this->assertForbidden(fn() => $this->updatePage($wiki_id, array('title' => 'Child', 'content' => 'x', 'parent_id' => $foreign_id)));
        $this->assertEquals($parent_id, $this->wikiModel->getWikipage($wiki_id)['parent_id']);
    }

    public function testOnlyMembersEdit()
    {
        $wiki_id = $this->createPage();

        foreach (array($this->viewer, $this->outsider) as $user_id) {
            $this->loginAs($user_id);
            $this->assertForbidden(fn() => $this->get('WikiController', 'edit', array('wiki_id' => $wiki_id)));
            $this->assertForbidden(fn() => $this->updatePage($wiki_id, array('title' => 'Changed', 'content' => 'Changed')));
        }

        $this->assertSame('Runbook', $this->wikiModel->getWikipage($wiki_id)['title']);
    }

    public function testRemoveDeletesThePageWithItsEditionsAndFiles()
    {
        $wiki_id = $this->createPage();
        $kept_id = $this->createPage('Kept');
        $wikiFileModel = new WikiFileModel($this->container);
        $file_id = $wikiFileModel->create($wiki_id, 'notes.txt', 'wikipages/notes', 5);
        $kept_file_id = $wikiFileModel->create($kept_id, 'kept.txt', 'wikipages/kept', 5);

        $this->confirmed('WikiController', 'remove', array('project_id' => 1, 'wiki_id' => $wiki_id));

        $this->assertMultiple(
            fn() => $this->assertNull($this->wikiModel->getWikipage($wiki_id)),
            fn() => $this->assertEmpty($this->wikiModel->getEditions($wiki_id)),
            fn() => $this->assertEmpty($wikiFileModel->getById($file_id)),
            fn() => $this->assertSame('Kept', $this->wikiModel->getWikipage($kept_id)['title']),
            fn() => $this->assertSame(array(1), $this->editionNumbers($kept_id)),
            fn() => $this->assertNotEmpty($wikiFileModel->getById($kept_file_id)),
        );
    }

    public function testRemoveNeedsACSRFTokenAndTheRightProject()
    {
        $wiki_id = $this->createPage();

        $this->assertForbidden(fn() => $this->get('WikiController', 'remove', array('project_id' => 1, 'wiki_id' => $wiki_id)));
        $this->assertForbidden(fn() => $this->confirmed('WikiController', 'remove', array('project_id' => 2, 'wiki_id' => $wiki_id)));
        $this->assertNotEmpty($this->wikiModel->getWikipage($wiki_id));
    }

    public function testRestoreBringsBackAnOldEdition()
    {
        $wiki_id = $this->createPage();
        $this->updatePage($wiki_id, array('title' => 'New title', 'content' => 'Second text'));

        $response = $this->confirmed('WikiController', 'restore', array('project_id' => 1, 'wiki_id' => $wiki_id, 'edition' => 1));
        $page = $this->wikiModel->getWikipage($wiki_id);

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('action=detail', $response->headers['Location']),
            fn() => $this->assertSame('Runbook', $page['title']),
            fn() => $this->assertSame('First text', $page['content']),
            fn() => $this->assertEquals(3, $page['current_edition']),
            fn() => $this->assertSame(array(3, 2, 1), $this->editionNumbers($wiki_id)),
        );
    }

    public function testRestoreOfAnUnknownEditionChangesNothing()
    {
        $wiki_id = $this->createPage();
        $response = $this->confirmed('WikiController', 'restore', array('project_id' => 1, 'wiki_id' => $wiki_id, 'edition' => 9));

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('action=editions', $response->headers['Location']),
            fn() => $this->assertSame('First text', $this->wikiModel->getWikipage($wiki_id)['content']),
            fn() => $this->assertSame(array(1), $this->editionNumbers($wiki_id)),
        );
    }

    public function testPurgeRemovesAnOldEditionButNotTheCurrentOne()
    {
        $wiki_id = $this->createPage();
        $this->updatePage($wiki_id, array('title' => 'Runbook', 'content' => 'Second text'));

        $this->confirmed('WikiController', 'purge', array('project_id' => 1, 'wiki_id' => $wiki_id, 'edition' => 2));
        $this->assertSame(array(2, 1), $this->editionNumbers($wiki_id));

        $this->confirmed('WikiController', 'purge', array('project_id' => 1, 'wiki_id' => $wiki_id, 'edition' => 1));
        $this->assertSame(array(2), $this->editionNumbers($wiki_id));
        $this->assertSame('Second text', $this->wikiModel->getLatestEdition($wiki_id)['content']);
    }

    public function testEditionActionsNeedACSRFTokenAndTheRightProject()
    {
        $wiki_id = $this->createPage();
        $this->updatePage($wiki_id, array('title' => 'Runbook', 'content' => 'Second text'));

        foreach (array('restore', 'purge') as $action) {
            $this->assertForbidden(fn() => $this->get('WikiController', $action, array('project_id' => 1, 'wiki_id' => $wiki_id, 'edition' => 1)));
            $this->assertForbidden(fn() => $this->confirmed('WikiController', $action, array('project_id' => 2, 'wiki_id' => $wiki_id, 'edition' => 1)));
        }

        $this->assertSame(array(2, 1), $this->editionNumbers($wiki_id));
        $this->assertSame('Second text', $this->wikiModel->getWikipage($wiki_id)['content']);
    }

    public function testPagesOfOtherProjectsAreRefused()
    {
        $foreign_id = $this->wikiModel->createpage(2, 'Foreign', 'x');

        foreach (array('detail', 'editions', 'confirm', 'confirm_restore', 'confirm_purge') as $action) {
            $this->assertForbidden(fn() => $this->get('WikiController', $action, array('project_id' => 1, 'wiki_id' => $foreign_id, 'edition' => 1)));
        }
    }

    public function testDetailRendersThePage()
    {
        $wiki_id = $this->createPage('A <b>title</b>', "**bold** <script>alert(1)</script> wiki:1 #7");
        $html = $this->get('WikiController', 'detail', array('project_id' => 1, 'wiki_id' => $wiki_id))->body;

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('<h2>A &lt;b&gt;title&lt;/b&gt;</h2>', $html),
            fn() => $this->assertStringContainsString('<strong>bold</strong>', $html),
            fn() => $this->assertStringNotContainsString('<script>alert(1)', $html),
            fn() => $this->assertStringContainsString('class="wiki-link"', $html),
            fn() => $this->assertStringContainsString('action=show&amp;task_id=7"', $html),
            fn() => $this->assertStringContainsString($this->wikiUrl('WikiController', 'confirm', array('project_id' => 1, 'wiki_id' => $wiki_id)), $html),
        );
    }

    public function testEditionsShowsEveryEdition()
    {
        $wiki_id = $this->createPage('Old title', 'First **text**');
        $this->updatePage($wiki_id, array('title' => 'New title', 'content' => 'Second **text**'));
        $html = $this->get('WikiController', 'editions', array('project_id' => 1, 'wiki_id' => $wiki_id))->body;

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('id="edition-1"', $html),
            fn() => $this->assertStringContainsString('id="edition-2"', $html),
            fn() => $this->assertStringContainsString('<p>First <strong>text</strong></p>', $html),
            fn() => $this->assertStringContainsString('<p>Second <strong>text</strong></p>', $html),
            fn() => $this->assertStringContainsString('<del class="wiki-diff-removed">Old title</del>', $html),
        );
    }

    public function testShowAndIndexListOnlyReachablePages()
    {
        $this->createPage('Deployment', 'Blue green');
        $this->createPage('Holidays', 'Calendar');
        $this->wikiModel->createpage(2, 'Foreign', 'Blue');

        $project = $this->get('WikiController', 'show', array('project_id' => 1))->body;
        $all = $this->get('WikiController', 'index')->body;
        $found = $this->get('WikiController', 'index', array('search' => 'blue'))->body;

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('Deployment', $project),
            fn() => $this->assertStringNotContainsString('Foreign', $project),
            fn() => $this->assertStringContainsString('Deployment', $all),
            fn() => $this->assertStringContainsString('Holidays', $all),
            fn() => $this->assertStringNotContainsString('Foreign', $all),
            fn() => $this->assertStringContainsString('Deployment', $found),
            fn() => $this->assertStringNotContainsString('Holidays', $found),
        );
    }

    public function testPublicPageRendersReadOnly()
    {
        $taskCreationModel = new TaskCreationModel($this->container);
        $this->assertEquals(1, $taskCreationModel->create(array('project_id' => 1, 'title' => 'Task')));
        $wiki_id = $this->createPage('Runbook', 'See #1, wiki:1 and **bold**');
        $token = $this->enablePublicAccess();
        $this->loginAs($this->outsider); // no role in the project, only the token

        $html = $this->get('WikiController', 'detail_readonly', array('token' => $token, 'wiki_id' => $wiki_id))->body;

        $this->assertMultiple(
            fn() => $this->assertStringContainsString('<strong>bold</strong>', $html),
            fn() => $this->assertStringContainsString('token=' . $token . '&amp;task_id=1"', $html, 'tasks of the project are linked with its token'),
            fn() => $this->assertStringContainsString($this->wikiUrl('WikiController', 'detail_readonly', array('token' => $token, 'wiki_id' => 1), true) . '" class="wiki-link"', $html),
            fn() => $this->assertStringNotContainsString('action=edit', $html),
            fn() => $this->assertStringNotContainsString('action=confirm', $html),
            fn() => $this->assertStringContainsString('Runbook', $this->get('WikiController', 'readonly', array('token' => $token))->body),
        );
    }

    public function testPublicPagesNeedAValidTokenAndAnActivePageOfTheProject()
    {
        $wiki_id = $this->createPage();
        $archived_id = $this->createPage('Archived');
        $this->container['db']->table(WikiModel::WIKITABLE)->eq('id', $archived_id)->update(array('is_active' => 0));
        $foreign_id = $this->wikiModel->createpage(2, 'Foreign', 'x');
        $token = $this->enablePublicAccess();
        $this->logout();

        foreach (array('', 'wrong') as $wrong) {
            $this->assertForbidden(fn() => $this->get('WikiController', 'readonly', array('token' => $wrong)));
            $this->assertForbidden(fn() => $this->get('WikiController', 'detail_readonly', array('token' => $wrong, 'wiki_id' => $wiki_id)));
        }
        foreach (array($archived_id, $foreign_id, 999) as $id) {
            $this->assertForbidden(fn() => $this->get('WikiController', 'detail_readonly', array('token' => $token, 'wiki_id' => $id)));
        }

        $this->saveConfig(array('wiki_public_access' => 0));
        $this->assertForbidden(fn() => $this->get('WikiController', 'readonly', array('token' => $token)));
        $this->assertForbidden(fn() => $this->get('WikiController', 'detail_readonly', array('token' => $token, 'wiki_id' => $wiki_id)));
    }
}
