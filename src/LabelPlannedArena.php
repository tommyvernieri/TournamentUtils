<?php

namespace haugstrup\TournamentUtils;

require_once 'BalancedArena.php';
require_once 'LabelPlanner.php';

/**
 * Arena assignment for rounds paired by LabelPlannedPairing, in one call:
 * each group gets a machine from its planned grouping only, chosen by the
 * usual arena class among that grouping's available machines.
 *
 * The first four constructor arguments are BalancedArena's. The rest are
 * optional: each arena's labels, the grouping labels the director names,
 * each group's grouping ('labels' from LabelPlannedPairing) and each
 * grouping's share. A machine belongs to the first of its labels that is a
 * grouping label, as in LabelPlanner. Without grouping labels it runs the
 * usual arena class on all groups and machines, exactly as that class
 * would.
 *
 * A game that waited for a machine: call it later with just that group,
 * the free machines, the arena history, the labels and the grouping labels,
 * and no group labels. The class works out the group's grouping from its
 * players' counts, which haven't changed since the round was planned (one
 * game per round), so nothing new has to be stored on the game: the
 * groupings every player in the group is furthest behind on, and among
 * them one with a free machine. If none of those has a free machine, the
 * group keeps waiting (null).
 *
 * build() returns ['cost' => int, 'groups' => [group index => [arena, ...]]],
 * the arena class's shape. A group gets null when its grouping has no free
 * machine; the director then assigns it one later, from that grouping.
 *
 *   $arenas = new LabelPlannedArena($result['groups'], $available_arenas, 1,
 *       $arena_plays, $arena_labels, $grouping_labels, $result['labels']);
 *   $assigned = $arenas->build();
 */
class LabelPlannedArena
{
    /** The class that chooses machines within each grouping. */
    public $arena_class = BalancedArena::class;

    public $groups = [];

    public $available_arenas = [];

    public $amount = 1;

    public $arena_plays = [];

    public $arena_labels = [];

    public $grouping_labels = [];

    public $group_labels = [];

    public $grouping_weights = [];

    public function __construct(
        $groups,
        $available_arenas,
        $amount = 1,
        $arena_plays = [],
        $arena_labels = [],
        $grouping_labels = [],
        $group_labels = [],
        $grouping_weights = []
    ) {
        $this->groups = $groups;
        $this->available_arenas = $available_arenas;
        $this->amount = $amount;
        $this->arena_plays = $arena_plays;
        $this->arena_labels = $arena_labels;
        $this->grouping_labels = $grouping_labels;
        $this->group_labels = $group_labels;
        $this->grouping_weights = $grouping_weights;
    }

    public function build()
    {
        if (! $this->grouping_labels) {
            return $this->assign($this->groups, $this->available_arenas);
        }

        // Same rule as the planner for which grouping a machine belongs to.
        $planner = new LabelPlanner([], [], $this->arena_labels, [], $this->grouping_labels, [], [], $this->grouping_weights);
        if (! $this->group_labels) {
            $this->group_labels = $this->inferLabels($planner);
        }

        $cost = 0;
        $out = [];
        $byLabel = [];
        foreach ($this->groups as $gi => $group) {
            $byLabel[(string) ($this->group_labels[$gi] ?? '')][$gi] = $group;
        }
        foreach ($byLabel as $label => $groups) {
            $machines = $label === ''
                ? []
                : array_values(array_filter($this->available_arenas, fn ($a) => $planner->groupingOf($a) === $label));
            if (! $machines) {
                foreach ($groups as $gi => $_) {
                    $out[$gi] = array_fill(0, $this->amount, null);
                }

                continue;
            }
            $result = $this->assign($groups, $machines);
            $cost += $result['cost'];
            foreach ($groups as $gi => $_) {
                $out[$gi] = $result['groups'][$gi] ?? array_fill(0, $this->amount, null);
            }
        }
        ksort($out);

        return ['cost' => $cost, 'groups' => $out];
    }

    /**
     * Each group's grouping, worked out from its players: the groupings
     * every player is furthest behind on (fewest levels behind in total, if
     * they don't share one), preferring one with the most free machines.
     * '' when no grouping has a free machine.
     */
    protected function inferLabels(LabelPlanner $planner): array
    {
        $all = [];
        foreach ($this->arena_labels as $a => $_) {
            $l = $planner->groupingOf($a);
            if ($l !== null) {
                $all[$l] = true;
            }
        }
        $all = array_keys($all);
        sort($all);
        $free = array_fill_keys($all, 0);
        foreach ($this->available_arenas as $a) {
            $l = $planner->groupingOf($a);
            if ($l !== null) {
                $free[$l]++;
            }
        }

        $out = [];
        foreach ($this->groups as $gi => $group) {
            $planner->players = array_values($group);
            $planner->arena_plays = $this->arena_plays;
            $behind = array_fill_keys($all, 0);
            foreach ($planner->labelCounts($all) as $c) {
                foreach ($planner->levels($c) as $l => $level) {
                    $behind[$l] += $level;
                }
            }
            $best = min($behind);
            $choice = '';
            foreach ($all as $l) {
                if ($behind[$l] === $best && $free[$l] > 0 && ($choice === '' || $free[$l] > $free[$choice])) {
                    $choice = $l;
                }
            }
            $out[$gi] = $choice;
        }

        return $out;
    }

    protected function assign(array $groups, array $machines): array
    {
        $class = $this->arena_class;

        return (new $class($groups, $machines, $this->amount, $this->arena_plays))->build();
    }
}
