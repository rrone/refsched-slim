<?php

declare(strict_types=1);

namespace App\Controller;

use App\View\Logon\LogonView;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class LogonController extends AbstractSchedController
{
    public function __construct(private readonly LogonView $logonView)
    {
    }

    #[Route('/', name: 'logon', methods: ['GET', 'POST'])]
    #[Route('/logon', name: 'logon_alias', methods: ['GET', 'POST'])]
    public function index(Request $request): Response
    {
        $this->logonView->handler($request);

        if ($this->isAuthorized()) {
            $this->logStamp($request);

            return $this->go('greetPath');
        }

        return $this->html($this->logonView->render());
    }

    /**
     * Options for the assignor select list of the chosen event (loaded with Ajax).
     */
    #[Route('/logon/users', name: 'logonUsers', methods: ['GET', 'POST'])]
    public function users(Request $request): Response
    {
        $eventSelect = array_keys(array_merge($request->query->all(), $request->request->all()));

        $options = '';
        if (isset($eventSelect[0])) {
            $options = $this->logonView->selectedUsers(str_replace('_', ' ', (string) $eventSelect[0]));
        }

        return new Response((string) $options);
    }
}
