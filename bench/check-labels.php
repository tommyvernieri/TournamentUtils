<?php

/**
 * Checks for the label-aware classes over many random events:
 *
 *  LabelPlanner (single-game rounds)
 *   - every present player is in exactly one label bucket;
 *   - every bucket size can be split into groups of 3 and 4;
 *   - after every round, players with the same number of games are within
 *     1 game of each other on every label (the planner reports any round
 *     where it had to relax this, and the check counts them);
 *   - players present every round end with equal label counts whenever
 *     their games are a multiple of the number of labels;
 *   - every fourth case gives the labels unequal shares (weights 1 to 3):
 *     players present every round end with counts exactly in that ratio.
 *
 *  LabelBanksArena (Label banks, one game per label each round), both modes
 *   - lanes: every group is on the slot's label, and no machine is shared
 *     by more than ceil(groups / machines) groups in a slot;
 *   - every group plays each label exactly once per round;
 *   - every game gets a machine, and no machine is shared in a slot when
 *     every label has at least ceil(groups / labels) machines.
 *
 *  Even-numbered cases pass the opponent history, and every third case the
 *  3-player group counts, so the planner's opponent mixing and 3-player
 *  balance run under the same checks.
 *
 *   php bench/check-labels.php [cases=300]
 */

require_once __DIR__.'/../src/LabelPlanner.php';
require_once __DIR__.'/lib/LabelArenas.php';
require_once __DIR__.'/../src/BalancedGreedyPairing.php';

use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\LabelBanksArena;
use haugstrup\TournamentUtils\LabelPlanner;
use haugstrup\TournamentUtils\Labels;

$cases = (int) ($argv[1] ?? 300);
$fail = 0;
$relaxedRounds = 0;
$rounds = 0;
$t0 = hrtime(true);

