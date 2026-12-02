<?php

namespace haugstrup\TournamentUtils;

require_once 'BalancedGreedyPairingFair.php';

/**
 * BalancedGreedyPairingFair plus a fair mix of opponent strengths.
 *
 * Strength comes only from this tournament: an optional $standings input (6th argument,
 * [player_id => score so far], higher is stronger, for example points or
 * points per game). Only the order matters. Never pass outside ratings
 * (Match Play rating, IFPA rank): those come from other events. With no
 * standings (round 1) this class behaves exactly like
 * BalancedGreedyPairingFair.
 *
 * Each player's strength is their percentile in the standings (0 weakest, 1
 * strongest, ties share the average). A player's schedule balance is
 *
 *   D = sum of past opponents' strengths - (number of past opponents) * target
 *
 * where target is the mean strength of everyone else, so a player who has
 * met mostly top players has D > 0 and should now meet weaker ones. Past
 * opponents are taken from $previously_matched and valued at their current
 * strength, so the balance follows the standings as they change.
 *
 * After the greedy groups are built (and the repeat-opponent swap pass has
 * run), a second swap pass lowers the sum of D^2 after this round. A swap is
 * taken only if it does not raise the repeat-opponent / 3-player cost of the
 * two groups and keeps the 3-player rule, so skill mixing never costs a
 * repeat opponent or a 3-player group.
 */
class BalancedGreedyPairingMix extends BalancedGreedyPairingFair
{
    public $standings = [];

    /** Swap passes for the skill mix (0 turns it off). */
    public $mix_passes = 1;

    /** In larger rounds, how many partner groups each group tries swaps with. */
    public $partners = 4;

    /** @var array<string|int, float> player => strength 0..1 */
    protected $strength = [];

    public function __construct($list, $previously_matched = [], $group_size = 2, $three_player_group_counts = [], $rounds_played = [], $standings = [])
    {
        parent::__construct($list, $previously_matched, $group_size, $three_player_group_counts, $rounds_played);
        $this->standings = $standings;
    }

    public function solve($input)
    {
        $result = parent::solve($input);
        if ($this->standings && $this->mix_passes > 0 && count($result['solution']) > 1) {
            $result['solution'] = $this->mix($result['solution']);
            $result['cost'] = $this->cost($result['solution']);
        }

        return $result;
    }

    /**
     * Percentile of each player in the standings (ties share the average
     * rank). Players without a standing get the middle.
     */
    protected function strengths()
    {
        $scores = $this->standings;
        asort($scores);
        $n = count($scores);
        $strength = [];
        $ids = array_keys($scores);
        $vals = array_values($scores);
        for ($i = 0; $i < $n;) {
            $j = $i;
            while ($j + 1 < $n && $vals[$j + 1] == $vals[$i]) {
                $j++;
            }
            $pct = $n > 1 ? (($i + $j) / 2) / ($n - 1) : 0.5;
            for ($k = $i; $k <= $j; $k++) {
                $strength[$ids[$k]] = $pct;
            }
            $i = $j + 1;
        }

        return $strength;
    }

    /**
     * Group pairs to try swaps between. Small rounds try every pair. Larger
     * rounds pair each group only with the $partners groups whose balance
     * sum is furthest from its own (a group of players whose schedules were
     * too hard with a group whose schedules were too easy), which keeps the
     * work linear in the number of groups.
     */
    protected function group_pairs($sx)
    {
        $g = count($sx);
        $pairs = [];
        if ($g - 1 <= $this->partners) {
            for ($a = 0; $a < $g - 1; $a++) {
                for ($b = $a + 1; $b < $g; $b++) {
                    $pairs[] = [$a, $b];
                }
            }

            return $pairs;
        }

        asort($sx);
        $order = array_keys($sx);
        $seen = [];
        for ($i = 0; $i < $g; $i++) {
            $a = $order[$i];
            // Furthest groups sit at the far end of the order from this one.
            $far = $i < $g / 2 ? range($g - 1, 0, -1) : range(0, $g - 1);
            $n = 0;
            foreach ($far as $k) {
                if ($n >= $this->partners) {
                    break;
                }
                $b = $order[$k];
                if ($b === $a) {
                    continue;
                }
                $n++;
                $key = $a < $b ? $a * $g + $b : $b * $g + $a;
                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    $pairs[] = [$a, $b];
                }
            }
        }

