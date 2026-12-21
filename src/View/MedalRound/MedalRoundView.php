<?php
namespace App\View\MedalRound;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\View\AbstractView;

class MedalRoundView extends AbstractView
{
    private $hide;
    private $show;

    public function __construct()
    {
    }

    public function handler(Request $request)
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');
        $this->hide = $request->attributes->get('hide');
        $this->show = $request->attributes->get('show');
    }

    public function render(): Response|string|null
    {
        $cont = null;

        if ($this->hide) {
            $cont = $this->renderHideMedalRound();
        } elseif ($this->show) {
            $cont = $this->renderShowMedalRound();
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

    public function renderHideMedalRound()
    {
        if (!empty($this->event) && $this->user->admin) {
            $projectKey = $this->event->projectKey;
            $this->sr->hideMedalRound($projectKey);
        }

        return null;
    }

    public function renderShowMedalRound()
    {
        if (!empty($this->event) && $this->user->admin) {
            $projectKey = $this->event->projectKey;
            $this->sr->showMedalRound($projectKey);
        }

        return null;
    }
}