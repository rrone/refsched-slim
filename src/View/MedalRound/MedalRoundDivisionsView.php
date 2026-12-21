<?php
namespace App\View\MedalRound;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\View\AbstractView;

class MedalRoundDivisionsView extends AbstractView
{
    private $showDivs;

    public function __construct()
    {
    }

    public function handler(Request $request)
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');
        $this->showDivs = $request->attributes->get('divs');
    }

    public function render(): Response|string|null
    {
        if ($this->showDivs) {
            $this->renderShowMedalRoundDivs();
        } else {
            $this->renderHideMedalRoundDivs();
        }

        $content = array(
            'view' => array(
                'admin' => $this->user->admin,
                'content' => null,
                'title' => $this->page_title,
                'dates' => $this->dates,
                'location' => $this->location,
                'description' => "Schedule Status"
            )
        );

        return $this->page('sched.html.twig', $content);
    }

    public function renderHideMedalRoundDivs()
    {
        if (!empty($this->event) && $this->user->admin) {
            $projectKey = $this->event->projectKey;
            $this->sr->hideMedalRoundDivisions($projectKey);
        }

        return null;
    }

    public function renderShowMedalRoundDivs()
    {
        if (!empty($this->event) && $this->user->admin) {
            $projectKey = $this->event->projectKey;
            $this->sr->showMedalRoundDivisions($projectKey);
        }

        return null;
    }
}