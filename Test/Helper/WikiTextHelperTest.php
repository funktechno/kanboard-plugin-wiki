<?php

require_once 'tests/units/Base.php';
require_once __DIR__ . '/../AssertMultipleTrait.php';
use KanboardTests\units\Base;
use Kanboard\Core\Plugin\Loader;
use Kanboard\Helper\TextHelper;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\TaskCreationModel;
use Kanboard\Plugin\Wiki\Helper\WikiTextHelper;

/**
 * WikiTextHelper replaces Kanboard's own text helper, so it has to accept every call Kanboard makes.
 */
class WikiTextHelperTest extends Base
{
    use AssertMultipleTrait;

    private $text;
    private $core;
    private $publicTask;

    protected function setUp(): void
    {
        parent::setUp();

        $plugin = new Loader($this->container);
        $plugin->scan();

        $_SESSION['user'] = array('id' => 1, 'username' => 'admin', 'role' => 'app-admin');

        // task 1 in public project 1, task 2 in public project 2
        $projectModel = new ProjectModel($this->container);
        $taskCreationModel = new TaskCreationModel($this->container);
        foreach (array(1, 2) as $id) {
            $this->assertEquals($id, $projectModel->create(array('name' => 'Project ' . $id)));
            $this->assertTrue($projectModel->enablePublicAccess($id));
            $this->assertEquals($id, $taskCreationModel->create(array('project_id' => $id, 'title' => 'Task ' . $id)));
        }

        $this->publicTask = 'token=' . $projectModel->getById(1)['token'] . '&amp;task_id=1"';
        $this->text = $this->container['helper']->text;
        $this->core = new TextHelper($this->container);
    }

    public function testReplacesTheCoreTextHelper()
    {
        $this->assertMultiple(
            fn() => $this->assertInstanceOf(WikiTextHelper::class, $this->text),
            fn() => $this->assertInstanceOf(TextHelper::class, $this->text),
        );
    }

    public function testMarkdownWithOneArgument()
    {
        $this->assertMultiple(
            fn() => $this->assertStringContainsString('action=show&amp;task_id=1"', $this->text->markdown('See #1')),
            fn() => $this->assertSame($this->core->markdown('See #1'), $this->text->markdown('See #1')),
            fn() => $this->assertSame('', $this->text->markdown(null)),
        );
    }

    public function testMarkdownWithTwoArguments()
    {
        $this->assertMultiple(
            fn() => $this->assertStringContainsString('action=show&amp;task_id=1"', $this->text->markdown('See #1', false)),
            fn() => $this->assertSame($this->core->markdown('See #1', false), $this->text->markdown('See #1', false)),
            // without a project, whether the task is linked depends on the Kanboard version
            fn() => $this->assertStringNotContainsString('action=show', $this->text->markdown('See #1', true)),
            fn() => $this->assertSame($this->core->markdown('See #1', true), $this->text->markdown('See #1', true)),
        );
    }

    public function testMarkdownWithThreeArguments()
    {
        $this->assertMultiple(
            fn() => $this->assertStringContainsString('action=show&amp;task_id=1"', $this->text->markdown('See #1', false, 1)),
            fn() => $this->assertStringContainsString($this->publicTask, $this->text->markdown('See #1', true, 1)),
            fn() => $this->assertSame($this->core->markdown('See #1', true, 1), $this->text->markdown('See #1', true, 1)),
            // the task of another project: Kanboard >= 1.2.59 gives no public link
            fn() => $this->assertSame($this->core->markdown('See #2', true, 1), $this->text->markdown('See #2', true, 1)),
        );
    }

    public function testCoreTemplatesRenderThroughTheHelper()
    {
        $task = array('id' => 1, 'project_id' => 1, 'description' => 'See #1 and **bold**');
        $html = $this->container['template']->render('task/description', array('task' => $task, 'is_public' => true));

        $this->assertMultiple(
            fn() => $this->assertStringContainsString($this->publicTask, $html),
            fn() => $this->assertStringContainsString('<strong>bold</strong>', $html),
        );
    }
}
