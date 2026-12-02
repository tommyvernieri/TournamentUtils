<?php

/**
 * Checks that bench/lib/BalancedGreedyArenaFast.php makes exactly the same
 * choices as src/BalancedGreedyArena.php for the same random state, on
 * random histories, group counts, machine counts and games per round.
 *
 *   php bench/check-fast-arena.php [--cases=2000]
 */

require_once __DIR__.'/../src/BalancedGreedyArena.php';
require_once __DIR__.'/lib/BalancedGreedyArenaFast.php';

use haugstrup\TournamentUtils\BalancedGreedyArena;
use haugstrup\TournamentUtils\BalancedGreedyArenaFast;

$cases = 2000;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--cases=(\d+)$/', $a, $m)) {
        $cases = (int) $m[1];
    }
}

$diff = 0;
for ($c = 0; $c < $cases; $c++) {
    mt_srand($c);
    $nGroups = mt_rand(1, 30);
    $nArenas = mt_rand(1, 60);
    $amount = mt_rand(1, 4);
    $stringIds = mt_rand(0, 4) === 0;
    $arenas = [];
    for ($i = 0; $i < $nArenas; $i++) {
        $arenas[] = $stringIds ? (string) (500 + $i) : 500 + $i;
    }
    $groups = [];
    $plays = [];
    $pid = 1;
    for ($g = 0; $g < $nGroups; $g++) {
        $size = mt_rand(2, 4);
        $grp = [];
        for ($k = 0; $k < $size; $k++) {
            $p = $pid++;
            $grp[] = $p;
            $h = mt_rand(0, 20);
            for ($j = 0; $j < $h; $j++) {
                $a = $arenas[mt_rand(0, $nArenas - 1)];
                $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
            }
        }
        $groups[] = $grp;
    }
    $skip = [];
    if (mt_rand(0, 3) === 0) {
        $skip[] = mt_rand(0, $nGroups - 1).','.mt_rand(0, $amount - 1);
    }

    $seed = mt_rand();
    $results = [];
    foreach ([BalancedGreedyArena::class, BalancedGreedyArenaFast::class] as $cls) {
        $o = new $cls($groups, $arenas, $amount, $plays);
        $o->skip_list = $skip;
        mt_srand($seed);
        $results[] = $o->build();
    }
    if ($results[0] !== $results[1]) {
        $diff++;
        if ($diff <= 3) {
            echo "case $c differs\n";
        }
    }
}
printf("%d cases, %d differ\n", $cases, $diff);
exit($diff > 0 ? 1 : 0);
