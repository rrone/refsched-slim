<?php

namespace App\View\NoEvents;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\View\AbstractView;

class NoEventsView extends AbstractView
{
    protected $msg;

    public function __construct()
    {
    }

    public function handler(Request $request)
    {
        $this->msg = $this->sr->getEventMessage();
    }

    public function render(): Response|string|null
    {
        $content = array(
            'events' => $this->getCurrentEvents(),
            'msg' => $this->msg
        );

        return $this->page('noevents.html.twig', $content);
    }

}