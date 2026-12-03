<?php

/**
 * Benchmark harness: simulate whole events with each algorithm configuration
 * and report quality and speed against the baseline (MPE's current
 * "Balanced" settings: BalancedGreedyPairing + BalancedArena).
 *
 *   php bench/run.php [--suite=quality|scaling|leagues|all] [--seeds=20]
 *                     [--configs=baseline,greedy_arena,legacy,random]
 *                     [--only=<scenario name substring>]
 *                     [--csv=out.csv] [--md=out.md]
 *
 * Suites:
 *   quality  the 9 anonymized MPE fixtures plus the synthetic scenarios
 *   scaling  time per round by field size and games per round
 *   leagues  many small league nights back to back (CPU throughput)
 *   labels   IFPA label rule: Label banks vs staggered banks vs single-game
 *            rounds with labels (arena-only or planned)
 *   planner  single-game rounds: today's classes, the first upstream
 *            proposal, the label planner proposal alone, and both together
 */

require_once __DIR__.'/lib/Scenario.php';
require_once __DIR__.'/lib/Simulator.php';
require_once __DIR__.'/lib/Metrics.php';

$args = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z]+)=(.*)$/', $a, $m)) {
        $args[$m[1]] = $m[2];
    }
}
$suite = $args['suite'] ?? 'quality';
$seeds = (int) ($args['seeds'] ?? 20);
$configs = explode(',', $args['configs'] ?? 'baseline,greedy_arena,greedy_arena_fast,greedy_arena_spread,legacy,random');
$only = $args['only'] ?? null;

$md = [];
$csv = [];
$md[] = '# Benchmark results';
$md[] = '';
$md[] = sprintf('PHP %s, %s, %d seeds per scenario, run %s.', PHP_VERSION, cpuModel(), $seeds, gmdate('Y-m-d H:i').' UTC');
$md[] = '';

if ($suite === 'quality' || $suite === 'all') {
    qualitySuite($configs, $seeds, $only, $md, $csv);
}
if ($suite === 'labels' || $suite === 'all') {
    labelsSuite($seeds, $only, $md, $csv);
}
if ($suite === 'planner' || $suite === 'all') {
    plannerSuite($seeds, $only, $md, $csv);
    severalGamesSuite($seeds, $only, $md, $csv);
}
if ($suite === 'labelspeed' || $suite === 'all') {
    labelSpeedSuite(max(3, intdiv($seeds, 4)), $md);
}
if ($suite === 'scaling' || $suite === 'all') {
    scalingSuite(array_values(array_intersect($configs, ['baseline', 'greedy_arena', 'greedy_arena_fast', 'greedy_arena_spread', 'fair3', 'fair3_rate', 'mix', 'proposed', 'proposed_mix'])), max(3, intdiv($seeds, 4)), $md, $csv);
}
if ($suite === 'leagues' || $suite === 'all') {
    leaguesSuite(array_values(array_intersect($configs, ['baseline', 'greedy_arena', 'greedy_arena_fast', 'greedy_arena_spread', 'fair3', 'fair3_rate', 'mix', 'proposed', 'proposed_mix', 'legacy'])), $md);
}

$out = implode("\n", $md)."\n";
if (isset($args['md'])) {
    file_put_contents($args['md'], $out);
    fwrite(STDERR, "wrote {$args['md']}\n");
} else {
    echo $out;
}
if (isset($args['csv']) && $csv) {
    $fh = fopen($args['csv'], 'w');
    fputcsv($fh, array_keys($csv[0]));
    foreach ($csv as $row) {
        fputcsv($fh, $row);
    }
    fclose($fh);
    fwrite(STDERR, "wrote {$args['csv']}\n");
}

// ---------------------------------------------------------------------------

