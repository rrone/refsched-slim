<?php
namespace App\View\Logon;


use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\View\AbstractView;

class LogonView extends AbstractView
{
    public function __construct()
    {
    }

    public function handler(Request $request)
    {
        if ($request->isMethod('POST')) {
            $post = $request->request->all();

            $userName = isset($post['user']) ? $post['user'] : null;
            $user = $this->sr->getUserByName($userName);
            $this->session->set('user', $user);
            $this->session->set('event', $this->sr->getEventByLabel($post['event']));
            $this->session->set('time12', true);
            // try user pass
            $pass = isset($post['passwd']) ? $post['passwd'] : null;
            $hash = isset($user) ? $user->hash : null;
            $authed = password_verify($pass, $hash);

            if ($authed) {
                $this->session->set('authed', true);
                $this->msg = null;
            } else {
                //try master password
                $user = $this->sr->getUserByName('Super Admin');
                $this->session->set('time12', false);

                if(is_null($this->session->get('user'))){
                    $this->session->set('user', $user);
                }
                $hash = isset($user) ? $user->hash : null;
                $authed = password_verify($pass, $hash);

                if ($authed) {
                    $this->session->set('authed', true);
                    $this->session->set('admin', true);
                    $this->msg = null;
                } else {
                    $this->session->set('authed', false);
                    $this->session->set('admin', false);
                    $this->msg = 'Unrecognized password for ' . $post['user'];
                }
            }
        }

        return null;
    }

    /**
     * @return Response
     *
     */
    public function render(): Response|string|null
    {
        $key = $this->session->get('param');

        $content = array(
            'events' => $this->getCurrentEvents(),
            'content' => $this->renderView($key),
            'users' => $this->getBaseURL('logonUsersPath'),
            'message' => $this->msg,
        );

        return $this->page('logon.html.twig', $content);
    }

    /**
     * @param null $key
     * @return null|string
     *
     */
    protected function renderView($key = null)
    {
        if (is_null($key)) {
            $enabled = $this->sr->getEnabledEvents();
        } else {
            $enabled = $this->sr->getEvent($key, true);
        }

        if (empty($enabled)) {
            return null;
        }

//        $projectKey = isset($enabled[0]) ? $enabled[0]->projectKey : $enabled->projectKey;
//        $users = $this->sr->getUsers($projectKey);

        $logonPath = $this->getBaseURL('logonPath');

        if (count($enabled) > 0) {

            $html = null;

            $html .= <<<EOD
                      <form name="form1" method="post" action="$logonPath">
        <div class="center">
			<table>
				<tr><td class="width50"><div class="right">Event: </div></td>
					<td class="width50">
						<select id="event" class="form-control left-margin" name="event">
EOD;
            foreach ($enabled as $option) {
                $html .= "<option>$option->label</option>";
            }

            $html .= <<<EOD
                						</select>
					</td>
				</tr>
		
				<tr>
					<td class="width50"><div class="right">Assignor: </div></td>
					<td class="width50"><select id="user" class="form-control left-margin" name="user">
EOD;
//            foreach ($users as $user) {
//                $html .= "<option>$user->name</option>";
//            }

            $html .= $this->selectedUsers(null);

            $html .= <<<EOD
                			            </select></td>
				</tr>

				<tr>
					<td class="width50"><div class="right">Password: </div></td>
					<td><input class="form-control" type="password" name="passwd"></td>
				</tr>
			</table>
			<p class="mt-3 mb-0">
            <input type="submit" class="btn btn-primary btn-xs active" name="Submit" value="Logon">      
			</p>
        </div>
      </form>
EOD;
        } else {
            $html = "<div class=\"center no-content\">
                <h2>Rest easy...there are no events available to schedule.</h2>
                <h2>Go referee some matches yourself.</h2>
                </div>";
        }

        return $html;
    }

    /**
     * @param $e
     * @return null|string
     */
    public function selectedUsers($e)
    {
        if(empty($e)) {
            return "<option>Please select an event</option>\n";
        }

        $event = $this->sr->getEventByLabel($e);

        if(is_null($event)) {
            return "<option>Please select an event</option>\n";
        }

        $users = $this->sr->getUsers($event->projectKey);

        $options = null;
        foreach ($users as $user) {
            $options .= "<option>$user->name</option>\n";
        }

        return $options;
    }
}