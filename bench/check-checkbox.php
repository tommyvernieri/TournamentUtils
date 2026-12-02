<?php

/**
 * Random-input checks for src/BalancedGreedyPlayerArenaPairing.php.
 *
 *   php bench/check-checkbox.php [--cases=2000]
 *
 * 1. With its default classes it returns exactly what calling
 *    BalancedGreedyPairing and then BalancedGreedyArena by hand returns for
 *    the same random state (so it is only those two classes, composed).
 * 2. For every configuration (default classes, with the patched arena class,
 *    with the fair pairing class), on random fields, machines, games per
 *    round and histories:
 *    - every player is placed exactly once, in groups of 2 to 4 (groups of 4);
 *    - a group never gets the same machine twice in a round;
 *    - no machine goes to two groups in the same game;
 *    - a game has no machine only when every machine is already taken in
 *      that game;
 *    - the output has BalancedPlayerArenaPairing's keys.
 */

require_once __DIR__.'/../src/BalancedGreedyPairing.php';
require_once __DIR__.'/../src/BalancedGreedyPairingFair.php';
require_once __DIR__.'/../src/BalancedGreedyArena.php';
require_once __DIR__.'/../src/BalancedGreedyPlayerArenaPairing.php';
require_once __DIR__.'/lib/BalancedGreedyArenaSpread.php';

use haugstrup\TournamentUtils\BalancedGreedyArena;
use haugstrup\TournamentUtils\BalancedGreedyArenaSpread;
use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\BalancedGreedyPairingFair;
use haugstrup\TournamentUtils\BalancedGreedyPlayerArenaPairing;

$cases = 2000;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--cases=(\d+)$/', $a, $m)) {
        $cases = (int) $m[1];
    }
}

function random_case(int $seed): array
{
    mt_srand($seed);
    $n = mt_rand(1, 60);
    $ids = [];
    while (count($ids) < $n) {
        $ids[mt_rand(1, 5000)] = true;
    }
    $ids = array_keys($ids);
    $players = [];
    foreach ($ids as $id) {
        $players[$id] = "Player#$id";
    }
    $k = mt_rand(0, 30);
    $machines = $k > 0 ? range(1, $k) : [];
    $amount = mt_rand(1, 3);
    $opp = $plays = $three = [];
    foreach ($ids as $p) {
        for ($k = mt_rand(0, 12); $k > 0; $k--) {
            $opp[$p][] = $ids[array_rand($ids)];
        }
        foreach ($machines as $a) {
            if (mt_rand(0, 3) === 0) {
                $plays[$p][$a] = mt_rand(1, 3);
            }
        }
        if (mt_rand(0, 2) === 0) {
            $three[$p] = mt_rand(1, 3);
        }
    }

    return [$players, $machines, $opp, $plays, $three, $amount];
}

$failures = 0;
$fail = function (string $msg) use (&$failures) {
    $failures++;
    if ($failures <= 20) {
        echo "FAIL: $msg\n";
    }
};

// 1. Same as the two classes by hand.
for ($c = 1; $c <= $cases; $c++) {
    [$players, $machines, $opp, $plays, $three, $amount] = random_case($c);

    mt_srand($c * 7919);
    $result = (new BalancedGreedyPlayerArenaPairing($players, $machines, $opp, $plays, $three, 4, $amount))->build();

    mt_srand($c * 7919);
    $ids = array_keys($players);
    $groups = (new BalancedGreedyPairing(array_combine($ids, $ids), $opp, 4, $three))->build()['groups'];
    $arenas = (new BalancedGreedyArena($groups, $machines, $amount, $plays))->build()['groups'];

    foreach ($groups as $i => $g) {
        $expected = array_map(fn ($id) => $players[$id], $g);
        if (($result['groups'][$i]['players'] ?? null) !== $expected || $result['groups'][$i]['arenas'] !== $arenas[$i]) {
            $fail("case $c: differs from BalancedGreedyPairing + BalancedGreedyArena by hand");
            break;
        }
    }
    if (count($result['groups']) !== count($groups)) {
        $fail("case $c: group count differs");
    }
}
echo "1. Same as the two greedy classes by hand: $cases cases\n";

// 2. Invariants.
$configs = [
    'default classes' => [null, null],
    'patched arena class' => [null, BalancedGreedyArenaSpread::class],
    'fair pairing + patched arena' => [BalancedGreedyPairingFair::class, BalancedGreedyArenaSpread::class],
];
foreach ($configs as $name => [$pairingClass, $arenaClass]) {
    for ($c = 1; $c <= $cases; $c++) {
        [$players, $machines, $opp, $plays, $three, $amount] = random_case($c);
        $obj = new BalancedGreedyPlayerArenaPairing($players, $machines, $opp, $plays, $three, 4, $amount);
        if ($pairingClass) {
            $obj->pairing_class = $pairingClass;
        }
        if ($arenaClass) {
            $obj->arena_class = $arenaClass;
        }
        $result = $obj->build();

        if (array_keys($result) !== ['cost', 'groups']) {
            $fail("$name case $c: output keys");
        }
        $placed = [];
        $per_game = array_fill(0, $amount, []);
        foreach ($result['groups'] as $g) {
            if (array_keys($g) !== ['players', 'arenas', 'size', 'cost'] || $g['size'] !== count($g['players'])) {
                $fail("$name case $c: group shape");
            }
            if (count($players) >= 2 && ($g['size'] < 2 || $g['size'] > 4)) {
                $fail("$name case $c: group of {$g['size']}");
            }
            $placed = array_merge($placed, $g['players']);
            if (count($g['arenas']) !== $amount) {
                $fail("$name case $c: arenas per group");
            }
            $own = array_filter($g['arenas'], fn ($a) => $a !== null);
            if (count($own) !== count(array_unique($own))) {
                $fail("$name case $c: a group got a machine twice");
            }
            foreach ($g['arenas'] as $game => $a) {
                if ($a !== null) {
                    $per_game[$game][] = $a;
                }
            }
        }
        $expected = array_values($players);
        sort($expected);
        sort($placed);
        if ($placed !== $expected) {
            $fail("$name case $c: players not placed exactly once");
        }
        foreach ($per_game as $game => $used) {
            if (count($used) !== count(array_unique($used))) {
                $fail("$name case $c: machine shared in game $game");
            }
            // A group without a machine in a game is fine only if it could not
            // have one: every machine is taken in that game, or every machine
            // left was already given to that group in an earlier game.
            foreach ($result['groups'] as $g) {
                if ($g['arenas'][$game] === null) {
                    $free = array_diff($machines, $used, array_filter($g['arenas'], fn ($a) => $a !== null));
                    if ($free) {
                        $fail("$name case $c: group left without a machine while one was free");
                    }
                }
            }
        }
    }
    echo "2. Invariants, $name: $cases cases\n";
}

echo $failures === 0 ? "All checks passed.\n" : "$failures failures.\n";
exit($failures === 0 ? 0 : 1);
