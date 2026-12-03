<?php

require_once __DIR__.'/../../src/Base.php';
require_once __DIR__.'/../../src/RandomOptimizer.php';
require_once __DIR__.'/../../src/BalancedPairing.php';
require_once __DIR__.'/../../src/BalancedGreedyPairing.php';
require_once __DIR__.'/../../src/BalancedGreedyPairingFair.php';
require_once __DIR__.'/../../src/BalancedArena.php';
require_once __DIR__.'/../../src/BalancedGreedyArena.php';
require_once __DIR__.'/../../src/BalancedGreedyArenaFair.php';
require_once __DIR__.'/BalancedGreedyArenaFast.php';
require_once __DIR__.'/BalancedGreedyArenaSpread.php';
require_once __DIR__.'/../../src/LabelPlanner.php';
require_once __DIR__.'/../../src/LabelPlannedPairing.php';
require_once __DIR__.'/../../src/LabelPlannedArena.php';
require_once __DIR__.'/LabelArenas.php';

use haugstrup\TournamentUtils\BalancedArena;
use haugstrup\TournamentUtils\BalancedGreedyArena;
use haugstrup\TournamentUtils\BalancedGreedyArenaFair;
use haugstrup\TournamentUtils\BalancedGreedyArenaFast;
use haugstrup\TournamentUtils\BalancedGreedyArenaSpread;
use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\BalancedGreedyPairingFair;
use haugstrup\TournamentUtils\BalancedPairing;
use haugstrup\TournamentUtils\LabelBalancedArena;
use haugstrup\TournamentUtils\LabelBanksArena;
use haugstrup\TournamentUtils\LabelPlannedArena;
use haugstrup\TournamentUtils\LabelPlannedPairing;
use haugstrup\TournamentUtils\LabelPlanner;
use haugstrup\TournamentUtils\Labels;

/**
 * Algorithm configurations: one pairing step and one arena step, called the
 * way MPE calls them (pairing first, then arenas for the chosen groups).
 */
class Configs
{
    public const ALL = [
        // What MPE's "Balanced" settings do today (confirmed by replaying real events).
        'baseline' => ['BalancedGreedyPairing', 'BalancedArena'],
        // The quick win: same pairing, greedy arena class.
        'greedy_arena' => ['BalancedGreedyPairing', 'BalancedGreedyArena'],
        // The quick win plus a speed-only patch (same choices, see bench/lib/BalancedGreedyArenaFast.php).
        'greedy_arena_fast' => ['BalancedGreedyPairing', 'BalancedGreedyArenaFast'],
        // Greedy + speed patch + prefer the least-used machine among equal-cost ones.
        'greedy_arena_spread' => ['BalancedGreedyPairing', 'BalancedGreedyArenaSpread'],
        // Fair 3-player groups (src/BalancedGreedyPairingFair.php), baseline arenas.
        'fair3' => ['BalancedGreedyPairingFair', 'BalancedArena'],
        // Same, but short spots go by short groups per round played (passed explicitly; fair3 infers them).
        'fair3_rate' => ['BalancedGreedyPairingFairRate', 'BalancedArena'],
        // Relaxed: a player may fall 2 behind (never 3) when the cost prefers it.
        'fair3_gap2' => ['BalancedGreedyPairingFairGap2', 'BalancedArena'],
        'mix' => ['BalancedGreedyPairingMix', 'BalancedArena'],
        // The upstream proposal (docs/upstream-proposal.md): the two new
        // classes with only the inputs MPE passes today. In Label banks
        // scenarios the arena class also gets the labels and slot order.
        'proposed' => ['BalancedGreedyPairingFair', 'BalancedGreedyArenaFair'],
        // Same, with this event's standings passed to the pairing class (skill mix).
        'proposed_mix' => ['BalancedGreedyPairingMix', 'BalancedGreedyArenaFair'],
        // The older random-restart pairing, for reference.
        'legacy' => ['BalancedPairing', 'BalancedArena'],
        // Floor: random groups and random machines.
        'random' => ['RandomPairing', 'RandomArena'],
        // Label-aware (IFPA rule). In Label banks scenarios: stagger the
        // label order per group so scarce labels need no machine sharing.
        'label_banks_staggered' => ['BalancedGreedyPairing', 'LabelBanksArenaStagger'],
        // Label banks keeping one label per game slot for every group (what
        // the director picked for each game), sharing short labels in fixed lanes.
        'label_banks_lanes' => ['BalancedGreedyPairing', 'LabelBanksArena'],
        // Single-game rounds: the arena step picks each group's label from
        // its members' needs (pairing ignores labels).
        'label_rounds_arena' => ['BalancedGreedyPairing', 'LabelBalancedArena'],
        // Single-game rounds: plan each player's label first, pair within
        // each label, then pick machines within the label.
        'label_rounds_planned' => ['LabelPlanner', 'BalancedGreedyArenaSpread'],
        'label_rounds_mixed' => ['LabelPlannerMixed', 'BalancedGreedyArenaSpread'],
        // The label planner proposal (docs/upstream-proposal-label-planner.md)
        // on its own: planner with opponent mixing and 3-player balance, then the classes MPE's
        // "Balanced" settings use today (BalancedGreedyPairing, BalancedArena)
        // once per label.
        'label_rounds_planner_only' => ['LabelPlannerProposal', 'BalancedArena'],
        // Same, but rounds of several games keep one game order for every
        // group (LabelPlannedArena::$stagger off).
        'label_rounds_planner_same_order' => ['LabelPlannerProposal', 'BalancedArenaSameOrder'],
        // Both proposals: planner with opponent mixing and 3-player balance, then
        // BalancedGreedyPairingFair and BalancedGreedyArenaFair per label.
        'label_rounds_both' => ['LabelPlannerFair', 'BalancedGreedyArenaFair'],
    ];

