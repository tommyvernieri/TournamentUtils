<?php

/**
 * Random-input checks for the two classes in the upstream proposal,
 * src/BalancedGreedyPairingFair.php and src/BalancedGreedyArenaFair.php.
 *
 *   php bench/check-proposal.php [--cases=2000]
 *
 * 1. BalancedGreedyArenaFair without labels picks exactly what the reviewed
 *    patch of BalancedGreedyArena picks (bench/lib/BalancedGreedyArenaSpread.php,
 *    itself checked against the original by bench/check-fast-arena.php) for
 *    the same random state.
 * 2. With labels it picks exactly what LabelBanksArena (lanes, with the same
 *    arena step) picks for the same random state.
 * 3. Invariants on random events (1 to 60 players, 0 to 30 machines, 1 to 3
 *    games, random and even inconsistent histories, standings or none):
 *    - pairing: every player placed exactly once, groups of 3 or 4 from
 *      6 players up, the same group sizes as BalancedGreedyPairing;
 *    - arenas: a group never gets a machine twice in a round, no machine
 *      goes to two groups in the same game, a group goes without a machine
 *      only when none is free;
 *    - Label banks: every group gets the slot labels in order, each machine
 *      carries its slot's label, and machines are shared in a slot only
 *      when the label has fewer machines than groups.
 */

require_once __DIR__.'/../src/BalancedGreedyPairing.php';
require_once __DIR__.'/../src/BalancedGreedyPairingFair.php';
require_once __DIR__.'/../src/BalancedGreedyArenaFair.php';
require_once __DIR__.'/../src/LabelBanksArena.php';
require_once __DIR__.'/lib/BalancedGreedyArenaSpread.php';

use haugstrup\TournamentUtils\BalancedGreedyArenaFair;
use haugstrup\TournamentUtils\BalancedGreedyArenaSpread;
use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\BalancedGreedyPairingFair;
use haugstrup\TournamentUtils\LabelBanksArena;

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
    $k = mt_rand(0, 30);
    $machines = $k > 0 ? range(1, $k) : [];
    $amount = mt_rand(1, 3);
    $opp = $plays = $three = $standings = [];
    $with_standings = mt_rand(0, 1) === 1;
    foreach ($ids as $p) {
        for ($j = mt_rand(0, 12); $j > 0; $j--) {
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
        if ($with_standings) {
            $standings[$p] = mt_rand(0, 40);
        }
    }
    // Labels: 1 to 3 grouping labels, plus notes and locations, sometimes
    // in first position.
    $grouping = array_slice(['New', 'Mid', 'Old'], 0, mt_rand(1, 3));
    $labels = [];
    foreach ($machines as $a) {
        $l = [$grouping[array_rand($grouping)]];
        if (mt_rand(0, 2) === 0) {
            array_unshift($l, 'R'.mt_rand(1, 3).' '.$l[0]);
        }
        if (mt_rand(0, 3) === 0) {
            $l[] = ['EB Off', 'Annex', 'Row 2'][mt_rand(0, 2)];
        }
        $labels[$a] = $l;
    }

    return [$ids, $machines, $opp, $plays, $three, $standings, $amount, $labels, $grouping];
}

$failures = 0;
$fail = function (string $msg) use (&$failures) {
    $failures++;
    if ($failures <= 20) {
        echo "FAIL: $msg\n";
    }
};

function groups_for(array $ids, array $opp, array $three): array
{
    return (new BalancedGreedyPairing(array_combine($ids, $ids), $opp, 4, $three))->build()['groups'];
}