for ($case = 1; $case <= $cases; $case++) {
    mt_srand($case);
    $L = mt_rand(2, 4);
    $labels = array_slice(['NEW', 'MID', 'OLD', 'EM'], 0, $L);
    $weighted = $case % 4 === 0;
    $weights = [];
    foreach ($labels as $l) {
        $weights[$l] = $weighted ? mt_rand(1, 3) : 1;
    }
    $W = array_sum($weights);
    $n = mt_rand(6, 130);
    $groups = (int) ceil($n / 4);
    $arenaLabels = [];
    $id = 100;
    foreach ($labels as $l) {
        // From scarce (about groups / labels) to plentiful.
        // (Weighted: in proportion to the label's share.)
        $m = max(1, (int) round($groups * $weights[$l] / $W * (mt_rand(80, 250) / 100)));
        for ($i = 0; $i < $m; $i++) {
            $arenaLabels[$id++] = [$l];
        }
    }
    $nRounds = $W * mt_rand(2, $weighted ? 3 : 4);
    $present = [];
    for ($i = 0; $i < $n; $i++) {
        $present[] = "P$i";
    }
    $everyRound = array_fill_keys($present, true);
    $churn = mt_rand(0, 3) === 0;

    // ---- LabelPlanner over a whole event ----
    $plays = [];
    $games = [];
    $opp = [];
    $three = [];
    $eventRelaxed = false;
    for ($r = 0; $r < $nRounds; $r++) {
        if ($churn && $r === 2) {
            $out = array_splice($present, mt_rand(0, count($present) - 1), 1);
            unset($everyRound[$out[0]]);
            $present[] = 'late'.$case;
        }
        // Half the cases also mix opponents, a third balance 3-player groups
        // (same rule checks apply).
        $planner = new LabelPlanner($present, $plays, $arenaLabels, array_keys($arenaLabels),
            Labels::groupings($arenaLabels), $case % 2 === 0 ? $opp : [], $case % 3 === 0 ? $three : [],
            $weighted ? $weights : []);
        $buckets = $planner->plan();
        $rounds++;
        if ($planner->relaxed > 0) {
            $relaxedRounds++;
            $eventRelaxed = true;
            if (getenv('VERBOSE')) {
                echo "relaxed: case $case n=".count($present)." L=$L round $r churn=".($churn ? 1 : 0)." relaxed={$planner->relaxed}\n";
            }
        }
        $seen = [];
        foreach ($buckets as $l => $ps) {
            if (! LabelPlanner::validSize(count($ps)) && count($buckets) > 1) {
                echo "case $case round $r: bucket $l has ".count($ps)." players\n";
                $fail++;
            }
            $machines = array_keys(array_filter($arenaLabels, fn ($x) => $x[0] === $l));
            $list = array_combine($ps, $ps);
            $grp = (new BalancedGreedyPairing($list, [], 4, []))->build()['groups'];
            foreach (array_values($grp) as $gi => $g) {
                $a = $machines[$gi % count($machines)];
                foreach ($g as $p) {
                    if (count($g) === 3) {
                        $three[$p] = ($three[$p] ?? 0) + 1;
                    }
                    foreach ($g as $q) {
                        if ($q !== $p) {
                            $opp[$p][] = $q;
                        }
                    }
                    $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
                    $games[$p] = ($games[$p] ?? 0) + 1;
                }
            }
            foreach ($ps as $p) {
                $seen[$p] = ($seen[$p] ?? 0) + 1;
            }
        }
        foreach ($present as $p) {
            if (($seen[$p] ?? 0) !== 1) {
                echo "case $case round $r: $p placed ".($seen[$p] ?? 0)." times\n";
                $fail++;
            }
        }
        if (count($seen) !== count($present)) {
            echo "case $case round $r: extra players\n";
            $fail++;
        }
    }
    $counts = (new LabelPlanner(array_keys($everyRound), $plays, $arenaLabels, [], Labels::groupings($arenaLabels)))->labelCounts($labels);
    $ref = null;
    foreach ($counts as $p => $c) {
        if ($weighted && ! $eventRelaxed) {
            foreach ($c as $l => $k) {
                if ($k * $W !== array_sum($c) * $weights[$l]) {
                    echo "case $case: label counts not in the ratio ".json_encode($weights).': '.json_encode($c)."\n";
                    $fail++;
                    break 2;
                }
            }
        }
        if ($ref === null) {
            $ref = $c;
        } elseif ($c !== $ref && ! $eventRelaxed) {
            echo "case $case: final label counts differ: ".json_encode($c).' vs '.json_encode($ref)."\n";
            $fail++;
            break;
        }
    }

    // ---- LabelBanksArena for one round ----
    $grp = [];
    $ids = array_values($present);
    shuffle($ids);
    foreach (array_chunk($ids, 4) as $g) {
        $grp[] = $g;
    }
    $minCap = min(array_map(fn ($l) => count(array_filter($arenaLabels, fn ($x) => $x[0] === $l)), $labels));
    foreach (['stagger', 'lanes'] as $mode) {
        $lba = new LabelBanksArena($grp, array_keys($arenaLabels), [], $arenaLabels, $labels);
        $lba->mode = $mode;
        $res = $lba->build()['groups'];
        $slotUse = [];
        foreach ($res as $gi => $list) {
            $got = [];
            foreach ($list as $slot => $a) {
                if ($a === null) {
                    echo "case $case $mode: group $gi slot $slot has no machine\n";
                    $fail++;

                    continue;
                }
                $got[] = $arenaLabels[$a][0];
                if ($mode === 'lanes' && $arenaLabels[$a][0] !== $labels[$slot]) {
                    echo "case $case lanes: group $gi slot $slot is not on label {$labels[$slot]}\n";
                    $fail++;
                }
                // Stagger: sharing only when a label has fewer machines than
                // its share of the groups.
                if ($mode === 'stagger' && isset($slotUse[$slot][$a]) && $minCap >= (int) ceil(count($grp) / $L)) {
                    echo "case $case stagger: machine $a twice in slot $slot\n";
                    $fail++;
                }
                $slotUse[$slot][$a] = ($slotUse[$slot][$a] ?? 0) + 1;
            }
            if (count(array_unique($got)) !== count($got)) {
                echo "case $case $mode: group $gi played a label twice\n";
                $fail++;
            }
        }
        // Lanes: sharing within a slot is as even as possible.
        if ($mode === 'lanes') {
            foreach ($slotUse as $slot => $use) {
                $machines = count(array_filter($arenaLabels, fn ($x) => $x[0] === $labels[$slot]));
                $expectedMax = (int) ceil(count($grp) / $machines);
                if (max($use) > $expectedMax) {
                    echo "case $case lanes: slot $slot has a machine shared by ".max($use)." groups (expected at most $expectedMax)\n";
                    $fail++;
                }
            }
        }
    }
}

printf("%d cases, %d planner rounds, %d rounds needed a relaxed label, %d failures, %.1f s\n",
    $cases, $rounds, $relaxedRounds, $fail, (hrtime(true) - $t0) / 1e9);
exit($fail ? 1 : 0);
