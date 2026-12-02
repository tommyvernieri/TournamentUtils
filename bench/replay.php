<?php

/**
 * Replay a real tournament (an anonymized export from
 * tools/mpe-export) round by round, and compare what MPE produced with what
 * each balanced class produces from the same history.
 *
 *   php bench/replay.php fixtures/mpe/tournament-210709.json [--runs=30] [--seed=1]
 *
 * For every round it rebuilds the history MPE had before that round
 * (opponents, 3-player groups, arena plays), then:
 *  - scores the actual grouping with each pairing class's own cost function,
 *  - runs BalancedPairing and BalancedGreedyPairing --runs times and reports
 *    the spread of repeat opponents and 3-player repeats they produce,
 *  - does the same for the actual arena assignment against BalancedArena and
 *    BalancedGreedyArena, given the actual groups.
 * An algorithm MPE really uses should produce results like the actual ones.
 */

require_once __DIR__.'/../src/Base.php';
require_once __DIR__.'/../src/RandomOptimizer.php';
require_once __DIR__.'/../src/BalancedPairing.php';
require_once __DIR__.'/../src/BalancedGreedyPairing.php';
require_once __DIR__.'/../src/BalancedArena.php';
require_once __DIR__.'/../src/BalancedGreedyArena.php';
require_once __DIR__.'/lib/Fixture.php';

use haugstrup\TournamentUtils\BalancedArena;
use haugstrup\TournamentUtils\BalancedGreedyArena;
use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\BalancedPairing;

$args = [];
$file = null;
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) {
        $args[$m[1]] = $m[2];
    } else {
        $file = $a;
    }
}
if (! $file) {
    fwrite(STDERR, "usage: php bench/replay.php <export.json> [--runs=30] [--seed=1] [--history=game|round] [--available=all|used]\n");
    exit(1);
}
$runs = (int) ($args['runs'] ?? 30);
$seed = (int) ($args['seed'] ?? 1);
// How MPE counts a pair who play several games together in one round:
// once per game, or once per round.
$historyMode = $args['history'] ?? 'game';

$t = Fixture::load($file);
mt_srand($seed);

printf("Tournament %s: type=%s, %d rounds, %d players, %d arenas, gamesPerRound=%s, arenaAssignment=%s, pairing=%s\n",
    $t['id'], $t['type'] ?? '?', count($t['rounds']), count($t['players']), count($t['arenas']),
    $t['gamesPerRound'] ?? '?', $t['arenaAssignment'] ?? '?', $t['pairing'] ?? '?');
printf("History counted per %s, %d simulated runs per class per round, seed %d\n\n", $historyMode, $runs, $seed);

$opp = [];         // player => [opponent, ...] (one entry per meeting)
$three = [];       // player => number of short groups
$arenaPlays = [];  // player => [arena => plays]
$summary = [];

