<?php
namespace App\Service\Export;


use PhpOffice\PhpSpreadsheet\Exception;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Repository\SchedulerRepository;

class LogExport extends AbstractExporter
{
    private $outFileName;
    private $user;
    private $event;

    public function __construct(private readonly SchedulerRepository $sr)
    {
        parent::__construct('xlsx');

        $this->outFileName = 'Access_Log_' . date('Ymd_His') . '.' . $this->getFileExtension();
    }

    /**
     * @param Request $request
     * @param Response $response
     * @return Response
     * @throws Exception
     */
    public function handler(Request $request)
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');

        // generate the response
        $response = new Response();
        $response->headers->set('Content-Type', $this->contentType);
        $response->headers->set('Content-Disposition', 'attachment; filename=' . $this->outFileName);

        $content = null;

        $this->generateAccessLogData($content);

        $response->setContent($this->export($content));

        return $response;
    }

    /**
     * @param $content
     * @return mixed
     */
    public function generateAccessLogData(&$content)
    {
        $log = $this->sr->getAccessLog();

        //set the header labels
        $labels = array('Timestamp', 'Project Key', 'User', 'Memo');
        $data = array($labels);

        //set the data : match in each row
        foreach ($log as $item) {
            $msg = explode(':', $item->note);
            if (isset($msg[1])) {
                $user = $msg[0];
                $note = $msg[1];
            } else {
                $user = '';
                $note = $item->note;
            }

            $row = array(
                $item->timestamp,
                $item->projectKey,
                $user,
                $note
            );

            $data[] = $row;
        }

        $content['Access_Log']['data'] = $data;
        $content['Access_Log']['options']['freezePane'] = 'A2';

        return $content;

    }
}