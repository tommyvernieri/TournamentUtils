<?php

namespace haugstrup\TournamentUtils;

require_once 'BalancedGreedyPairing.php';

/**
 * BalancedGreedyPairing with fair 3-player groups.
 *
 * Same inputs, output and greedy search as BalancedGreedyPairing. One rule is
 * added when building groups of 4: the seats in short groups (3-player
 * groups, and the 2-player group at 5 players) go to the players with the
 * fewest short groups so far. Players below the cut-off must take a short
 * seat, players above it can't, and players exactly at the cut-off compete
 * for the remaining short seats on the usual repeat-opponent cost. With a
 * stable field this keeps the spread of short groups across players at most
 * 1 for the whole event: nobody gets a second 3-player group until everyone
 * has had one.
 *
 * The parent class only discourages short groups through its cost
 * ((count * 2)^2 per player), which loses to repeat-opponent costs and to the
 * order players happen to be placed in, so the spread reaches 2 or more in
 * small leagues.
 *
 * Opponent counts are tallied once per build instead of in every cost call.
 * cost_for_players() returns exactly what the parent's does.
 */
class BalancedGreedyPairingFair extends BalancedGreedyPairing
{
    /** @var array<string|int, array<string|int, int>> player => [opponent => meetings] */
    protected $opponent_counts = [];

    /** @var array<string|int, int> player => total meetings */
    protected $opponent_totals = [];

    /**
     * Keep the parent's 3-player cost term on top of the hard rule. It no
     * longer decides who sits short, but turning it off measured slightly
     * worse for repeat opponents.
     */
    public $three_player_cost = true;

    /** Swap passes over the best greedy solution (0 turns them off). */
    public $swap_passes = 2;

    public function __construct($list, $previously_matched = [], $group_size = 2, $three_player_group_counts = [])
    {
        parent::__construct($list, $previously_matched, $group_size, $three_player_group_counts);

        foreach ($this->previously_matched as $id => $opponents) {
            $counts = array_count_values($opponents);
            $this->opponent_counts[$id] = $counts;
            $this->opponent_totals[$id] = array_sum($counts);
        }
    }

    /**
     * Group sizes for a round, in the same order as the parent class builds
     * them (short groups first).
     */
    public function group_sizes($player_count)
    {
        if ($this->group_size === 4) {
            $special = [5 => [2, 3], 6 => [3, 3], 7 => [3, 4], 9 => [3, 3, 3], 10 => [3, 3, 4], 11 => [3, 4, 4]];
            if (isset($special[$player_count])) {
                return $special[$player_count];
            }
        }

        $num_of_three_player_groups = 0;
        if ($this->group_size === 4) {
            $num_of_three_player_groups = 4 - ($player_count % 4);
            if ($num_of_three_player_groups === 4) {
                $num_of_three_player_groups = 0;
            }
        }

        $sizes = [];
        for ($i = 0; $i < ceil($player_count / $this->group_size); $i++) {
            $size = ($i < $num_of_three_player_groups) ? 3 : $this->group_size;
            if ($this->group_size === 2 && $player_count % 2 > 0 && $i === 0) {
                $size = 1;
            }
            $sizes[] = $size;
        }

        return $sizes;
    }

    public function solution($input)
    {
        $ids = array_keys($input);
        shuffle($ids);
        $player_count = count($ids);

        $solution = [];
        $short_seats = 0;
        $full_seats = 0;
        foreach ($this->group_sizes($player_count) as $size) {
            $short = $this->group_size === 4 && $size < 4;
            $solution[] = ['size' => $size, 'players' => [], 'cost' => 0, 'short' => $short];
            if ($short) {
                $short_seats += $size;
            } else {
                $full_seats += $size;
            }
        }

        // Who may sit in a short group: everyone below the cut-off must, the
        // players at the cut-off may, the rest may not.
        $role = [];   // id => 'must' | 'may' | 'not'
        $may_left = 0;
        $not_left = 0;
        if ($short_seats > 0) {
            $counts = [];
            foreach ($ids as $id) {
                $counts[$id] = $this->three_player_group_counts[$id] ?? 0;
            }
            $sorted = array_values($counts);
            sort($sorted);
            $cutoff = $sorted[$short_seats - 1];

            $must = [];
            $rest = [];
            foreach ($ids as $id) {
                if ($counts[$id] < $cutoff) {
                    $role[$id] = 'must';
                    $must[] = $id;
                } else {
                    $role[$id] = $counts[$id] === $cutoff ? 'may' : 'not';
                    $rest[] = $id;
                    $role[$id] === 'may' ? $may_left++ : $not_left++;
                }
            }
            // Place the players who must take a short seat first, so the
            // seats are still free for them. Order within each part stays
            // random.
            $ids = array_merge($must, $rest);
        }

        foreach ($ids as $id) {
            $r = $role[$id] ?? null;
            $allow_short = $r !== 'not';
            $allow_full = $r !== 'must';
            if ($r === 'may') {
                // Leave enough full seats for the players who can't go short,
                // and enough short seats get filled by the players at the cut-off.
                if ($full_seats - 1 < $not_left || $short_seats > $may_left - 1) {
                    $allow_full = false;
                }
                if ($short_seats === 0) {
                    $allow_short = false;
                }
            }

            $best_cost = 0;
            $best_cost_delta = 0;
            $best_group = null;

            foreach ($solution as $group_id => $group) {
                if (count($group['players']) >= $group['size']) {
                    continue;
                }
                if ($group['short'] ? ! $allow_short : ! $allow_full) {
                    continue;
                }

                $is_three_player_group = $this->three_player_cost && $group['short'];
                $current_cost = $this->cost_for_players(array_merge($group['players'], [$id]), $is_three_player_group);
                $current_cost_delta = $current_cost - $group['cost'];

                if ($best_group === null || $current_cost_delta <= $best_cost_delta) {
                    $best_group = $group_id;
                    $best_cost = $current_cost;
                    $best_cost_delta = $current_cost_delta;

                    if ($current_cost === 0) {
                        break;
                    }
                }
            }

            $solution[$best_group]['players'][] = $id;
            $solution[$best_group]['cost'] = $best_cost;

            if ($solution[$best_group]['short']) {
                $short_seats--;
            } else {
                $full_seats--;
            }
            if ($r === 'may') {
                $may_left--;
            } elseif ($r === 'not') {
                $not_left--;
            }
        }

        return $solution;
    }