function syntheticScenarios(): array
{
    $s = [];
    // League nights (4 to 6 rounds), including the awkward counts.
    $s[] = Scenario::synthetic('league-5', ['players' => 5, 'rounds' => 4, 'arenas' => 4, 'note' => 'league night, 5 players']);
    $s[] = Scenario::synthetic('league-9', ['players' => 9, 'rounds' => 5, 'arenas' => 6, 'note' => 'league night, 9 players']);
    $s[] = Scenario::synthetic('league-13', ['players' => 13, 'rounds' => 5, 'arenas' => 8, 'note' => 'league night, 13 players']);
    $s[] = Scenario::synthetic('league-18', ['players' => 18, 'rounds' => 6, 'arenas' => 7, 'note' => 'league night, scarce machines']);
    $s[] = Scenario::synthetic('league-24-x3', ['players' => 24, 'rounds' => 4, 'arenas' => 12, 'amount' => 3, 'note' => 'league night, 3 games per round']);
    $s[] = Scenario::synthetic('league-30-churn', ['players' => 30, 'rounds' => 6, 'arenas' => 12,
        'late' => [1 => 3], 'drop' => [4 => 2], 'note' => '3 late arrivals, 2 leave']);
    $s[] = Scenario::synthetic('league-21-late', ['players' => 21, 'rounds' => 7, 'arenas' => 8,
        'late' => [3 => 4], 'note' => '17 players, 4 more join at round 4']);
    $s[] = Scenario::synthetic('league-14-late', ['players' => 14, 'rounds' => 6, 'arenas' => 6,
        'late' => [2 => 3], 'note' => '11 players, 3 more join at round 3']);
    // Big events.
    $s[] = Scenario::synthetic('big-64', ['players' => 64, 'rounds' => 10, 'arenas' => 24, 'note' => 'large, 1 game per round']);
    $s[] = Scenario::synthetic('big-130', ['players' => 130, 'rounds' => 15, 'arenas' => 40, 'note' => 'large, 4k+2 players']);
    $s[] = Scenario::synthetic('big-256', ['players' => 256, 'rounds' => 12, 'arenas' => 72, 'note' => 'very large']);
    // Labelled machines.
    $s[] = Scenario::synthetic('labels-even-banks', ['players' => 48, 'rounds' => 6, 'labelMode' => 'slots',
        'arenas' => ['NEW' => 12, 'MID' => 12, 'OLD' => 12], 'note' => 'Label banks, 12 machines per label for 12 groups']);
    $s[] = Scenario::synthetic('labels-scarce-banks', ['players' => 40, 'rounds' => 6, 'labelMode' => 'slots',
        'arenas' => ['NEW' => 10, 'MID' => 6, 'OLD' => 4], 'note' => 'Label banks, 10/6/4 machines for 10 groups']);
    $s[] = Scenario::synthetic('labels-ignored', ['players' => 40, 'rounds' => 6, 'amount' => 1,
        'arenas' => ['NEW' => 10, 'MID' => 6, 'OLD' => 4], 'note' => 'labels exist but arena step is Balanced']);

    return $s;
}

/** Label banks scenarios: the three real Label banks events plus scarce synthetic ones. */
function labelScenarios(): array
{
    $s = [];
    foreach ([236037, 275183, 286840] as $id) {
        $s[] = Scenario::fromFixture(__DIR__."/../fixtures/mpe/tournament-$id.json");
    }
    $b = ['labelMode' => 'slots'];
    $s[] = Scenario::synthetic('labels-even-banks', $b + ['players' => 48, 'rounds' => 6,
        'arenas' => ['NEW' => 12, 'MID' => 12, 'OLD' => 12], 'note' => '12 machines per label for 12 groups']);
    $s[] = Scenario::synthetic('labels-scarce-banks', $b + ['players' => 40, 'rounds' => 6,
        'arenas' => ['NEW' => 10, 'MID' => 6, 'OLD' => 4], 'note' => '10/6/4 machines for 10 groups']);
    $s[] = Scenario::synthetic('scarce-48-4x3', $b + ['players' => 48, 'rounds' => 6,
        'arenas' => ['NEW' => 4, 'MID' => 4, 'OLD' => 4], 'note' => '4 machines per label for 12 groups']);
    $s[] = Scenario::synthetic('scarce-47-543', $b + ['players' => 47, 'rounds' => 6,
        'arenas' => ['NEW' => 5, 'MID' => 4, 'OLD' => 3], 'note' => '5/4/3 machines for 12 groups, one 3-player group']);
    $s[] = Scenario::synthetic('scarce-64-5x3', $b + ['players' => 64, 'rounds' => 5,
        'arenas' => ['NEW' => 5, 'MID' => 5, 'OLD' => 5], 'note' => '5 machines per label for 16 groups (one group short of a machine)']);
    $s[] = Scenario::synthetic('scarce-32-2labels', $b + ['players' => 32, 'rounds' => 6,
        'arenas' => ['MODERN' => 4, 'CLASSIC' => 4], 'note' => '2 labels, 4 machines each, 8 groups']);
    $s[] = Scenario::synthetic('scarce-30-4labels', $b + ['players' => 30, 'rounds' => 4,
        'arenas' => ['A' => 3, 'B' => 3, 'C' => 2, 'D' => 2], 'note' => '4 labels, 3/3/2/2 machines, 8 groups, 30 players']);
    $s[] = Scenario::synthetic('scarce-churn', $b + ['players' => 50, 'rounds' => 6, 'late' => [1 => 3], 'drop' => [3 => 2, 4 => 1],
        'arenas' => ['NEW' => 4, 'MID' => 4, 'OLD' => 4], 'note' => '4 per label, 3 late arrivals, 3 leave']);

    return $s;
}