    /**
     * $roundsPlayed and $standings (simulated points per round played) are
     * in-event information only. The hidden skill used for scoring is never
     * passed to a pairing class.
     */
    public static function pairing(string $name, array $list, array $opp, int $groupSize, array $three, array $roundsPlayed = [], array $standings = []): array
    {
        switch ($name) {
            case 'BalancedGreedyPairingMix':
                return (new BalancedGreedyPairingFair($list, $opp, $groupSize, $three, $roundsPlayed, $standings))->build()['groups'];
            case 'BalancedGreedyPairingFairRate':
                return (new BalancedGreedyPairingFair($list, $opp, $groupSize, $three, $roundsPlayed))->build()['groups'];
            case 'BalancedGreedyPairingFairGap2':
                $c = new BalancedGreedyPairingFair($list, $opp, $groupSize, $three);
                $c->max_spread = 2;

                return $c->build()['groups'];
            case 'BalancedGreedyPairing':
                return (new BalancedGreedyPairing($list, $opp, $groupSize, $three))->build()['groups'];
            case 'BalancedGreedyPairingFair':
                return (new BalancedGreedyPairingFair($list, $opp, $groupSize, $three))->build()['groups'];
            case 'BalancedPairing':
                return (new BalancedPairing($list, $opp, $groupSize, $three))->build()['groups'];
            case 'RandomPairing':
                return RandomAdapters::pairing($list, $groupSize);
        }
        throw new InvalidArgumentException("Unknown pairing $name");
    }

    /** Returns [groupIndex => [arenaId|null, ...]] with $amount entries per group. */
    public static function arenas(string $name, array $groups, array $available, int $amount, array $plays): array
    {
        switch ($name) {
            case 'BalancedArena':
                return (new BalancedArena($groups, $available, $amount, $plays))->build()['groups'];
            case 'BalancedGreedyArena':
                return (new BalancedGreedyArena($groups, $available, $amount, $plays))->build()['groups'];
            case 'BalancedGreedyArenaFast':
                return (new BalancedGreedyArenaFast($groups, $available, $amount, $plays))->build()['groups'];
            case 'BalancedGreedyArenaFair':
                return (new BalancedGreedyArenaFair($groups, $available, $amount, $plays))->build()['groups'];
            case 'BalancedGreedyArenaSpread':
                return (new BalancedGreedyArenaSpread($groups, $available, $amount, $plays))->build()['groups'];
            case 'RandomArena':
                return RandomAdapters::arenas($groups, $available, $amount);
        }
        throw new InvalidArgumentException("Unknown arena class $name");
    }
}

class RandomAdapters
{
    /** Random groups with the same sizes the balanced classes use. */
    public static function pairing(array $list, int $groupSize): array
    {
        $ids = array_values($list);
        shuffle($ids);
        $sizes = Sizes::split(count($ids), $groupSize);
        $groups = [];
        foreach ($sizes as $s) {
            $groups[] = array_splice($ids, 0, $s);
        }

        return $groups;
    }

    public static function arenas(array $groups, array $available, int $amount): array
    {
        $out = [];
        $perSlot = [];
        for ($i = 0; $i < $amount; $i++) {
            $perSlot[$i] = $available;
            shuffle($perSlot[$i]);
        }
        foreach ($groups as $gi => $g) {
            $mine = [];
            for ($i = 0; $i < $amount; $i++) {
                $pick = null;
                foreach ($perSlot[$i] as $k => $a) {
                    if (! in_array($a, $mine, true)) {
                        $pick = $a;
                        unset($perSlot[$i][$k]);
                        break;
                    }
                }
                $mine[] = $pick;
            }
            $out[$gi] = $mine;
        }

        return $out;
    }
}

