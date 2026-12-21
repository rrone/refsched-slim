<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\SchedulerRepository;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Read-only functional tests: every page is requested with an injected login session, so
 * no passwords are needed and no rows are written (the "admin" session key switches the
 * access log off, as in the Slim version).
 */
class PagesTest extends WebTestCase
{
    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
    }

    private function repo(): SchedulerRepository
    {
        return static::getContainer()->get(SchedulerRepository::class);
    }

    private function loginAs(string $userName): void
    {
        $sr = $this->repo();
        $event = $sr->getEnabledEvents()[0];

        $session = static::getContainer()->get('session.factory')->createSession();
        $session->set('authed', true);
        $session->set('admin', (bool) $sr->getUserByName($userName)->admin);
        $session->set('user', $sr->getUserByName($userName));
        $session->set('event', $event);
        $session->set('time12', false);
        $session->save();

        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));
    }

    // ---------------------------------------------------------------- public pages

    public function testLogonPage(): void
    {
        $this->client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('form[name="form1"] select#event');
        self::assertSelectorExists('input[name="passwd"]');
        self::assertSelectorTextContains('body', 'Section 1 Event Schedule');
    }

    public function testLogonAliasRendersTheSamePage(): void
    {
        $this->client->request('GET', '/logon');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('select#event');
    }

    public function testAssignorsAreListedForAnEvent(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $expected = $this->repo()->getUsers($event->projectKey)[0]->name;
        $this->client->request('GET', '/logon/users?'.str_replace(' ', '_', $event->label));

        self::assertResponseIsSuccessful();
        self::assertStringContainsString("<option>$expected</option>", (string) $this->client->getResponse()->getContent());
    }

    public function testWrongPasswordIsRejected(): void
    {
        $label = $this->repo()->getEnabledEvents()[0]->label;
        $this->client->request('POST', '/', [
            'event' => $label,
            'user' => 'Area 1B',
            'passwd' => 'definitely-not-the-password',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Unrecognized password for Area 1B');
    }

    public function testNoEventsPage(): void
    {
        $this->client->request('GET', '/na');

        self::assertResponseIsSuccessful();
    }

    public function testSarLookup(): void
    {
        $this->client->request('GET', '/sar/this-portal-does-not-exist');

        self::assertResponseIsSuccessful();
        self::assertSame('SAR not found', $this->client->getResponse()->getContent());
    }

    public function testTrailingSlashIsRedirected(): void
    {
        $this->client->request('GET', '/full/');

        self::assertResponseStatusCodeSame(301);
        self::assertStringEndsWith('/full', (string) $this->client->getResponse()->headers->get('Location'));
    }

    public function testUnknownPageIs404(): void
    {
        $this->client->request('GET', '/no-such-page');

        self::assertResponseStatusCodeSame(404);
    }

    // ---------------------------------------------------------------- access control

    #[DataProvider('protectedPages')]
    public function testAnonymousVisitorsAreSentAwayFromProtectedPages(string $path): void
    {
        $this->client->request('GET', $path);

        self::assertResponseRedirects();
    }

    public static function protectedPages(): iterable
    {
        foreach (['/greet', '/sched', '/full', '/refs', '/editref', '/master', '/adm', '/adm/template', '/adm/import',
            '/adm/log', '/editgame', '/editevents', '/lock', '/unlock', '/showmr', '/hidemr', '/showmrd', '/hidemrd',
            '/fullexport', '/fieldmap', '/info/anyone'] as $path) {
            yield $path => [$path];
        }
    }

    #[DataProvider('adminPages')]
    public function testAssignorsCannotOpenAdministratorPages(string $path): void
    {
        $this->loginAs('Area 1B');
        $this->client->request('GET', $path);

        self::assertResponseRedirects('/greet');
    }

    public static function adminPages(): iterable
    {
        foreach (['/master', '/adm', '/adm/template', '/adm/import', '/adm/log', '/editgame', '/lock', '/unlock',
            '/showmr', '/hidemr', '/showmrd', '/hidemrd'] as $path) {
            yield $path => [$path];
        }
    }

    // ---------------------------------------------------------------- assignor pages

    #[DataProvider('assignorPages')]
    public function testAssignorPages(string $path, string $text): void
    {
        $this->loginAs('Area 1B');
        $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $text);
    }

    public static function assignorPages(): iterable
    {
        yield 'greet' => ['/greet', 'Welcome Area 1B Assignor'];
        yield 'greet log off link' => ['/greet', 'Log Off'];
        yield 'sched' => ['/sched', 'Area 1B'];
        yield 'full' => ['/full', 'Match #'];
        yield 'full open slots' => ['/full?open', 'Match #'];
        yield 'full sorted' => ['/full?sort=field', 'Match #'];
        yield 'refs' => ['/refs', 'Area 1B'];
    }

    public function testAssignorSchedGroupFilter(): void
    {
        $this->loginAs('Area 1B');
        $this->client->request('GET', '/sched?group=B14U');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="group"][value="B14U"]');
    }

    public function testRefsPostRedirectsToEditRef(): void
    {
        $this->loginAs('Section 1 Admin');
        $game = $this->repo()->getGames($this->repo()->getEnabledEvents()[0]->projectKey, '%', true)[0];

        $this->client->request('POST', '/refs', [(string) $game->id => 'Edit Assignments']);
        self::assertResponseRedirects('/editref');

        $this->client->followRedirect();
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('input[name="cr"]');
        self::assertSelectorExists('input[value="Update Assignments"]');
    }

    // ---------------------------------------------------------------- administrator pages

    #[DataProvider('administratorPages')]
    public function testAdministratorPages(string $path, string $text): void
    {
        $this->loginAs('Section 1 Admin');
        $this->client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', $text);
    }

    public static function administratorPages(): iterable
    {
        yield 'greet' => ['/greet', 'Admin Functions'];
        yield 'sched' => ['/sched', 'Section 1 Admin: Schedule'];
        yield 'full' => ['/full', 'Match #'];
        yield 'master' => ['/master', 'Referee Team'];
        yield 'refs' => ['/refs', 'Referee Team'];
        yield 'admin' => ['/adm', 'Administrative Functions'];
        yield 'import' => ['/adm/import', 'Schedule Import'];
        yield 'edit matches' => ['/editgame', 'Update Matches'];
        yield 'edit events' => ['/editevents', 'Update Events'];
    }

    public function testExcelExports(): void
    {
        $this->loginAs('Section 1 Admin');

        foreach (['/fullexport', '/fullexport?certCheck=on', '/adm/template'] as $path) {
            $this->client->request('GET', $path);

            self::assertResponseIsSuccessful($path);
            self::assertSame(
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                $this->client->getResponse()->headers->get('Content-Type'),
                $path
            );
            self::assertStringContainsString('attachment; filename=', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
            // an .xlsx file is a zip archive
            self::assertStringStartsWith('PK', (string) $this->client->getInternalResponse()->getContent(), $path);
        }
    }

    public function testRefereeInformationModal(): void
    {
        $this->loginAs('Section 1 Admin');
        $this->client->request('GET', '/info/No Such Referee');

        self::assertResponseIsSuccessful();
    }

    public function testLogOffEndsTheSession(): void
    {
        $this->loginAs('Section 1 Admin');
        $this->client->request('GET', '/end');
        self::assertResponseRedirects('/');

        $this->client->request('GET', '/greet');
        self::assertResponseRedirects('/');
    }
}
