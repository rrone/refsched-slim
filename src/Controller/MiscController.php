<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Export\SchedExportXl;
use App\Service\ExportPDF;
use App\View\InfoModal\InfoModalView;
use App\View\NoEvents\NoEventsView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Log off, downloads, lookups and the "no events" page.
 */
class MiscController extends AbstractSchedController
{
    #[Route('/end', name: 'end', methods: ['GET', 'POST'])]
    public function end(Request $request): Response
    {
        $this->isAuthorized();
        $this->logStamp($request);

        $response = $this->go('logonPath');
        $this->sess->destroy();

        return $response;
    }

    #[Route('/na', name: 'na', methods: ['GET'])]
    public function noEvents(NoEventsView $view): Response
    {
        $view->handler(new Request());

        return $this->html($view->render());
    }

    #[Route('/fullexport', name: 'fullexport', methods: ['GET', 'POST'])]
    public function fullExport(Request $request, SchedExportXl $export): Response
    {
        if ($redirect = $this->guard(deny: 'fullPath')) {
            return $redirect;
        }
        $this->logStamp($request);
        $this->withContext($request);

        return $export->handler($request);
    }

    #[Route('/fieldmap', name: 'fieldmap', methods: ['GET'])]
    public function fieldMap(Request $request, ExportPDF $pdf): Response
    {
        if ($redirect = $this->guard(deny: 'greetPath')) {
            return $redirect;
        }
        $this->logStamp($request);

        return $pdf->handler((string) ($this->event->field_map ?? '')) ?? $this->go('greetPath');
    }

    /**
     * Referee details shown in the modal on the schedule pages.
     */
    #[Route('/info', name: 'info', methods: ['GET'], defaults: ['id' => null])]
    #[Route('/info/{id}', name: 'infoId', methods: ['GET'], requirements: ['id' => '.+'])]
    public function info(Request $request, InfoModalView $view, ?string $id = null): Response
    {
        if ($redirect = $this->guard(deny: 'greetPath')) {
            return $redirect;
        }

        $request->attributes->set('id', $id);
        $view->handler($request);

        return $this->html($view->render());
    }
}