function labelsSuite(int $seeds, ?string $only, array &$md, array &$csv): void
{
    $md[] = '## IFPA label rule';
    $md[] = '';
    $md[] = 'Each Label banks event is run as it was (n games per round, one per label) and again as single-game rounds with the same games per player ("-1g"). Means over seeds. Label off: players whose games-per-label mix differs from the most common mix among players with the same games (0 = compliant). Worst gap: the largest per-label gap between two players with the same number of games after any round (robustness if the event stops early). Distinct opp: different opponents per player. Games w/o machine: games that had to wait for a machine. Time: simulated event length in average games (see Metrics::gameLength). Idle: share of machine time unused.';
    $md[] = '';
    $plan = ['slots' => ['baseline', 'greedy_arena_spread', 'label_banks_lanes', 'label_banks_staggered'],
        'free' => ['greedy_arena_spread', 'label_rounds_arena', 'label_rounds_planned', 'label_rounds_mixed']];
    foreach (labelScenarios() as $banks) {
        if ($only && ! str_contains($banks['name'], $only)) {
            continue;
        }
        $nPlayers = count(array_unique(array_merge(...array_map(fn ($r) => $r['players'], $banks['rounds']))));
        $per = [];
        foreach ($banks['arenaLabels'] as $ls) {
            foreach ($ls as $l) {
                $per[$l] = ($per[$l] ?? 0) + 1;
            }
        }
        $groups = (int) ceil(count($banks['rounds'][0]['players']) / 4);
        $md[] = sprintf('### %s (%s)', $banks['name'], $banks['note']);
        $md[] = '';
        $md[] = sprintf('%d players, about %d groups, %d rounds of %d games, labels %s (machines, all rounds).', $nPlayers, $groups,
            count($banks['rounds']), $banks['rounds'][0]['amount'], implode(', ', array_map(fn ($l, $c) => "$l $c", array_keys($per), $per)));
        $md[] = '';
        $md[] = '| Structure | Config | Games/player | Label off | Worst gap | Distinct opp | Opp repeats | Machine repeats | Games w/o machine | Unused machines | Time | Idle | Pairing ms | Arena ms | Invalid |';
        $md[] = '|'.str_repeat(' --- |', 15);
        foreach (['slots' => $banks, 'free' => Scenario::asSingleGame($banks)] as $kind => $sc) {
            foreach ($plan[$kind] as $cfg) {
                $rows = [];
                for ($seed = 1; $seed <= $seeds; $seed++) {
                    $m = Metrics::event($sc, Simulator::run($sc, $cfg, $seed));
                    $rows[] = $m;
                    $csv[] = array_merge(['suite' => 'labels', 'scenario' => $sc['name'], 'config' => $cfg, 'seed' => $seed], $m);
                }
                $a = fn ($k) => Stats::mean(array_map(fn ($r) => $r[$k] ?? 0, $rows));
                $mx = fn ($k) => max(array_map(fn ($r) => $r[$k] ?? 0, $rows));
                $md[] = sprintf('| %s | %s | %.1f | %.1f | %d | %.1f | %.1f | %.1f | %.1f | %.1f | %.1f | %.2f | %.0f | %.0f | %d |',
                    $kind === 'slots' ? 'Label banks' : 'single-game', $cfg, $a('games_per_player'), $a('label_off_players'),
                    $mx('label_spread_any_round'), $a('opp_distinct_mean'), $a('opp_repeat_meetings'), $a('arena_repeat_plays'),
                    $a('unassigned_games'), $a('machines_unused'), $a('event_time'), $a('machine_idle_share'),
                    $a('pairing_ms_total'), $a('arena_ms_total'), $mx('invalid'));
                fwrite(STDERR, sprintf("%-22s %-22s done\n", $sc['name'], $cfg));
            }
        }
        $md[] = '';
    }
}

/**
 * The two upstream proposals, alone and together, in single-game rounds on
 * the Label banks scenarios (same games per player) plus one field with
 * several 3-player groups per round.
 */
