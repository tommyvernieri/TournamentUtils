<?php

namespace haugstrup\TournamentUtils;

require_once __DIR__.'/BalancedGreedyArenaSpread.php';
require_once __DIR__.'/LabelPlanner.php';

/**
 * Label banks (one game per label each round), done without sharing
 * machines: when a label has fewer machines than groups, groups start on
 * different labels. Group k plays the label order rotated by its shift, so
 * in each game slot every label serves about groups / labels groups instead
 * of all of them. Every player still plays one game per label each round,
 * so the IFPA rule holds by construction. Machines within a label are
 * picked with the greedy arena class plus the least-used tie-breaker.
 *
 * If every label has a machine for every group, it keeps the TD's order
 * for everyone (no stagger), which is what MPE does today.
 */
class LabelBanksArena
{
    public $groups;

    public $available_arenas;

    public $arena_plays;

    public $arena_labels;

    public $slot_labels;

    public $staggered = false;

    // [group][slot] => label the group plays in that slot (also for games
    // left waiting for a machine).
    public $planned = [];

    public function __construct($groups, $available_arenas, $arena_plays, $arena_labels, $slot_labels)
    {
        $this->groups = $groups;
        $this->available_arenas = array_values($available_arenas);
        $this->arena_plays = $arena_plays;
        $this->arena_labels = $arena_labels;
        $this->slot_labels = array_values($slot_labels);
    }

    public function build(): array
    {
        $L = count($this->slot_labels);
        $byLabel = [];
        foreach ($this->available_arenas as $a) {
            $byLabel[LabelPlanner::labelOf($this->arena_labels, $a)][] = $a;
        }
        $keys = array_keys($this->groups);
        $G = count($keys);
        $minCap = PHP_INT_MAX;
        foreach ($this->slot_labels as $l) {
            $minCap = min($minCap, count($byLabel[$l] ?? []));
        }

        // Shift per group: none if every label can hold every group,
        // otherwise spread groups evenly over the L rotations.
        $shift = array_fill_keys($keys, 0);
        $this->staggered = $minCap < $G;
        if ($this->staggered) {
            $shuffled = $keys;
            shuffle($shuffled);
            foreach ($shuffled as $i => $g) {
                $shift[$g] = $i % $L;
            }
        }

        $out = array_fill_keys($keys, array_fill(0, $L, null));
        $plays = $this->arena_plays;
        for ($slot = 0; $slot < $L; $slot++) {
            // Groups per label in this slot.
            $sub = [];
            foreach ($keys as $g) {
                $label = $this->slot_labels[($slot + $shift[$g]) % $L];
                $sub[$label][$g] = $this->groups[$g];
                $this->planned[$g][$slot] = $label;
            }
            foreach ($sub as $label => $gs) {
                $res = (new BalancedGreedyArenaSpread($gs, $byLabel[$label] ?? [], 1, $plays))->build()['groups'];
                foreach ($gs as $g => $members) {
                    $a = $res[$g][0] ?? null;
                    $out[$g][$slot] = $a;
                    if ($a !== null) {
                        // Later slots see this round's earlier games.
                        foreach ($members as $p) {
                            $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
                        }
                    }
                }
            }
        }
        ksort($out);

        return ['groups' => $out];
    }
}

/**
 * Arena step only, for single-game rounds with labels and any pairing
 * class: choose each group's label from what its members need (labels they
 * have played least), within each label's machine count, then pick the
 * machine with the greedy arena class plus the least-used tie-breaker.
 *
 * It can't guarantee the IFPA rule, because the groups were made without
 * looking at labels: when members of one group need different labels, one
 * of them gets ahead. It shows how far the arena step alone can go.
 */
class LabelBalancedArena
{
    public $groups;

    public $available_arenas;

    public $arena_plays;

    public $arena_labels;

    public function __construct($groups, $available_arenas, $arena_plays, $arena_labels)
    {
        $this->groups = $groups;
        $this->available_arenas = array_values($available_arenas);
        $this->arena_plays = $arena_plays;
        $this->arena_labels = $arena_labels;
    }

    public function build(): array
    {
        $byLabel = [];
        foreach ($this->available_arenas as $a) {
            $byLabel[LabelPlanner::labelOf($this->arena_labels, $a)][] = $a;
        }
        $labels = array_keys($byLabel);
        sort($labels);
        $all = [];
        foreach ($this->arena_labels as $a => $_) {
            $all[LabelPlanner::labelOf($this->arena_labels, $a)] = true;
        }
        $players = [];
        foreach ($this->groups as $g) {
            foreach ($g as $p) {
                $players[] = $p;
            }
        }
        $counts = (new LabelPlanner($players, $this->arena_plays, $this->arena_labels, $this->available_arenas))
            ->labelCounts(array_keys($all));

        // Cost of label l for a group: how far ahead on l its members would be.
        $cost = [];
        foreach ($this->groups as $gi => $g) {
            foreach ($labels as $l) {
                $c = 0;
                foreach ($g as $p) {
                    $d = $counts[$p][$l] - min($counts[$p]);
                    $c += $d * $d * 10 + $d;
                }
                $cost[$gi][$l] = $c;
            }
        }

        // Greedy by regret (groups with the most to lose pick first), within capacity.
        $room = array_map('count', $byLabel);
        $order = array_keys($this->groups);
        shuffle($order);
        usort($order, function ($a, $b) use ($cost) {
            $ra = $cost[$a];
            sort($ra);
            $rb = $cost[$b];
            sort($rb);

            return (($rb[1] ?? 0) - $rb[0]) <=> (($ra[1] ?? 0) - $ra[0]);
        });
        $choice = [];
        foreach ($order as $gi) {
            $best = null;
            $ls = $labels;
            shuffle($ls);
            foreach ($ls as $l) {
                if ($room[$l] > 0 && ($best === null || $cost[$gi][$l] < $cost[$gi][$best])) {
                    $best = $l;
                }
            }
            $choice[$gi] = $best;
            if ($best !== null) {
                $room[$best]--;
            }
        }

        $out = [];
        $sub = [];
        foreach ($choice as $gi => $l) {
            $out[$gi] = [null];
            if ($l !== null) {
                $sub[$l][$gi] = $this->groups[$gi];
            }
        }
        foreach ($sub as $l => $gs) {
            $res = (new BalancedGreedyArenaSpread($gs, $byLabel[$l], 1, $this->arena_plays))->build()['groups'];
            foreach ($gs as $gi => $_) {
                $out[$gi] = [$res[$gi][0] ?? null];
            }
        }
        ksort($out);

        return ['groups' => $out];
    }
}
