<?php

use Kanboard\Core\Http\Request;
use Kanboard\Core\Http\Response;
use Kanboard\Core\ObjectStorage\FileStorage;
use Kanboard\Core\Plugin\Loader;
use Kanboard\Core\Security\Role;
use Kanboard\Model\ProjectModel;
use Kanboard\Model\ProjectUserRoleModel;
use Kanboard\Model\UserModel;

/**
 * Response that keeps what a controller sends instead of printing it.
 */
class RecordingResponse extends Response
{
    public $status = 200;
    public $headers = array();
    public $body = '';

    public function withStatusCode($statusCode)
    {
        $this->status = $statusCode;
        return $this;
    }

    public function withHeader($header, $value)
    {
        $this->headers[$header] = $value;
        return $this;
    }

    public function withContentType($value)
    {
        return $this->withHeader('Content-Type', $value);
    }

    public function withBody($body)
    {
        $this->body = $body;
        return $this;
    }

    public function send()
    {
    }
}

/**
 * Request with a body, which PHP only reads from php://input.
 */
class RequestWithBody extends Request
{
    public $body = '';

    public function getBody()
    {
        return $this->body;
    }
}

/**
 * Two projects with users in each role, and controller actions run like a browser request.
 *
 * Project 1 has a member (user 2) and a viewer (user 3); user 4 only belongs to project 2.
 */
trait ControllerTestTrait
{
    private $member = 2;
    private $viewer = 3;
    private $outsider = 4;
    private $storageDir;

    private function setUpProjects()
    {
        $plugin = new Loader($this->container);
        $plugin->scan();

        $projectModel = new ProjectModel($this->container);
        $userModel = new UserModel($this->container);
        $roleModel = new ProjectUserRoleModel($this->container);

        $this->assertEquals(1, $projectModel->create(array('name' => 'Project')));
        $this->assertEquals(2, $projectModel->create(array('name' => 'Other project')));
        $this->assertEquals($this->member, $userModel->create(array('username' => 'member')));
        $this->assertEquals($this->viewer, $userModel->create(array('username' => 'viewer')));
        $this->assertEquals($this->outsider, $userModel->create(array('username' => 'outsider')));
        $this->assertTrue($roleModel->addUser(1, $this->member, Role::PROJECT_MEMBER));
        $this->assertTrue($roleModel->addUser(1, $this->viewer, Role::PROJECT_VIEWER));
        $this->assertTrue($roleModel->addUser(2, $this->outsider, Role::PROJECT_MEMBER));

        $this->saveConfig(array('persistEditions' => 1));
        $this->loginAs($this->member);
    }

    private function saveConfig(array $values)
    {
        $this->assertTrue($this->container['configModel']->save($values));
        $this->container['memoryCache']->flush();
    }

    private function loginAs($user_id, $role = Role::APP_USER)
    {
        $this->container['userSession']->initialize(array('role' => $role) + $this->container['userModel']->getById($user_id));
        $this->container['memoryCache']->flush();
    }

    private function logout()
    {
        unset($_SESSION['user']);
        $this->container['memoryCache']->flush();
    }

    /**
     * Store attachments in a temporary folder; call removeStorage() in tearDown()
     */
    private function useStorage()
    {
        $this->storageDir = sys_get_temp_dir() . '/wiki-test-' . bin2hex(random_bytes(8));
        mkdir($this->storageDir);
        $this->container['objectStorage'] = new FileStorage($this->storageDir);
    }

    private function removeStorage()
    {
        if ($this->storageDir) {
            \Kanboard\Core\Tool::removeAllFiles($this->storageDir);
            $this->storageDir = null;
        }
    }

    private function get($controller, $action, array $params = array())
    {
        return $this->runAction($controller, $action, new Request($this->container, array('REQUEST_METHOD' => 'GET'), $params));
    }

    /**
     * GET request of a confirmation dialog's button, which has a CSRF token in the URL
     */
    private function confirmed($controller, $action, array $params)
    {
        return $this->get($controller, $action, $params + array('csrf_token' => $this->container['token']->getCSRFToken()));
    }

    private function post($controller, $action, array $params, array $values)
    {
        $values += array('csrf_token' => $this->container['token']->getCSRFToken());

        return $this->runAction($controller, $action, new Request($this->container, array('REQUEST_METHOD' => 'POST'), $params, $values));
    }

    private function runAction($controller, $action, Request $request)
    {
        $class = '\Kanboard\Plugin\Wiki\Controller\\' . $controller;
        $this->container['request'] = $request;
        $this->container['response'] = new RecordingResponse($this->container);

        // files are printed directly, not through the response
        ob_start();
        try {
            (new $class($this->container))->$action();
        } finally {
            $output = ob_get_clean();
        }

        $this->container['response']->body .= $output;

        return $this->container['response'];
    }

    private function assertForbidden(callable $request)
    {
        try {
            $request();
        } catch (\Kanboard\Core\Controller\AccessForbiddenException $e) {
            $this->addToAssertionCount(1);
            return;
        }

        $this->fail('The request was not refused');
    }

    private function wikiUrl($controller, $action, array $params, $absolute = false)
    {
        return htmlspecialchars($this->container['helper']->url->to($controller, $action, array('plugin' => 'wiki') + $params, '', $absolute), ENT_QUOTES);
    }
}