function plannerSuite(int $seeds, ?string $only, array &$md, array &$csv): void
{
    $md[] = '## Upstream proposals alone and together (single-game rounds)';
    $md[] = '';
    $md[] = 'today = BalancedGreedyPairing + BalancedArena, labels ignored. proposal 1 = BalancedGreedyPairingFair + BalancedGreedyArenaFair, labels ignored. planner = label planner with opponent mixing and 3-player balance, then BalancedGreedyPairing + BalancedArena per label. both = label planner with opponent mixing and 3-player balance, then BalancedGreedyPairingFair + BalancedGreedyArenaFair per label. Means over seeds, except 3p spread (worst seed). 3p spread: most minus fewest 3-player groups among players present every round. Behind 2+: players with 2 or more 3-player groups more than the fewest. ms/round: pairing (with planning) plus arena time per round.';
    $md[] = '';
    $configs = ['baseline' => 'today', 'proposed' => 'proposal 1', 'label_rounds_planner_only' => 'planner', 'label_rounds_both' => 'both'];
    $scenarios = labelScenarios();
    $scenarios[] = Scenario::synthetic('short-30-3labels', ['labelMode' => 'slots', 'players' => 30, 'rounds' => 4,
        'arenas' => ['NEW' => 4, 'MID' => 4, 'OLD' => 4], 'note' => '30 players, 4 machines per label: 3-player groups every round']);
    // Unequal shares (the director's ratio per grouping), single-game rounds.
    foreach ([
        ['w112-48', 48, 12, ['NEW' => 3, 'MID' => 3, 'OLD' => 6], ['NEW' => 1, 'MID' => 1, 'OLD' => 2], []],
        ['w12-32', 32, 9, ['NEW' => 3, 'OLD' => 6], ['NEW' => 1, 'OLD' => 2], []],
        ['w32-40', 40, 10, ['NEW' => 6, 'OLD' => 4], ['NEW' => 3, 'OLD' => 2], []],
        ['w321-54', 54, 12, ['NEW' => 7, 'MID' => 5, 'OLD' => 3], ['NEW' => 3, 'MID' => 2, 'OLD' => 1], []],
        ['w211-66-churn', 66, 8, ['NEW' => 8, 'MID' => 4, 'OLD' => 4], ['NEW' => 2, 'MID' => 1, 'OLD' => 1], ['late' => [2 => 4], 'drop' => [5 => 3]]],
    ] as [$name, $n, $rounds, $arenas, $weights, $churn]) {
        $sc = Scenario::synthetic($name, array_merge(['players' => $n, 'rounds' => $rounds, 'arenas' => $arenas, 'amount' => 1,
            'note' => "$n players, shares ".implode(':', $weights)], $churn));
        $sc['groupingWeights'] = $weights;
        $scenarios[] = $sc;
    }
    $md[] = '| Event | Config | Label off | Worst gap | Distinct opp | Opp repeats | Machine repeats | Unused machines | 3p spread | Behind 2+ | Waits | Time | ms/round |';
    $md[] = '|'.str_repeat(' --- |', 13);
    foreach ($scenarios as $banks) {
        if ($only && ! str_contains($banks['name'], $only)) {
            continue;
        }
        $sc = Scenario::asSingleGame($banks);
        foreach ($configs as $cfg => $label) {
            $rows = [];
            for ($seed = 1; $seed <= $seeds; $seed++) {
                $m = Metrics::event($sc, Simulator::run($sc, $cfg, $seed));
                $rows[] = $m;
                $csv[] = array_merge(['suite' => 'planner', 'scenario' => $sc['name'], 'config' => $cfg, 'seed' => $seed], $m);
            }
            $a = fn ($k) => Stats::mean(array_map(fn ($r) => $r[$k] ?? 0, $rows));
            $mx = fn ($k) => max(array_map(fn ($r) => $r[$k] ?? 0, $rows));
            $md[] = sprintf('| %s | %s | %.1f | %d | %.1f | %.1f | %.1f | %.1f | %d | %.1f | %.1f | %.1f | %.1f |',
                $banks['name'], $label, $a('label_off_players'), $mx('label_spread_any_round'), $a('opp_distinct_mean'),
                $a('opp_repeat_meetings'), $a('arena_repeat_plays'), $a('machines_unused'), $mx('three_spread'),
                $a('three_gap2_players'), $a('unassigned_games'), $a('event_time'),
                ($a('pairing_ms_total') + $a('arena_ms_total')) / max(1, count($sc['rounds'])));
            fwrite(STDERR, sprintf("%-22s %-28s done\n", $sc['name'], $cfg));
        }
    }
    $md[] = '';
}

/**
 * Rounds of several games: Label banks with the director's fixed order
 * against LabelPlannedPairing + LabelPlannedArena choosing each round's
 * groupings (the same for every group) from the counts and shares.
 */
function severalGamesSuite(int $seeds, ?string $only, array &$md, array &$csv): void
{
    $md[] = '## Rounds of several games';
    $md[] = '';
    $md[] = 'Label banks = BalancedGreedyPairing, then the director\'s fixed grouping order for every round (shown per event), groups sharing a machine when a grouping is short, as MPE does. planned = LabelPlannedPairing + LabelPlannedArena with the same machines: each round\'s groupings are chosen from the players\' counts and the shares, the same for every group; "one order" plays them in the same order for every group, "varied order" lets groups play them in a different order when a grouping is short of machines (the default). Mix: games per grouping of the players present every round (all of them have the same mix in every row). Means over seeds.';
    $md[] = '';
    $md[] = '| Event | Config | Mix | Label off | Distinct opp | Opp repeats | Machine repeats | Unused machines | Time | ms/round |';
    $md[] = '|'.str_repeat(' --- |', 10);
    foreach ([
        ['g2-32-x3', 32, 6, ['NEW' => 4, 'OLD' => 4], ['NEW', 'OLD', 'NEW'], [], [], '2 groupings, 3 games per round'],
        ['g2-40-x2-scarce', 40, 6, ['NEW' => 3, 'OLD' => 7], ['NEW', 'OLD'], [], [], '3 New machines for 10 groups'],
        ['g3-48-x2', 48, 6, ['NEW' => 4, 'MID' => 4, 'OLD' => 4], ['NEW', 'MID'], [], [], '3 groupings, 2 games per round'],
        ['g3-48-x3', 48, 6, ['NEW' => 4, 'MID' => 4, 'OLD' => 4], ['NEW', 'MID', 'OLD'], [], [], '4 machines per grouping for 12 groups, like test event 287030'],
        ['w12-36-x3', 36, 6, ['NEW' => 3, 'OLD' => 6], ['NEW', 'OLD', 'OLD'], ['NEW' => 1, 'OLD' => 2], [], 'shares 1:2, 3 games per round'],
        ['w32-40-x2', 40, 10, ['NEW' => 6, 'OLD' => 4], ['NEW', 'OLD'], ['NEW' => 3, 'OLD' => 2], [], 'shares 3:2, 2 games per round'],
        ['g2-50-x3-churn', 50, 6, ['NEW' => 4, 'OLD' => 5], ['NEW', 'OLD', 'NEW'], [], ['late' => [1 => 3], 'drop' => [3 => 2]], '3 late, 2 leave'],
        ['s3-47-x3', 47, 6, ['NEW' => 5, 'MID' => 4, 'OLD' => 3], ['NEW', 'MID', 'OLD'], [], [], '5/4/3 machines for 12 groups'],
        ['s3-64-x3', 64, 5, ['NEW' => 5, 'MID' => 5, 'OLD' => 5], ['NEW', 'MID', 'OLD'], [], [], '5 machines per grouping for 16 groups'],
        ['s2-32-x2', 32, 6, ['MODERN' => 4, 'CLASSIC' => 4], ['MODERN', 'CLASSIC'], [], [], '4 machines per grouping for 8 groups'],
    ] as [$name, $n, $rounds, $arenas, $order, $weights, $churn, $note]) {
        if ($only && ! str_contains($name, $only)) {
            continue;
        }
        $sc = Scenario::synthetic($name, array_merge(['players' => $n, 'rounds' => $rounds, 'arenas' => $arenas,
            'labelMode' => 'slots', 'slotLabels' => $order, 'note' => $note], $churn));
        if ($weights) {
            $sc['groupingWeights'] = $weights;
        }
        foreach (['baseline' => 'Label banks '.implode('/', $order), 'label_rounds_planner_same_order' => 'planned, one order',
            'label_rounds_planner_only' => 'planned, varied order'] as $cfg => $label) {
            $rows = [];
            $mixes = [];
            for ($seed = 1; $seed <= $seeds; $seed++) {
                $rs = Simulator::run($sc, $cfg, $seed);
                $m = Metrics::event($sc, $rs);
                $rows[] = $m;
                $csv[] = array_merge(['suite' => 'several', 'scenario' => $name, 'config' => $cfg, 'seed' => $seed], $m);
                $mixes[fullAttendanceMix($sc, $rs)] = true;
            }
            $a = fn ($k) => Stats::mean(array_map(fn ($r) => $r[$k] ?? 0, $rows));
            $md[] = sprintf('| %s (%s) | %s | %s | %.1f | %.1f | %.1f | %.1f | %.1f | %.1f | %.1f |',
                $name, $note, $label, implode('; ', array_keys($mixes)), $a('label_off_players'), $a('opp_distinct_mean'),
                $a('opp_repeat_meetings'), $a('arena_repeat_plays'), $a('machines_unused'), $a('event_time'),
                ($a('pairing_ms_total') + $a('arena_ms_total')) / max(1, count($sc['rounds'])));
            fwrite(STDERR, sprintf("%-22s %-28s done\n", $name, $cfg));
        }
    }
    $md[] = '';
}

