<?php

namespace haugstrup\TournamentUtils;

require_once __DIR__.'/BalancedGreedyArenaSpread.php';
require_once __DIR__.'/../../src/LabelPlanner.php';
require_once __DIR__.'/../../src/LabelBanksArena.php';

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
/** Bench scenarios give each machine one label, its grouping. */
class Labels
{
    public static function first(array $arena_labels, $arena)
    {
        $ls = $arena_labels[$arena] ?? null;

        return is_array($ls) ? ($ls[0] ?? null) : $ls;
    }

    /** Every machine's first label, sorted: the grouping labels of a bench scenario. */
    public static function groupings(array $arena_labels): array
    {
        $all = [];
        foreach ($arena_labels as $a => $_) {
            $l = self::first($arena_labels, $a);
            if ($l !== null) {
                $all[$l] = true;
            }
        }
        $all = array_keys($all);
        sort($all);

        return $all;
    }
}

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
            $byLabel[Labels::first($this->arena_labels, $a)][] = $a;
        }
        $labels = array_keys($byLabel);
        sort($labels);
        $all = [];
        foreach ($this->arena_labels as $a => $_) {
            $all[Labels::first($this->arena_labels, $a)] = true;
        }
        $players = [];
        foreach ($this->groups as $g) {
            foreach ($g as $p) {
                $players[] = $p;
            }
        }
        $counts = (new LabelPlanner($players, $this->arena_plays, $this->arena_labels, $this->available_arenas, Labels::groupings($this->arena_labels)))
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