class Results
{
    /** Noise in skill-percentile units. With 0.35 a player 0.5 above another wins a head-to-head game about 84% of the time. */
    public const NOISE = 0.35;

    /** Points by finishing place, by group size (group play 7/5/3/1, 7/4/1). */
    public const POINTS = [1 => [1], 2 => [1, 0], 3 => [7, 4, 1], 4 => [7, 5, 3, 1]];

    public static function game(array $group, array $ratings): array
    {
        $perf = [];
        foreach ($group as $p) {
            $perf[$p] = ($ratings[$p] ?? 0.5) + self::NOISE * self::gauss();
        }
        arsort($perf);
        $out = [];
        $i = 0;
        foreach ($perf as $p => $_) {
            $out[$p] = self::POINTS[count($group)][$i++] ?? 0;
        }

        return $out;
    }

    private static function gauss(): float
    {
        $u = max(1e-12, mt_rand() / mt_getrandmax());
        $v = mt_rand() / mt_getrandmax();

        return sqrt(-2 * log($u)) * cos(2 * M_PI * $v);
    }
}

class Sizes
{
    /** Group sizes for n players with the fewest short groups. */
    public static function split(int $n, int $groupSize): array
    {
        if ($groupSize === 2) {
            return $n % 2 ? array_merge([1], array_fill(0, intdiv($n, 2), 2)) : array_fill(0, intdiv($n, 2), 2);
        }
        $special = [5 => [2, 3], 6 => [3, 3], 7 => [3, 4], 9 => [3, 3, 3], 10 => [3, 3, 4], 11 => [3, 4, 4]];
        if (isset($special[$n])) {
            return $special[$n];
        }
        if ($n < 4) {
            return [$n];
        }
        $short = $n % 4 === 0 ? 0 : 4 - $n % 4;
        $groups = (int) ceil($n / 4);

        return array_merge(array_fill(0, $short, 3), array_fill(0, $groups - $short, 4));
    }

    /** Fewest groups of fewer than 4 a round of n players can have. */
    public static function minShort(int $n): int
    {
        return count(array_filter(self::split($n, 4), fn ($s) => $s < 4));
    }
}

/**
 * Plays a scenario round by round with one configuration, feeding each
 * round's result back into the history the way MPE does (opponents counted
 * once per game played together, 3-player groups per round, machine plays
 * per game).
 */
