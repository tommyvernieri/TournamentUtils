<?php

namespace haugstrup\TournamentUtils;

/**
 * Plans which arena label (machine grouping) each player plays in a
 * single-game round, so that over the event every player plays the same
 * number of games on each label (the IFPA grouping rule), while different
 * groups play different labels in the same round and every label's machines
 * stay in use.
 *
 * It runs before pairing. The caller then pairs each label's players with
 * the usual pairing class (one call per label, with the full opponent
 * history) and assigns machines within the label.
 *
 * The rule it keeps: a player may only play a label they have played least
 * so far (their "needs"). So after every round each player's label counts
 * are within 1 of each other, every player with the same number of games has
 * the same counts up to 1, and once a player's games are a multiple of the
 * number of labels their counts are exactly equal. If an event stops early,
 * nobody is more than one game off.
 *
 * Inputs use only what MPE already has: each player's plays per arena (for
 * label counts), the arena labels, and the machines available this round.
 *
 *   $planner = new LabelPlanner($players, $arena_plays, $arena_labels, $available_arenas);
 *   $buckets = $planner->plan();   // [label => [player ids]]
 */
class LabelPlanner
{
    // Penalties, in "players off target squared" units.
    public const EXTRA_SHORT_GROUP = 400;     // a 3-player group beyond the round's minimum

    public const GROUP_WITHOUT_MACHINE = 2000; // a group that has to wait for a machine

    public const BAD_NEXT_ROUND = 1000;       // next round would force an unplayable bucket size

    public const RELAXED_PLAYER = 5000;       // a player sent to a label they don't need

    public $players = [];

    public $arena_plays = [];

    public $arena_labels = [];

    public $available_arenas = [];

    public $group_size = 4;

    // Filled by plan(), for reporting.
    public $relaxed = 0;

    public $label_counts = [];

    public function __construct($players, $arena_plays, $arena_labels, $available_arenas, $group_size = 4)
    {
        $this->players = array_values($players);
        $this->arena_plays = $arena_plays;
        $this->arena_labels = $arena_labels;
        $this->available_arenas = array_values($available_arenas);
        $this->group_size = $group_size;
    }

    /** Machines available this round per label (first label of a machine). */
    public function capacity(): array
    {
        $cap = [];
        foreach ($this->available_arenas as $a) {
            $l = self::labelOf($this->arena_labels, $a);
            if ($l !== null) {
                $cap[$l] = ($cap[$l] ?? 0) + 1;
            }
        }
        ksort($cap);

        return $cap;
    }

    public static function labelOf(array $arena_labels, $arena)
    {
        $ls = $arena_labels[$arena] ?? null;
        if (is_array($ls)) {
            return $ls[0] ?? null;
        }

        return $ls;
    }

    /** Each player's games per label so far (labels of the whole event). */
    public function labelCounts(array $labels): array
    {
        $counts = [];
        foreach ($this->players as $p) {
            $c = array_fill_keys($labels, 0);
            foreach ($this->arena_plays[$p] ?? [] as $arena => $n) {
                $l = self::labelOf($this->arena_labels, $arena);
                if ($l !== null && isset($c[$l]) && $n > 0) {
                    $c[$l] += $n;
                }
            }
            $counts[$p] = $c;
        }

        return $counts;
    }

