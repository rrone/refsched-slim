<?php
namespace App\View\EditGame;

use App\View\AbstractView;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class EditGameView extends AbstractView
{
    protected $menu = null;
    private $description;


    /**
     * EditGameView constructor.
     *
     */
    public function __construct()
    {
        $this->description = 'No matches scheduled';
    }

    /**
     * @param Request $request
     */
    public function handler(Request $request)
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');

        if ($request->isMethod('POST')) {
            $post = $request->request->all();
            if (in_array('Update Matches', array_values($post))) {
                $formData = [];

                foreach ($post as $key => $value) {
                    $datKey = explode('+', $key);
                    if (isset($datKey[1])) {
                        $formData['data'][$datKey[0]][$datKey[1]] = $value;
                    }
                }

                if (empty($hdr)) {
                    $formData['hdr'] = array_keys(current(current($formData)));
                }

                $this->sr->modifyGames($formData);
            }
        }
    }

    /**
     * @return Response
     *
     */
    public function render(): Response|string|null
    {
        $content = array(
            'view' => array(
                'admin' => $this->user->admin,
                'content' => $this->renderEditGame(),
                'topmenu' => $this->menu(),
                'menu' => $this->menu,
                'title' => $this->page_title,
                'dates' => $this->dates,
                'location' => $this->location,
                'description' => $this->description,
            )
        );

        return $this->page('editgame.html.twig', $content);
    }

    /**
     * @return string|null
     *
     */
    protected function renderEditGame()
    {
        $html = null;
        $this->menu = null;

        if (!empty($this->event)) {
            $projectKey = $this->event->projectKey;
            //refresh event data
            $this->event = $this->sr->getEvent($projectKey);

            if(!empty($this->event->infoLink)){
                $eventLink = $this->event->infoLink;
                $eventName = $this->event->name;
                $eventName = "<a href='$eventLink' target='_blank'>$eventName</a>";
            } else {
                $eventName = $this->event->name;
            }

            $this->page_title = $eventName;
            $this->dates = $this->event->dates;
            $this->location = $this->event->location;

            $games = $this->sr->getGames($projectKey, '%', true);

            if (count($games)) {
                $this->description = $this->user->name . ": Update Matches";

                $html .= "<form name=\"editref\" method=\"post\" action=" . $this->getBaseURL('editGamePath') . ">\n";

                if(!$this->event->archived) {
                    $html .= "<input class=\"btn btn-primary btn-xs right\" type=\"submit\" name=\"action\" value=\"Update Matches\">\n";
                    $html .= "<div class='clear-fix'></div>";
                }
                $html .= "<table class=\"edit-table sched-table width100\">\n";
                $html .= "<tr class=\"center colorTitle\">";
                $html .= "<th>Match #</th>";
                $html .= "<th>Date</th>";
                $html .= "<th>Time</th>";
                $html .= "<th>Field</th>";
                $html .= "<th>Division</th>";
                $html .= "<th>Pool</th>";
                $html .= "<th>Home</th>";
                $html .= "<th>Away</th>";
                $html .= "</tr>\n";

                foreach ($games as $game) {
                    $time = date('H:i', strtotime($game->time));

                    if(!$this->event->archived) {
                        $html .= "<tr class=\"center colorGreen\">";
                        $html .= "<td>$game->game_number
                        <input type=\"hidden\" name=\"$game->id+projectKey\" value=\"$projectKey\">
                        <input type=\"hidden\" name=\"$game->id+id\" value=\"$game->id\">
                        <input type=\"hidden\" name=\"$game->id+game_number\" value=\"$game->game_number\">
                        </td>";
                        $html .= "<td><input type=\"text\" name=\"$game->id+date\" value=\"$game->date\" required pattern=\"\d{4})-\d{1,2}-\d{1,2}\" placeholder=\"yyyy-mm-dd\" title=\"Date are in the form yyyy-mm-dd\"></td>";
                        $html .= "<td><input type=\"text\" name=\"$game->id+time\" value=\"$time\" pattern=\"\d{2}:\d{2}\" placeholder=\"hh:mm\" title=\"Time in the form hh:mm\"></td>";
                        $html .= "<td><input type=\"text\" name=\"$game->id+field\" value=\"$game->field\"></td>";
                        $html .= "<td><input type=\"text\" name=\"$game->id+division\" value=\"$game->division\" /* pattern=\"({1}[0-9]{2}[U][BG]{1})\" title=\"Divisions are in the form 14UG\"*/></td>";
                        $html .= "<td><input type=\"text\" name=\"$game->id+pool\" value=\"$game->pool\" pattern=\"(\d{1,2}|[A-Z]|SF|FIN|CON)\" title=\"Pools are 1-99 or A-Z, 'SF', 'FIN' or 'CON'\"></td>";
                        $html .= "<td><input type=\"text\" name=\"$game->id+home\" value=\"$game->home\"></td>";
                        $html .= "<td><input type=\"text\" name=\"$game->id+away\" value=\"$game->away\"></td>";
                        $html .= "</tr>\n";
                    } else {
                        $html .= "<tr class=\"center colorGreen\">";
                        $html .= "<td>$game->game_number</td>";
                        $html .= "<td>$game->date</td>";
                        $html .= "<td>$game->time</td>";
                        $html .= "<td>$game->field</td>";
                        $html .= "<td>$game->division</td>";
                        $html .= "<td>$game->pool</td>";
                        $html .= "<td>$game->home</td>";
                        $html .= "<td>$game->away</td>";
                        $html .= "</tr>\n";

                    }
                }
                $html .= "</table>\n";
                if(!$this->event->archived) {
                    $html .= "<input class=\"btn btn-primary btn-xs right\" type=\"submit\" name=\"UpdateGames\" value=\"Update Matches\">\n";
                    $html .= "<div class='clear-fix'></div>";
                }
                $html .= "</form>\n";
            }

            $this->menu = sizeof($games) ? $this->menu() : null;
        }

        return $html;

    }

    /**
     * @return string
     *
     */
    private function menu()
    {
        $html = "<h3 class=\"center h3-btn\">";

        $html .= "<a href=" . $this->getBaseURL('greetPath') . ">Home</a>&nbsp;-&nbsp;";
        $html .= "<a href=" . $this->getBaseURL('fullPath') . ">View the full schedule</a>&nbsp;-&nbsp";
        $html .= "<a href=" . $this->getBaseURL('schedPath') . ">View Assignors</a>&nbsp;-&nbsp;";
        $html .= "<a href=" . $this->getBaseURL('masterPath') . ">Select Assignors</a>&nbsp;-&nbsp;";
        $html .= "<a href=" . $this->getBaseURL('refsPath') . ">Edit Referee Assignments</a>&nbsp;-&nbsp";
        $html .= "<a href=" . $this->getBaseURL('endPath') . ">Log off</a>";

        $html .= "</h3>\n";

        return $html;
    }

}