// 1 and 2: same choices as the reviewed code.
$same1 = $same2 = 0;
for ($c = 1; $c <= $cases; $c++) {
    [$ids, $machines, $opp, $plays, $three, , $amount, $labels, $grouping] = random_case($c);
    $groups = groups_for($ids, $opp, $three);

    mt_srand($c * 7919);
    $a = (new BalancedGreedyArenaFair($groups, $machines, $amount, $plays))->build();
    mt_srand($c * 7919);
    $b = (new BalancedGreedyArenaSpread($groups, $machines, $amount, $plays))->build();
    $a['groups'] === $b['groups'] && $a['cost'] === $b['cost'] ? $same1++ : $fail("case $c: plain arenas differ from the reviewed patch");

    $slots = $grouping;
    shuffle($slots);
    mt_srand($c * 7919 + 1);
    $a = (new BalancedGreedyArenaFair($groups, $machines, 1, $plays, $labels, $slots))->build();
    mt_srand($c * 7919 + 1);
    $lba = new LabelBanksArena($groups, $machines, $plays, $labels, $slots);
    $lba->arena_class = BalancedGreedyArenaSpread::class;
    $b = $lba->build();
    $a['groups'] === $b['groups'] && $a['labels'] === $b['labels'] ? $same2++ : $fail("case $c: Label banks differ from LabelBanksArena");
}
echo "1. Plain arenas equal the reviewed BalancedGreedyArena patch: $same1 of $cases\n";
echo "2. Label banks equal LabelBanksArena (lanes): $same2 of $cases\n";

// 3. Invariants.
$checked = 0;
for ($c = 1; $c <= $cases; $c++) {
    [$ids, $machines, $opp, $plays, $three, $standings, $amount, $labels, $grouping] = random_case($c);

    $groups = (new BalancedGreedyPairingFair(array_combine($ids, $ids), $opp, 4, $three, [], $standings))->build()['groups'];
    $placed = array_merge([], ...array_map('array_values', $groups));
    sort($placed);
    $want = $ids;
    sort($want);
    if ($placed !== $want) {
        $fail("case $c: pairing doesn't place every player exactly once");
    }
    $sizes = array_map('count', $groups);
    $parent = array_map('count', groups_for($ids, [], []));
    sort($sizes);
    sort($parent);
    if ($sizes !== $parent) {
        $fail("case $c: group sizes differ from BalancedGreedyPairing");
    }

    // Plain arenas.
    $r = (new BalancedGreedyArenaFair($groups, $machines, $amount, $plays))->build()['groups'];
    for ($game = 0; $game < $amount; $game++) {
        $used = [];
        foreach ($r as $gi => $arenas) {
            if (count($arenas) !== $amount) {
                $fail("case $c: arenas per group");
            }
            if ($arenas[$game] !== null) {
                $used[] = $arenas[$game];
            }
        }
        if (count($used) !== count(array_unique($used))) {
            $fail("case $c: machine shared in game $game");
        }
        foreach ($r as $gi => $arenas) {
            $own = array_filter($arenas, fn ($a) => $a !== null);
            if (count($own) !== count(array_unique($own))) {
                $fail("case $c: group $gi got a machine twice");
            }
            if ($arenas[$game] === null && array_diff($machines, $used, $own)) {
                $fail("case $c: group $gi left without a machine while one was free");
            }
        }
    }

    // Label banks.
    $slots = $grouping;
    shuffle($slots);
    $r = (new BalancedGreedyArenaFair($groups, $machines, 1, $plays, $labels, $slots))->build();
    foreach ($slots as $slot => $label) {
        $carrying = array_values(array_filter($machines, fn ($a) => in_array($label, $labels[$a], true)));
        $use = [];
        foreach ($r['groups'] as $gi => $arenas) {
            if ($r['labels'][$gi] !== $slots) {
                $fail("case $c: group $gi labels out of order");
            }
            $a = $arenas[$slot];
            if ($a === null) {
                if ($carrying) {
                    $fail("case $c: group $gi has no machine though '$label' has some");
                }

                continue;
            }
            if (! in_array($label, $labels[$a], true)) {
                $fail("case $c: machine $a doesn't carry '$label'");
            }
            $use[$a] = ($use[$a] ?? 0) + 1;
        }
        if ($use && count($carrying) >= count($groups) && max($use) > 1) {
            $fail("case $c: machine shared in slot $slot though '$label' has enough");
        }
        if ($use && count($carrying) < count($groups) && max($use) - min($use) > 1) {
            $fail("case $c: uneven sharing in slot $slot");
        }
    }
    $checked++;
}
echo "3. Invariants (pairing, plain arenas, Label banks): $checked cases\n";

echo $failures === 0 ? "All checks passed.\n" : "$failures failures.\n";
exit($failures === 0 ? 0 : 1);
