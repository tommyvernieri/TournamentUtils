<?php

/**
 * The "Combined algorithm (experimental)" checkbox: what it runs today
 * against the proposed replacement, on simulated events.
 *
 *   php bench/checkbox.php [--seeds=5] [--md=out.md]
 *
 * Each event plays every round with the same players, feeding history back
 * as MPE does (opponents once per game played together, machine plays per
 * game, short groups per round). Columns:
 *
 * - today: upstream BalancedPlayerArenaPairing (cfa66a9), the checkbox now.
 * - new: BalancedGreedyPlayerArenaPairing as in proposal PR 1, first commit
 *   (BalancedGreedyPairing + BalancedGreedyArena, both unchanged).
 * - new+arena: PR 1 complete (the arena class with the speed patch and the
 *   least-played tie-breaker, bench/lib/BalancedGreedyArenaSpread.php).
 * - new+fair: after PR 2 (BalancedGreedyPairingFair as the pairing step).
 * - default: what MPE's "Balanced" settings run today (BalancedGreedyPairing
 *   + BalancedArena), for the speed comparison.
 */

require_once __DIR__.'/../src/BalancedGreedyPairing.php';
require_once __DIR__.'/../src/BalancedGreedyPairingFair.php';
require_once __DIR__.'/../src/BalancedArena.php';
require_once __DIR__.'/../src/BalancedGreedyArena.php';
require_once __DIR__.'/../src/BalancedGreedyPlayerArenaPairing.php';
require_once __DIR__.'/lib/BalancedGreedyArenaSpread.php';
require_once __DIR__.'/lib/BalancedPlayerArenaPairingUpstream.php';

use haugstrup\TournamentUtils\BalancedArena;
use haugstrup\TournamentUtils\BalancedGreedyArenaSpread;
use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\BalancedGreedyPairingFair;
use haugstrup\TournamentUtils\BalancedGreedyPlayerArenaPairing;
use haugstrup\TournamentUtils\BalancedPlayerArenaPairingUpstream;

$seeds = 5;
$md = null;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--seeds=(\d+)$/', $a, $m)) {
        $seeds = (int) $m[1];
    } elseif (preg_match('/^--md=(.+)$/', $a, $m)) {
        $md = $m[1];
    }
}

const CONFIGS = ['today', 'new', 'new+arena', 'new+fair', 'default'];

/** One round: returns [groups of ids, arenas per group]. */
function round_for(string $config, array $ids, array $machines, array $opp, array $plays, array $three, int $amount): array
{
    $players = array_combine($ids, $ids);
    if ($config === 'default') {
        $groups = (new BalancedGreedyPairing($players, $opp, 4, $three))->build()['groups'];
        $arenas = (new BalancedArena($groups, $machines, $amount, $plays))->build()['groups'];

        return [$groups, $arenas];
    }
    if ($config === 'today') {
        $c = new BalancedPlayerArenaPairingUpstream($players, $machines, $opp, $plays, $three, 4, $amount);
    } else {
        $c = new BalancedGreedyPlayerArenaPairing($players, $machines, $opp, $plays, $three, 4, $amount);
        if ($config !== 'new') {
            $c->arena_class = BalancedGreedyArenaSpread::class;
        }
        if ($config === 'new+fair') {
            $c->pairing_class = BalancedGreedyPairingFair::class;
        }
    }
    $groups = [];
    $arenas = [];
    foreach ($c->build()['groups'] as $g) {
        $groups[] = $g['players'];
        $arenas[] = $g['arenas'];
    }

    return [$groups, $arenas];
}

