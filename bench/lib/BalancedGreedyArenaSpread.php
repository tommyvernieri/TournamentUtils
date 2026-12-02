<?php

namespace haugstrup\TournamentUtils;

require_once __DIR__.'/BalancedGreedyArenaFast.php';

/**
 * BalancedGreedyArena (with the speed patch) plus one tie-breaker: among
 * machines with the same cost for a group, prefer the machine that has been
 * played least so far in the event. Ties on usage stay random.
 *
 * Usage needs no new input: it is the sum of everyone's plays per machine
 * in $arena_plays, plus the games already given out in this round's
 * earlier game slots. The cost function is unchanged, so repeat avoidance
 * comes first and machine coverage second.
 */
class BalancedGreedyArenaSpread extends BalancedGreedyArenaFast
{
    protected $usage = [];

    public function build()
    {
        $this->usage = [];
        foreach ($this->arena_plays as $list) {
            foreach ($list as $arena => $c) {
                if ($c > 0) {
                    $this->usage[$arena] = ($this->usage[$arena] ?? 0) + $c;
                }
            }
        }

        return parent::build();
    }

    public function solution($input)
    {
        $solution = [];
        $group_skiplist = [];
        $round_usage = [];

        for ($i = 0; $i < $this->amount; $i++) {
            // Random order first, then a stable sort by usage: least-used
            // machines come first, equally used machines stay in random order.
            $arenas = $this->shuffle($input['available_arenas']);
            usort($arenas, fn ($a, $b) => (($this->usage[$a] ?? 0) + ($round_usage[$a] ?? 0))
                <=> (($this->usage[$b] ?? 0) + ($round_usage[$b] ?? 0)));
            $group_keys = $this->shuffle(array_keys($input['groups']));

            $subsolution = ['arenas' => [], 'cost' => 0];
            foreach ($group_keys as $group_index) {
                if (count($arenas) < 1) {
                    continue;
                }
                if (isset($this->skip[$group_index.','.$i])) {
                    continue;
                }

                $best_cost = null;
                $best_arena = null;
                $best_arena_index = null;
                $mine = $group_skiplist[$group_index] ?? [];
                foreach ($arenas as $arena_index => $arena) {
                    if (isset($mine[$arena])) {
                        continue;
                    }
                    $current_cost = $this->memo[$group_index][$arena]
                        ??= $this->cost_for_selection($input['groups'][$group_index], $arena);

                    // Strictly better only, so the least-used of equal-cost
                    // machines (the first one in the list) wins.
                    if ($best_arena === null || $current_cost < $best_cost) {
                        $best_arena = $arena;
                        $best_arena_index = $arena_index;
                        $best_cost = $current_cost;
                        if ($current_cost === 0) {
                            break;
                        }
                    }
                }

                if ($best_arena !== null) {
                    $group_skiplist[$group_index][$best_arena] = true;
                    $round_usage[$best_arena] = ($round_usage[$best_arena] ?? 0) + count($input['groups'][$group_index]);
                }
                $subsolution['arenas'][$group_index] = $best_arena;
                $subsolution['cost'] = $subsolution['cost'] + ($best_cost ?? 0);
                unset($arenas[$best_arena_index]);
            }
            $solution[] = $subsolution;
        }

        return $solution;
    }
}