foreach ($t['rounds'] as $r) {
    $groups = $r['groups'];   // list of ['players' => [...], 'arenas' => [...]]
    $players = [];
    foreach ($groups as $g) {
        foreach ($g['players'] as $p) {
            $players[$p] = $p;
        }
    }
    $groupSizes = array_map(fn ($g) => count($g['players']), $groups);
    $amount = max(array_map(fn ($g) => count($g['arenas']), $groups) ?: [1]);
    $isGroupFormat = max($groupSizes ?: [0]) > 2;
    $groupSize = $isGroupFormat ? 4 : 2;

    $row = [
        'round' => $r['index'],
        'players' => count($players),
        'groups' => implode('', array_map(fn ($s) => (string) $s, $groupSizes)),
    ];

    // ---- Pairing ----
    $actualGroups = array_map(fn ($g) => array_values($g['players']), $groups);
    $row['actual'] = Metrics::pairing($actualGroups, $opp, $three, $groupSize);

    if (count($r['groups']) > 1 && count($opp) > 0) {
        $bp = new BalancedPairing($players, $opp, $groupSize, $three);
        $row['actual']['bpCost'] = $bp->cost(array_map(fn ($g) => $g, $actualGroups));
        $bgp = new BalancedGreedyPairing($players, $opp, $groupSize, $three);
        $row['actual']['bgpCost'] = array_sum(array_map(
            fn ($g) => $bgp->cost_for_players($g, $groupSize === 4 && count($g) < 4), $actualGroups));

        foreach (['BalancedPairing' => BalancedPairing::class, 'BalancedGreedyPairing' => BalancedGreedyPairing::class] as $name => $cls) {
            $samples = [];
            for ($i = 0; $i < $runs; $i++) {
                $o = new $cls($players, $opp, $groupSize, $three);
                $res = $o->build();
                $samples[] = Metrics::pairing($res['groups'], $opp, $three, $groupSize);
            }
            $row['sim'][$name] = $samples;
        }
    }

    // ---- Arenas ----
    $hasArenas = count(array_filter($groups, fn ($g) => count(array_filter($g['arenas'])) > 0)) > 0;
    if ($hasArenas) {
        $row['actualArena'] = Metrics::arenas($actualGroups, array_map(fn ($g) => $g['arenas'], $groups), $arenaPlays);
        // --available=used: only the arenas the round actually used (the
        // tightest assumption about which machines were free).
        $available = ($args['available'] ?? 'all') === 'used' ? $r['usedArenas'] : $r['availableArenas'];
        if (count($arenaPlays) > 0 && count($available) > 0) {
            foreach (['BalancedArena' => BalancedArena::class, 'BalancedGreedyArena' => BalancedGreedyArena::class] as $name => $cls) {
                $samples = [];
                for ($i = 0; $i < $runs; $i++) {
                    $o = new $cls($actualGroups, $available, $amount, $arenaPlays);
                    $res = $o->build();
                    $samples[] = Metrics::arenas($actualGroups, $res['groups'], $arenaPlays);
                }
                $row['simArena'][$name] = $samples;
            }
        }
    }

    $summary[] = $row;
    Report::round($row);

    // ---- Update history with what actually happened ----
    foreach ($groups as $g) {
        $times = $historyMode === 'round' ? 1 : max(1, count($g['arenas']));
        foreach ($g['players'] as $p) {
            foreach ($g['players'] as $q) {
                if ($p !== $q) {
                    for ($k = 0; $k < $times; $k++) {
                        $opp[$p][] = $q;
                    }
                }
            }
            if ($groupSize === 4 && count($g['players']) < 4) {
                $three[$p] = ($three[$p] ?? 0) + 1;
            }
            foreach ($g['arenas'] as $a) {
                if ($a !== null) {
                    $arenaPlays[$p][$a] = ($arenaPlays[$p][$a] ?? 0) + 1;
                }
            }
        }
    }
}

Report::summary($summary);
if (isset($args['json'])) {
    file_put_contents($args['json'], json_encode($summary, JSON_PRETTY_PRINT));
}

class Metrics
{
    /** Repeat opponents (pairs already met), and short-group repeats. */
    public static function pairing(array $groups, array $opp, array $three, int $groupSize): array
    {
        $repeatPairs = 0;
        $repeatWeight = 0;
        $shortRepeats = 0;
        foreach ($groups as $g) {
            $g = array_values($g);
            for ($i = 0; $i < count($g); $i++) {
                for ($j = $i + 1; $j < count($g); $j++) {
                    $c = isset($opp[$g[$i]]) ? count(array_keys($opp[$g[$i]], $g[$j], true)) : 0;
                    if ($c > 0) {
                        $repeatPairs++;
                        $repeatWeight += $c;
                    }
                }
            }
            if ($groupSize === 4 && count($g) < 4) {
                foreach ($g as $p) {
                    if (($three[$p] ?? 0) > 0) {
                        $shortRepeats++;
                    }
                }
            }
        }

        return ['repeatPairs' => $repeatPairs, 'repeatWeight' => $repeatWeight, 'shortRepeats' => $shortRepeats];
    }

    /** Player-machine plays that repeat a machine the player already played. */
    public static function arenas(array $groups, array $arenasByGroup, array $plays): array
    {
        $repeatPlays = 0;
        $sqCost = 0;
        $unassigned = 0;
        foreach ($groups as $gi => $g) {
            foreach ($arenasByGroup[$gi] ?? [] as $a) {
                if ($a === null) {
                    $unassigned++;

                    continue;
                }
                foreach ($g as $p) {
                    $c = $plays[$p][$a] ?? 0;
                    if ($c > 0) {
                        $repeatPlays++;
                        $sqCost += $c * $c;
                    }
                }
            }
        }

        return ['repeatPlays' => $repeatPlays, 'sqCost' => $sqCost, 'unassigned' => $unassigned];
    }
}

