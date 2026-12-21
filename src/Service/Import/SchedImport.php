<?php

namespace App\Service\Import;

use App\Repository\SchedulerRepository;
use App\Service\UrlMap;
use PhpOffice\PhpSpreadsheet\Exception;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * Imports a match schedule from an uploaded CSV file.
 */
class SchedImport extends AbstractImporter
{
    private $user;
    private $event;

    private string $uploadPath;
    private $msg;
    private $msgStyle;

    public function __construct(
        private readonly SchedulerRepository $sr,
        private readonly Environment $twig,
        private readonly UrlMap $urls,
        #[Autowire('%app.upload_dir%')]
        string $uploadDir,
    ) {
        parent::__construct('csv');

        $this->uploadPath = rtrim($uploadDir, '/').'/';
    }

    /**
     * @return null|string a path to redirect to, or null to show the page
     *
     * @throws Exception
     */
    public function handler(Request $request): ?string
    {
        $this->user = $request->attributes->get('user');
        $this->event = $request->attributes->get('event');

        $this->msg = null;

        if ($request->isMethod('POST')) {
            $post = $request->request->all();
            $key = strtolower((string) (array_keys($post)[0] ?? ''));

            if ('btndone' === $key) {
                $this->clearUploads();

                return $this->urls->path('adminPath');
            }

            /** @var UploadedFile|null $upload */
            $upload = $request->files->get('uploadfile');

            if (empty($request->files->all())) {
                return $this->urls->path('adminPath');
            }

            if (null === $upload) {
                $this->msg = 'Select a file and try again.';
                $this->msgStyle = 'color:#FF0000';

                return null;
            }

            switch ($key) {
                case 'test':
                    if ($this->testFile($upload)) {
                        $this->msg = "Success! The file contains recognized fields.<br>You should select the file again and click 'Upload File' button.";
                        $this->msgStyle = 'color:#0000FF';
                    } else {
                        $this->msg = 'Whoa there! The file contains unrecognized fields.<br> You should export the template and ensure input data fields match the template.';
                        $this->msgStyle = 'color:#FF0000';
                    }
                    break;
                case 'upload':
                    $this->importFile($upload);
                    break;
            }
        }

        return null;
    }

    public function render(): Response
    {
        $content = array(
            'view' => array(
                'admin' => $this->user->admin,
                'action' => $this->urls->path('schedImportPath'),
                'message' => $this->msg,
                'messageStyle' => $this->msgStyle,
            )
        );

        return new Response($this->twig->render('import.html.twig', $content));
    }

    private function clearUploads(): void
    {
        foreach (glob($this->uploadPath.'*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
    }

    /**
     * @throws Exception
     */
    protected function getData(UploadedFile $file): ?array
    {
        if (!is_dir($this->uploadPath)) {
            mkdir($this->uploadPath, 0775, true);
        }

        $name = basename($file->getClientOriginalName());
        $file->move($this->uploadPath, $name);

        return $this->import($this->uploadPath.$name);
    }

    /**
     * @throws Exception
     */
    protected function testFile(UploadedFile $file): ?bool
    {
        $result = null;

        $data = $this->getData($file);

        if (!empty($data)) {
            $result = empty(array_diff($data[0], $this->validHeader() ?? []));
        }

        return $result;
    }

    /**
     * @throws Exception
     */
    protected function importFile(UploadedFile $file): void
    {
        $data = $this->getData($file);

        $changes = array('adds' => 0, 'updates' => 0);
        $error = null;

        if (!empty($data)) {
            $games['hdr'] = $data[0];
            $games['data'] = [];
            $projectKey = $this->event->projectKey;

            foreach ($data as $key => $game) {
                if (($key > 0) && in_array($projectKey, $game)) {
                    $games['data'][] = $game;
                } elseif ($key > 0) {
                    $error = 'Project key not found in import file.';
                }
            }

            $changes = $this->sr->modifyGames($games);
        }

        $adds = $changes['adds'];
        $updates = $changes['updates'];
        if (!empty($error)) {
            $changes['errors'] = $error;
        }

        $this->msg = "Upload complete. \n $adds items added. \n $updates items updated.";
        $this->msgStyle = 'color:#0000FF';

        if (!empty($changes['errors'])) {
            $this->msg .= nl2br("\r\nError in data: ".(is_array($changes['errors']) ? implode('; ', $changes['errors']) : $changes['errors']));
            $this->msgStyle = 'color:#FF0000';
        }
    }

    protected function validHeader(): ?array
    {
        return !empty($this->event) ? $this->sr->getGamesHeader() : null;
    }
}