/** Games per grouping of the players present every round, as "NEW 9, OLD 9" (several mixes joined by " / "). */
function fullAttendanceMix(array $sc, array $rounds): string
{
    $every = null;
    foreach ($sc['rounds'] as $r) {
        $every = $every === null ? $r['players'] : array_values(array_intersect($every, $r['players']));
    }
    $counts = [];
    foreach ($rounds as $r) {
        foreach ($r['groups'] as $gi => $g) {
            foreach ($r['arenas'][$gi] ?? [] as $a) {
                $l = $a === null ? '?' : \haugstrup\TournamentUtils\Labels::first($sc['arenaLabels'], $a);
                foreach ($g as $p) {
                    $counts[$p][$l] = ($counts[$p][$l] ?? 0) + 1;
                }
            }
        }
    }
    $seen = [];
    foreach ($every as $p) {
        $c = $counts[$p] ?? [];
        ksort($c);
        $seen[implode(', ', array_map(fn ($l, $n) => "$l $n", array_keys($c), $c))] = true;
    }

    return implode(' / ', array_keys($seen));
}

/**
 * Speed of the label-aware steps against the baseline on the same event
 * shape: per round (pairing + arena), and for many small events.
 */
function labelSpeedSuite(int $seeds, array &$md): void
{
    $md[] = '## Label-aware speed';
    $md[] = '';
    $md[] = sprintf('Pairing + arena time per round in ms (median / worst round, %d seeds). Single-game: 12 rounds; baseline ignores labels. Label banks: 4 rounds of one game per label; baseline is BalancedGreedyPairing + BalancedArena per game slot. Machines per label: ceil(groups / labels) + 1 (scarce) or groups (plentiful).', $seeds);
    $md[] = '';
    $md[] = '| Players | Labels | Machines/label | Single-game baseline | Single-game planned + mixing | Label banks baseline | Label banks lanes |';
    $md[] = '| --- | --- | --- | --- | --- | --- | --- |';
    foreach ([16, 32, 64, 128, 256] as $n) {
        foreach ([2, 3, 4] as $L) {
            $groups = (int) ceil($n / 4);
            foreach (['scarce' => (int) ceil($groups / $L) + 1, 'plentiful' => $groups] as $kind => $m) {
                $arenas = array_fill_keys(array_slice(['NEW', 'MID', 'OLD', 'EM'], 0, $L), $m);
                $one = Scenario::synthetic("ls-$n-$L-$kind", ['players' => $n, 'rounds' => 12, 'arenas' => $arenas, 'amount' => 1]);
                $banks = Scenario::synthetic("lb-$n-$L-$kind", ['players' => $n, 'rounds' => 4, 'arenas' => $arenas, 'labelMode' => 'slots']);
                $cells = [];
                foreach ([[$one, 'baseline'], [$one, 'label_rounds_mixed'], [$banks, 'baseline'], [$banks, 'label_banks_lanes']] as [$sc, $cfg]) {
                    $t = [];
                    for ($seed = 1; $seed <= $seeds; $seed++) {
                        foreach (Simulator::run($sc, $cfg, $seed) as $r) {
                            $t[] = ($r['pairingNs'] + $r['arenaNs']) / 1e6;
                        }
                    }
                    $cells[] = sprintf('%.1f / %.1f', Stats::pct($t, 0.5), max($t));
                }
                $md[] = sprintf('| %d | %d | %d (%s) | %s |', $n, $L, $m, $kind, implode(' | ', $cells));
                fwrite(STDERR, "labelspeed $n/$L/$kind done\n");
            }
        }
    }
    $md[] = '';

    // Many small events with labels, back to back.
    mt_srand(11);
    $events = [];
    for ($i = 0; $i < 150; $i++) {
        $n = mt_rand(12, 40);
        $L = mt_rand(2, 4);
        $groups = (int) ceil($n / 4);
        $m = max(1, (int) ceil($groups / $L) + mt_rand(0, 2));
        $arenas = array_fill_keys(array_slice(['NEW', 'MID', 'OLD', 'EM'], 0, $L), $m);
        $events[] = [Scenario::synthetic("lsb-$i", ['players' => $n, 'rounds' => 2 * $L, 'arenas' => $arenas, 'amount' => 1, 'seed' => $i]),
            Scenario::synthetic("lbb-$i", ['players' => $n, 'rounds' => 2, 'arenas' => $arenas, 'labelMode' => 'slots', 'seed' => $i])];
    }
    $md[] = '150 small events with 2 to 4 labels (12 to 40 players, scarce machines, every player plays each label twice), back to back. Single-game rounds have L times as many rounds as Label banks for the same games.';
    $md[] = '';
    $md[] = '| Structure | Config | Rounds | CPU s | ms per round | ms per game played |';
    $md[] = '| --- | --- | --- | --- | --- | --- |';
    foreach ([[0, 'baseline', 'single-game'], [0, 'label_rounds_mixed', 'single-game'], [1, 'baseline', 'Label banks'], [1, 'label_banks_lanes', 'Label banks']] as [$k, $cfg, $label]) {
        $ru0 = getrusage();
        $rounds = 0;
        $games = 0;
        foreach ($events as $i => $pair) {
            foreach (Simulator::run($pair[$k], $cfg, $i + 1) as $r) {
                $rounds++;
                $games += $r['amount'];
            }
        }
        $ru1 = getrusage();
        $cpu = ($ru1['ru_utime.tv_sec'] - $ru0['ru_utime.tv_sec']) + ($ru1['ru_utime.tv_usec'] - $ru0['ru_utime.tv_usec']) / 1e6
            + ($ru1['ru_stime.tv_sec'] - $ru0['ru_stime.tv_sec']) + ($ru1['ru_stime.tv_usec'] - $ru0['ru_stime.tv_usec']) / 1e6;
        $md[] = sprintf('| %s | %s | %d | %.2f | %.2f | %.2f |', $label, $cfg, $rounds, $cpu, 1000 * $cpu / $rounds, 1000 * $cpu / $games);
        fwrite(STDERR, "labelspeed batch $cfg done\n");
    }
    $md[] = '';
}

