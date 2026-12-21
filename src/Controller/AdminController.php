<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Export\LogExport;
use App\Service\Export\SchedTemplateExport;
use App\Service\Import\SchedImport;
use App\View\Admin\AdminView;
use App\View\EditEvents\EditEventsView;
use App\View\EditGame\EditGameView;
use App\View\Lock\SchedLockView;
use App\View\MedalRound\MedalRoundDivisionsView;
use App\View\MedalRound\MedalRoundView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Pages restricted to administrators.
 */
class AdminController extends AbstractSchedController
{
    #[Route('/adm', name: 'admin', methods: ['GET', 'POST'])]
    public function index(Request $request, AdminView $view): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        $result = $view->handler($request);

        switch ($result) {
            case 'Done':
                return $this->go('greetPath');
            case 'SchedTemplateExport':
                return $this->go('schedTemplatePath');
            case 'SchedImport':
                return $this->go('schedImportPath');
            case 'ExportLog':
                return $this->go('logExportPath');
        }

        return $this->html($view->render());
    }

    #[Route('/adm/template', name: 'sched_template', methods: ['GET', 'POST'])]
    public function template(Request $request, SchedTemplateExport $export): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        return $export->handler($request) ?? $this->go('adminPath');
    }

    #[Route('/adm/import', name: 'sched_import', methods: ['GET', 'POST'])]
    public function import(Request $request, SchedImport $import): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        $path = $import->handler($request);
        if (!empty($path)) {
            return $this->redirect($path);
        }

        return $this->html($import->render());
    }

    #[Route('/adm/log', name: 'log_export', methods: ['GET'])]
    public function log(Request $request, LogExport $export): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        return $export->handler($request);
    }

    #[Route('/editgame', name: 'edit_game', methods: ['GET', 'POST'])]
    public function editGame(Request $request, EditGameView $view): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        if ($this->event->archived) {
            return $this->backOrHome($request);
        }
        $this->logStamp($request);
        $this->withContext($request);

        $view->handler($request);

        return $this->html($view->render());
    }

    #[Route('/editevents', name: 'edit_events', methods: ['GET', 'POST'])]
    public function editEvents(Request $request, EditEventsView $view): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        if ($this->event->archived) {
            return $this->backOrHome($request);
        }
        $this->logStamp($request);
        $this->withContext($request);

        $view->handler($request);

        return $this->html($view->render());
    }

    #[Route('/lock', name: 'lock', methods: ['GET', 'POST'])]
    public function lock(Request $request, SchedLockView $view): Response
    {
        return $this->lockUnlock($request, $view, 'lock');
    }

    #[Route('/unlock', name: 'unlock', methods: ['GET', 'POST'])]
    public function unlock(Request $request, SchedLockView $view): Response
    {
        return $this->lockUnlock($request, $view, 'unlock');
    }

    #[Route('/showmr', name: 'showmr', methods: ['GET', 'POST'])]
    public function showMedalRound(Request $request, MedalRoundView $view): Response
    {
        return $this->medalRound($request, $view, ['show' => true]);
    }

    #[Route('/hidemr', name: 'hidemr', methods: ['GET', 'POST'])]
    public function hideMedalRound(Request $request, MedalRoundView $view): Response
    {
        return $this->medalRound($request, $view, ['hide' => true]);
    }

    #[Route('/showmrd', name: 'showmrd', methods: ['GET', 'POST'])]
    public function showMedalRoundDivisions(Request $request, MedalRoundDivisionsView $view): Response
    {
        return $this->medalRound($request, $view, ['divs' => true]);
    }

    #[Route('/hidemrd', name: 'hidemrd', methods: ['GET', 'POST'])]
    public function hideMedalRoundDivisions(Request $request, MedalRoundDivisionsView $view): Response
    {
        return $this->medalRound($request, $view, ['divs' => false]);
    }

    private function lockUnlock(Request $request, SchedLockView $view, string $action): Response
    {
        return $this->medalRound($request, $view, [$action => true]);
    }

    /**
     * Runs an administrator's action (lock, show/hide medal round, ...) and returns to the home page.
     *
     * @param array<string, bool> $flags
     */
    private function medalRound(Request $request, object $view, array $flags): Response
    {
        if ($redirect = $this->guard(admin: true)) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request, $flags);

        $view->handler($request);
        $view->render();

        return $this->go('greetPath');
    }

    private function backOrHome(Request $request): Response
    {
        $referer = $request->headers->get('referer');

        return $referer ? $this->redirect($referer) : $this->go('greetPath');
    }
}
