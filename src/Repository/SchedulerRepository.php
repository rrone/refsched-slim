<?php

declare(strict_types=1);

namespace App\Repository;

use DateTime;
use DateTimeZone;
use Doctrine\DBAL\Connection;

/**
 * Data access for the referee scheduler (tables are prefixed "rs_").
 *
 * Rows are returned as stdClass objects (and lists of them as plain arrays) so
 * the view classes can keep using $row->column.
 */
class SchedulerRepository
{
    private const PREFIX = 'rs_';

    public function __construct(private readonly Connection $conn)
    {
    }

    // ------------------------------------------------------------------
    // helpers
    // ------------------------------------------------------------------

    private function t(string $table): string
    {
        return $this->conn->quoteSingleIdentifier(self::PREFIX.$table);
    }

    /**
     * @param list<mixed> $params
     *
     * @return list<object>
     */
    private function rows(string $sql, array $params = []): array
    {
        return array_map(
            static fn (array $row): object => (object) $row,
            $this->conn->fetchAllAssociative($sql, $params)
        );
    }

    /**
     * @param list<mixed> $params
     */
    private function row(string $sql, array $params = []): ?object
    {
        $rows = $this->rows($sql, $params);

        return $rows[0] ?? null;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     */
    private function update(string $table, array $data, array $where): void
    {
        if ([] === $data) {
            return;
        }
        $set = [];
        $params = [];
        foreach ($data as $column => $value) {
            $set[] = $this->conn->quoteSingleIdentifier((string) $column).' = ?';
            $params[] = $value;
        }
        $cond = [];
        foreach ($where as $column => $value) {
            $cond[] = $this->conn->quoteSingleIdentifier((string) $column).' = ?';
            $params[] = $value;
        }
        $sql = 'UPDATE '.$this->t($table).' SET '.implode(', ', $set);
        if ($cond) {
            $sql .= ' WHERE '.implode(' AND ', $cond);
        }
        $this->conn->executeStatement($sql, $params);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insert(string $table, array $data): void
    {
        $cols = array_map(fn ($c) => $this->conn->quoteSingleIdentifier((string) $c), array_keys($data));
        $sql = 'INSERT INTO '.$this->t($table).' ('.implode(', ', $cols).') VALUES ('
            .implode(', ', array_fill(0, count($data), '?')).')';
        $this->conn->executeStatement($sql, array_values($data));
    }

    // ------------------------------------------------------------------
    // users
    // ------------------------------------------------------------------

    /** @return list<object> */
    public function getAllUsers(): array
    {
        return $this->rows('SELECT * FROM '.$this->t('users'));
    }

    /** @return list<object> */
    public function getUsers(?string $key = null): array
    {
        return $this->rows(
            'SELECT * FROM '.$this->t('users').' WHERE enabled = 1 AND for_events LIKE ?',
            ["%$key%"]
        );
    }

    /**
     * @param list<string> $keys
     */
    public function updateUserEvents(int|string $id, array $keys): void
    {
        $this->update('users', ['for_events' => serialize($keys)], ['id' => $id]);
    }

    public function getUserByPW(?string $hash): ?object
    {
        if (empty($hash)) {
            return null;
        }

        return $this->row('SELECT * FROM '.$this->t('users').' WHERE hash LIKE ?', [$hash]);
    }

    public function getUserByName(?string $name): ?object
    {
        if (empty($name)) {
            return null;
        }

        return $this->row('SELECT * FROM '.$this->t('users').' WHERE name LIKE ?', [$name]);
    }

    /**
     * @param array{name: string, enabled: mixed, hash: string}|null $user
     */
    public function setUser(?array $user): int|string|null
    {
        if (empty($user)) {
            return null;
        }

        $u = $this->getUserByName($user['name']);
        if (empty($u)) {
            $this->insert('users', [
                'name' => $user['name'],
                'enabled' => (int) $user['enabled'],
                'hash' => $user['hash'],
            ]);

            return $this->getUserByName($user['name'])->id;
        }

        $this->update('users', ['hash' => $user['hash']], ['id' => $u->id]);

        return $u->id;
    }

    public function dropUserById(int|string|null $id): int|string|null
    {
        if (empty($id)) {
            return null;
        }
        $this->conn->executeStatement('DELETE FROM '.$this->t('users').' WHERE id = ?', [$id]);

        return $id;
    }

    // ------------------------------------------------------------------
    // events
    // ------------------------------------------------------------------

    /** @return list<object> */
    public function getCurrentEvents(): array
    {
        return $this->rows('SELECT * FROM '.$this->t('events').' WHERE `view` = 1 ORDER BY start_date');
    }

    /** @return list<object> */
    public function getAllEvents(): array
    {
        return $this->rows('SELECT * FROM '.$this->t('events').' ORDER BY start_date');
    }

    /** @return list<object> */
    public function getEnabledEvents(): array
    {
        return $this->rows('SELECT * FROM '.$this->t('events').' WHERE enabled = 1 ORDER BY start_date');
    }

    /**
     * @return object|list<object>|null a single event, or a list when $asCollection is set
     */
    public function getEvent(?string $projectKey, bool $asCollection = false): object|array|null
    {
        if (empty($projectKey)) {
            return null;
        }

        $events = $this->rows('SELECT * FROM '.$this->t('events').' WHERE projectKey = ?', [$projectKey]);

        return $asCollection ? $events : ($events[0] ?? null);
    }

    public function getEventByLabel(?string $label): ?object
    {
        return $this->row('SELECT * FROM '.$this->t('events').' WHERE label = ?', [$label]);
    }

    public function getEventLabel(string $projectKey): ?string
    {
        return $this->getEvent($projectKey)?->label;
    }

    public function getLocked(?string $projectKey): ?bool
    {
        $event = $this->row('SELECT * FROM '.$this->t('events').' WHERE projectKey = ?', [$projectKey]);

        return null !== $event ? (bool) $event->locked : true;
    }

    public function numberOfReferees(?string $projectKey): int|string|null
    {
        $event = $this->row('SELECT num_refs FROM '.$this->t('events').' WHERE projectKey = ?', [$projectKey]);

        return $event?->num_refs;
    }

    private function setEventFlag(string $key, string $column, bool $value): void
    {
        $this->update('events', [$column => (int) $value], ['projectKey' => $key]);
    }

    private function getEventFlag(?string $projectKey, string $column): mixed
    {
        $event = $this->row('SELECT * FROM '.$this->t('events').' WHERE projectKey = ?', [$projectKey]);

        return $event?->$column;
    }

    public function lockProject(string $key): void
    {
        $this->setEventFlag($key, 'locked', true);
    }

    public function unlockProject(string $key): void
    {
        $this->setEventFlag($key, 'locked', false);
    }

    public function showMedalRound(string $key): void
    {
        $this->setEventFlag($key, 'show_medal_round', true);
    }

    public function hideMedalRound(string $key): void
    {
        $this->setEventFlag($key, 'show_medal_round', false);
    }

    public function showMedalRoundDivisions(string $key): void
    {
        $this->setEventFlag($key, 'show_medal_round_details', true);
    }

    public function hideMedalRoundDivisions(string $key): void
    {
        $this->setEventFlag($key, 'show_medal_round_details', false);
    }

    public function showMedalRoundAssignments(string $key): void
    {
        $this->setEventFlag($key, 'medal_round_assignments', true);
    }

    public function hideMedalRoundAssignments(string $key): void
    {
        $this->setEventFlag($key, 'medal_round_assignments', false);
    }

    public function getMedalRound(?string $projectKey): mixed
    {
        return $this->getEventFlag($projectKey, 'show_medal_round');
    }

    public function getMedalRoundDivisions(?string $projectKey): mixed
    {
        return $this->getEventFlag($projectKey, 'show_medal_round_details');
    }

    public function getMedalRoundAssignedNames(?string $projectKey): mixed
    {
        return $this->getEventFlag($projectKey, 'medal_round_assignments');
    }

    public function getEventMessage(): ?string
    {
        return $this->row('SELECT * FROM '.$this->t('messages').' WHERE enabled = 1')?->message;
    }

    // ------------------------------------------------------------------
    // games
    // ------------------------------------------------------------------

    /**
     * @return list<object>
     */
    public function getGames(
        ?string $projectKey = '%',
        ?string $group = '%',
        bool $medalRound = false,
        string $sortOn = 'game_number',
    ): array {
        $projectKey ??= '%';
        $group = '%'.($group ?? '').'%';

        $poolASC = "LENGTH(`pool`), `pool`, FIELD(`pool`, 'SF', 'CON', 'FIN') ASC";
        $field = 'ExtractNumber(`field`)';

        $where = 'projectKey LIKE ? AND division LIKE ?';
        $params = [$projectKey, $group];
        if (!$medalRound) {
            // medalRound = false -> only regular matches
            $where .= ' AND medalRound LIKE 0';
        }

        $order = match ($sortOn) {
            'field' => ['date', $field, 'time'],
            'pool' => ['date', $poolASC, 'time', $field],
            'home' => ['date', 'home', 'division', 'time', $field],
            'away' => ['date', 'away', 'division', 'time', $field],
            // The Slim version fell through from "assignor" into the default ordering;
            // the extra trailing keys only break ties, so they are kept here.
            'assignor' => [
                'date', 'assignor', 'time', 'field', $field,
                $this->conn->quoteSingleIdentifier('assignor'), 'date', 'time', $poolASC, $field,
            ],
            default => [$this->safeColumn($sortOn), 'date', 'time', $poolASC, $field],
        };

        return $this->rows(
            'SELECT * FROM '.$this->t('games').' WHERE '.$where.' ORDER BY '.implode(', ', $order),
            $params
        );
    }

    private function safeColumn(string $column): string
    {
        return $this->conn->quoteSingleIdentifier($column);
    }

    /**
     * @return list<object>
     */
    public function getUnassignedGames(string $projectKey = '%', string $group = '%', bool $medalRound = false): array
    {
        $group .= '%';
        $sql = 'SELECT * FROM '.$this->t('games').' WHERE projectKey LIKE ? AND division LIKE ?'
            .' AND assignor LIKE \'\'';
        $sql .= $medalRound ? " AND medalRound LIKE '%'" : ' AND medalRound LIKE 0';

        return $this->rows($sql, [$projectKey, $group]);
    }

    /**
     * @return list<object>
     */
    public function getGamesByRep(string $projectKey, string $rep, bool $medalRound = false): array
    {
        $sql = 'SELECT * FROM '.$this->t('games').' WHERE projectKey = ? AND assignor = ?';
        if (!$medalRound) {
            $sql .= ' AND medalRound LIKE 0';
        }

        return $this->rows($sql, [$projectKey, $rep]);
    }

    /**
     * @return list<string>
     */
    public function getGroups(?string $projectKey): array
    {
        $result = array_map(
            static fn (object $g): string => (string) $g->division,
            $this->rows('SELECT DISTINCT division FROM '.$this->t('games').' WHERE projectKey = ?', [$projectKey])
        );
        asort($result);

        return $result;
    }

    public function clearAssignor(string $projectKey, string $rep): void
    {
        $this->conn->executeStatement(
            'UPDATE '.$this->t('games').' SET assignor = \'\' WHERE assignor = ? AND projectKey = ?',
            [$rep, $projectKey]
        );
    }

    /**
     * @param array<int|string, mixed>|null $data game id => assignor
     */
    public function updateAssignor(?array $data): void
    {
        if (empty($data)) {
            return;
        }

        foreach ($data as $id => $rep) {
            if ('Submit' != $id) {
                $rep = 'None' == $rep ? null : $rep;
                $this->update('games', ['assignor' => $rep], ['id' => $id]);
            }
        }
    }

    /**
     * @param array<int|string, mixed>|null $data
     */
    public function updateAssignments(?array $data): void
    {
        if (empty($data)) {
            return;
        }

        $data['r4th'] ??= null;

        foreach ($data as $id => $value) {
            if (in_array($value, ['Update Assignments', 'Clear All'], true)) {
                $this->update(
                    'games',
                    [
                        'cr' => trim((string) ($data['cr'] ?? '')),
                        'ar1' => trim((string) ($data['ar1'] ?? '')),
                        'ar2' => trim((string) ($data['ar2'] ?? '')),
                        'r4th' => trim((string) ($data['r4th'] ?? '')),
                    ],
                    ['id' => $id]
                );
            }
        }
    }

    public function gameIdToGameNumber(int|string|null $id): int|string|null
    {
        return $this->row('SELECT game_number FROM '.$this->t('games').' WHERE id = ?', [$id])?->game_number;
    }

    /**
     * @return list<string>|null
     */
    public function getGamesHeader(): ?array
    {
        $games = $this->getGames();
        $labels = (array) ($games[0] ?? []);

        return $labels ? array_keys($labels) : null;
    }

    public function getNextGameId(): int
    {
        $id = 0;
        foreach ($this->rows('SELECT id FROM '.$this->t('games')) as $game) {
            $id = $game->id;
        }

        return $id + 1;
    }

    /**
     * @param array{hdr: array<int, string>, data: array<int, array<int|string, mixed>>}|null $data
     *
     * @return array{adds: int, updates: int, errors: list<string>}|null
     */
    public function modifyGames(?array $data): ?array
    {
        if (null === $data) {
            return null;
        }

        $hdr = array_values($data['hdr']);
        $games = $data['data'];
        $changes = ['adds' => 0, 'updates' => 0, 'errors' => []];

        foreach ($games ?? [] as $game) {
            $nextData = [];
            foreach (array_values($game) as $key => $field) {
                $nextData[$hdr[$key]] = $field;
            }

            // ensure empty fields default to the correct type
            $typedData = [];
            foreach ($nextData as $key => $value) {
                if (null === $value) {
                    $value = match ($key) {
                        'date' => date('Y-m-d'),
                        'time' => '00:00',
                        'medalRound' => 0,
                        default => '',
                    };
                }
                $typedData[$key] = $value;
            }

            if (!empty($typedData['projectKey'])) {
                $isGame = $this->getGameByKeyAndNumber($typedData['projectKey'], $typedData['game_number']);
                $result = empty($isGame) ? $this->insertGame($typedData) : $this->updateGame($typedData);
                $changes['adds'] += $result['adds'];
                $changes['updates'] += $result['updates'];
            } else {
                $changes['errors'][] = 'Missing projectKey, unable to add match';
            }
        }

        return $changes;
    }

    public function getGameByKeyAndNumber(?string $projectKey, int|string|null $gameNumber): ?object
    {
        return $this->row(
            'SELECT * FROM '.$this->t('games').' WHERE projectKey = ? AND game_number = ?',
            [$projectKey, $gameNumber]
        );
    }

    public function getGame(int|string|null $id): ?object
    {
        return $this->row('SELECT * FROM '.$this->t('games').' WHERE id = ?', [$id]);
    }

    /**
     * @param array<string, mixed>|null $data
     *
     * @return array{adds: int, updates: int}|null
     */
    public function updateGame(?array $data): ?array
    {
        if (empty($data)) {
            return null;
        }

        $changes = ['adds' => 0, 'updates' => 0];
        $key = $data['projectKey'];
        $num = $data['game_number'];

        $game = (array) ($this->getGameByKeyAndNumber($key, $num) ?? []);

        // update is by projectKey & game number; including id caused an integrity error
        unset($game['id'], $data['id']);

        if (isset($data['time'])) {
            $data['time'] = date('H:i:s', strtotime((string) $data['time']));
        }

        if (!empty(array_diff_assoc(array_map('strval', $data), array_map('strval', $game)))) {
            $this->update('games', $data, ['projectKey' => $key, 'game_number' => $num]);
            ++$changes['updates'];
        }

        return $changes;
    }

    /**
     * @param array<string, mixed>|null $data
     *
     * @return array{adds: int, updates: int}|null
     */
    public function insertGame(?array $data): ?array
    {
        if (empty($data)) {
            return null;
        }

        $changes = ['adds' => 0, 'updates' => 0];

        $id = $data['id'] ?? null;
        if (empty($id)) {
            // the first column of the import template is the (empty) id
            array_shift($data);
        }

        if (null === $this->getGame($id)) {
            $this->insert('games', $data);
            ++$changes['adds'];
        } else {
            $changes = $this->updateGame($data);
        }

        return $changes;
    }

    /** @return list<object> */
    public function getGameCounts(?string $projectKey): array
    {
        return $this->rows(
            'SELECT assignor, date, division, COUNT(division) AS game_count FROM '.$this->t('games')
            .' WHERE projectKey = ? GROUP BY division, assignor, date',
            [$projectKey]
        );
    }

    /** @return list<object> */
    public function getDatesDivisions(?string $projectKey): array
    {
        return $this->rows(
            'SELECT DISTINCT assignor, date, division FROM '.$this->t('games')
            .' WHERE projectKey = ? ORDER BY date, division, assignor',
            [$projectKey]
        );
    }

    /** @return list<object> */
    public function getDivisions(?string $projectKey): array
    {
        return $this->rows(
            'SELECT DISTINCT division AS uDiv FROM '.$this->t('games').' WHERE projectKey = ? ORDER BY division',
            [$projectKey]
        );
    }

    /** @return list<object> */
    public function getDates(?string $projectKey): array
    {
        return $this->rows(
            'SELECT DISTINCT date FROM '.$this->t('games').' WHERE projectKey = ? ORDER BY date',
            [$projectKey]
        );
    }

    public static function firstLastSort(mixed $a, mixed $b): int
    {
        $a = (object) $a;
        $b = (object) $b;

        if ($a == $b) {
            return 0;
        }

        $lastA = explode(' ', $a->name)[1] ?? '';
        $lastB = explode(' ', $b->name)[1] ?? '';

        return ($lastA < $lastB) ? -1 : 1;
    }

    /**
     * @param list<object> $result
     *
     * @return list<array<string, mixed>>
     */
    private function aggregateRefereeAssignments(array $result): array
    {
        $refList = [];

        foreach ($result as $ref) {
            $arrRef = (array) $ref;

            foreach ($arrRef as $hdr => $val) {
                $gameCount = $ref->crCount + $ref->ar1Count + $ref->ar2Count;
                if (isset($ref->r4thCount)) {
                    $gameCount += $ref->r4thCount;
                }

                switch ($hdr) {
                    case 'name':
                        if (!isset($refList[$ref->name])) {
                            $refList[$ref->name] = [];
                        }
                        break;
                    case 'assignor':
                        if (!isset($refList[$ref->name][$val])) {
                            $refList[$ref->name][ucwords($hdr)] = $val;
                        }
                        break;
                    case 'date':
                        if (!isset($refList[$ref->name][$val])) {
                            $refList[$ref->name][$val] = 0;
                        }
                        if ($val) {
                            $refList[$ref->name][$val] += $gameCount;
                        }
                        break;
                    case 'division':
                        $div = $val;
                        if (!isset($refList[$ref->name][$div])) {
                            $refList[$ref->name][$div] = 0;
                        }
                        $refList[$ref->name][$div] += $gameCount;
                        break;
                    case 'crCount':
                        if (!isset($refList[$ref->name]['ref'])) {
                            $refList[$ref->name]['ref'] = 0;
                        }
                        if ($val) {
                            $refList[$ref->name]['ref'] += $val;
                        }
                        break;
                    case 'ar1Count':
                    case 'ar2Count':
                        if (!isset($refList[$ref->name]['ar'])) {
                            $refList[$ref->name]['ar'] = 0;
                        }
                        if ($val) {
                            $refList[$ref->name]['ar'] += $val;
                        }
                        break;
                    case 'r4thCount':
                        if (!isset($refList[$ref->name]['4th'])) {
                            $refList[$ref->name]['4th'] = 0;
                        }
                        if ($val) {
                            $refList[$ref->name]['4th'] += $val;
                        }
                }
            }

            $refList[$ref->name]['all'] = $refList[$ref->name]['ref'];
            $refList[$ref->name]['all'] += $refList[$ref->name]['ar'];
            if (isset($refList[$ref->name]['4th'])) {
                $refList[$ref->name]['all'] += $refList[$ref->name]['4th'];
            }
        }

        $refsList = [];
        foreach ($refList as $name => $data) {
            $ref = ['name' => $name];
            foreach ($data as $k => $item) {
                $ref[$k] = $item;
            }
            $refsList[] = $ref;
        }

        return $refsList;
    }

    /**
     * @param list<array<string, mixed>> $refsList
     *
     * @return list<object>
     */
    private function sortRefereeAssignments(array $refsList, ?string $projectKey): array
    {
        usort($refsList, [self::class, 'firstLastSort']);

        $emptySortList = ['name' => '', 'Assignor' => '', 'all' => 0, 'ref' => 0, 'ar' => 0];

        if ($this->numberOfReferees($projectKey) > 3) {
            $emptySortList['4th'] = 0;
        }

        foreach ($this->getDates($projectKey) as $date) {
            $emptySortList[$date->date] = 0;
        }

        foreach ($this->getDivisions($projectKey) as $div) {
            $emptySortList[$div->uDiv] = 0;
        }

        $sortedRefsList = [];
        foreach ($refsList as $item) {
            $sortedList = $emptySortList;
            foreach ($item as $k => $v) {
                $sortedList[$k] = $v;
            }
            $sortedRefsList[] = (object) $sortedList;
        }

        return $sortedRefsList;
    }

    /**
     * @return list<object>
     */
    public function refereeAssignmentMap(?string $projectKey): array
    {
        $has4th = $this->numberOfReferees($projectKey) > 3;
        $select4th = $has4th ? ', 0 as r4th' : '';

        $refs = [];
        foreach (['cr', 'ar1', 'ar2'] + ($has4th ? [3 => 'r4th'] : []) as $slot) {
            $refs = array_merge($refs, $this->rows("CALL rs_{$slot}AssignmentMap(?, ?)", [$projectKey, $select4th]));
        }

        return $this->sortRefereeAssignments($this->aggregateRefereeAssignments($refs), $projectKey);
    }

    // ------------------------------------------------------------------
    // limits, log
    // ------------------------------------------------------------------

    /** @return list<object> */
    public function getLimits(?string $projectKey): array
    {
        return $this->rows('SELECT * FROM '.$this->t('limits').' WHERE projectKey = ?', [$projectKey]);
    }

    public function logInfo(?string $projectKey, string $msg): void
    {
        $this->insert('log', [
            'timestamp' => date('Y-m-d H:i:s'),
            'projectKey' => $projectKey,
            'note' => $msg,
        ]);
    }

    /** @return list<object> */
    public function getAccessLog(): array
    {
        return $this->rows('SELECT * FROM '.$this->t('log'));
    }

    public function getLastLogon(?string $projectKey, string $userName): ?string
    {
        $ts = $this->row(
            'SELECT * FROM '.$this->t('log').' WHERE projectKey LIKE ? AND note LIKE ?'
            .' ORDER BY timestamp DESC LIMIT 1',
            [$projectKey, "$userName: Scheduler greet%"]
        );

        if (empty($ts)) {
            return null;
        }

        $utc = new DateTime($ts->timestamp, new DateTimeZone('UTC'));

        return $utc->setTimezone(new DateTimeZone('America/Los_Angeles'))->format('Y-M-j H:i');
    }

    // ------------------------------------------------------------------
    // SAR and referee information
    // ------------------------------------------------------------------

    public function getSARRec(?string $portal): ?object
    {
        return $this->row('SELECT * FROM '.$this->t('sar').' WHERE portalName = ?', [$portal]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function getPersonInfo(string $name): array
    {
        if ('Forfeit' == $name) {
            return [];
        }

        return $this->conn->fetchAllAssociative(
            'SELECT '.$this->t('refs').'.*, '.$this->t('refNicknames').'.Nickname FROM '.$this->t('refs')
            .' INNER JOIN '.$this->t('refNicknames').' ON '.$this->t('refNicknames').'.AdminID = '
            .$this->t('refs').'.AdminID WHERE Nickname LIKE ? ORDER BY MY DESC',
            [$name]
        );
    }

    /**
     * @return list<object>
     */
    public function getCertsByID(string $ids): array
    {
        $ids = explode(',', $ids);

        return $this->rows(
            'SELECT * FROM '.$this->t('refs').' WHERE AdminID IN ('.implode(', ', array_fill(0, count($ids), '?')).')'
            .' ORDER BY AdminID, MY ASC',
            $ids
        );
    }
}
