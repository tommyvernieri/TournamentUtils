<?php

namespace haugstrup\TournamentUtils;

require_once 'BalancedGreedyArena.php';

/**
 * Arena assignment for "Label banks": every group plays one game on each
 * arena label per round (for example game 1 on a NEW machine, game 2 on MID,
 * game 3 on OLD), so every player plays the same number of games per label,
 * as the IFPA machine-grouping rule requires.
 *
 * Every group plays the labels in the director's order, so in each game
 * slot all groups are on the same label. When a label has fewer machines
 * than there are groups, groups have to share its machines. They share in
 * fixed lanes: the groups that share a NEW machine in game 1 also share a
 * MID machine in game 2 and an OLD machine in game 3, so they move through
 * the bank one behind the other. Today's Label banks shares machines
 * without that alignment, so groups queue again at every game.
 *
 * Machines are picked by BalancedGreedyArena (or the class named in
 * $arena_class) given everyone's machine history, with this round's earlier
 * game slots added to it. A lane's machine is picked for all of the lane's
 * players together, and lanes are spread evenly over the label's machines.
 *
 * Optional 'stagger' mode: when a label is short of machines, groups start
 * on different labels (one share plays NEW, MID, OLD, the next MID, OLD,
 * NEW, the next OLD, NEW, MID), so each label serves about groups / labels
 * groups per slot and nobody shares. That needs a round view that can show
 * a different label per group in the same game slot, which MPE's can't.
 *
 *   $builder = new LabelBanksArena($groups, $available_arenas, $arena_plays, $arena_labels, ['NEW', 'MID', 'OLD']);
 *   $result = $builder->build();
 *   // $result['groups'][$group_index] = [arena for game 1, arena for game 2, ...]
 *   // $result['labels'][$group_index] = [label for game 1, label for game 2, ...]
 */
class LabelBanksArena
{
    // The groups to assign arenas to. Each group is an array of player ids.
    public $groups = [];

    // Array of arena ids that can be assigned.
    public $available_arenas = [];

    // Number of times each player has played each arena previously.
    public $arena_plays = [];

    // Labels of each arena: [arena_id => label] or [arena_id => [label, ...]].
    // An arena counts for every slot label it carries, in any position.
    public $arena_labels = [];

    // The director's label order, one label per game in the round.
    public $slot_labels = [];

    // Class used to pick machines within a label. Must take
    // ($groups, $available_arenas, $amount, $arena_plays) and return
    // ['groups' => [group_index => [arena]]] from build().
    public $arena_class = BalancedGreedyArena::class;

    // 'lanes' (default): every group plays the labels in the director's
    // order, so every game slot has one label for all groups, as MPE's round
    // view requires. When a label has fewer machines than groups, groups
    // share its machines in fixed lanes.
    // 'stagger': when a label has fewer machines than groups, groups start
    // on different labels (rotated orders), so no machine is shared in a
    // slot. Needs a round view that can show a different label per group in
    // the same game slot.
    public $mode = 'lanes';

    // Set by build(): whether group orders were rotated.
    public $staggered = false;

    public function __construct($groups, $available_arenas, $arena_plays, $arena_labels, $slot_labels)
    {
        $this->groups = $groups;
        $this->available_arenas = array_values($available_arenas);
        $this->arena_plays = $arena_plays;
        $this->arena_labels = $arena_labels;
        $this->slot_labels = array_values($slot_labels);
    }

    /** All labels of an arena, trimmed, without duplicates. */
    public static function labelsOf($arena_labels, $arena)
    {
        $l = $arena_labels[$arena] ?? [];
        $l = is_array($l) ? $l : [$l];

        return array_values(array_unique(array_map(fn ($x) => trim((string) $x), $l)));
    }

