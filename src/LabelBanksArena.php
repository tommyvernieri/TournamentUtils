<?php

namespace haugstrup\TournamentUtils;

require_once 'BalancedGreedyArena.php';

/**
 * Arena assignment for "Label banks": every group plays one game on each
 * arena label per round (for example game 1 on a NEW machine, game 2 on MID,
 * game 3 on OLD), so every player plays the same number of games per label,
 * as the IFPA machine-grouping rule requires.
 *
 * When a label has fewer machines than there are groups, groups start on
 * different labels. Group order is rotated: one share of the groups plays
 * NEW, MID, OLD, the next MID, OLD, NEW, the next OLD, NEW, MID. In each
 * game slot each label then serves about groups / labels groups instead of
 * all of them, so groups don't have to share a machine in the same slot.
 * Every group still plays each label exactly once per round.
 *
 * If every label has a machine for every group, every group keeps the
 * director's order (no stagger).
 *
 * Within a label, machines are picked by BalancedGreedyArena (or the class
 * named in $arena_class) given everyone's machine history, with this round's
 * earlier game slots added to it. If a label still has fewer machines than
 * the groups that need it in a slot, the extra groups are given the machine
 * of that label that is shared by the fewest groups in that slot, and play
 * after the group already on it.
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

    // Label of each arena: [arena_id => label] or [arena_id => [label, ...]]
    // (the first label is used).
    public $arena_labels = [];

    // The director's label order, one label per game in the round.
    public $slot_labels = [];

    // Class used to pick machines within a label. Must take
    // ($groups, $available_arenas, $amount, $arena_plays) and return
    // ['groups' => [group_index => [arena]]] from build().
    public $arena_class = BalancedGreedyArena::class;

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

    public static function labelOf($arena_labels, $arena)
    {
        $l = $arena_labels[$arena] ?? null;

        return is_array($l) ? ($l[0] ?? null) : $l;
    }

    public function build()
    {
        $label_count = count($this->slot_labels);
        $by_label = [];
        foreach ($this->available_arenas as $arena) {
            $by_label[self::labelOf($this->arena_labels, $arena)][] = $arena;
        }
        $keys = array_keys($this->groups);

        $min_capacity = PHP_INT_MAX;
        foreach ($this->slot_labels as $label) {
            $min_capacity = min($min_capacity, count($by_label[$label] ?? []));
        }

        // Rotation per group: none when every label can hold every group,
        // otherwise an even split of the groups over the rotations.
        $shift = array_fill_keys($keys, 0);
        $this->staggered = $label_count > 1 && $min_capacity < count($keys);
        if ($this->staggered) {
            $shuffled = $keys;
            shuffle($shuffled);
            foreach ($shuffled as $i => $group_index) {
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
        for ($slot = 0; $slot < $label_count; $slot++) {
            $by_slot_label = [];
            foreach ($keys as $group_index) {
                $by_slot_label[$labels[$group_index][$slot]][$group_index] = $this->groups[$group_index];
            }

            foreach ($by_slot_label as $label => $groups) {
                $machines = $by_label[$label] ?? [];
                if (! $machines) {
                    continue;
                }
                $class = $this->arena_class;
                $result = (new $class($groups, $machines, 1, $plays))->build()['groups'];

                $load = [];
                foreach ($groups as $group_index => $_) {
                    $arena = $result[$group_index][0] ?? null;
                    if ($arena !== null) {
                        $load[$arena] = 1;
                    }
                    $arenas[$group_index][$slot] = $arena;
                }
                // More groups than machines: share the least shared machine.
                foreach ($groups as $group_index => $_) {
                    if ($arenas[$group_index][$slot] === null) {
                        $best = null;
                        foreach ($machines as $arena) {
                            if ($best === null || ($load[$arena] ?? 0) < ($load[$best] ?? 0)) {
                                $best = $arena;
                            }
                        }
                        $arenas[$group_index][$slot] = $best;
                        $load[$best] = ($load[$best] ?? 0) + 1;
                    }
                }

                // Later slots see this slot's games in the history.
                foreach ($groups as $group_index => $players) {
                    foreach ($players as $player_id) {
                        $arena = $arenas[$group_index][$slot];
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