function fixtureScenarios(): array
{
    $s = [];
    foreach (glob(__DIR__.'/../fixtures/mpe/*.json') as $f) {
        $s[] = Scenario::fromFixture($f);
    }

    return $s;
}

function qualitySuite(array $configs, int $seeds, ?string $only, array &$md, array &$csv): void
{
    $scenarios = array_merge(fixtureScenarios(), syntheticScenarios());
    if ($only) {
        $scenarios = array_values(array_filter($scenarios, fn ($s) => str_contains($s['name'], $only)));
    }

    $md[] = '## Quality';
    $md[] = '';
    $md[] = 'Means over seeds. Opponent repeats count meetings beyond the first for each pair. Machine repeats count player-plays of a machine the player already played; "excess" removes repeats the machine pool makes unavoidable. Machine CV is the spread of games per machine (lower is more even). Label off is the number of players whose games-per-label mix differs from the most common mix (0 is IFPA compliant). Times are total ms per event.';
    $md[] = '';

    $summary = [];
    foreach ($scenarios as $sc) {
        $nPlayers = count(array_unique(array_merge(...array_map(fn ($r) => $r['players'], $sc['rounds']))));
        $amount = max(array_map(fn ($r) => $r['amount'], $sc['rounds']));
        $md[] = sprintf('### %s (%s)', $sc['name'], $sc['note']);
        $md[] = '';
        $md[] = sprintf('%d players, %d rounds, %d machines, %d game(s) per round%s.', $nPlayers, count($sc['rounds']),
            count($sc['arenaLabels']), $amount, $sc['labelMode'] === 'slots' ? ', Label banks '.implode('/', $sc['slotLabels']) : '');
        $md[] = '';
        $hasLabels = count(array_filter($sc['arenaLabels'])) > 0;
        $md[] = '| Config | Opp repeats | Max meetings | 3p groups (excess) | 3p spread | SoS spread | Machine repeats (excess) | Max plays 1 machine | Unassigned | Machine CV | Unused machines |'.($hasLabels ? ' Label off |' : '').' Pairing ms | Arena ms | Invalid |';
        $md[] = '|'.str_repeat(' --- |', $hasLabels ? 15 : 14);

        foreach ($configs as $cfg) {
            $rows = [];
            for ($seed = 1; $seed <= $seeds; $seed++) {
                $rounds = Simulator::run($sc, $cfg, $seed);
                $m = Metrics::event($sc, $rounds);
                $rows[] = $m;
                $csv[] = array_merge(['suite' => 'quality', 'scenario' => $sc['name'], 'config' => $cfg, 'seed' => $seed], $m);
            }
            $a = fn ($k) => Stats::mean(array_map(fn ($r) => $r[$k] ?? 0, $rows));
            $mx = fn ($k) => max(array_map(fn ($r) => $r[$k] ?? 0, $rows));
            $summary[$sc['name']][$cfg] = ['arena_ms' => $a('arena_ms_total'), 'pair_ms' => $a('pairing_ms_total'),
                'repeat' => $a('arena_repeat_plays'), 'cv' => $a('machine_cv'), 'maxover' => $a('machine_max_over_mean'),
                'unused' => $a('machines_unused'), 'opp' => $a('opp_repeat_meetings'), 'labelOff' => $a('label_off_players')];
            $md[] = sprintf('| %s | %.1f | %.1f | %.1f (%.1f) | %.1f | %.3f | %.1f (%.1f) | %.1f | %.1f | %.2f | %.1f |%s %.0f | %.0f | %d |',
                $cfg, $a('opp_repeat_meetings'), $a('opp_max_meetings'), $a('three_groups'), $a('three_excess'),
                $a('three_spread'), $a('sos_spread'), $a('arena_repeat_plays'), $a('arena_repeat_excess'),
                $a('arena_max_plays'), $a('unassigned_games'), $a('machine_cv'), $a('machines_unused'),
                $hasLabels ? sprintf(' %.1f |', $a('label_off_players')) : '',
                $a('pairing_ms_total'), $a('arena_ms_total'), $mx('invalid'));
            fwrite(STDERR, sprintf("%-22s %-13s done\n", $sc['name'], $cfg));
        }
        $md[] = '';
    }

    // Quick-win summary: greedy arena vs baseline arena.
    if (in_array('baseline', $configs) && in_array('greedy_arena', $configs)) {
        $md[] = '## Quick win: BalancedGreedyArena vs BalancedArena';
        $md[] = '';
        $md[] = 'Same pairing class (BalancedGreedyPairing) in both. Arena time is the total for the event, mean over seeds.';
        $md[] = '';
        $md[] = '| Scenario | Arena ms baseline | Arena ms greedy | Speed ratio | Arena ms greedy + speed patch | Machine repeats baseline | Machine repeats greedy | Machine CV baseline | Machine CV greedy | Busiest machine / mean, baseline | Busiest / mean, greedy |';
        $md[] = '|'.str_repeat(' --- |', 11);
        foreach ($summary as $name => $c) {
            if (! isset($c['baseline'], $c['greedy_arena'])) {
                continue;
            }
            $b = $c['baseline'];
            $g = $c['greedy_arena'];
            $md[] = sprintf('| %s | %.0f | %.0f | %.2fx | %s | %.1f | %.1f | %.2f | %.2f | %.2f | %.2f |', $name,
                $b['arena_ms'], $g['arena_ms'], $g['arena_ms'] > 0 ? $b['arena_ms'] / $g['arena_ms'] : 0,
                isset($c['greedy_arena_fast']) ? sprintf('%.0f', $c['greedy_arena_fast']['arena_ms']) : '-',
                $b['repeat'], $g['repeat'], $b['cv'], $g['cv'], $b['maxover'], $g['maxover']);
        }
        $md[] = '';
        $md[] = 'Speed ratio above 1 means the greedy class is faster than the baseline. The speed patch makes the same choices as the greedy class, only faster.';
        $md[] = '';

        if (in_array('greedy_arena_spread', $configs)) {
            $md[] = '### Machine coverage: greedy vs greedy + least-used tie-breaker';
            $md[] = '';
            $md[] = '| Scenario | Unused machines baseline | Unused greedy | Unused greedy + spread | Busiest / mean baseline | Busiest / mean greedy | Busiest / mean greedy + spread | Machine repeats greedy | Machine repeats greedy + spread | Arena ms greedy + spread |';
            $md[] = '|'.str_repeat(' --- |', 10);
            foreach ($summary as $name => $c) {
                if (! isset($c['baseline'], $c['greedy_arena'], $c['greedy_arena_spread'])) {
                    continue;
                }
                [$b, $g, $sp] = [$c['baseline'], $c['greedy_arena'], $c['greedy_arena_spread']];
                $md[] = sprintf('| %s | %.1f | %.1f | %.1f | %.2f | %.2f | %.2f | %.1f | %.1f | %.0f |', $name,
                    $b['unused'], $g['unused'], $sp['unused'], $b['maxover'], $g['maxover'], $sp['maxover'],
                    $g['repeat'], $sp['repeat'], $sp['arena_ms']);
            }
            $md[] = '';
        }
    }
}

