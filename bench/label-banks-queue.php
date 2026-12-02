<?php

/**
 * Compares what MPE actually did in a Label banks event with the label-aware
 * prototypes on the same field, using a queue model of the room: every game
 * takes one time unit, a group plays its games in order, and each machine
 * serves the groups assigned to it one at a time in game-slot order (so
 * when MPE gives one machine to several groups in the same slot, they wait
 * in line). A round ends when its last group finishes.
 *
 *   php bench/label-banks-queue.php fixtures/mpe-tests/tournament-287030.json [seeds=10]
 */

require_once __DIR__.'/lib/Scenario.php';
require_once __DIR__.'/lib/Simulator.php';
require_once __DIR__.'/lib/Metrics.php';

$file = $argv[1] ?? __DIR__.'/../fixtures/mpe-tests/tournament-287030.json';
$seeds = (int) ($argv[2] ?? 10);

/** Unit-time queue length of one round: [groupIndex => [slot => arenaId|null]]. */
function roundTime(array $assigned): int
{
    $free = [];
    $ready = [];
    $slots = 0;
    foreach ($assigned as $list) {
        $slots = max($slots, count($list));
    }
    for ($slot = 0; $slot < $slots; $slot++) {
        // First come, first served: groups reach their next machine in the
        // order they finished their previous game.
        $order = array_keys($assigned);
        usort($order, fn ($x, $y) => [($ready[$x] ?? 0), $x] <=> [($ready[$y] ?? 0), $y]);
        foreach ($order as $gi) {
            $list = $assigned[$gi];
            $a = $list[$slot] ?? null;
            $key = $a ?? "wait-$gi-$slot";   // a game with no machine: counted as played after a wait of one game
            $start = max($free[$key] ?? 0, $ready[$gi] ?? 0) + ($a === null ? 1 : 0);
            $free[$key] = $start + 1;
            $ready[$gi] = $start + 1;
        }
    }

    return $ready ? max($ready) : 0;
}

function summary(array $groupsByRound, array $scenario): array
{
    $plays = [];
    $opp = [];
    $repeat = 0;
    $time = 0;
    $shared = 0;
    $labelPlays = [];
    foreach ($groupsByRound as [$groups, $assigned]) {
        $time += roundTime($assigned);
        $use = [];
        foreach ($groups as $gi => $g) {
            foreach ($g as $p) {
                foreach ($g as $q) {
                    if ($p !== $q) {
                        $opp[$p][$q] = true;
                    }
                }
            }
            foreach ($assigned[$gi] as $slot => $a) {
                if ($a === null) {
                    continue;
                }
                $use[$slot][$a] = ($use[$slot][$a] ?? 0) + 1;
                foreach ($g as $p) {
                    if (($plays[$p][$a] ?? 0) > 0) {
                        $repeat++;
                    }
                    $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
                    $l = $scenario['arenaLabels'][$a][0] ?? '?';
                    $labelPlays[$p][$l] = ($labelPlays[$p][$l] ?? 0) + 1;
                }
            }
        }
        foreach ($use as $s) {
            foreach ($s as $c) {
                $shared += $c - 1;
            }
        }
    }
    $mixes = [];
    foreach ($labelPlays as $p => $c) {
        ksort($c);
        $k = json_encode($c);
        $mixes[$k] = ($mixes[$k] ?? 0) + 1;
    }

    return [
        'time' => $time,
        'repeat' => $repeat,
        'distinct' => Stats::mean(array_map('count', $opp)),
        'shared' => $shared,
        'labelOff' => count($labelPlays) - ($mixes ? max($mixes) : 0),
    ];
}

$sc = Scenario::fromFixture($file);
$t = Fixture::load($file);

// What MPE did.
$actual = [];
foreach ($t['rounds'] as $r) {
    $groups = [];
    $assigned = [];
    foreach ($r['groups'] as $g) {
        $groups[] = $g['players'];
        $assigned[] = $g['arenas'];
    }
    $actual[] = [$groups, $assigned];
}
$rows = ['MPE Label banks (actual)' => [summary($actual, $sc)]];

$single = Scenario::asSingleGame($sc);
foreach ([['Label banks, lanes (proposed)', $sc, 'label_banks_lanes'],
    ['Label banks, staggered (needs per-group label order)', $sc, 'label_banks_staggered'],
    ['Label banks, simulator model of today (shares machines)', $sc, 'baseline'],
    ['Single-game rounds, label planner (prototype)', $single, 'label_rounds_planned']] as [$name, $scenario, $cfg]) {
    for ($seed = 1; $seed <= $seeds; $seed++) {
        $sim = [];
        foreach (Simulator::run($scenario, $cfg, $seed) as $r) {
            $sim[] = [$r['groups'], $r['arenas']];
        }
        $rows[$name][] = summary($sim, $scenario);
    }
}

printf("%s: %d rounds, %d game(s) per round, machines %s\n\n", $sc['name'], count($sc['rounds']), $sc['rounds'][0]['amount'],
    json_encode(array_count_values(array_map(fn ($l) => $l[0] ?? '-', $sc['arenaLabels']))));
echo "| Structure | Event time (games, queue model) | Machine shared in a slot | Repeat machine plays | Distinct opponents | Label off |\n";
echo "| --- | --- | --- | --- | --- | --- |\n";
foreach ($rows as $name => $list) {
    $m = fn ($k) => Stats::mean(array_map(fn ($x) => $x[$k], $list));
    printf("| %s | %.1f | %.1f | %.1f | %.1f | %.1f |\n", $name, $m('time'), $m('shared'), $m('repeat'), $m('distinct'), $m('labelOff'));
}
