<?php

namespace haugstrup\TournamentUtils;

require_once 'BalancedGreedyPairing.php';
require_once 'LabelPlanner.php';

/**
 * Pairing for single-game rounds that keeps the IFPA grouping rule, in one
 * call: plans which grouping each player plays (LabelPlanner), pairs each
 * grouping's players with the usual pairing class, and returns all the
 * groups in one list, with each group's grouping.
 *
 * The first four constructor arguments are BalancedGreedyPairing's. The
 * rest are optional: each player's plays per arena, each arena's labels,
 * the arenas available this round, the grouping labels the director names
 * and, optionally, each grouping's share (see LabelPlanner). Without
 * grouping labels, or with a group size other than 4, it pairs the whole
 * list with the usual pairing class, exactly as that class would.
 *
 * build() returns ['cost' => int, 'groups' => [[player, ...], ...],
 * 'labels' => [group index => grouping label]]. 'labels' is empty when no
 * grouping was planned. Groups come grouping by grouping, in the order the
 * planner returns them; within a grouping, in the pairing class's order
 * (3-player groups last). Pass 'labels' to LabelPlannedArena with the same
 * groups to give each group a machine from its grouping.
 *
 *   $pairing = new LabelPlannedPairing($list, $previously_matched, 4,
 *       $three_player_group_counts, $arena_plays, $arena_labels,
 *       $available_arenas, $grouping_labels, $grouping_weights);
 *   $result = $pairing->build();   // ['cost', 'groups', 'labels']
 */
class LabelPlannedPairing
{
    /** The class that pairs each grouping's players. */
    public $pairing_class = BalancedGreedyPairing::class;

    public $list = [];

    public $previously_matched = [];

    public $group_size = 2;

    public $three_player_group_counts = [];

    public $arena_plays = [];

    public $arena_labels = [];

    public $available_arenas = [];

    public $grouping_labels = [];

    public $grouping_weights = [];

    public function __construct(
        $list,
        $previously_matched = [],
        $group_size = 2,
        $three_player_group_counts = [],
        $arena_plays = [],
        $arena_labels = [],
        $available_arenas = [],
        $grouping_labels = [],
        $grouping_weights = []
    ) {
        $this->list = $list;
        $this->previously_matched = $previously_matched;
        $this->group_size = $group_size;
        $this->three_player_group_counts = $three_player_group_counts;
        $this->arena_plays = $arena_plays;
        $this->arena_labels = $arena_labels;
        $this->available_arenas = $available_arenas;
        $this->grouping_labels = $grouping_labels;
        $this->grouping_weights = $grouping_weights;
    }

    public function build()
    {
        $buckets = [];
        if ($this->grouping_labels && (int) $this->group_size === 4) {
            $planner = new LabelPlanner(array_keys($this->list), $this->arena_plays, $this->arena_labels,
                $this->available_arenas, $this->grouping_labels, $this->previously_matched,
                $this->three_player_group_counts, $this->grouping_weights);
            $buckets = $planner->plan();
        }
        if (! $buckets) {
            $result = $this->pair($this->list);

            return ['cost' => $result['cost'], 'groups' => $result['groups'], 'labels' => []];
        }

        $cost = 0;
        $groups = [];
        $labels = [];
        foreach ($buckets as $label => $players) {
            $sub = [];
            foreach ($players as $p) {
                $sub[$p] = $this->list[$p];
            }
            $result = $this->pair($sub);
            $cost += $result['cost'];
            foreach ($result['groups'] as $group) {
                $labels[count($groups)] = (string) $label;
                $groups[] = $group;
            }
        }

        return ['cost' => $cost, 'groups' => $groups, 'labels' => $labels];
    }

    protected function pair(array $list): array
    {
        $class = $this->pairing_class;

        return (new $class($list, $this->previously_matched, $this->group_size, $this->three_player_group_counts))->build();
    }
}