        return $pairs;
    }

    public function mix($solution)
    {
        $strength = $this->strengths();
        $total = 0.0;
        $count = 0;
        foreach ($solution as $group) {
            foreach ($group['players'] as $id) {
                $total += $strength[$id] ?? 0.5;
                $count++;
            }
        }

        // Per player: r = strength, base = past balance, t = target.
        $r = [];
        $base = [];
        $t = [];
        foreach ($solution as $group) {
            foreach ($group['players'] as $id) {
                $r[$id] = $strength[$id] ?? 0.5;
                $t[$id] = $count > 1 ? ($total - $r[$id]) / ($count - 1) : 0.5;
                $sum = 0.0;
                $n = 0;
                foreach ($this->opponent_counts[$id] ?? [] as $opp => $c) {
                    $sum += ($strength[$opp] ?? 0.5) * $c;
                    $n += $c;
                }
                $base[$id] = $sum - $n * $t[$id];
            }
        }

        // Per group: strength sum, size, and the sum and sum of squares of
        // its players' balances after this round, so a swap is scored in
        // constant time.
        $g = count($solution);
        $sum = [];
        $size = [];
        $x = [];
        $sx = [];
        $qx = [];
        $refresh = function ($gi) use (&$solution, &$sum, &$size, &$x, &$sx, &$qx, $r, $base, $t) {
            $s = 0.0;
            foreach ($solution[$gi]['players'] as $id) {
                $s += $r[$id];
            }
            $k = count($solution[$gi]['players']);
            $sum[$gi] = $s;
            $size[$gi] = $k;
            $sx[$gi] = 0.0;
            $qx[$gi] = 0.0;
            foreach ($solution[$gi]['players'] as $id) {
                $v = $base[$id] + ($s - $r[$id]) - ($k - 1) * $t[$id];
                $x[$id] = $v;
                $sx[$gi] += $v;
                $qx[$gi] += $v * $v;
            }
        };
        for ($gi = 0; $gi < $g; $gi++) {
            $refresh($gi);
        }

        for ($pass = 0; $pass < $this->mix_passes; $pass++) {
            $improved = false;
            foreach ($this->group_pairs($sx) as [$a, $b]) {
                $mixed = $solution[$a]['short'] !== $solution[$b]['short'];
                $ka = $size[$a];
                $kb = $size[$b];
                foreach ($solution[$a]['players'] as $i => $pa) {
                    foreach ($solution[$b]['players'] as $j => $pb) {
                        $delta = $r[$pb] - $r[$pa];
                        if ($delta == 0) {
                            continue;
                        }
                        if ($mixed && ! $this->same_short_key($pa, $pb)) {
                            continue;
                        }

                        // Sum of squared balances over both groups, before and after.
                        $xa = $x[$pa];
                        $xb = $x[$pb];
                        $old = $qx[$a] + $qx[$b];
                        $new = ($qx[$a] - $xa * $xa) + 2 * $delta * ($sx[$a] - $xa) + ($ka - 1) * $delta * $delta
                            + ($qx[$b] - $xb * $xb) - 2 * $delta * ($sx[$b] - $xb) + ($kb - 1) * $delta * $delta;
                        $ya = $base[$pa] + ($sum[$b] - $r[$pb]) - ($kb - 1) * $t[$pa];
                        $yb = $base[$pb] + ($sum[$a] - $r[$pa]) - ($ka - 1) * $t[$pb];
                        $new += $ya * $ya + $yb * $yb;
                        if ($new >= $old - 1e-9) {
                            continue;
                        }

                        // Never trade a repeat opponent or a 3-player cost for skill.
                        $new_a = $solution[$a]['players'];
                        $new_b = $solution[$b]['players'];
                        $new_a[$i] = $pb;
                        $new_b[$j] = $pa;
                        $cost_a = $this->cost_for_players($new_a, $this->three_player_cost && $solution[$a]['short']);
                        $cost_b = $this->cost_for_players($new_b, $this->three_player_cost && $solution[$b]['short']);
                        if ($cost_a + $cost_b > $solution[$a]['cost'] + $solution[$b]['cost']) {
                            continue;
                        }

                        $solution[$a]['players'] = $new_a;
                        $solution[$b]['players'] = $new_b;
                        $solution[$a]['cost'] = $cost_a;
                        $solution[$b]['cost'] = $cost_b;
                        $refresh($a);
                        $refresh($b);
                        $improved = true;
                        $pa = $pb;
                    }
                }

            }
            if (! $improved) {
                break;
            }
        }

        return $solution;
    }
}