class Simulator
{
    public static function run(array $scenario, string $config, int $seed): array
    {
        [$pairingCls, $arenaCls] = Configs::ALL[$config];

        $gs = $scenario['groupSize'];
        $opp = [];
        $three = [];
        $plays = [];
        $rounds = [];
        $roundsPlayed = [];
        $points = [];

        foreach ($scenario['rounds'] as $ri => $r) {
            $list = [];
            foreach ($r['players'] as $p) {
                $list[$p] = $p;
            }
            $amount = $r['amount'];

            // Separate random streams for the two steps, so configurations
            // that share a pairing class get identical groups and differ
            // only in the arena step.
            mt_srand($seed * 1000003 + $ri * 2);
            $t0 = hrtime(true);
            $standings = [];
            foreach ($points as $p => $pts) {
                $standings[$p] = $pts / max(1, $roundsPlayed[$p] ?? 1);
            }
            $groups = str_starts_with($pairingCls, 'LabelPlanner') ? [] : Configs::pairing($pairingCls, $list, $opp, $gs, $three, $roundsPlayed, $standings);
            $t1 = hrtime(true);
            $groups = array_values($groups);
            mt_srand($seed * 1000003 + $ri * 2 + 1);
            $t1b = hrtime(true);

            $buckets = null;
            $queued = [];   // [groupIndex][slot] => label of a game that waits for a machine
            $sharing = false; // Label banks as MPE runs it: groups may share a machine in a slot
            if (in_array($pairingCls, ['LabelPlannerProposal', 'LabelPlannerFair'], true)) {
                // The label planner proposal as MPE would call it: one
                // pairing call and one arena call per round.
                mt_srand($seed * 1000003 + $ri * 2);
                $t0 = hrtime(true);
                $lpp = new LabelPlannedPairing($list, $opp, $gs, $three, $plays, $scenario['arenaLabels'], $r['arenas'],
                    Labels::groupings($scenario['arenaLabels']), $scenario['groupingWeights'] ?? [], $amount);
                $lpp->pairing_class = $pairingCls === 'LabelPlannerFair' ? BalancedGreedyPairingFair::class : BalancedGreedyPairing::class;
                $res = $lpp->build();
                $groups = array_map('array_values', $res['groups']);
                $buckets = array_fill_keys(array_unique($res['labels']), true);
                $t1 = hrtime(true);
                mt_srand($seed * 1000003 + $ri * 2 + 1);
                $t1b = hrtime(true);
                $lpa = new LabelPlannedArena($groups, $r['arenas'], $amount, $plays, $scenario['arenaLabels'],
                    Labels::groupings($scenario['arenaLabels']), $res['labels'], $scenario['groupingWeights'] ?? []);
                $lpa->arena_class = $arenaCls === 'BalancedGreedyArenaFair' ? BalancedGreedyArenaFair::class : BalancedArena::class;
                $lpa->stagger = $arenaCls !== 'BalancedArenaSameOrder';
                $built = $lpa->build();
                $assigned = $built['groups'];
                foreach ($assigned as $gi => $a) {
                    foreach ($a as $slot => $arena) {
                        if ($arena === null) {
                            $queued[$gi][$slot] = $amount > 1 ? $built['labels'][$gi][$slot] : $res['labels'][$gi];
                        }
                    }
                }
                if ($amount > 1) {
                    $sharing = true;
                }
            } elseif (str_starts_with($pairingCls, 'LabelPlanner')) {
                // Plan labels, then pair within each label (timed as pairing).
                mt_srand($seed * 1000003 + $ri * 2);
                $t0 = hrtime(true);
                $planner = new LabelPlanner($r['players'], $plays, $scenario['arenaLabels'], $r['arenas'],
                    Labels::groupings($scenario['arenaLabels']), $pairingCls === 'LabelPlanner' ? [] : $opp,
                    in_array($pairingCls, ['LabelPlannerProposal', 'LabelPlannerFair'], true) ? $three : [],
                    $scenario['groupingWeights'] ?? []);
                $buckets = $planner->plan();
                $groups = [];
                $groupLabel = [];
                foreach ($buckets as $label => $ps) {
                    $l2 = [];
                    foreach ($ps as $p) {
                        $l2[$p] = $p;
                    }
                    $bucketPairing = $pairingCls === 'LabelPlannerFair' ? 'BalancedGreedyPairingFair' : 'BalancedGreedyPairing';
                    foreach (Configs::pairing($bucketPairing, $l2, $opp, $gs, $three) as $g) {
                        $groups[] = array_values($g);
                        $groupLabel[] = $label;
                    }
                }
                $t1 = hrtime(true);
                mt_srand($seed * 1000003 + $ri * 2 + 1);
                $t1b = hrtime(true);
                $assigned = array_fill(0, count($groups), [null]);
                foreach ($buckets as $label => $_) {
                    $sub = [];
                    foreach ($groups as $gi => $g) {
                        if ($groupLabel[$gi] === $label) {
                            $sub[$gi] = $g;
                        }
                    }
                    $avail = array_values(array_filter($r['arenas'],
                        fn ($a) => Labels::first($scenario['arenaLabels'], $a) === $label));
                    $res = Configs::arenas($arenaCls, $sub, $avail, 1, $plays);
                    foreach ($sub as $gi => $_g) {
                        $assigned[$gi] = [$res[$gi][0] ?? null];
                        if ($assigned[$gi][0] === null) {
                            $queued[$gi][0] = $label;
                        }
                    }
                }
            } elseif ($arenaCls === 'BalancedGreedyArenaFair' && $scenario['labelMode'] === 'slots') {
                $assigned = (new BalancedGreedyArenaFair($groups, $r['arenas'], 1, $plays, $scenario['arenaLabels'], $scenario['slotLabels']))->build()['groups'];
                $sharing = true;
            } elseif (str_starts_with($arenaCls, 'LabelBanksArena') && $scenario['labelMode'] === 'slots') {
                $lba = new LabelBanksArena($groups, $r['arenas'], $plays, $scenario['arenaLabels'], $scenario['slotLabels']);
                $lba->arena_class = BalancedGreedyArenaSpread::class;
                $lba->mode = $arenaCls === 'LabelBanksArenaStagger' ? 'stagger' : 'lanes';
                $assigned = $lba->build()['groups'];
                $sharing = true;
            } elseif ($arenaCls === 'LabelBalancedArena' || str_starts_with($arenaCls, 'LabelBanksArena')) {
                $assigned = (new LabelBalancedArena($groups, $r['arenas'], $plays, $scenario['arenaLabels']))->build()['groups'];
            } elseif ($scenario['labelMode'] === 'slots') {
                // Label banks: run the arena step once per game slot, limited
                // to that slot's label.
                $assigned = array_fill(0, count($groups), []);
                foreach ($scenario['slotLabels'] as $slot => $label) {
                    $avail = array_values(array_filter($r['arenas'],
                        fn ($a) => in_array($label, $scenario['arenaLabels'][$a] ?? [], true)));
                    $res = Configs::arenas($arenaCls, $groups, $avail, 1, $plays);
                    $load = [];
                    foreach ($groups as $gi => $_) {
                        $assigned[$gi][$slot] = $res[$gi][0] ?? null;
                        if ($assigned[$gi][$slot] !== null) {
                            $load[$assigned[$gi][$slot]] = 1;
                        }
                    }
                    // MPE's Label banks gives a group without a free machine
                    // one that another group already has in this slot, and
                    // the groups queue (seen in test event 287030). Share the
                    // least-loaded machine of the label.
                    foreach ($groups as $gi => $_) {
                        if ($assigned[$gi][$slot] === null && $avail) {
                            $best = null;
                            foreach ($avail as $a) {
                                if ($best === null || ($load[$a] ?? 0) < ($load[$best] ?? 0)) {
                                    $best = $a;
                                }
                            }
                            $assigned[$gi][$slot] = $best;
                            $load[$best] = ($load[$best] ?? 0) + 1;
                            $sharing = true;
                        }
                    }
                }
            } else {
                $assigned = Configs::arenas($arenaCls, $groups, $r['arenas'], $amount, $plays);
            }
            $t2 = hrtime(true);

            $round = [
                'groups' => $groups,
                'arenas' => $assigned,
                'queued' => $queued,
                'sharing' => $sharing,
                'players' => $r['players'],
                'available' => $r['arenas'],
                'amount' => $amount,
                'pairingNs' => $t1 - $t0,
                'arenaNs' => $t2 - $t1b,
                'pairingInputs' => count($opp),
            ];
            $rounds[] = $round;

            // A queued game is played later in the round on the first
            // machine of its label to free up, and MPE records it like any
            // other game. Model that as the label's least-used machine this
            // round, so the next round's history includes it.
            $roundUse = [];
            foreach ($assigned as $list) {
                foreach ($list as $a) {
                    if ($a !== null) {
                        $roundUse[$a] = ($roundUse[$a] ?? 0) + 1;
                    }
                }
            }
            $queuedOn = [];
            foreach ($queued as $gi => $slots) {
                foreach ($slots as $slot => $label) {
                    $best = null;
                    foreach ($r['arenas'] as $a) {
                        if (Labels::first($scenario['arenaLabels'], $a) === $label
                            && ($best === null || ($roundUse[$a] ?? 0) < ($roundUse[$best] ?? 0))) {
                            $best = $a;
                        }
                    }
                    if ($best !== null) {
                        $roundUse[$best] = ($roundUse[$best] ?? 0) + 1;
                        $queuedOn[$gi][] = $best;
                    }
                }
            }

            foreach ($r['players'] as $p) {
                $roundsPlayed[$p] = ($roundsPlayed[$p] ?? 0) + 1;
            }
            // Simulated results, from a third random stream: each game ranks
            // the group by hidden skill plus noise and awards points.
            mt_srand($seed * 1000003 + $ri * 2 + 500000);
            foreach ($groups as $gi => $g) {
                $games = max(1, count($assigned[$gi] ?? []));
                foreach ($g as $p) {
                    $points[$p] = $points[$p] ?? 0;
                }
                for ($k = 0; $k < $games; $k++) {
                    foreach (Results::game($g, $scenario['ratings']) as $p => $pts) {
                        $points[$p] += $pts / $games;
                    }
                }
            }

            foreach ($groups as $gi => $g) {
                $games = max(1, count($assigned[$gi] ?? []));
                foreach ($g as $p) {
                    foreach ($g as $q) {
                        if ($p !== $q) {
                            for ($k = 0; $k < $games; $k++) {
                                $opp[$p][] = $q;
                            }
                        }
                    }
                    if ($gs === 4 && count($g) < 4) {
                        $three[$p] = ($three[$p] ?? 0) + 1;
                    }
                    foreach (array_merge($assigned[$gi] ?? [], $queuedOn[$gi] ?? []) as $a) {
                        if ($a !== null) {
                            $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
                        }
                    }
                }
            }
        }

        return $rounds;
    }
}
