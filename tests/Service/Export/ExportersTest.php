<?php

declare(strict_types=1);

namespace App\Tests\Service\Export;

use App\Repository\SchedulerRepository;
use App\Service\Export\AbstractExporter;
use App\Service\Export\LogExport;
use App\Service\Export\SchedExportXl;
use App\Service\Export\SchedTemplateExport;
use App\Service\UrlMap;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

final class ExportersTest extends TestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->tempFiles = [];
    }

    public function testAbstractExporterIsAsso(): void
    {
        $exporter = new class('xlsx') extends AbstractExporter {};

        self::assertSame('xlsx', $exporter->getFileExtension());
        self::assertTrue($exporter->is_asso(['Sheet1' => []]));
        self::assertFalse($exporter->is_asso([['a', 'b']]));
        self::assertNull((new class('unknown') extends AbstractExporter {})->export([]));
    }

    public function testAbstractExporterWritesWorkbookOptions(): void
    {
        $exporter = new class('xlsx') extends AbstractExporter {};
        $content = [
            'Schedule' => [
                'data' => [
                    ['Match', 'Date', 'Notes'],
                    [1, '2026-02-28', 'Opening game'],
                ],
                'options' => [
                    'freezePane' => 'A2',
                    'style' => ['B1:B' => 'yyyy-mm-dd'],
                    'horizontalAlignment' => ['WS' => 'center'],
                    'hideCols' => ['C'],
                ],
            ],
        ];

        $bytes = $exporter->export($content);
        self::assertIsString($bytes);
        $spreadsheet = $this->loadXlsx($bytes);

        self::assertSame(['Schedule'], $spreadsheet->getSheetNames());
        $sheet = $spreadsheet->getSheetByName('Schedule');
        self::assertNotNull($sheet);
        self::assertSame(['Match', 'Date', 'Notes'], $sheet->rangeToArray('A1:C1')[0]);
        self::assertSame(['1', '2026-02-28', 'Opening game'], $sheet->rangeToArray('A2:C2')[0]);
        self::assertSame('A2', $sheet->getFreezePane());
        self::assertFalse($sheet->getColumnDimension('C')->getVisible());
        self::assertSame('yyyy-mm-dd', $sheet->getStyle('B1')->getNumberFormat()->getFormatCode());
    }

    public function testLogExportSplitsUserAndMemoAndBuildsWorkbook(): void
    {
        $repo = $this->createMock(SchedulerRepository::class);
        $repo->expects(self::once())
            ->method('getAccessLog')
            ->willReturn([
                (object) [
                    'timestamp' => '2026-12-21 10:00:00',
                    'projectKey' => 'PROJ1',
                    'note' => 'Area 1B:Logged in',
                ],
                (object) [
                    'timestamp' => '2026-12-21 10:05:00',
                    'projectKey' => 'PROJ1',
                    'note' => 'System message without colon',
                ],
            ]);

        $export = new LogExport($repo);
        $response = $export->handler(new Request());

        self::assertSame(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            $response->headers->get('Content-Type'),
        );
        self::assertStringContainsString('Access_Log_', (string) $response->headers->get('Content-Disposition'));

        $spreadsheet = $this->loadXlsx((string) $response->getContent());
        self::assertSame(['Access_Log'], $spreadsheet->getSheetNames());
        $sheet = $spreadsheet->getActiveSheet();
        self::assertSame('A2', $sheet->getFreezePane());
        self::assertSame(['Timestamp', 'Project Key', 'User', 'Memo'], $sheet->rangeToArray('A1:D1')[0]);
        self::assertSame(['2026-12-21 10:00:00', 'PROJ1', 'Area 1B', 'Logged in'], $sheet->rangeToArray('A2:D2')[0]);
        self::assertSame(['2026-12-21 10:05:00', 'PROJ1', null, 'System message without colon'], $sheet->rangeToArray('A3:D3')[0]);
    }

    public function testSchedTemplateExportGeneratesTemplateWorkbook(): void
    {
        $repo = $this->createStub(SchedulerRepository::class);
        $repo->method('getGamesHeader')->willReturn(['projectKey', 'game_number', 'date', 'medalRound']);

        $twig = $this->createStub(Environment::class);
        $urls = $this->createStub(UrlMap::class);

        $request = new Request();
        $request->attributes->set('user', (object) ['admin' => true]);
        $request->attributes->set('event', (object) [
            'projectKey' => 'TEST2026',
            'name' => 'Test Event',
            'location' => 'Main Park',
            'dates' => 'Feb 28',
        ]);

        $export = new SchedTemplateExport($repo, $twig, $urls);
        $response = $export->handler($request);

        self::assertNotNull($response);
        self::assertStringContainsString('ScheduleImportTemplate_', (string) $response->headers->get('Content-Disposition'));

        $spreadsheet = $this->loadXlsx((string) $response->getContent());
        self::assertSame(['FullSchedule'], $spreadsheet->getSheetNames());
        $sheet = $spreadsheet->getActiveSheet();
        self::assertSame(['projectKey', 'game_number', 'date', 'medalRound'], $sheet->rangeToArray('A1:D1')[0]);
        self::assertSame(['TEST2026', null, null, '0'], $sheet->rangeToArray('A2:D2')[0]);
        self::assertSame('A2', $sheet->getFreezePane());
    }

    public function testSchedTemplateExportRendersMessageWhenNoHeadersExist(): void
    {
        $repo = $this->createStub(SchedulerRepository::class);
        $repo->method('getGamesHeader')->willReturn(null);

        $twig = $this->createMock(Environment::class);
        $twig->expects(self::once())
            ->method('render')
            ->with(
                'modal.html.twig',
                self::callback(static function (array $ctx): bool {
                    return $ctx['view']['admin'] === true
                        && $ctx['view']['action'] === '/adm'
                        && str_contains($ctx['view']['message'], 'Test Event at Main Park on Feb 28');
                }),
            )
            ->willReturn('<html>no matches</html>');

        $urls = $this->createStub(UrlMap::class);
        $urls->method('path')->willReturn('/adm');

        $request = new Request();
        $request->attributes->set('user', (object) ['admin' => true]);
        $request->attributes->set('event', (object) [
            'projectKey' => 'EMPTY',
            'name' => 'Test Event',
            'location' => 'Main Park',
            'dates' => 'Feb 28',
        ]);

        $export = new SchedTemplateExport($repo, $twig, $urls);
        $response = $export->handler($request);

        self::assertNotNull($response);
        self::assertSame('<html>no matches</html>', $response->getContent());
    }

    public function testSchedTemplateExportReturnsNullWithoutEvent(): void
    {
        $repo = $this->createStub(SchedulerRepository::class);
        $twig = $this->createStub(Environment::class);
        $urls = $this->createStub(UrlMap::class);

        $export = new SchedTemplateExport($repo, $twig, $urls);
        self::assertNull($export->handler(new Request()));
    }

    public function testSchedExportXlSortsRowsAndIds(): void
    {
        self::assertSame(0, SchedExportXl::sortOnRep(['Area 1B'], ['Area 1B']));
        self::assertSame(-1, SchedExportXl::sortOnRep(['Assignor'], ['Area 1A']));
        self::assertSame(1, SchedExportXl::sortOnRep(['Area 1A'], ['Assignor']));
        self::assertSame(-1, SchedExportXl::sortOnRep(['Area 1A'], ['Area 1B']));
        self::assertSame(1, SchedExportXl::sortOnRep(['Area 1C'], ['Area 1B']));

        self::assertSame(0, SchedExportXl::sortOnID(['AdminID' => 10], ['AdminID' => 10]));
        self::assertSame(-1, SchedExportXl::sortOnID(['AdminID' => 1], ['AdminID' => 2]));
        self::assertSame(1, SchedExportXl::sortOnID(['AdminID' => 5], ['AdminID' => 2]));
    }

    public function testSchedExportXlBuildsFullScheduleAndIncludes4thOfficial(): void
    {
        $repo = $this->createStub(SchedulerRepository::class);
        $repo->method('getMedalRound')->willReturn(true);
        $repo->method('getMedalRoundDivisions')->willReturn(true);
        $repo->method('numberOfReferees')->willReturn(4);
        $repo->method('getGames')->willReturn([
            (object) [
                'game_number' => 101,
                'date' => '2026-02-28',
                'time' => '09:30:00',
                'field' => 'Field 1',
                'division' => 'B14U',
                'pool' => 'A',
                'home' => 'Team 1',
                'away' => 'Team 2',
                'assignor' => 'Area 1B',
                'cr' => 'Ref One',
                'ar1' => 'AR One',
                'ar2' => 'AR Two',
                'r4th' => 'Fourth Ref',
                'medalRound' => 0,
            ],
        ]);
        $repo->method('getGameCounts')->willReturn([
            (object) [
                'assignor' => 'Area 1B',
                'date' => '2026-02-28',
                'division' => 'B14U',
                'game_count' => 1,
            ],
        ]);
        $repo->method('getDatesDivisions')->willReturn([
            (object) ['date' => '2026-02-28', 'division' => 'B14U'],
        ]);

        $request = new Request();
        $request->attributes->set('user', (object) ['admin' => true]);
        $request->attributes->set('event', (object) ['projectKey' => 'TEST2026']);

        $export = new SchedExportXl($repo);
        $response = $export->handler($request);

        self::assertStringContainsString('GameSchedule_', (string) $response->headers->get('Content-Disposition'));
        $spreadsheet = $this->loadXlsx((string) $response->getContent());
        self::assertSame(['FullSchedule', 'Summary by Assignor'], $spreadsheet->getSheetNames());

        $full = $spreadsheet->getSheetByName('FullSchedule');
        self::assertNotNull($full);
        self::assertSame(
            ['Match', 'Date', 'Time', 'Field', 'Division', 'Pool', 'Home', 'Away', 'Referee Team', 'Referee', 'AR1', 'AR2', '4th'],
            $full->rangeToArray('A1:M1')[0],
        );
        self::assertSame('09:30', $full->getCell('C2')->getValue());
        self::assertSame('Fourth Ref', $full->getCell('M2')->getValue());

        $summary = $spreadsheet->getSheetByName('Summary by Assignor');
        self::assertNotNull($summary);
        self::assertSame(['Assignor', '2026-02-28 / B14U'], $summary->rangeToArray('A1:B1')[0]);
        self::assertSame(['Area 1B', '1'], $summary->rangeToArray('A2:B2')[0]);
    }

    public function testSchedExportXlHidesMedalRoundDetailsForNonAdmin(): void
    {
        $repo = $this->createStub(SchedulerRepository::class);
        $repo->method('getMedalRound')->willReturn(true);
        $repo->method('getMedalRoundDivisions')->willReturn(false);
        $repo->method('numberOfReferees')->willReturn(3);
        $repo->method('getGames')->willReturn([
            (object) [
                'game_number' => 201,
                'date' => '2026-03-01',
                'time' => '13:00:00',
                'field' => 'Secret Field',
                'division' => 'G14U',
                'pool' => 'Gold',
                'home' => 'Winner A',
                'away' => 'Winner B',
                'assignor' => 'Area 1B',
                'cr' => 'Ref One',
                'ar1' => 'AR One',
                'ar2' => 'AR Two',
                'medalRound' => 1,
            ],
        ]);

        $request = new Request();
        $request->attributes->set('user', (object) ['admin' => false]);
        $request->attributes->set('event', (object) ['projectKey' => 'TEST2026']);

        $export = new SchedExportXl($repo);
        $response = $export->handler($request);
        $spreadsheet = $this->loadXlsx((string) $response->getContent());

        self::assertSame(['FullSchedule'], $spreadsheet->getSheetNames());
        $full = $spreadsheet->getSheetByName('FullSchedule');
        self::assertNotNull($full);
        self::assertSame([null, null, null, null, null], $full->rangeToArray('D2:H2')[0]);
        self::assertSame('Area 1B', $full->getCell('I2')->getValue());
    }

    private function loadXlsx(string $bytes): Spreadsheet
    {
        $path = tempnam(sys_get_temp_dir(), 'rsd_xlsx_').'.xlsx';
        $this->tempFiles[] = $path;
        file_put_contents($path, $bytes);

        return IOFactory::load($path);
    }
}
