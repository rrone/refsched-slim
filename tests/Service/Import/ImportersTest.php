<?php

declare(strict_types=1);

namespace App\Tests\Service\Import;

use App\Repository\SchedulerRepository;
use App\Service\Import\AbstractImporter;
use App\Service\Import\SchedImport;
use App\Service\UrlMap;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

final class ImportersTest extends TestCase
{
    private string $uploadDir;

    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        $this->uploadDir = sys_get_temp_dir().'/rsd_import_test_'.bin2hex(random_bytes(4));
        mkdir($this->uploadDir, 0775, true);
    }

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        foreach (glob($this->uploadDir.'/*') ?: [] as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        if (is_dir($this->uploadDir)) {
            rmdir($this->uploadDir);
        }
    }

    public function testAbstractImporterReadsCsvAndTrimsCells(): void
    {
        $csvPath = $this->createCsvFile("projectKey,game_number,division\n TEST2026 , 1 , B14U \n");

        $importer = new class('csv') extends AbstractImporter {};
        self::assertSame('csv', $importer->getFileExtension());
        self::assertSame('text/csv', $importer->contentType);

        $rows = $importer->import($csvPath);
        self::assertSame([
            ['projectKey', 'game_number', 'division'],
            ['TEST2026', '1', 'B14U'],
        ], $rows);
    }

    public function testAbstractImporterReadsXlsx(): void
    {
        $xlsxPath = tempnam(sys_get_temp_dir(), 'rsd_in_').'.xlsx';
        $this->tempFiles[] = $xlsxPath;

        $spreadsheet = new Spreadsheet();
        $spreadsheet->getActiveSheet()->fromArray([
            ['projectKey', 'division'],
            ['TEST2026', ' G12U '],
        ]);
        IOFactory::createWriter($spreadsheet, 'Xlsx')->save($xlsxPath);

        $importer = new class('xlsx') extends AbstractImporter {};
        self::assertSame('xlsx', $importer->getFileExtension());
        self::assertSame([
            ['projectKey', 'division'],
            ['TEST2026', 'G12U'],
        ], $importer->import($xlsxPath));
    }

    public function testAbstractImporterReturnsNullForUnknownFormat(): void
    {
        $importer = new class('json') extends AbstractImporter {};
        self::assertNull($importer->import('/tmp/unused.json'));
    }

    public function testSchedImportDoneClearsUploadsAndRedirectsToAdmin(): void
    {
        file_put_contents($this->uploadDir.'/leftover.csv', 'data');

        $urls = $this->createMock(UrlMap::class);
        $urls->expects(self::once())->method('path')->with('adminPath')->willReturn('/adm');

        $import = new SchedImport(
            $this->createStub(SchedulerRepository::class),
            $this->createStub(Environment::class),
            $urls,
            $this->uploadDir,
        );

        $request = Request::create('/adm/import', 'POST', ['btnDone' => 'Done']);
        $request->attributes->set('user', (object) ['admin' => true]);
        $request->attributes->set('event', (object) ['projectKey' => 'TEST2026']);

        self::assertSame('/adm', $import->handler($request));
        self::assertSame([], glob($this->uploadDir.'/*') ?: []);
    }

    public function testSchedImportTestFileRecognizesValidHeader(): void
    {
        $csvPath = $this->createCsvFile("projectKey,game_number\nTEST2026,1\n");
        $upload = new UploadedFile($csvPath, 'schedule.csv', 'text/csv', null, true);

        $repo = $this->createStub(SchedulerRepository::class);
        $repo->method('getGamesHeader')->willReturn(['projectKey', 'game_number', 'division']);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                'import.html.twig',
                self::callback(static fn (array $ctx): bool => str_contains((string) $ctx['view']['message'], 'Success!')),
            )
            ->willReturn('<html>ok</html>');

        $urls = $this->createStub(UrlMap::class);
        $urls->method('path')->willReturn('/adm/import');

        $import = new SchedImport($repo, $twig, $urls, $this->uploadDir);
        $request = Request::create('/adm/import', 'POST', ['test' => 'Test File'], [], ['uploadfile' => $upload]);
        $request->attributes->set('user', (object) ['admin' => true]);
        $request->attributes->set('event', (object) ['projectKey' => 'TEST2026']);

        self::assertNull($import->handler($request));
        self::assertSame('<html>ok</html>', $import->render()->getContent());
    }

    public function testSchedImportTestFileRejectsUnrecognizedHeader(): void
    {
        $csvPath = $this->createCsvFile("bad_column,other\nTEST2026,1\n");
        $upload = new UploadedFile($csvPath, 'bad.csv', 'text/csv', null, true);

        $repo = $this->createStub(SchedulerRepository::class);
        $repo->method('getGamesHeader')->willReturn(['projectKey', 'game_number']);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                'import.html.twig',
                self::callback(static fn (array $ctx): bool => str_contains((string) $ctx['view']['message'], 'unrecognized fields')),
            )
            ->willReturn('<html>bad</html>');

        $urls = $this->createStub(UrlMap::class);
        $urls->method('path')->willReturn('/adm/import');

        $import = new SchedImport($repo, $twig, $urls, $this->uploadDir);
        $request = Request::create('/adm/import', 'POST', ['test' => 'Test File'], [], ['uploadfile' => $upload]);
        $request->attributes->set('user', (object) ['admin' => true]);
        $request->attributes->set('event', (object) ['projectKey' => 'TEST2026']);

        self::assertNull($import->handler($request));
        self::assertSame('<html>bad</html>', $import->render()->getContent());
    }

    public function testSchedImportUploadsOnlyMatchingProjectKeyAndReportsErrors(): void
    {
        $csvPath = $this->createCsvFile("projectKey,game_number\nTEST2026,1\nWRONGKEY,2\n");
        $upload = new UploadedFile($csvPath, 'games.csv', 'text/csv', null, true);

        $repo = $this->createMock(SchedulerRepository::class);
        $repo->expects(self::once())
            ->method('modifyGames')
            ->with([
                'hdr' => ['projectKey', 'game_number'],
                'data' => [['TEST2026', '1']],
            ])
            ->willReturn(['adds' => 1, 'updates' => 0]);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                'import.html.twig',
                self::callback(static function (array $ctx): bool {
                    $msg = (string) $ctx['view']['message'];

                    return str_contains($msg, '1 items added.')
                        && str_contains($msg, 'Project key not found in import file.');
                }),
            )
            ->willReturn('<html>uploaded</html>');

        $urls = $this->createStub(UrlMap::class);
        $urls->method('path')->willReturn('/adm/import');

        $import = new SchedImport($repo, $twig, $urls, $this->uploadDir);
        $request = Request::create('/adm/import', 'POST', ['upload' => 'Upload File'], [], ['uploadfile' => $upload]);
        $request->attributes->set('user', (object) ['admin' => true]);
        $request->attributes->set('event', (object) ['projectKey' => 'TEST2026']);

        self::assertNull($import->handler($request));
        self::assertSame('<html>uploaded</html>', $import->render()->getContent());
    }

    private function createCsvFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'rsd_csv_').'.csv';
        $this->tempFiles[] = $path;
        file_put_contents($path, $contents);

        return $path;
    }
}
