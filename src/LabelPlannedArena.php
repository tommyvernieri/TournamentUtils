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
 * and each group's grouping ('labels' from LabelPlannedPairing). A machine
 * belongs to the first of its labels that is a grouping label, as in
 * LabelPlanner. Without group labels it runs the usual arena class on all
 * groups and machines, exactly as that class would.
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

    public function __construct(
        $groups,
        $available_arenas,
        $amount = 1,
        $arena_plays = [],
        $arena_labels = [],
        $grouping_labels = [],
        $group_labels = []
    ) {
        $this->groups = $groups;
        $this->available_arenas = $available_arenas;
        $this->amount = $amount;
        $this->arena_plays = $arena_plays;
        $this->arena_labels = $arena_labels;
        $this->grouping_labels = $grouping_labels;
        $this->group_labels = $group_labels;
    }

    public function build()
    {
        if (! $this->group_labels) {
            return $this->assign($this->groups, $this->available_arenas);
        }

        // Same rule as the planner for which grouping a machine belongs to.
        $planner = new LabelPlanner([], [], $this->arena_labels, [], $this->grouping_labels);

        $cost = 0;
        $out = [];
        $byLabel = [];
        foreach ($this->groups as $gi => $group) {
            $byLabel[(string) ($this->group_labels[$gi] ?? '')][$gi] = $group;
        }
        foreach ($byLabel as $label => $groups) {
            $machines = $label === ''
                ? $this->available_arenas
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

    protected function assign(array $groups, array $machines): array
    {
        $class = $this->arena_class;

        return (new $class($groups, $machines, $this->amount, $this->arena_plays))->build();
    }
}
