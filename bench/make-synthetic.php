<?php

/**
 * Write a synthetic tournament in the same shape as an MPE export, produced
 * by a chosen pairing and arena class. Used to check that bench/replay.php
 * recognizes the class that made a tournament.
 *
 *   php bench/make-synthetic.php out.json --players=24 --rounds=6 --arenas=10 --games=1 \
 *       --pairing=BalancedGreedyPairing --arena=BalancedGreedyArena --seed=1
 */

require_once __DIR__.'/../src/Base.php';
require_once __DIR__.'/../src/RandomOptimizer.php';
require_once __DIR__.'/../src/BalancedPairing.php';
require_once __DIR__.'/../src/BalancedGreedyPairing.php';
require_once __DIR__.'/../src/BalancedArena.php';
require_once __DIR__.'/../src/BalancedGreedyArena.php';

$o = [];
$out = 'synthetic.json';
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) {
        $o[$m[1]] = $m[2];
    } else {
        $out = $a;
    }
}
$nPlayers = (int) ($o['players'] ?? 24);
$nRounds = (int) ($o['rounds'] ?? 6);
$nArenas = (int) ($o['arenas'] ?? 10);
$games = (int) ($o['games'] ?? 1);
$pairing = 'haugstrup\\TournamentUtils\\'.($o['pairing'] ?? 'BalancedGreedyPairing');
$arenaCls = 'haugstrup\\TournamentUtils\\'.($o['arena'] ?? 'BalancedGreedyArena');
mt_srand((int) ($o['seed'] ?? 1));

$players = [];
for ($i = 1; $i <= $nPlayers; $i++) {
    $id = sprintf('P%03d', $i);
    $players[$id] = $id;
}
$arenas = range(1001, 1000 + $nArenas);

$opp = [];
$three = [];
$plays = [];
$rounds = [];
$gameRows = [];
$gameId = 1;
for ($r = 0; $r < $nRounds; $r++) {
    $groups = (new $pairing($players, $opp, 4, $three))->build()['groups'];
    $assigned = (new $arenaCls($groups, $arenas, $games, $plays))->build()['groups'];
    $rounds[] = ['roundId' => 500 + $r, 'index' => $r, 'status' => 'completed'];
    $idx = 0;
    foreach ($groups as $gi => $g) {
        foreach ($assigned[$gi] as $set => $a) {
            $gameRows[] = ['gameId' => $gameId++, 'roundId' => 500 + $r, 'arenaId' => $a,
                'index' => $idx, 'set' => $set, 'playerIds' => array_values($g)];
        }
        $idx++;
        foreach ($g as $p) {
            foreach ($g as $q) {
                if ($p !== $q) {
                    for ($k = 0; $k < $games; $k++) {
                        $opp[$p][] = $q;
                    }
                }
            }
            if (count($g) < 4) {
                $three[$p] = ($three[$p] ?? 0) + 1;
            }
            foreach ($assigned[$gi] as $a) {
                if ($a !== null) {
                    $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
                }
            }
        }
    }
}

$export = [
    'export' => ['tournamentId' => 'synthetic', 'note' => "$pairing + $arenaCls"],
    'tournament' => [
        'type' => 'group_matchplay', 'gamesPerRound' => $games, 'arenaAssignment' => 'balanced',
        'players' => array_map(fn ($p) => ['playerId' => $p], array_values($players)),
        'arenas' => array_map(fn ($a) => ['arenaId' => $a, 'name' => "Machine $a", 'tournamentArena' => ['status' => 'active']], $arenas),
    ],
    'rounds' => $rounds,
    'games' => $gameRows,
];
file_put_contents($out, json_encode($export, JSON_PRETTY_PRINT));
echo "wrote $out\n";
