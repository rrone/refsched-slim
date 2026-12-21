<?php
namespace App\Service\Export;


use PhpOffice\PhpSpreadsheet\Exception;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use App\Repository\SchedulerRepository;
use App\Service\UrlMap;
use Twig\Environment;

class SchedTemplateExport extends AbstractExporter
{
    private $outFileName;
    private $user;
    private $event;

    public function __construct(
        private readonly SchedulerRepository $sr,
        private readonly Environment $twig,
        private readonly UrlMap $urls,
    ) {
        parent::__construct('xlsx');

        $this->outFileName = 'ScheduleImportTemplate_' . date('Ymd_His') . '.' . $this->getFileExtension();
    }

    /**
     * @return null|Response the workbook, or a message page when there are no matches
     *
     * @throws Exception
     */
    public function handler(Request $request): ?Response
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');

        $file = $this->renderFile();
        if ($file['valid']) {
            $response = new Response();
            $response->headers->set('Content-Type', $this->contentType);
            $response->headers->set('Content-Disposition', 'attachment; filename=' . $this->outFileName);
            $response->setContent($this->export($file['content']));

            return $response;
        }

        if (!empty($this->event)) {
            return $this->render();
        }

        return null;
    }

    protected function render(): Response
    {
        $msg = $this->event->name . ' at ' . $this->event->location . ' on ' . $this->event->dates;
        $content = array(
            'view' => array(
                'admin' => $this->user->admin,
                'action' => $this->urls->path('adminPath'),
                'message' => "There are no matches in the database for the event: $msg",
            )
        );

        return new Response($this->twig->render('modal.html.twig', $content));
    }

    /**
     * @return array|null
     */
    protected function renderFile()
    {
        $content = null;

        $hdr = null;
        $row = null;
        $dateCol = null;

        if (!empty($this->event)) {
            $projectKey = $this->event->projectKey;

            //set the header labels
            $labels = $this->sr->getGamesHeader();

            if (!is_null($labels)) {
                foreach ($labels as $key => $label) {
                    $hdr[] = $label;
                    switch ($label) {
                        case 'projectKey':
                            $row[] = $projectKey;
                            break;
                        case 'medalRound':
                            $row[] = '0';
                            break;
                        case 'date':
                            $row[] = null;
                            $dateCol = $key;
                            break;
                        default:
                            $row[] = null;
                    }
                }

                $data[] = $hdr;
                $data[] = $row;

                $dateCol = chr($dateCol + 65) . "1:" . chr($dateCol + 65);

                $wkbk['FullSchedule']['data'] = $data;
                $wkbk['FullSchedule']['options']['freezePane'] = 'A2';
                $wkbk['FullSchedule']['options']['style'] = array($dateCol => 'yyyy-mm-dd');

                $content = array('valid' => true, 'content' => $wkbk);

            } else {

                $content = array('valid' => false, 'content' => null);
            }
        } else {

            $content = array('valid' => false, 'content' => null);
        }

        return $content;
    }
}