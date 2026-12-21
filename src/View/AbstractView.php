<?php

namespace App\View;

use App\Repository\SchedulerRepository;
use App\Service\SchedSession;
use App\Service\UrlMap;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;
use Twig\Environment;

/**
 * Base class of the page builders. A view reads the request in handler(),
 * then builds the page in render().
 */
abstract class AbstractView
{
    protected Environment $twig;

    protected SchedulerRepository $sr;

    protected SchedSession $session;

    protected UrlMap $urls;

    protected string $assignorRole = '';

    // view variables
    protected $projectKey;

    protected $user;
    protected $event;
    protected $groups;
    protected $limit_list = [];
    protected $assigned_list = [];

    protected $page_title;
    protected $dates;
    protected $location;
    protected $msg;
    protected $msgStyle;
    protected $menu;

    // default layout colors
    protected $colorTitle = '#80ccff';
    protected $colorOpenSlots = '#FFF484';
    protected $colorUnassigned = '#ffb3b3';
    protected $colorGroup1 = '#00e67a';
    protected $colorGroup2 = '#4dffac';
    protected $colorOpenOpen = '#ffcccc';
    protected $colorHighlight = '#FFBC00';
    protected $colorAlert = '#CC0000';
    protected $colorWarning = '#CC00CC';
    protected $colorSuccess = '#02C902';
    protected $colorLtGray = '#D3D3D3';
    protected $colorDarkGray = '#B7B7B7';

    protected $justOpen;
    protected $sortOn;
    protected $uri;

    #[Required]
    public function setBaseDependencies(
        Environment $twig,
        SchedulerRepository $sr,
        SchedSession $session,
        UrlMap $urls,
        #[Autowire('%app.section.header%')]
        string $header,
        #[Autowire('%app.assignor.role%')]
        string $assignorRole,
    ): void {
        $this->twig = $twig;
        $this->sr = $sr;
        $this->session = $session;
        $this->urls = $urls;
        $this->page_title = $header;
        $this->assignorRole = $assignorRole;
    }

    /**
     * Reads the request (and performs any updates it asks for).
     */
    abstract public function handler(Request $request);

    /**
     * Builds the page.
     */
    abstract public function render(): Response|string|null;

    /**
     * Renders a template into a response.
     */
    protected function page(string $template, array $content): Response
    {
        return new Response($this->twig->render($template, $content));
    }

    /**
     * Query string and form values together (what Slim called "params").
     *
     * @return array<string, mixed>
     */
    protected function params(Request $request): array
    {
        return array_merge($request->query->all(), $request->request->all());
    }

    protected function divisionAge($div)
    {
        $u = stripos($div, 'U');

        switch ($u) {
            case 0:
                $div = substr_replace(substr($div, 1), 'U', -1);
                break;
            default:
                $div = substr($div, 1);
        }

        return $div;
    }

    /**
     * @param string $path legacy path key, e.g. 'greetPath'
     */
    protected function getBaseURL(string $path): string
    {
        return $this->urls->path($path);
    }

    protected function getCurrentEvents()
    {
        $linkedEvents = [];
        foreach ($this->sr->getCurrentEvents() as $event) {
            if (!empty($event->infoLink)) {
                $event->name = "<a href='$event->infoLink' target='_blank'>$event->name</a>";
            }

            $linkedEvents[] = $event;
        }

        return $linkedEvents;
    }

    /**
     * @param string $path
     * @param string $field
     */
    protected function getUri($path, $field = 'game_number'): ?string
    {
        $base = $this->getBaseURL($path);

        if ('game_number' === $field) {
            return $this->justOpen ? $base.'?open' : $base;
        }

        return $this->justOpen ? $base.'?open&sort='.$field : $base.'?sort='.$field;
    }

    protected function initLimitLists()
    {
        $this->assigned_list = [];
        $this->limit_list = [];

        // initialize assigned and limit lists
        $this->groups = $this->sr->getGroups($this->projectKey);

        foreach ($this->groups as $group) {
            $group = explode(' ', $group);
            $group = $group[0];

            $this->limit_list[$group] = 'none';
            $this->assigned_list[$group] = 0;
        }

        $limits = $this->sr->getLimits($this->projectKey);

        foreach ($limits as $limit) {
            if ('all' != $limit->division) {
                foreach ($this->groups as $group) {
                    $this->limit_list[$group] = $limit->limit;
                }

                return null;
            }

            foreach ($this->groups as $group) {
                $div = $this->divisionAge($limit->division);
                if (stripos($group, $div)) {
                    $this->limit_list[$group] = $limit->limit;
                }
            }
        }

        return null;
    }
}
