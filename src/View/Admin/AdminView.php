<?php

namespace App\View\Admin;

use App\View\AbstractView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminView extends AbstractView
{
    public function __construct()
    {
    }

    public function handler(Request $request)
    {
        $this->user = $request->attributes->get('user');
        $event = $request->attributes->get('event');

        if ($request->isMethod('POST')) {
            $post = $request->request->all();

            if (in_array('btnUpdate', array_keys($post))) {
                $userName = $post['selectUser'];
                $pw = $post['passwordInput'];

                if (!empty($pw)) {

                    $user = $this->sr->getUserByName($userName);

                    if (is_null($user)) {
                        $userData = array(
                            'name' => $userName,
                            'enabled' => false,
                        );
                    } else {
                        $userData = array(
                            'name' => $user->name,
                            'enabled' => $user->enabled,
                        );
                    }

                    $userData['hash'] = password_hash($pw, PASSWORD_BCRYPT);

                    $this->sr->setUser($userData);

                    $this->msg = "$userName password has been updated.";
                    $this->msgStyle = "color:#000000";
                } else {
                    $this->msg = "Password may not be blank.";
                    $this->msgStyle = "color:#FF0000";
                }

                return 'Update';

            } elseif (in_array('btnDone', array_keys($post))) {

                return 'Done';

            } elseif (in_array('btnExport', array_keys($post))) {

                $this->msg = null;

                return 'SchedTemplateExport';

            } elseif (in_array('btnImport', array_keys($post))) {

                $this->msg = null;

                return 'SchedImport';

            } elseif (in_array('btnExportLog', array_keys($post))) {

                $this->msg = null;

                return 'ExportLog';

            } elseif (in_array('btnLogItem', array_keys($post))) {

                if (!empty($post['logNote'])) {
                    $projectKey = !is_null($event) ? $event->projectKey : '';
                    $msg = $this->user->name.': '.$post['logNote'];
                    $this->sr->logInfo($projectKey, $msg);
                }
            } elseif (in_array('btnUpdateAssignors', array_keys($post))) {
                $users = [];
                $keys = [];
                foreach ($post as $item => $type) {
                    $item = str_replace('_', ' ', $item);
                    switch ($type) {
                        case 'user':
                            $users[] = $this->sr->getUserByName($item);
                            break;
                        case 'event':
                            $keys[] = $this->sr->getEventByLabel($item)->projectKey;
                            break;
                    }
                }

                foreach ($users as $user) {
                    $this->sr->updateUserEvents($user->id, $keys);
                }

                //Ensure Admin has access to all events
                $user = $this->sr->getUserByName('Super Admin');
                $events = $this->sr->getAllEvents();
                $allKeys = [];
                foreach ($events as $event) {
                    $allKeys[] = $event->projectKey;
                }
                $this->sr->updateUserEvents($user->id, $allKeys);

            } elseif (in_array('btnResetAssignors', array_keys($post))) {
                $keys = [];
                $users = $this->sr->getAllUsers();

                foreach ($users as $user) {
                    if ($user->name != 'Super Admin') {
                        $this->sr->updateUserEvents($user->id, $keys);
                    }
                }

                //Ensure Admin has access to all events
                $user = $this->sr->getUserByName('Super Admin');
                $events = $this->sr->getAllEvents();
                $allKeys = [];
                foreach ($events as $event) {
                    $allKeys[] = $event->projectKey;
                }
                $this->sr->updateUserEvents($user->id, $allKeys);

            } else {
                $this->msg = null;
            }
        }

        return null;

    }

    public function render(): Response|string|null
    {
        $adminPath = $this->getBaseURL('adminPath');

        $content = array(
            'view' => array(
                'admin' => $this->user->admin,
                'users' => $this->renderUsers(),
                'events' => $this->renderEnabledEvents(),
                'action' => $adminPath,
                'message' => $this->msg,
                'messageStyle' => $this->msgStyle,
            ),
        );

        return $this->page('admin.html.twig', $content);
    }

    protected function renderUsers()
    {
        $users = $this->sr->getAllUsers();

        $selectOptions = [];
        foreach ($users as $user) {
            if ($user->name != 'Super Admin') {
                $selectOptions[] = "$user->name";
            }
        }

        return $selectOptions;
    }

    protected function renderEnabledEvents()
    {
        $events = $this->sr->getEnabledEvents();
        $eventLabels = [];

        foreach ($events as $event) {
            $eventLabels[] = $event->label;
        }

        return $eventLabels;
    }

}