function run_event(string $config, int $n, int $rounds, int $amount, int $machineCount, int $seed): array
{
    mt_srand($seed);
    $ids = range(1, $n);
    $machines = range(1001, 1000 + $machineCount);
    $opp = $plays = $three = [];
    $m = ['left_out' => 0, 'repeat_opp' => 0, 'repeat_machine' => 0, 'same_machine_twice' => 0, 'unused' => 0, 'ms' => []];
    $met = [];
    $used = [];

    for ($r = 0; $r < $rounds; $r++) {
        $t = hrtime(true);
        [$groups, $arenas] = round_for($config, $ids, $machines, $opp, $plays, $three, $amount);
        $m['ms'][] = (hrtime(true) - $t) / 1e6;

        $placed = array_merge(...array_map('array_values', $groups ?: [[]]));
        $m['left_out'] += $n - count(array_unique($placed));

        foreach ($groups as $gi => $g) {
            $g = array_values($g);
            $games = array_values(array_filter($arenas[$gi] ?? [], fn ($a) => $a !== null));
            if (count($games) !== count(array_unique($games))) {
                $m['same_machine_twice']++;
            }
            if (count($g) < 4) {
                foreach ($g as $p) {
                    $three[$p] = ($three[$p] ?? 0) + 1;
                }
            }
            foreach ($g as $p) {
                foreach ($g as $q) {
                    if ($p < $q) {
                        $key = "$p-$q";
                        if (isset($met[$key])) {
                            $m['repeat_opp']++;
                        }
                        $met[$key] = true;
                    }
                }
            }
            foreach ($games as $a) {
                $used[$a] = true;
                foreach ($g as $p) {
                    if (($plays[$p][$a] ?? 0) > 0) {
                        $m['repeat_machine']++;
                    }
                    $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
                    foreach ($g as $q) {
                        if ($p !== $q) {
                            $opp[$p][] = $q;
                        }
                    }
                }
            }
        }
    }
    $m['unused'] = $machineCount - count($used);
    $counts = [];
    foreach ($ids as $p) {
        $counts[] = $three[$p] ?? 0;
    }
    $m['short_spread'] = max($counts) - min($counts);

    return $m;
}

function median(array $xs): float
{
    sort($xs);

    return $xs[intdiv(count($xs), 2)];
}

$scenarios = [
    // [players, rounds, games per round, machines, note]
    [9, 6, 1, 8, '9 players: today leaves 3 out'],
    [13, 6, 1, 8, '13 players: today leaves 4 out'],
    [18, 8, 1, 10, 'small league night'],
    [16, 6, 3, 12, '3 games per round'],
    [32, 8, 1, 16, ''],
    [32, 6, 3, 24, '3 games per round'],
    [64, 10, 1, 30, ''],
    [128, 12, 1, 40, 'large event'],
    [128, 8, 3, 40, 'large event, 3 games per round'],
];

$out = "| Players, rounds, games/round, machines | Config | Players left out | Repeat opponents | Repeat machine plays | Group got a machine twice | Machines never used | 3-player spread | Median ms/round | Worst ms/round |\n";
$out .= "| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |\n";
foreach ($scenarios as [$n, $rounds, $amount, $mc, $note]) {
    foreach (CONFIGS as $config) {
        $sum = ['left_out' => 0, 'repeat_opp' => 0, 'repeat_machine' => 0, 'same_machine_twice' => 0, 'unused' => 0];
        $spread = 0;
        $ms = [];
        for ($s = 1; $s <= $seeds; $s++) {
            $m = run_event($config, $n, $rounds, $amount, $mc, $s);
            foreach ($sum as $k => $_) {
                $sum[$k] += $m[$k];
            }
            $spread = max($spread, $m['short_spread']);
            $ms = array_merge($ms, $m['ms']);
        }
        $avg = fn ($k) => round($sum[$k] / $seeds, 1);
        $label = "$n, $rounds, $amount, $mc".($note ? " ($note)" : '');
        $out .= sprintf("| %s | %s | %s | %s | %s | %s | %s | %d | %.1f | %.1f |\n",
            $label, $config, $avg('left_out'), $avg('repeat_opp'), $avg('repeat_machine'),
            $avg('same_machine_twice'), $avg('unused'), $spread, median($ms), max($ms));
        fwrite(STDERR, '.');
    }
}
fwrite(STDERR, "\n");

echo $out;
if ($md) {
    file_put_contents($md, $out);
}
