<?php

/**
 * Event-level quality metrics for a finished simulation (see docs/goals.md).
 * A "meeting" is two players sharing a group in a round, however many games
 * that group plays. A "play" is one player playing one game on one machine.
 */
class Metrics
{
    /** Highest short-group rate (short groups / rounds played) among players who missed rounds. */
    public static function partRate(array $roundsPlayed, array $short, int $n): float
    {
        $max = 0.0;
        foreach ($roundsPlayed as $p => $c) {
            if ($c < $n && $c > 0) {
                $max = max($max, ($short[$p] ?? 0) / $c);
            }
        }

        return $max;
    }

    /** Longest run of consecutive short groups among players who missed rounds. */
    public static function partStreak(array $roundsPlayed, array $maxStreak, int $n): int
    {
        $max = 0;
        foreach ($roundsPlayed as $p => $c) {
            if ($c < $n) {
                $max = max($max, $maxStreak[$p] ?? 0);
            }
        }

        return $max;
    }

    public static function event(array $scenario, array $rounds): array
    {
        $gs = $scenario['groupSize'];
        $meet = [];        // "a|b" => meetings
        $oppOf = [];       // p => [q => meetings]
        $short = [];       // p => short groups
        $roundsPlayed = [];
        $plays = [];       // p => [arena => plays]
        $machineGames = [];
        $labelPlays = [];  // p => [label => games]
        $gamesPlayed = [];
        $threeExcess = 0;
        $shortGroups = 0;
        $repeatPlays = 0;
        $unassigned = 0;
        $invalid = 0;
        $everAvailable = [];
        $pairNs = [];
        $arenaNs = [];

        $streak = [];
        $maxStreak = [];
        $lastShort = [];
        foreach ($rounds as $ri => $r) {
            $pairNs[] = $r['pairingNs'];
            $arenaNs[] = $r['arenaNs'];
            foreach ($r['available'] as $a) {
                $everAvailable[$a] = true;
            }

            // ---- Validity ----
            $seen = [];
            foreach ($r['groups'] as $g) {
                foreach ($g as $p) {
                    $seen[$p] = ($seen[$p] ?? 0) + 1;
                }
                if ($gs === 4 && (count($g) > 4 || (count($g) < 3 && count($r['players']) !== 5))) {
                    $invalid++;
                }
            }
            foreach ($r['players'] as $p) {
                if (($seen[$p] ?? 0) !== 1) {
                    $invalid++;
                }
            }
            if (count($seen) !== count($r['players'])) {
                $invalid++;
            }
            $slotUse = [];
            foreach ($r['arenas'] as $gi => $list) {
                $nonNull = array_filter($list, fn ($a) => $a !== null);
                if (count($nonNull) !== count(array_unique($nonNull))) {
                    $invalid++;  // same machine twice for one group
                }
                foreach ($list as $slot => $a) {
                    if ($a === null) {
                        continue;
                    }
                    if (isset($slotUse[$slot][$a])) {
                        $invalid++;  // two groups on one machine in the same game slot
                    }
                    $slotUse[$slot][$a] = true;
                }
            }

            // ---- Groups ----
            $shortHere = 0;
            foreach ($r['groups'] as $gi => $g) {
                $g = array_values($g);
                if ($gs === 4 && count($g) < 4) {
                    $shortHere++;
                    foreach ($g as $p) {
                        $short[$p] = ($short[$p] ?? 0) + 1;
                        $streak[$p] = ($lastShort[$p] ?? -2) === $ri - 1 ? ($streak[$p] ?? 1) + 1 : 1;
                        $maxStreak[$p] = max($maxStreak[$p] ?? 0, $streak[$p]);
                        $lastShort[$p] = $ri;
                    }
                }
                foreach ($g as $p) {
                    $roundsPlayed[$p] = ($roundsPlayed[$p] ?? 0) + 1;
                }
                for ($i = 0; $i < count($g); $i++) {
                    for ($j = $i + 1; $j < count($g); $j++) {
                        $k = strcmp($g[$i], $g[$j]) < 0 ? $g[$i].'|'.$g[$j] : $g[$j].'|'.$g[$i];
                        $meet[$k] = ($meet[$k] ?? 0) + 1;
                        $oppOf[$g[$i]][$g[$j]] = ($oppOf[$g[$i]][$g[$j]] ?? 0) + 1;
                        $oppOf[$g[$j]][$g[$i]] = ($oppOf[$g[$j]][$g[$i]] ?? 0) + 1;
                    }
                }

                // ---- Machines ----
                foreach ($r['arenas'][$gi] ?? [] as $a) {
                    if ($a === null) {
                        $unassigned++;

                        continue;
                    }
                    $machineGames[$a] = ($machineGames[$a] ?? 0) + 1;
                    foreach ($g as $p) {
                        if (($plays[$p][$a] ?? 0) > 0) {
                            $repeatPlays++;
                        }
                        $plays[$p][$a] = ($plays[$p][$a] ?? 0) + 1;
                        $gamesPlayed[$p] = ($gamesPlayed[$p] ?? 0) + 1;
                        foreach ($scenario['arenaLabels'][$a] ?? [] as $l) {
                            $labelPlays[$p][$l] = ($labelPlays[$p][$l] ?? 0) + 1;
                        }
                    }
                }
            }
            $shortGroups += $shortHere;
            if ($gs === 4) {
                $threeExcess += max(0, $shortHere - Sizes::minShort(count($r['players'])));
            }
        }

        // Opponents
        $repeatMeetings = 0;
        $maxMeetings = 0;
        foreach ($meet as $c) {
            $repeatMeetings += $c - 1;
            $maxMeetings = max($maxMeetings, $c);
        }
        $distinctRatio = [];
        foreach ($oppOf as $p => $list) {
            $distinctRatio[] = count($list) / array_sum($list);
        }

        // Skill: each player's mean opponent rating (per meeting), spread across players.
        $sos = [];
        $field = [];
        foreach ($oppOf as $p => $list) {
            $sum = 0;
            $n = 0;
            foreach ($list as $q => $c) {
                $sum += $scenario['ratings'][$q] * $c;
                $n += $c;
            }
            $sos[$p] = $sum / $n;
            $field[] = $scenario['ratings'][$p];
        }
        $fieldMean = array_sum($field) / max(1, count($field));
        $sosWorst = 0;
        foreach ($sos as $v) {
            $sosWorst = max($sosWorst, abs($v - $fieldMean));
        }

        // 3-player groups: spread among players who played every round.
        $nRounds = count($rounds);
        $full = array_keys(array_filter($roundsPlayed, fn ($c) => $c === $nRounds));
        $shortFull = array_map(fn ($p) => $short[$p] ?? 0, $full);
        $shortMin = $shortFull ? min($shortFull) : 0;
        $repeatPlayers = 0;
        foreach ($oppOf as $list) {
            if ($list && max($list) > 1) {
                $repeatPlayers++;
            }
        }

        // Machines: repeats beyond what the player's games and the machine
        // pool make unavoidable. For Label banks the pool is per label.
        $nAvail = count($everAvailable);
        $unavoidable = 0;
        $maxPlays = 0;
        foreach ($plays as $p => $list) {
            $maxPlays = max($maxPlays, max($list));
            if ($scenario['labelMode'] === 'slots') {
                foreach ($labelPlays[$p] ?? [] as $l => $games) {
                    $pool = count(array_filter($scenario['arenaLabels'], fn ($ls) => in_array($l, $ls, true)));
                    $unavoidable += max(0, $games - $pool);
                }
            } else {
                $unavoidable += max(0, ($gamesPlayed[$p] ?? 0) - $nAvail);
            }
        }

        // Machine usage evenness: games per machine over all machines that
        // were ever available (unused ones count as 0).
        $mg = [];
        foreach ($everAvailable as $a => $_) {
            $mg[] = $machineGames[$a] ?? 0;
        }
        $mMean = array_sum($mg) / max(1, count($mg));
        $mCv = $mMean > 0 ? Stats::std($mg) / $mMean : 0;

        // Label balance (IFPA rule): among players with the same number of
        // games, the spread of games per label. 0 means every player got the
        // same mix.
        $labels = [];
        foreach ($scenario['arenaLabels'] as $ls) {
            foreach ($ls as $l) {
                $labels[$l] = true;
            }
        }
        $labelSpread = null;
        $labelOff = null;
        if ($labels) {
            $byGames = [];
            foreach ($gamesPlayed as $p => $n) {
                $byGames[$n][] = $p;
            }
            $labelSpread = 0;
            $labelOff = 0;
            foreach ($byGames as $n => $ps) {
                foreach (array_keys($labels) as $l) {
                    $v = array_map(fn ($p) => $labelPlays[$p][$l] ?? 0, $ps);
                    $labelSpread = max($labelSpread, max($v) - min($v));
                }
                // Players whose label mix differs from the most common mix.
                $mix = [];
                foreach ($ps as $p) {
                    $key = json_encode(array_map(fn ($l) => $labelPlays[$p][$l] ?? 0, array_keys($labels)));
                    $mix[$key] = ($mix[$key] ?? 0) + 1;
                }
                $labelOff += count($ps) - max($mix);
            }
        }

        return [
            'rounds' => $nRounds,
            'invalid' => $invalid,
            'opp_repeat_meetings' => $repeatMeetings,
            'opp_max_meetings' => $maxMeetings,
            'opp_distinct_ratio' => Stats::mean($distinctRatio),
            'three_groups' => $shortGroups,
            'three_excess' => $threeExcess,
            'three_spread' => $shortFull ? max($shortFull) - min($shortFull) : 0,
            // Players (who played every round) with 2+ more short groups than someone else.
            'three_gap2_players' => count(array_filter($shortFull, fn ($c) => $c >= $shortMin + 2)),
            // Longest run of short groups in consecutive rounds, and players with a run of 2+.
            'three_max_streak' => $maxStreak ? max($maxStreak) : 0,
            'three_streak_players' => count(array_filter($maxStreak, fn ($c) => $c >= 2)),
            // Short groups per round played: highest rate among late arrivals and early leavers vs the field.
            'three_rate_part_max' => self::partRate($roundsPlayed, $short, count($rounds)),
            'opp_repeat_players' => $repeatPlayers,
            'three_part_max_streak' => self::partStreak($roundsPlayed, $maxStreak, count($rounds)),
            'sos_spread' => Stats::std(array_values($sos)),
            'sos_worst_gap' => $sosWorst,
            'arena_repeat_plays' => $repeatPlays,
            'arena_repeat_excess' => $repeatPlays - $unavoidable,
            'arena_max_plays' => $maxPlays,
            'unassigned_games' => $unassigned,
            'machine_cv' => $mCv,
            'machine_max_over_mean' => $mMean > 0 ? max($mg) / $mMean : 0,
            'machines_unused' => count(array_filter($mg, fn ($c) => $c === 0)),
            'label_spread' => $labelSpread,
            'label_off_players' => $labelOff,
            'pairing_ms_total' => array_sum($pairNs) / 1e6,
            'arena_ms_total' => array_sum($arenaNs) / 1e6,
            'pairing_ms_round_max' => max($pairNs) / 1e6,
            'arena_ms_round_max' => max($arenaNs) / 1e6,
            'arena_ms_round_p95' => Stats::pct($arenaNs, 0.95) / 1e6,
        ];
    }
}

class Stats
{
    public static function mean(array $v): float
    {
        return $v ? array_sum($v) / count($v) : 0.0;
    }

    public static function std(array $v): float
    {
        if (count($v) < 2) {
            return 0.0;
        }
        $m = self::mean($v);

        return sqrt(array_sum(array_map(fn ($x) => ($x - $m) ** 2, $v)) / count($v));
    }

    public static function pct(array $v, float $q)
    {
        sort($v);

        return $v[min(count($v) - 1, (int) floor($q * (count($v) - 1) + 0.5))];
    }
}
