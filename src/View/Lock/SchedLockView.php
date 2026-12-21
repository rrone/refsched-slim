<?php
namespace App\View\Lock;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\View\AbstractView;

class SchedLockView extends AbstractView
{
    private $lock;
    private $unlock;

    public function __construct()
    {
    }

    public function handler(Request $request)
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');
        $this->lock = $request->attributes->get('lock');
        $this->unlock = $request->attributes->get('unlock');
    }

    public function render(): Response|string|null
    {
        $cont = null;

        if($this->lock) {
            $cont = $this->renderLock();
        } elseif ($this->unlock) {
            $cont = $this->renderUnlock();
        }

        $content = array(
            'view' => array(
                'admin' => $this->user->admin,
                'content' => $cont,
                'title' => $this->page_title,
                'dates' => $this->dates,
                'location' => $this->location,
                'description' => "Schedule Status"
            )
        );

        return $this->page('sched.html.twig', $content);
    }

    public function renderLock()
    {
        $html = null;

        if (!empty($this->event)) {
            $projectKey = $this->event->projectKey;
            //refresh event
            $this->event = $this->sr->getEvent($projectKey);
            $locked = $this->sr->getLocked($projectKey);

            if ($locked) {
                $html .= "<h3 class=\"center\">Assignments are already locked!</h3>\n";
            } elseif ($this->user->admin) {
                $this->sr->lockProject($projectKey);
                $html .= "<h3 class=\"center\">Assignments have been locked!</h3>\n";
            }
        }

        return $html;

    }

    public function renderUnlock()
    {
        $html = null;

        if (!empty($this->event) && $this->user->admin) {
            $projectKey = $this->event->projectKey;
            $locked = $this->sr->getLocked($projectKey);

            if (!$locked) {
                $html .= "<h3 class=\"center\">Assignments are already unlocked!</h3>\n";
            } elseif ($this->user->admin) {
                $this->sr->unlockProject($projectKey);
                $html .= "<h3 class=\"center\">Assignments are already unlocked!</h3>\n";
            }
        }

        return $html;

    }
}