    public function solve($input)
    {
        $result = parent::solve($input);
        if ($result['cost'] > 0 && $this->swap_passes > 0) {
            $result['solution'] = $this->improve($result['solution']);
            $result['cost'] = $this->cost($result['solution']);
        }

        return $result;
    }

    /**
     * Swap pass on the best greedy solution: swap two players in different
     * groups when that lowers the two groups' total cost. A swap between a
     * short group and a full group is allowed only when both players have
     * the same number of short groups, so the 3-player rule still holds.
     * Only groups that have a cost are used as the starting side, so a
     * round that is already free of repeats costs nothing extra.
     */
    public function improve($solution)
    {
        $g = count($solution);
        for ($pass = 0; $pass < $this->swap_passes; $pass++) {
            $improved = false;
            for ($a = 0; $a < $g; $a++) {
                if ($solution[$a]['cost'] === 0) {
                    continue;
                }
                for ($b = 0; $b < $g; $b++) {
                    if ($b === $a) {
                        continue;
                    }
                    $mixed = $solution[$a]['short'] !== $solution[$b]['short'];
                    $three_a = $this->three_player_cost && $solution[$a]['short'];
                    $three_b = $this->three_player_cost && $solution[$b]['short'];
                    foreach ($solution[$a]['players'] as $i => $pa) {
                        foreach ($solution[$b]['players'] as $j => $pb) {
                            if ($mixed && ($this->three_player_group_counts[$pa] ?? 0) !== ($this->three_player_group_counts[$pb] ?? 0)) {
                                continue;
                            }
                            $new_a = $solution[$a]['players'];
                            $new_b = $solution[$b]['players'];
                            $new_a[$i] = $pb;
                            $new_b[$j] = $pa;
                            $cost_a = $this->cost_for_players($new_a, $three_a);
                            $cost_b = $this->cost_for_players($new_b, $three_b);
                            if ($cost_a + $cost_b < $solution[$a]['cost'] + $solution[$b]['cost']) {
                                $solution[$a]['players'] = $new_a;
                                $solution[$b]['players'] = $new_b;
                                $solution[$a]['cost'] = $cost_a;
                                $solution[$b]['cost'] = $cost_b;
                                $improved = true;
                                if ($cost_a === 0) {
                                    continue 3;
                                }
                                $pa = $pb;
                            }
                        }
                    }
                }
            }
            if (! $improved) {
                break;
            }
        }

        return $solution;
    }

    /**
     * Same result as BalancedGreedyPairing::cost_for_players(), using the
     * opponent counts tallied in the constructor.
     */
    public function cost_for_players($players, $three_player_group = false)
    {
        $cost = 0;

        if ($three_player_group) {
            foreach ($players as $id) {
                if (isset($this->three_player_group_counts[$id])) {
                    $cost += pow($this->three_player_group_counts[$id] * 2, 2);
                }
            }
        }

        $n = count($players);
        for ($i = 0; $i < $n; $i++) {
            $id = $players[$i];
            if (! isset($this->opponent_counts[$id])) {
                continue;
            }
            $counts = $this->opponent_counts[$id];

            // Repeat cost for pairs not counted yet (later in the group).
            $cost_was_added = false;
            for ($j = $i + 1; $j < $n; $j++) {
                if (isset($counts[$players[$j]])) {
                    $cost += $counts[$players[$j]] * $counts[$players[$j]];
                    $cost_was_added = true;
                }
            }

            // Spread term: once this player gets a repeat, every other past
            // meeting outside the group counts too.
            if ($cost_was_added) {
                $outside = $this->opponent_totals[$id];
                foreach ($players as $inner_id) {
                    if (isset($counts[$inner_id])) {
                        $outside -= $counts[$inner_id];
                    }
                }
                $cost += $outside;
            }
        }

        return $cost;
    }
}