    /** @return array [label => [player ids]] */
    public function plan(): array
    {
        $cap = $this->capacity();
        $labels = array_keys($cap);
        $n = count($this->players);
        if ($n === 0) {
            return [];
        }
        if (count($labels) <= 1 || $n < 2 * 3) {
            // One label, or too few players to split: everyone together.
            return [$labels[0] ?? '' => $this->players];
        }

        // Labels of the whole event (so a label with no free machine this
        // round still counts as a need, and its players wait for it).
        $all = [];
        foreach ($this->arena_labels as $a => $_) {
            $l = self::labelOf($this->arena_labels, $a);
            if ($l !== null) {
                $all[$l] = true;
            }
        }
        $allLabels = array_keys($all);
        sort($allLabels);
        $counts = $this->labelCounts($allLabels);
        $this->label_counts = $counts;

        $li = array_flip($labels);
        // Tier 0: labels at the player's minimum. Tier 1 adds min + 1, and
        // tier 2 is every label: used only if tier 0 can't be grouped.
        foreach ([0, 1, 2] as $tier) {
            $allowed = [];
            foreach ($counts as $p => $c) {
                $min = min($c);
                $mask = 0;
                foreach ($labels as $l) {
                    if ($tier === 2 || $c[$l] <= $min + $tier) {
                        $mask |= 1 << $li[$l];
                    }
                }
                if ($mask === 0) {
                    // Needs only labels with no machine this round.
                    $mask = (1 << count($labels)) - 1;
                }
                $allowed[$p] = $mask;
            }
            $result = $this->solve($labels, $cap, $allowed, $counts, $tier);
            if ($result !== null) {
                return $result;
            }
        }

        return [$labels[0] => $this->players];
    }

    /**
     * Choose bucket sizes and fill them. Returns null if no grouping exists
     * with these allowed sets.
     */
    protected function solve(array $labels, array $cap, array $allowed, array $counts, int $tier): ?array
    {
        $L = count($labels);
        $n = count($this->players);
        $full = (1 << $L) - 1;

        // Players per allowed set ("type").
        $types = [];
        foreach ($allowed as $p => $mask) {
            $types[$mask][] = $p;
        }

        // Demand pressure per label: a player who could play k labels adds
        // 1/k to each. Bucket sizes near this keep the field's needs even.
        $w = array_fill(0, $L, 0.0);
        foreach ($types as $mask => $ps) {
            $k = self::bits($mask);
            for ($j = 0; $j < $L; $j++) {
                if ($mask & (1 << $j)) {
                    $w[$j] += count($ps) / $k;
                }
            }
        }

        $minShort = self::minShort($n);
        $capList = array_values($cap);

        // Candidate sizes per label: valid bucket sizes near the target.
        $radius = max(8, (int) ceil($n / (4 * $L)));
        $options = [];
        for ($j = 0; $j < $L - 1; $j++) {
            $lo = max(0, (int) floor($w[$j]) - $radius);
            $hi = min($n, (int) ceil($w[$j]) + $radius);
            $o = [];
            for ($s = $lo; $s <= $hi; $s++) {
                if (self::validSize($s)) {
                    $o[] = $s;
                }
            }
            $options[$j] = $o;
        }

        // Count of players whose allowed set is inside each subset (Hall).
        $inside = array_fill(0, $full + 1, 0);
        foreach ($types as $mask => $ps) {
            for ($S = 1; $S <= $full; $S++) {
                if (($mask & ~$S) === 0) {
                    $inside[$S] += count($ps);
                }
            }
        }

        $cands = $this->candidates($options, $n, $L);

        $scored = [];
        foreach ($cands as $sizes) {
            // Hall's condition: every subset of labels can hold everyone
            // whose allowed labels are all inside it.
            $ok = true;
            for ($S = 1; $S < $full; $S++) {
                $sum = 0;
                for ($j = 0; $j < $L; $j++) {
                    if ($S & (1 << $j)) {
                        $sum += $sizes[$j];
                    }
                }
                if ($inside[$S] > $sum) {
                    $ok = false;
                    break;
                }
            }
            if (! $ok) {
                continue;
            }
            $score = 0.0;
            $short = 0;
            for ($j = 0; $j < $L; $j++) {
                $score += ($sizes[$j] - $w[$j]) ** 2;
                $short += self::shortGroups($sizes[$j]);
                $groups = (int) ceil($sizes[$j] / 4);
                $score += max(0, $groups - $capList[$j]) * self::GROUP_WITHOUT_MACHINE;
            }
            $score += max(0, $short - $minShort) * self::EXTRA_SHORT_GROUP;
            $scored[] = [$score, $sizes];
        }
        if (! $scored) {
            return null;
        }
        usort($scored, fn ($a, $b) => $a[0] <=> $b[0]);

        // Look one round ahead on the best few: fill the buckets, and
        // penalize plans after which some label is needed by a number of
        // players that can't be grouped (1, 2 or 5).
        $best = null;
        foreach (array_slice($scored, 0, 6) as [$score, $sizes]) {
            $fill = $this->fill($types, $sizes, $L);
            if ($fill === null) {
                continue;
            }
            $score += $this->lookahead($fill, $counts, $labels) * self::BAD_NEXT_ROUND;
            $score += $tier > 0 ? $this->relaxedCount($fill, $counts, $labels) * self::RELAXED_PLAYER : 0;
            if ($best === null || $score < $best[0]) {
                $best = [$score, $fill];
            }
        }
        if ($best === null) {
            return null;
        }
        $this->relaxed = $tier > 0 ? $this->relaxedCount($best[1], $counts, $labels) : 0;

        $out = [];
        foreach ($labels as $j => $l) {
            if ($best[1][$j]) {
                $out[$l] = $best[1][$j];
            }
        }

        return $out;
    }

