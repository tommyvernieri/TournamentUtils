<?php

namespace haugstrup\TournamentUtils;

require_once __DIR__.'/../../src/BalancedGreedyArena.php';

/**
 * A speed-only variant of BalancedGreedyArena, kept in bench/ to measure
 * what a small patch could gain. It makes exactly the same choices as the
 * original for the same random state (bench/check-fast-arena.php verifies
 * that); only the bookkeeping is cheaper:
 *
 *  - the per-group "already given this machine" list and skip_list are hash
 *    lookups instead of in_array scans over a growing list of strings;
 *  - a player's "plays on other machines" term is total plays minus plays
 *    on this machine, instead of a loop over their whole machine history;
 *  - the cost of (group, machine) is computed once per build() and reused by
 *    all 100 iterations, since the history does not change during a build.
 */
class BalancedGreedyArenaFast extends BalancedGreedyArena
{
    protected $memo = [];

    protected $totals = [];

    protected $skip = null;

    public function build()
    {
        $this->memo = [];
        $this->totals = [];
        foreach ($this->arena_plays as $p => $list) {
            $t = 0;
            foreach ($list as $c) {
                if ($c > 0) {
                    $t += $c;
                }
            }
            $this->totals[$p] = $t;
        }
        $this->skip = array_flip($this->skip_list);

        return parent::build();
    }

    public function solution($input)
    {
        $solution = [];
        $group_skiplist = [];

        for ($i = 0; $i < $this->amount; $i++) {
            $arenas = $this->shuffle($input['available_arenas']);
            $group_keys = $this->shuffle(array_keys($input['groups']));

            $subsolution = ['arenas' => [], 'cost' => 0];
            foreach ($group_keys as $group_index) {
                if (count($arenas) < 1) {
                    continue;
                }
                if (isset($this->skip[$group_index.','.$i])) {
                    continue;
                }

                $best_cost = 0;
                $best_cost_delta = 0;
                $best_arena = null;
                $best_arena_index = null;
                $mine = $group_skiplist[$group_index] ?? [];
                foreach ($arenas as $arena_index => $arena) {
                    if (isset($mine[$arena])) {
                        continue;
                    }
                    $current_cost = $this->memo[$group_index][$arena]
                        ??= $this->cost_for_selection($input['groups'][$group_index], $arena);
                    $current_cost_delta = $current_cost - $subsolution['cost'];

                    if ($best_arena === null || $current_cost_delta <= $best_cost_delta) {
                        $best_arena = $arena;
                        $best_arena_index = $arena_index;
                        $best_cost = $current_cost;
                        $best_cost_delta = $current_cost_delta;
                        if ($current_cost === 0) {
                            break;
                        }
                    }
                }

                if ($best_arena !== null) {
                    $group_skiplist[$group_index][$best_arena] = true;
                }
                $subsolution['arenas'][$group_index] = $best_arena;
                $subsolution['cost'] = $subsolution['cost'] + $best_cost;
                unset($arenas[$best_arena_index]);
            }
            $solution[] = $subsolution;
        }

        return $solution;
    }

    public function cost_for_selection($group, $arena)
    {
        $cost = 0;
        foreach ($group as $player_id) {
            $c = $this->arena_plays[$player_id][$arena] ?? null;
            if ($c !== null) {
                $cost += $c * $c;
                // The original skips this machine with a strict !== against
                // the history's array key, so a numeric-string id is not
                // skipped there; match that exactly.
                $own = ($c > 0 && array_key_first([$arena => 0]) === $arena) ? $c : 0;
                $cost += $this->totals[$player_id] - $own;
            }
        }

        return $cost;
    }
}
