<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Repository\SchedulerRepository;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;

/**
 * Functional tests for state-changing POST routes (editref, editgame, adm).
 * Runs exclusively against the isolated ayso1ref_services_phpunit database and
 * restores every modified row in tearDown().
 */
final class WriteFlowsTest extends WebTestCase
{
    private KernelBrowser $client;
    private Connection $conn;

    /** @var array<int, array<string, mixed>> */
    private array $savedGames = [];

    /** @var array<int, array<string, mixed>> */
    private array $savedUsers = [];

    /** @var array<string, array<string, mixed>> */
    private array $savedEvents = [];

    private int $logCountBefore = 0;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->conn = static::getContainer()->get(Connection::class);

        $dbName = (string) $this->conn->fetchOne('SELECT DATABASE()');
        self::assertSame(
            'ayso1ref_services_phpunit',
            $dbName,
            "Refusing to run write tests against unexpected database '$dbName'.",
        );

        $this->logCountBefore = (int) $this->conn->fetchOne('SELECT COALESCE(MAX(id), 0) FROM rs_log');
    }

    protected function tearDown(): void
    {
        foreach ($this->savedGames as $id => $row) {
            $this->conn->update('rs_games', $row, ['id' => $id]);
        }
        foreach ($this->savedUsers as $id => $row) {
            $this->conn->update('rs_users', $row, ['id' => $id]);
        }
        foreach ($this->savedEvents as $projectKey => $row) {
            $this->conn->update('rs_events', $row, ['projectKey' => $projectKey]);
        }
        $this->conn->executeStatement('DELETE FROM rs_log WHERE id > ?', [$this->logCountBefore]);

        $this->savedGames = [];
        $this->savedUsers = [];
        $this->savedEvents = [];

        parent::tearDown();
    }

    private function repo(): SchedulerRepository
    {
        return static::getContainer()->get(SchedulerRepository::class);
    }

    private function loginAs(string $userName, ?object $event = null, array $extraSession = []): object
    {
        $sr = $this->repo();
        $event ??= $sr->getEnabledEvents()[0];
        $user = $sr->getUserByName($userName);

        $session = static::getContainer()->get('session.factory')->createSession();
        $session->set('authed', true);
        $session->set('admin', (bool) $user->admin);
        $session->set('user', $user);
        $session->set('event', $event);
        $session->set('time12', false);
        foreach ($extraSession as $k => $v) {
            $session->set($k, $v);
        }
        $session->save();

        $this->client->getCookieJar()->set(new Cookie($session->getName(), $session->getId()));

        return $event;
    }

    private function snapshotGame(int $gameId): array
    {
        if (!isset($this->savedGames[$gameId])) {
            $this->savedGames[$gameId] = $this->conn->fetchAssociative(
                'SELECT cr, ar1, ar2, r4th, locked, field, division, pool, home, away FROM rs_games WHERE id = ?',
                [$gameId],
            );
        }

        return $this->savedGames[$gameId];
    }

    private function snapshotUser(int $userId): array
    {
        if (!isset($this->savedUsers[$userId])) {
            $this->savedUsers[$userId] = $this->conn->fetchAssociative(
                'SELECT hash, enabled, for_events FROM rs_users WHERE id = ?',
                [$userId],
            );
        }

        return $this->savedUsers[$userId];
    }

    // ---------------------------------------------------------------- POST /editref

    public function testEditRefUpdatesAssignmentsAndNormalizesNamesForAssignor(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $row = $this->conn->fetchAssociative(
            'SELECT id, assignor FROM rs_games WHERE projectKey = ? AND locked = 0 LIMIT 1',
            [$event->projectKey],
        );
        self::assertIsArray($row);
        $gameId = (int) $row['id'];
        $this->snapshotGame($gameId);

        $this->loginAs((string) $row['assignor'], $event, ['game_id' => (string) $gameId]);

        $this->client->request('POST', '/editref', [
            'cr' => 'doe, jane',
            'ar1' => 'john smith',
            'ar2' => 'Alice Jones',
            (string) $gameId => 'Update Assignments',
        ]);
        self::assertResponseRedirects('/refs');

        $updated = $this->conn->fetchAssociative('SELECT cr, ar1, ar2 FROM rs_games WHERE id = ?', [$gameId]);
        self::assertSame('Jane Doe', $updated['cr']);
        self::assertSame('John Smith', $updated['ar1']);
        self::assertSame('Alice Jones', $updated['ar2']);
    }

    public function testEditRefClearAllEmptiesAssignments(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $row = $this->conn->fetchAssociative(
            'SELECT id FROM rs_games WHERE projectKey = ? LIMIT 1',
            [$event->projectKey],
        );
        self::assertIsArray($row);
        $gameId = (int) $row['id'];
        $this->snapshotGame($gameId);

        $this->conn->update('rs_games', ['cr' => 'Temp Ref', 'ar1' => 'Temp AR'], ['id' => $gameId]);
        $this->loginAs('Section 1 Admin', $event, ['game_id' => (string) $gameId]);

        $this->client->request('POST', '/editref', [
            'cr' => 'Temp Ref',
            'ar1' => 'Temp AR',
            'ar2' => '',
            (string) $gameId => 'Clear All',
        ]);
        self::assertResponseIsSuccessful();

        $updated = $this->conn->fetchAssociative('SELECT cr, ar1, ar2 FROM rs_games WHERE id = ?', [$gameId]);
        self::assertSame('', (string) $updated['cr']);
        self::assertSame('', (string) $updated['ar1']);
        self::assertSame('', (string) $updated['ar2']);
    }

    public function testEditRefBlocksNonAdminOnLockedGame(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $row = $this->conn->fetchAssociative(
            'SELECT id, assignor, cr FROM rs_games WHERE projectKey = ? LIMIT 1',
            [$event->projectKey],
        );
        self::assertIsArray($row);
        $gameId = (int) $row['id'];
        $originalCr = (string) $row['cr'];
        $this->snapshotGame($gameId);

        $this->conn->update('rs_games', ['locked' => 1], ['id' => $gameId]);
        $this->loginAs((string) $row['assignor'], $event, ['game_id' => (string) $gameId]);

        $this->client->request('POST', '/editref', [
            'cr' => 'Blocked Change',
            'ar1' => '',
            'ar2' => '',
            (string) $gameId => 'Update Assignments',
        ]);
        self::assertResponseRedirects('/refs');

        $after = (string) $this->conn->fetchOne('SELECT cr FROM rs_games WHERE id = ?', [$gameId]);
        self::assertSame($originalCr, $after);
    }

    // ---------------------------------------------------------------- POST /editgame

    public function testEditGameUpdatesMatchFields(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        if (!empty($event->archived)) {
            $this->savedEvents[$event->projectKey] = $this->conn->fetchAssociative(
                'SELECT archived FROM rs_events WHERE projectKey = ?',
                [$event->projectKey],
            );
            $this->conn->update('rs_events', ['archived' => 0], ['projectKey' => $event->projectKey]);
            $event = $this->repo()->getEvent($event->projectKey);
        }
        $game = $this->conn->fetchAssociative(
            'SELECT id, game_number, date, time, field, division, pool, home, away FROM rs_games WHERE projectKey = ? LIMIT 1',
            [$event->projectKey],
        );
        self::assertIsArray($game);
        $gameId = (int) $game['id'];
        $this->snapshotGame($gameId);

        $this->loginAs('Section 1 Admin', $event);
        $prefix = $gameId.'+';

        $this->client->request('POST', '/editgame', [
            $prefix.'projectKey' => $event->projectKey,
            $prefix.'id' => (string) $gameId,
            $prefix.'game_number' => (string) $game['game_number'],
            $prefix.'date' => (string) $game['date'],
            $prefix.'time' => substr((string) $game['time'], 0, 5),
            $prefix.'field' => 'Test Field 99',
            $prefix.'division' => (string) $game['division'],
            $prefix.'pool' => (string) $game['pool'],
            $prefix.'home' => 'Home Test FC',
            $prefix.'away' => 'Away Test FC',
            'action' => 'Update Matches',
        ]);
        self::assertResponseIsSuccessful();

        $updated = $this->conn->fetchAssociative('SELECT field, home, away FROM rs_games WHERE id = ?', [$gameId]);
        self::assertSame('Test Field 99', $updated['field']);
        self::assertSame('Home Test FC', $updated['home']);
        self::assertSame('Away Test FC', $updated['away']);
    }

    public function testEditGameRedirectsAwayForArchivedEvent(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $this->savedEvents[$event->projectKey] = $this->conn->fetchAssociative(
            'SELECT archived FROM rs_events WHERE projectKey = ?',
            [$event->projectKey],
        );
        $this->conn->update('rs_events', ['archived' => 1], ['projectKey' => $event->projectKey]);
        $archivedEvent = $this->repo()->getEvent($event->projectKey);

        $this->loginAs('Section 1 Admin', $archivedEvent);
        $this->client->request('POST', '/editgame', ['action' => 'Update Matches']);
        self::assertResponseRedirects('/greet');
    }

    // ---------------------------------------------------------------- POST /adm

    public function testAdmRejectsBlankPassword(): void
    {
        $this->loginAs('Section 1 Admin');
        $this->client->request('POST', '/adm', [
            'selectUser' => 'Area 1B',
            'passwordInput' => '',
            'btnUpdate' => 'Update',
        ]);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Password may not be blank.');
    }

    public function testAdmUpdatesPasswordAndAllowsLogon(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $user = $this->repo()->getUserByName('Area 1B');
        $this->snapshotUser((int) $user->id);

        $this->loginAs('Section 1 Admin', $event);
        $newPassword = 'UnitTestPass!2026';

        $this->client->request('POST', '/adm', [
            'selectUser' => 'Area 1B',
            'passwordInput' => $newPassword,
            'btnUpdate' => 'Update',
        ]);
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('body', 'Area 1B password has been updated.');

        $storedHash = (string) $this->conn->fetchOne('SELECT hash FROM rs_users WHERE id = ?', [(int) $user->id]);
        self::assertTrue(password_verify($newPassword, $storedHash));

        // Verify login works with the updated password
        $this->client->request('GET', '/end');
        $this->client->request('POST', '/', [
            'event' => $event->label,
            'user' => 'Area 1B',
            'passwd' => $newPassword,
        ]);
        self::assertResponseRedirects('/greet');
    }

    public function testAdmLogsMemoItem(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $this->loginAs('Section 1 Admin', $event);

        $this->client->request('POST', '/adm', [
            'logNote' => 'PHPUnit test log note',
            'btnLogItem' => 'Log',
        ]);
        self::assertResponseIsSuccessful();

        $note = (string) $this->conn->fetchOne(
            'SELECT note FROM rs_log WHERE id > ? ORDER BY id DESC LIMIT 1',
            [$this->logCountBefore],
        );
        self::assertSame('Section 1 Admin: PHPUnit test log note', $note);
    }

    public function testAdmUpdatesAssignorEvents(): void
    {
        $event = $this->repo()->getEnabledEvents()[0];
        $user = $this->repo()->getUserByName('Area 1B');
        $superAdmin = $this->repo()->getUserByName('Super Admin');
        $this->snapshotUser((int) $user->id);
        $this->snapshotUser((int) $superAdmin->id);

        $this->loginAs('Section 1 Admin', $event);

        $this->client->request('POST', '/adm', [
            'btnUpdateAssignors' => 'Update',
            'Area_1B' => 'user',
            str_replace(' ', '_', $event->label) => 'event',
        ]);
        self::assertResponseIsSuccessful();

        $updatedEvents = (string) $this->conn->fetchOne('SELECT for_events FROM rs_users WHERE id = ?', [(int) $user->id]);
        self::assertStringContainsString($event->projectKey, $updatedEvents);
    }

    #[DataProvider('admActionRedirects')]
    public function testAdmButtonRedirects(string $button, string $expectedTarget): void
    {
        $this->loginAs('Section 1 Admin');
        $this->client->request('POST', '/adm', [$button => 'Go']);

        self::assertResponseRedirects($expectedTarget);
    }

    public static function admActionRedirects(): iterable
    {
        yield 'done' => ['btnDone', '/greet'];
        yield 'export template' => ['btnExport', '/adm/template'];
        yield 'import schedule' => ['btnImport', '/adm/import'];
        yield 'export log' => ['btnExportLog', '/adm/log'];
    }
}