class Report
{
    public static function dist(array $samples, string $key): array
    {
        $v = array_map(fn ($s) => $s[$key], $samples);
        sort($v);

        return ['min' => $v[0], 'med' => $v[intdiv(count($v), 2)], 'max' => end($v), 'values' => $v];
    }

    /** Share of samples <= actual and >= actual, as "lo/hi" percentages. */
    public static function where(array $samples, string $key, $actual): string
    {
        $le = 0;
        $ge = 0;
        foreach ($samples as $s) {
            $le += $s[$key] <= $actual ? 1 : 0;
            $ge += $s[$key] >= $actual ? 1 : 0;
        }
        $n = count($samples);

        return sprintf('%3d%%<= %3d%%>=', round(100 * $le / $n), round(100 * $ge / $n));
    }

    public static function round(array $row): void
    {
        printf("Round %s: %d players, groups %s\n", $row['round'], $row['players'], $row['groups']);
        $a = $row['actual'];
        printf("  pairing actual: repeatPairs=%d repeatWeight=%d shortRepeats=%d%s\n",
            $a['repeatPairs'], $a['repeatWeight'], $a['shortRepeats'],
            isset($a['bpCost']) ? sprintf(' (BP cost %d, BGP cost %d)', $a['bpCost'], $a['bgpCost']) : '');
        foreach ($row['sim'] ?? [] as $name => $samples) {
            $d = self::dist($samples, 'repeatPairs');
            $s = self::dist($samples, 'shortRepeats');
            printf("    %-22s repeatPairs %d/%d/%d  [%s]   shortRepeats %d/%d/%d  [%s]\n", $name,
                $d['min'], $d['med'], $d['max'], self::where($samples, 'repeatPairs', $a['repeatPairs']),
                $s['min'], $s['med'], $s['max'], self::where($samples, 'shortRepeats', $a['shortRepeats']));
        }
        if (isset($row['actualArena'])) {
            $a = $row['actualArena'];
            printf("  arenas actual: repeatPlays=%d sqCost=%d unassigned=%d\n", $a['repeatPlays'], $a['sqCost'], $a['unassigned']);
            foreach ($row['simArena'] ?? [] as $name => $samples) {
                $d = self::dist($samples, 'repeatPlays');
                $u = self::dist($samples, 'unassigned');
                printf("    %-22s repeatPlays %d/%d/%d  [%s]   unassigned %d/%d/%d\n", $name,
                    $d['min'], $d['med'], $d['max'], self::where($samples, 'repeatPlays', $a['repeatPlays']),
                    $u['min'], $u['med'], $u['max']);
            }
        }
    }

    /**
     * Summary: for each class, how often the actual round falls inside the
     * range the class produced (min..max), and the total of the actual metric
     * vs the class's median.
     */
    public static function summary(array $rows): void
    {
        echo "\nSummary (rounds where actual is within the class's simulated min..max; totals actual vs sum of medians)\n";
        $classes = [
            ['sim', 'actual', 'repeatPairs', ['BalancedPairing', 'BalancedGreedyPairing']],
            ['sim', 'actual', 'shortRepeats', ['BalancedPairing', 'BalancedGreedyPairing']],
            ['simArena', 'actualArena', 'repeatPlays', ['BalancedArena', 'BalancedGreedyArena']],
        ];
        foreach ($classes as [$simKey, $actKey, $metric, $names]) {
            foreach ($names as $name) {
                $in = 0;
                $total = 0;
                $act = 0;
                $med = 0;
                foreach ($rows as $row) {
                    if (! isset($row[$simKey][$name])) {
                        continue;
                    }
                    $d = self::dist($row[$simKey][$name], $metric);
                    $x = $row[$actKey][$metric];
                    $total++;
                    $in += ($x >= $d['min'] && $x <= $d['max']) ? 1 : 0;
                    $act += $x;
                    $med += $d['med'];
                }
                if ($total > 0) {
                    printf("  %-22s %-13s within range %d/%d rounds; actual total %d vs median total %d\n",
                        $name, $metric, $in, $total, $act, $med);
                }
            }
        }
    }
}