function scalingSuite(array $configs, int $seeds, array &$md, array &$csv): void
{
    $md[] = '## Scaling';
    $md[] = '';
    $md[] = sprintf('Time per round in ms (median and worst round over all rounds and %d seeds). 12 rounds; machines = 1.25 x groups per game slot ("tight") or 2.5 x ("plentiful").', $seeds);
    $md[] = '';
    $md[] = '| Players | Games/round | Machines | '.implode(' | ', array_map(fn ($c) => "$c pairing med/max | $c arena med/max", $configs)).' |';
    $md[] = '|'.str_repeat(' --- |', 3 + 2 * count($configs));
    foreach ([8, 16, 32, 64, 128, 256] as $n) {
        foreach ([1, 3] as $amount) {
            foreach (['tight' => 1.25, 'plentiful' => 2.5] as $kind => $mult) {
                $groups = (int) ceil($n / 4);
                $arenas = max($amount + 1, (int) ceil($groups * $mult * ($amount > 1 ? 1.0 : 1.0)));
                if ($amount > 1) {
                    // Groups need distinct machines per slot; MPE events with
                    // several games per round usually have more machines.
                    $arenas = max($arenas, $groups + $amount);
                }
                $sc = Scenario::synthetic("scale-$n-$amount-$kind", ['players' => $n, 'rounds' => 12, 'arenas' => $arenas, 'amount' => $amount]);
                $cells = [];
                foreach ($configs as $cfg) {
                    $p = [];
                    $a = [];
                    for ($seed = 1; $seed <= $seeds; $seed++) {
                        foreach (Simulator::run($sc, $cfg, $seed) as $r) {
                            $p[] = $r['pairingNs'] / 1e6;
                            $a[] = $r['arenaNs'] / 1e6;
                        }
                    }
                    $cells[] = sprintf('%.1f / %.1f', Stats::pct($p, 0.5), max($p));
                    $cells[] = sprintf('%.1f / %.1f', Stats::pct($a, 0.5), max($a));
                    $csv[] = ['suite' => 'scaling', 'scenario' => $sc['name'], 'config' => $cfg, 'seed' => 0,
                        'pairing_ms_med' => Stats::pct($p, 0.5), 'pairing_ms_max' => max($p),
                        'arena_ms_med' => Stats::pct($a, 0.5), 'arena_ms_max' => max($a)];
                }
                $md[] = sprintf('| %d | %d | %d (%s) | %s |', $n, $amount, $arenas, $kind, implode(' | ', $cells));
                fwrite(STDERR, "scaling $n/$amount/$kind done\n");
            }
        }
    }
    $md[] = '';
}

