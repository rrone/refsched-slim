<?php

namespace App\View\Greet;


use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\View\AbstractView;


class GreetView extends AbstractView
{
    private $games;
    private string $description;
    private string $statusHtml = '';
    private string $actionsHtml = '';
    private string $logOffUrl = '';

    public function __construct()
    {

        $this->games = null;
        $this->description = 'No matches scheduled';
    }

    /**
     * @param Request $request
     */
    public function handler(Request $request)
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');
    }

    /**
     *
     */
    public function render(): Response|string|null
    {
        $this->renderView();

        $content = array(
            'view' => array(
                'admin' => $this->user->admin,
                'status' => $this->statusHtml,
                'actions' => $this->actionsHtml,
                'logOffUrl' => $this->logOffUrl,
                'title' => $this->page_title,
                'dates' => $this->dates,
                'location' => $this->location,
                'description' => $this->description,
            ),
        );

        return $this->page('greet.html.twig', $content);
    }

    /**
     * @return null|string
     *
     */
    protected function renderView(): ?string
    {
        $this->statusHtml = '';
        $this->actionsHtml = '';
        $this->logOffUrl = '';

        if (!empty($this->event)) {
            $status = '';
            $actions = '';

            $this->projectKey = $this->event->projectKey;
            //refresh event
            $this->event = $this->sr->getEvent($this->projectKey);

            if (!empty($this->event->infoLink)) {
                $eventLink = $this->event->infoLink;
                $eventName = $this->event->name;
                $eventName = "<a href='$eventLink' target='_blank'>$eventName</a>";
            } else {
                $eventName = $this->event->name;
            }

            $this->page_title = $eventName;
            $this->dates = $this->event->dates;
            $this->location = $this->event->location;

            $show_medal_round = $this->sr->getMedalRound($this->projectKey);
            $show_medal_round_divisions = $this->sr->getMedalRoundDivisions($this->projectKey);

            $locked = $this->sr->getLocked($this->projectKey);

            $this->games = $this->sr->getGames($this->projectKey, '%', $show_medal_round || $this->user->admin);

            $this->description = "Welcome ";
            if ($this->user->admin) {
                $this->description .= $this->user->name;
            } else {
                $this->description .= $this->user->name . " Assignor";
            }

            $status .= "<h3 class=\"center\">";

            if ($this->user->admin) {
                if ($locked) {
                    $status .= "Assignments are:&nbsp;<span style=\"color:$this->colorAlert\">Locked</span>&nbsp;&nbsp;(<a href=" . $this->getBaseURL(
                            'unlockPath'
                        ) . ">Unlock</a> assignments now)<br><br>\n";
                } else {
                    $status .= "Assignments are:&nbsp;<span style=\"color:$this->colorSuccess\">Unlocked</span>&nbsp;&nbsp;(<a href=" . $this->getBaseURL(
                            'lockPath'
                        ) . ">Lock</a> assignments now)<br><br>\n";
                }
                if ($show_medal_round) {
                    $status .= "Medal round assignments are:&nbsp;<span style=\"color:$this->colorSuccess\">Viewable</span>&nbsp;&nbsp;(<a href=" . $this->getBaseURL(
                            'hideMRPath'
                        ) . ">Hide Medal Round Assignments</a> from users)<br><br>\n";
                } else {
                    $status .= "Medal round assignments are:&nbsp;<span style=\"color:$this->colorAlert\">Not Viewable</span>&nbsp;&nbsp;(<a href=" . $this->getBaseURL(
                            'showMRPath'
                        ) . ">Show Medal Round Assignments</a> to users)<br><br>\n";
                }
                if ($show_medal_round_divisions) {
                    $status .= "Medal round divisions are:&nbsp;<span style=\"color:$this->colorSuccess\">Viewable</span>&nbsp;&nbsp;(<a href=" . $this->getBaseURL(
                            'hideMRDivPath'
                        ) . ">Hide Medal Round Divisions</a> from users)<br><br>\n";
                } else {
                    $status .= "Medal round divisions are:&nbsp;<span style=\"color:$this->colorAlert\">Not Viewable</span>&nbsp;&nbsp;(<a href=" . $this->getBaseURL(
                            'showMRDivPath'
                        ) . ">Show Medal Round Divisions</a> to users)<br><br>\n";
                }
            }

            if (count($this->games) || $this->user->admin) {
                $used_list = [];
                $delim = ' - ';
                $num_assigned = 0;
                $num_area = 0;
                $all_at_limit = false;

                $this->initLimitLists();

                foreach ($this->games as $game) {
                    $game->division = explode(' ', $game->division)[0];
                    if (!empty($game->division)) {
                        if ($this->user->admin && !empty($game->assignor)) {
                            $num_assigned++;
                        } elseif ($this->user->name == $game->assignor) {
                            $num_area++;
                            $this->assigned_list[$game->division]++;
                        }
                        $used_list[$game->division] = 1;
                    }
                }
                $num_unassigned = count($this->games) - $num_assigned;

                $uname = $this->user->name;

                if (!$this->user->admin) {

                    if ($locked) {
                        $status .= "Assignments are presently <span style=\"color:$this->colorAlert\">locked</span><br><br>\n";
                    } else {
                        $status .= "Assignments are presently <span style=\"color:$this->colorSuccess\">unlocked</span><br><br>\n";
                    }
                }

                if ($this->user->admin) {

                    //get the grammar right
                    if ($num_assigned == 1 && $num_unassigned == 1) {
                        $status .= "<span style=\"color:#008800\">$num_assigned</span> match is assigned and <span style=\"color:$this->colorAlert\">$num_unassigned</span> is unassigned<br>\n";
                    } elseif ($num_assigned > 1 && $num_unassigned == 1) {
                        $status .= "<span style=\"color:#008800\">$num_assigned</span> matches are assigned and <span style=\"color:$this->colorAlert\">$num_unassigned</span> is unassigned<br>\n";
                    } elseif ($num_assigned == 1 && $num_unassigned > 1) {
                        $status .= "<span style=\"color:#008800\">$num_assigned</span> match is assigned and <span style=\"color:$this->colorAlert\">$num_unassigned</span> are unassigned<br>\n";
                    } else {
                        $status .= "<span style=\"color:#008800\">$num_assigned</span> matches are assigned and <span style=\"color:$this->colorAlert\">$num_unassigned</span> are unassigned<br>\n";
                    }

                    if (count($this->limit_list) == 0) {
                        $status .= "There is <span style=\"color:$this->colorWarning\">no</span> match limit at this time<br>\n";
                    } else {
                        if (array_key_exists('all', $this->limit_list)) {
                            $tmp_limit = $this->limit_list['all'];
                            if ($tmp_limit != 'none') {
                                $status .= "There is a <span style=\"color:$this->colorWarning\">$tmp_limit</span> match limit in all divisions<br>\n";
                            } else {
                                $status .= "There is <span style=\"color:$this->colorWarning\">no</span> match limit at this time<br>\n";
                            }
                        }
                    }
                } else {
                    if ($num_area == 0) {
                        $status .= "$uname is not currently assigned to any matches.<br>";
                    } elseif ($num_area == 1) {
                        $status .= "$uname is currently assigned to <span style=\"color:$this->colorSuccess\">$num_area</span> match.<br><br>";
                    } else {
                        $status .= "$uname is currently assigned to <span style=\"color:$this->colorSuccess\">$num_area</span> matches.<br><br>";
                    }

                    if (count($this->limit_list) == 0) {
                        $status .= "There is <span style=\"color:$this->colorWarning\">no</span> match limit at this time<br>\n";
                    } else {
                        if (array_key_exists('all', $this->limit_list)) {
                            $tmp_limit = $this->limit_list['all'];
                            if (in_array($tmp_limit, ['999', 'none'])) {
                                $status .= "There is <span style=\"color:$this->colorWarning\">no</span> limit of Area assigned matches at this time<br>\n";
                            }
                        } elseif (!$locked) {
                            foreach ($this->limit_list as $k => $v) {
                                $tmp_assigned = $this->assigned_list[$k];
                                if (isset($used_list[$k]) && $used_list[$k]) {
                                    if ($this->limit_list[$k] == 'none') {
                                        $d = str_replace('_', ' ', $k);
                                        $status .= "You are assigned <span style=\"color:$this->colorWarning\">$tmp_assigned</span> $d matches.  There is <span style=\"color:$this->colorWarning\">no</span> match limit for $d.<br>\n";
                                        $all_at_limit = false;
                                    } else {
                                        $status .= "You are assigned <span style=\"color:$this->colorWarning\">$tmp_assigned</span> matches of your <span style=\"color:$this->colorWarning\">$v</span> match limit for $k<br>\n";
                                        $all_at_limit &= $tmp_assigned >= $v;
                                    }
                                }
                            }
                            if (count($this->assigned_list) < count($used_list)) {
                                $status .= "There is <span style=\"color:$this->colorWarning\">no</span> match limit for all other divisions<br>\n";
                            }
                        }
                    }

                    if ($locked && !array_key_exists('none', $this->limit_list)) {
                        if (!$all_at_limit) {
                            $status .= "You may sign " . $this->user->name . " teams up for neutral matches, but you may not remove them\n";
                        } else {
                            $status .= "Since " . $this->user->name . " is at or above your limit, you will not be able to sign teams up for matches\n";
                        }
                    }
                }
                $status .= "</h3>";

                $actions .= "<h3 class=\"center actions\"><a href=" . $this->getBaseURL(
                        'fullPath'
                    ) . ">View full schedule</a></h3>";

                if ($this->user->admin) {
                    if (!$this->event->archived) {
                        $actions .= "<h3 class=\"center actions\"><a href=" . $this->getBaseURL(
                                'editGamePath'
                            ) . ">Edit matches</a></h3>";
                    }
                    $actions .= "<h3 class=\"center actions\"><a href=" . $this->getBaseURL(
                            'schedPath'
                        ) . ">View Match Assignors</a></h3>";
                    $actions .= "<h3 class=\"center actions\"><a href=" . $this->getBaseURL(
                            'masterPath'
                        ) . ">Select Match Assignors</a></h3>";
                    $actions .= "<h3 class=\"center actions\"><a href=" . $this->getBaseURL(
                            'refsPath'
                        ) . ">Edit Referee Assignments</a></h3>";
                } else {
                    $actions .= "<h3 class=\"center actions\">Goto $uname Schedule: <a href=" . $this->getBaseURL(
                            'schedPath'
                        ) . ">All matches</a> - ";
                    $divs = [];
                    foreach ($this->groups as $group) {
                        $group = explode(' ', $group)[0];
                        if (!isset($divs[$group])) {
                            $divs[$group] = $group;
                        }
                    }

                    foreach ($divs as $div) {
                        if (isset($this->assigned_list[$div]) && $this->assigned_list[$div] > 0) {
                            $d = str_replace('_', ' ', $div);
                            $actions .= "<a href=\"" . $this->getBaseURL('schedPath') . "?group=$div\">$d</a>" . $delim;
                        }
                    }
                    $actions = substr($actions, 0, strlen($actions) - 3) . "</h3>";
                    $actions .= "<h3 class=\"center actions\"><a href=" . $this->getBaseURL(
                            'refsPath'
                        ) . ">Edit $uname Referee Assignments</a></h3>";

                }
            } else {
                $status .= "There are no matches to schedule</h3>";
            }

            if ($this->user->admin) {
                $actions .= "<h3 class=\"center actions\"><a href=" . $this->getBaseURL(
                        'adminPath'
                    ) . ">Admin Functions</a></h3>";
            }
            $this->logOffUrl = $this->getBaseURL('endPath');

            $this->statusHtml = $status;
            $this->actionsHtml = $actions;
        }

        return $this->statusHtml . $this->actionsHtml ?: null;

    }
}