    /** All size vectors (first L-1 from options, last = rest) with a valid last size. */
    protected function candidates(array $options, int $n, int $L): array
    {
        $out = [];
        $stack = [[[], 0]];
        while ($stack) {
            [$sizes, $sum] = array_pop($stack);
            $j = count($sizes);
            if ($j === $L - 1) {
                $rest = $n - $sum;
                if ($rest >= 0 && self::validSize($rest)) {
                    $sizes[] = $rest;
                    $out[] = $sizes;
                }

                continue;
            }
            foreach ($options[$j] as $s) {
                if ($sum + $s <= $n) {
                    $stack[] = [array_merge($sizes, [$s]), $sum + $s];
                }
            }
        }

        return $out;
    }

    /**
     * Fill buckets of the given sizes from the player types. Each type is
     * spread over its labels in proportion to free room (so next round's
     * needs stay mixed), then a small max-flow fixes whatever rounding left
     * over. Players within a type are picked at random.
     *
     * @return array|null [labelIndex => [player ids]]
     */
    protected function fill(array $types, array $sizes, int $L): ?array
    {
        $typeKeys = array_keys($types);
        $flow = [];   // [mask][j] => players
        $room = $sizes;
        // Most constrained types first.
        usort($typeKeys, fn ($a, $b) => self::bits($a) <=> self::bits($b));
        foreach ($typeKeys as $mask) {
            $cnt = count($types[$mask]);
            $js = [];
            $tot = 0;
            for ($j = 0; $j < $L; $j++) {
                if (($mask & (1 << $j)) && $room[$j] > 0) {
                    $js[] = $j;
                    $tot += $room[$j];
                }
            }
            foreach ($js as $j) {
                $take = $tot > 0 ? min($room[$j], (int) floor($cnt * $room[$j] / $tot)) : 0;
                $flow[$mask][$j] = $take;
                $room[$j] -= $take;
            }
        }

        // Augment the rest with BFS over (type -> label -> type...) paths.
        $placed = [];
        foreach ($typeKeys as $mask) {
            $placed[$mask] = array_sum($flow[$mask] ?? []);
        }
        foreach ($typeKeys as $mask) {
            while ($placed[$mask] < count($types[$mask])) {
                if (! $this->augment($mask, $flow, $room, $typeKeys, $L)) {
                    return null;
                }
                $placed[$mask]++;
            }
        }

        $buckets = array_fill(0, $L, []);
        foreach ($typeKeys as $mask) {
            $ps = $types[$mask];
            shuffle($ps);
            $k = 0;
            for ($j = 0; $j < $L; $j++) {
                for ($x = 0; $x < ($flow[$mask][$j] ?? 0); $x++) {
                    $buckets[$j][] = $ps[$k++];
                }
            }
        }

        return $buckets;
    }