function leaguesSuite(array $configs, array &$md): void
{
    // 200 league nights of 12 to 30 players, 4 to 6 rounds, back to back.
    mt_srand(7);
    $leagues = [];
    for ($i = 0; $i < 200; $i++) {
        $n = mt_rand(12, 30);
        $amount = mt_rand(1, 4) === 1 ? 3 : 1;
        $arenas = max((int) ceil($n / 4) + $amount, mt_rand(6, 16));
        $leagues[] = Scenario::synthetic("league-batch-$i", ['players' => $n, 'rounds' => mt_rand(4, 6), 'arenas' => $arenas, 'amount' => $amount, 'seed' => $i]);
    }

    $md[] = '## Many small events';
    $md[] = '';
    $md[] = '200 league nights (12 to 30 players, 4 to 6 rounds, a quarter with 3 games per round) run back to back in one process. CPU is user+system time from getrusage.';
    $md[] = '';
    $md[] = '| Config | Rounds | CPU s | Rounds per CPU s | Pairing ms total | Arena ms total |';
    $md[] = '| --- | --- | --- | --- | --- | --- |';
    foreach ($configs as $cfg) {
        $ru0 = getrusage();
        $rounds = 0;
        $p = 0;
        $a = 0;
        foreach ($leagues as $i => $sc) {
            foreach (Simulator::run($sc, $cfg, $i + 1) as $r) {
                $rounds++;
                $p += $r['pairingNs'] / 1e6;
                $a += $r['arenaNs'] / 1e6;
            }
        }
        $ru1 = getrusage();
        $cpu = ($ru1['ru_utime.tv_sec'] - $ru0['ru_utime.tv_sec']) + ($ru1['ru_utime.tv_usec'] - $ru0['ru_utime.tv_usec']) / 1e6
            + ($ru1['ru_stime.tv_sec'] - $ru0['ru_stime.tv_sec']) + ($ru1['ru_stime.tv_usec'] - $ru0['ru_stime.tv_usec']) / 1e6;
        $md[] = sprintf('| %s | %d | %.2f | %.0f | %.0f | %.0f |', $cfg, $rounds, $cpu, $rounds / max($cpu, 1e-9), $p, $a);
        fwrite(STDERR, "leagues $cfg done\n");
    }
    $md[] = '';
}

function cpuModel(): string
{
    $info = @file_get_contents('/proc/cpuinfo');
    if ($info && preg_match('/model name\s*:\s*(.+)/', $info, $m)) {
        return trim($m[1]);
    }

    return php_uname('m');
}
