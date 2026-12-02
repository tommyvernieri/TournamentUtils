<?php

/**
 * Loads an anonymized MPE export (tools/mpe-export) into a normalized shape:
 *
 *   [
 *     'id', 'type', 'gamesPerRound', 'arenaAssignment', 'pairing',
 *     'players' => [id, ...],
 *     'arenas'  => [arenaId => ['name' => ..., 'labels' => [...], 'active' => bool]],
 *     'rounds'  => [[
 *        'index' => n, 'roundId' => id,
 *        'groups' => [['players' => [...], 'arenas' => [arenaId|null, ...]], ...],
 *        'availableArenas' => [arenaId, ...],
 *     ], ...],
 *   ]
 *
 * A group is the set of players who share games in a round; its arenas are
 * those games' arenas in game order.
 */
class Fixture
{
    public static function load(string $file): array
    {
        $raw = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        $t = $raw['tournament'] ?? [];

        $arenas = [];
        foreach ($t['arenas'] ?? [] as $a) {
            $pivot = $a['tournamentArena'] ?? [];
            $arenas[$a['arenaId']] = [
                'name' => $a['name'] ?? null,
                'labels' => self::labels($pivot['labels'] ?? $a['labels'] ?? []),
                'active' => ($pivot['status'] ?? 'active') === 'active',
            ];
        }

        $players = [];
        foreach ($t['players'] ?? [] as $p) {
            $players[] = $p['playerId'];
        }

        $roundIndex = [];
        foreach ($raw['rounds'] ?? [] as $r) {
            $roundIndex[$r['roundId']] = $r['index'] ?? count($roundIndex);
        }

        // Group games per round by their player set.
        $byRound = [];
        foreach ($raw['games'] ?? [] as $g) {
            $rid = $g['roundId'] ?? null;
            $pids = $g['playerIds'] ?? [];
            if ($rid === null || count($pids) === 0) {
                continue;
            }
            $sorted = $pids;
            sort($sorted);
            $key = implode(',', $sorted);
            $byRound[$rid][$key]['players'] = $pids;
            $byRound[$rid][$key]['games'][] = $g;
        }

        $rounds = [];
        foreach ($byRound as $rid => $groupsByKey) {
            $groups = [];
            foreach ($groupsByKey as $grp) {
                usort($grp['games'], fn ($x, $y) => [$x['set'] ?? 0, $x['index'] ?? 0, $x['gameId'] ?? 0]
                    <=> [$y['set'] ?? 0, $y['index'] ?? 0, $y['gameId'] ?? 0]);
                $groups[] = [
                    'players' => $grp['players'],
                    'arenas' => array_map(fn ($g) => $g['arenaId'] ?? null, $grp['games']),
                    'firstGame' => $grp['games'][0],
                ];
            }
            // Keep MPE's game order (index of each group's first game).
            usort($groups, fn ($x, $y) => [$x['firstGame']['index'] ?? 0, $x['firstGame']['gameId'] ?? 0]
                <=> [$y['firstGame']['index'] ?? 0, $y['firstGame']['gameId'] ?? 0]);

            $available = [];
            foreach ($arenas as $id => $a) {
                if ($a['active']) {
                    $available[$id] = $id;
                }
            }
            $used = [];
            foreach ($groups as $g) {
                foreach ($g['arenas'] as $a) {
                    if ($a !== null) {
                        $available[$a] = $a;
                        $used[$a] = $a;
                    }
                }
            }

            $rounds[] = [
                'index' => $roundIndex[$rid] ?? $rid,
                'roundId' => $rid,
                'groups' => array_map(fn ($g) => ['players' => $g['players'], 'arenas' => $g['arenas']], $groups),
                'availableArenas' => array_values($available),
                'usedArenas' => array_values($used),
            ];
        }
        usort($rounds, fn ($x, $y) => $x['index'] <=> $y['index']);

        return [
            'id' => $raw['export']['tournamentId'] ?? ($t['tournamentId'] ?? '?'),
            'type' => $t['type'] ?? null,
            'gamesPerRound' => $t['gamesPerRound'] ?? null,
            'arenaAssignment' => $t['arenaAssignment'] ?? null,
            'pairing' => $t['pairing'] ?? ($t['pairingAlgorithm'] ?? null),
            'players' => $players,
            'arenas' => $arenas,
            'rounds' => $rounds,
        ];
    }

    private static function labels($labels): array
    {
        if (! is_array($labels)) {
            return $labels === null ? [] : [$labels];
        }

        return array_map(fn ($l) => is_array($l) ? ($l['name'] ?? json_encode($l)) : $l, $labels);
    }
}