    /** One augmenting path from type $start to a label with room. */
    private function augment(int $start, array &$flow, array &$room, array $typeKeys, int $L): bool
    {
        // Nodes: 't'.mask and 'l'.j. Type -> label if allowed; label -> type if that type has flow on it.
        $prev = ['t'.$start => null];
        $queue = ['t'.$start];
        while ($queue) {
            $node = array_shift($queue);
            if ($node[0] === 't') {
                $mask = (int) substr($node, 1);
                for ($j = 0; $j < $L; $j++) {
                    if (! ($mask & (1 << $j)) || isset($prev['l'.$j])) {
                        continue;
                    }
                    $prev['l'.$j] = $node;
                    if ($room[$j] > 0) {
                        // Walk back and apply.
                        $room[$j]--;
                        $cur = 'l'.$j;
                        while ($prev[$cur] !== null) {
                            $p = $prev[$cur];
                            if ($cur[0] === 'l') {
                                $m = (int) substr($p, 1);
                                $jj = (int) substr($cur, 1);
                                $flow[$m][$jj] = ($flow[$m][$jj] ?? 0) + 1;
                            } else {
                                $m = (int) substr($cur, 1);
                                $jj = (int) substr($p, 1);
                                $flow[$m][$jj]--;
                            }
                            $cur = $p;
                        }

                        return true;
                    }
                    $queue[] = 'l'.$j;
                }
            } else {
                $j = (int) substr($node, 1);
                foreach ($typeKeys as $m) {
                    if (($flow[$m][$j] ?? 0) > 0 && ! isset($prev['t'.$m])) {
                        $prev['t'.$m] = $node;
                        $queue[] = 't'.$m;
                    }
                }
            }
        }

        return false;
    }

    /** Labels whose next-round forced demand (players needing only that label) can't be grouped. */
    protected function lookahead(array $buckets, array $counts, array $labels): int
    {
        $L = count($labels);
        $only = array_fill(0, $L, 0);
        foreach ($buckets as $j => $ps) {
            foreach ($ps as $p) {
                $c = $counts[$p];
                $c[$labels[$j]]++;
                $min = min($c);
                $need = [];
                foreach ($labels as $jj => $l) {
                    if ($c[$l] === $min) {
                        $need[] = $jj;
                    }
                }
                if (count($need) === 1) {
                    $only[$need[0]]++;
                }
            }
        }
        $bad = 0;
        foreach ($only as $k) {
            if ($k > 0 && ! self::validSize($k)) {
                $bad++;
            }
        }

        return $bad;
    }

    protected function relaxedCount(array $buckets, array $counts, array $labels): int
    {
        $r = 0;
        foreach ($buckets as $j => $ps) {
            foreach ($ps as $p) {
                if ($counts[$p][$labels[$j]] > min($counts[$p])) {
                    $r++;
                }
            }
        }

        return $r;
    }

    public static function bits(int $m): int
    {
        $c = 0;
        while ($m) {
            $c += $m & 1;
            $m >>= 1;
        }

        return $c;
    }

    /** A bucket size the 4-player pairing can split into groups of 3 and 4. */
    public static function validSize(int $s): bool
    {
        return $s === 0 || $s === 3 || $s === 4 || $s >= 6;
    }

    /** 3-player groups in a bucket of $s players (as BalancedGreedyPairing splits it). */
    public static function shortGroups(int $s): int
    {
        if ($s === 0) {
            return 0;
        }
        $special = [3 => 1, 6 => 2, 7 => 1, 9 => 3, 10 => 2, 11 => 1];

        return $special[$s] ?? (4 - $s % 4) % 4;
    }

    public static function minShort(int $n): int
    {
        if ($n <= 4) {
            return $n < 4 ? 1 : 0;
        }
        if ($n === 5) {
            return 1;
        }

        return self::shortGroups($n);
    }
}