    public function build()
    {
        $label_count = count($this->slot_labels);
        // A machine counts for a slot's label when it carries that label in
        // any position. Directors also use labels for notes ("EB Off") and
        // locations ("Row 2"), and a machine labelled "R1 Old, Old, R1"
        // shows "R1 Old" first but belongs to the "Old" grouping. Only the
        // labels named in $slot_labels decide where groups play; every other
        // label is ignored.
        $by_label = [];
        foreach (array_unique($this->slot_labels) as $label) {
            $by_label[$label] = [];
        }
        foreach ($this->available_arenas as $arena) {
            foreach (self::labelsOf($this->arena_labels, $arena) as $label) {
                if (isset($by_label[$label])) {
                    $by_label[$label][] = $arena;
                }
            }
        }
        $keys = array_keys($this->groups);

        $min_capacity = PHP_INT_MAX;
        foreach ($this->slot_labels as $label) {
            $min_capacity = min($min_capacity, count($by_label[$label] ?? []));
        }

        // Rotation per group (stagger mode only): none when every label can
        // hold every group, otherwise an even split over the rotations.
        $order = $keys;
        shuffle($order);
        $position = array_flip($order);
        $shift = array_fill_keys($keys, 0);
        $this->staggered = $this->mode === 'stagger' && $label_count > 1 && $min_capacity < count($keys);
        if ($this->staggered) {
            foreach ($order as $i => $group_index) {
                $shift[$group_index] = $i % $label_count;
            }
        }

        $arenas = [];
        $labels = [];
        foreach ($keys as $group_index) {
            $arenas[$group_index] = array_fill(0, $label_count, null);
            $labels[$group_index] = [];
            for ($slot = 0; $slot < $label_count; $slot++) {
                $labels[$group_index][$slot] = $this->slot_labels[($slot + $shift[$group_index]) % $label_count];
            }
        }

        $plays = $this->arena_plays;
        $class = $this->arena_class;
        for ($slot = 0; $slot < $label_count; $slot++) {
            $by_slot_label = [];
            foreach ($keys as $group_index) {
                $by_slot_label[$labels[$group_index][$slot]][$group_index] = $this->groups[$group_index];
            }

            foreach ($by_slot_label as $label => $groups) {
                $label = (string) $label;
                $machines = $by_label[$label] ?? [];
                if (! $machines) {
                    continue;
                }

                if (count($machines) >= count($groups)) {
                    // A machine for every group.
                    $result = (new $class($groups, $machines, 1, $plays))->build()['groups'];
                    foreach ($groups as $group_index => $_) {
                        $arenas[$group_index][$slot] = $result[$group_index][0] ?? null;
                    }
                } else {
                    // Fewer machines than groups: groups share machines in
                    // fixed lanes. The group at position i (in one random
                    // order kept for the whole round) is in lane i mod k for
                    // every label with k machines, so groups that share a
                    // machine in one game share one in the next game too and
                    // move through the bank one behind the other, instead of
                    // queuing again at every game. Each lane's machine is
                    // picked for all of its players together.
                    $k = count($machines);
                    $lanes = [];
                    $lane_of = [];
                    $in_order = array_keys($groups);
                    usort($in_order, fn ($x, $y) => $position[$x] <=> $position[$y]);
                    $rank = array_flip($in_order);
                    foreach ($groups as $group_index => $players) {
                        $lane = $rank[$group_index] % $k;
                        $lane_of[$group_index] = $lane;
                        foreach ($players as $player_id) {
                            $lanes[$lane][] = $player_id;
                        }
                    }
                    $result = (new $class($lanes, $machines, 1, $plays))->build()['groups'];
                    foreach ($groups as $group_index => $_) {
                        $arenas[$group_index][$slot] = $result[$lane_of[$group_index]][0] ?? $machines[0];
                    }
                }

                // Later slots see this slot's games in the history.
                foreach ($groups as $group_index => $players) {
                    $arena = $arenas[$group_index][$slot];
                    if ($arena === null) {
                        continue;
                    }
                    foreach ($players as $player_id) {
                        $plays[$player_id][$arena] = ($plays[$player_id][$arena] ?? 0) + 1;
                    }
                }
            }
        }

        ksort($arenas);
        ksort($labels);

        return ['groups' => $arenas, 'labels' => $labels, 'staggered' => $this->staggered];
    }
}
