<?php

/**
 * Checks for src/BalancedGreedyPairingFair.php:
 *
 * 1. cost_for_players() returns exactly what BalancedGreedyPairing's does,
 *    on random histories and groups (including string ids).
 * 2. When nobody has a 3-player group yet (or groups are pairs) and the
 *    swap pass is off, build() makes exactly the same groups as
 *    BalancedGreedyPairing for the same random state. With the swap pass on,
 *    the cost is never higher than BalancedGreedyPairing's.
 * 3. Over random whole events with a stable field, the spread of short
 *    groups across players never exceeds 1.
 *
 *   php bench/check-fair-pairing.php [cases=2000]
 */

require_once __DIR__.'/../src/BalancedGreedyPairing.php';
require_once __DIR__.'/../src/BalancedGreedyPairingFair.php';

use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\BalancedGreedyPairingFair;

$cases = (int) ($argv[1] ?? 2000);
$fail = 0;

function randomHistory(array $ids, int $meetings): array
{
    $h = [];
    for ($k = 0; $k < $meetings; $k++) {
        $a = $ids[array_rand($ids)];
        $b = $ids[array_rand($ids)];
        if ($a !== $b) {
            $h[$a][] = $b;
            $h[$b][] = $a;
        }
    }

    return $h;
}

// 1. Cost equivalence.
for ($c = 0; $c < $cases; $c++) {
    $n = mt_rand(4, 40);
    $ids = [];
    for ($i = 0; $i < $n; $i++) {
        $ids[] = $c % 2 ? 'p'.$i : (string) ($i + 100);
    }
    $hist = randomHistory($ids, mt_rand(0, $n * 6));
    $three = [];
    foreach ($ids as $id) {
        if (mt_rand(0, 2) === 0) {
            $three[$id] = mt_rand(0, 3);
        }
    }
    $old = new BalancedGreedyPairing($ids, $hist, 4, $three);
    $new = new BalancedGreedyPairingFair($ids, $hist, 4, $three);
    for ($k = 0; $k < 20; $k++) {
        $g = (array) array_rand(array_flip($ids), mt_rand(2, min(4, $n)));
        $flag = (bool) mt_rand(0, 1);
        if ($old->cost_for_players($g, $flag) !== $new->cost_for_players($g, $flag)) {
            $fail++;
            echo 'cost differs: '.json_encode($g)."\n";
        }
    }
}
echo "1. cost_for_players: $cases cases x 20 groups, $fail differences\n";

// 2. Same groups when nobody has a short group yet.
$diff = 0;
$worse = 0;
$better = 0;
for ($c = 0; $c < $cases; $c++) {
    $n = mt_rand(2, 40);
    $gs = mt_rand(0, 1) ? 4 : 2;
    if ($gs === 4 && $n < 4) {
        $n = 4;
    }
    $list = [];
    for ($i = 0; $i < $n; $i++) {
        $list['id'.$i] = 'id'.$i;
    }
    $hist = randomHistory(array_keys($list), mt_rand(0, $n * 4));
    $three = $gs === 4 ? [] : ['id0' => 2];
    mt_srand($c);
    $a = (new BalancedGreedyPairing($list, $hist, $gs, $three))->build();
    mt_srand($c);
    $fair = new BalancedGreedyPairingFair($list, $hist, $gs, $three);
    $fair->swap_passes = 0;
    $b = $fair->build();
    if ($a !== $b) {
        $diff++;
    }
    mt_srand($c);
    $s = (new BalancedGreedyPairingFair($list, $hist, $gs, $three))->build();
    if ($s['cost'] > $a['cost']) {
        $worse++;
    } elseif ($s['cost'] < $a['cost']) {
        $better++;
    }
}
$fail += $diff + $worse;
echo "2. build() with no short-group history: $cases cases, $diff differences with swaps off; with swaps on $better lower cost, $worse higher\n";

// 3. Spread stays at most 1 over whole events.
$worst = 0;
for ($c = 0; $c < intdiv($cases, 10); $c++) {
    $n = mt_rand(5, 40);
    $rounds = mt_rand(3, 15);
    $list = [];
    for ($i = 0; $i < $n; $i++) {
        $list['id'.$i] = 'id'.$i;
    }
    $opp = [];
    $three = [];
    for ($r = 0; $r < $rounds; $r++) {
        $groups = (new BalancedGreedyPairingFair($list, $opp, 4, $three))->build()['groups'];
        $seen = [];
        foreach ($groups as $g) {
            foreach ($g as $p) {
                $seen[$p] = ($seen[$p] ?? 0) + 1;
                foreach ($g as $q) {
                    if ($p !== $q) {
                        $opp[$p][] = $q;
                    }
                }
                if (count($g) < 4) {
                    $three[$p] = ($three[$p] ?? 0) + 1;
                }
            }
        }
        if (count($seen) !== $n || max($seen) !== 1) {
            $fail++;
            echo "invalid round: n=$n\n";
        }
    }
    $counts = array_map(fn ($p) => $three[$p] ?? 0, array_keys($list));
    $worst = max($worst, max($counts) - min($counts));
}
if ($worst > 1) {
    $fail++;
}
echo '3. whole events: '.intdiv($cases, 10)." events, worst spread $worst\n";

exit($fail ? 1 : 0);
