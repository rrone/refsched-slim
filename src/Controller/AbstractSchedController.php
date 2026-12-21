<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\SchedulerRepository;
use App\Service\SchedSession;
use App\Service\UrlMap;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Login/session handling and access logging shared by the scheduler's pages.
 */
abstract class AbstractSchedController extends AbstractController
{
    protected SchedulerRepository $sr;

    protected SchedSession $sess;

    protected UrlMap $urls;

    protected ?object $user = null;

    protected ?object $event = null;

    protected mixed $authed = null;

    #[Required]
    public function setSchedDependencies(SchedulerRepository $sr, SchedSession $sess, UrlMap $urls): void
    {
        $this->sr = $sr;
        $this->sess = $sess;
        $this->urls = $urls;
    }

    protected function isAuthorized(): bool
    {
        $this->authed = $this->sess->get('authed');
        if (!$this->authed) {
            return false;
        }

        $this->event = $this->sess->get('event');
        $this->user = $this->sess->get('user');

        if (null === $this->event || null === $this->user) {
            return false;
        }

        $this->rememberProject();

        return true;
    }

    /**
     * Remember the project key of an event that is still enabled.
     */
    private function rememberProject(): void
    {
        foreach ($this->sr->getEnabledEvents() as $enabled) {
            if ($enabled->projectKey === $this->event->projectKey) {
                $this->sess->set('param', $this->event->projectKey);

                return;
            }
        }
    }

    /**
     * Access control for a page.
     *
     * @param bool   $admin only administrators may see the page
     * @param string $deny  page key to send visitors to who may not see it
     *
     * @return RedirectResponse|null a redirect when access is denied
     */
    protected function guard(bool $admin = false, string $deny = 'logonPath'): ?RedirectResponse
    {
        if (!$this->isAuthorized()) {
            return $this->go($deny);
        }

        if ($admin && !$this->user->admin) {
            return $this->go('greetPath');
        }

        return null;
    }

    /**
     * Passes the logged-on user and event to the view classes.
     */
    protected function withContext(Request $request, array $extra = []): void
    {
        $request->attributes->set('user', $this->user);
        $request->attributes->set('event', $this->event);
        foreach ($extra as $key => $value) {
            $request->attributes->set($key, $value);
        }
    }

    protected function go(string $pageKey, array $query = []): RedirectResponse
    {
        $url = $this->urls->path($pageKey);

        return $this->redirect($query ? $url.'?'.http_build_query($query) : $url);
    }

    protected function html(Response|string|null $content): Response
    {
        return $content instanceof Response ? $content : new Response((string) $content);
    }

    protected function logStamp(Request $request): void
    {
        if ($this->sess->has('admin')) {
            return;
        }

        $path = $request->getPathInfo();
        $uriPath = '/' == $path ? 'logon' : str_replace('/', '', $path);
        $user = $this->user->name ?? 'Anonymous';
        $projectKey = $this->event->projectKey ?? '';
        $post = $request->isMethod('POST') ? 'with updated ref assignments' : '';
        $params = array_merge($request->query->all(), $request->request->all());

        switch ($path) {
            case '/':
            case '/logon':
                $logMsg = "$user: Scheduler logon";
                break;
            case '/end':
                $logMsg = "$user: Scheduler log off";
                break;
            case '/editref':
                if (empty($post)) {
                    return;
                }
                $logMsg = "$user: Scheduler $uriPath dispatched $post";
                break;
            case '/full':
                $msg = isset($params['open']) ? ' no referees view' : '';
                $logMsg = "$user: Scheduler $uriPath$msg dispatched";
                break;
            case '/sched':
                $showGroup = $params['group'] ?? null;
                $msg = empty($showGroup) ? '' : " for $showGroup";
                $logMsg = "$user: Scheduler $uriPath$msg dispatched";
                break;
            default:
                $logMsg = "$user: Scheduler $uriPath dispatched";
        }

        $this->sr->logInfo($projectKey, $logMsg);
    }
}
