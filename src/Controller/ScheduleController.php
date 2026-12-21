<?php

declare(strict_types=1);

namespace App\Controller;

use App\View\EditRef\SchedEditRefView;
use App\View\Full\SchedFullView;
use App\View\Greet\GreetView;
use App\View\Master\SchedMasterView;
use App\View\Refs\SchedRefsView;
use App\View\Sched\SchedSchedView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The schedule pages an assignor works with.
 */
class ScheduleController extends AbstractSchedController
{
    #[Route('/greet', name: 'greet', methods: ['GET', 'POST'])]
    public function greet(Request $request, GreetView $view): Response
    {
        if ($redirect = $this->guard()) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        $view->handler($request);

        return $this->html($view->render());
    }

    #[Route('/sched', name: 'sched', methods: ['GET', 'POST'])]
    public function sched(Request $request, SchedSchedView $view): Response
    {
        if ($redirect = $this->guard()) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        $view->handler($request);

        return $this->html($view->render());
    }

    #[Route('/full', name: 'full', methods: ['GET', 'POST'])]
    public function full(Request $request, SchedFullView $view): Response
    {
        if ($redirect = $this->guard()) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        $view->handler($request);

        return $this->html($view->render());
    }

    #[Route('/master', name: 'master', methods: ['GET', 'POST'])]
    public function master(Request $request, SchedMasterView $view): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        $view->handler($request);

        return $this->html($view->render());
    }

    #[Route('/refs', name: 'refs', methods: ['GET', 'POST'])]
    public function refs(Request $request, SchedRefsView $view): Response
    {
        if ($redirect = $this->guard()) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        $view->handler($request);

        if ($request->isMethod('POST')) {
            // the submit button of the chosen match is named for the match id
            $this->sess->set('game_id', array_keys($request->request->all())[0] ?? null);

            return $this->go('editrefPath');
        }

        return $this->html($view->render());
    }

    #[Route('/editref', name: 'editref', methods: ['GET', 'POST'])]
    public function editRef(Request $request, SchedEditRefView $view): Response
    {
        if ($redirect = $this->guard()) {
            return $redirect;
        }

        // a locked match may only be changed by an administrator
        $gameId = $this->sess->get('game_id');
        $gameNumber = $this->sr->gameIdToGameNumber($gameId);
        $game = $this->sr->getGameByKeyAndNumber($this->event->projectKey, $gameNumber);
        if (null !== $game && $game->locked && !$this->user->admin) {
            return $this->go('refsPath');
        }

        $this->logStamp($request);
        $this->withContext($request, ['game_id' => $gameId]);

        $view->handler($request);

        if ($view->isPost()) {
            return $this->go('refsPath');
        }

        return $this->html($view->render());
    }
}
