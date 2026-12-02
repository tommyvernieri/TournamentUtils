<?php

use haugstrup\TournamentUtils\BalancedGreedyPairing;
use haugstrup\TournamentUtils\BalancedGreedyPairingFair;
use PHPUnit\Framework\TestCase;

class BalancedGreedyPairingFairTest extends TestCase
{
    private function players(int $n): array
    {
        $list = [];
        for ($i = 1; $i <= $n; $i++) {
            $list['P'.$i] = 'P'.$i;
        }

        return $list;
    }

    public function test_same_group_sizes_as_parent()
    {
        for ($n = 4; $n <= 40; $n++) {
            $list = $this->players($n);
            $a = (new BalancedGreedyPairing($list, [], 4, []))->build()['groups'];
            $b = (new BalancedGreedyPairingFair($list, [], 4, []))->build()['groups'];
            $sizes = fn ($groups) => array_map('count', $groups);
            $this->assertEquals($sizes($a), $sizes($b), "$n players");
        }
        for ($n = 2; $n <= 21; $n++) {
            $list = $this->players($n);
            $a = (new BalancedGreedyPairing($list, [], 2, []))->build()['groups'];
            $b = (new BalancedGreedyPairingFair($list, [], 2, []))->build()['groups'];
            $this->assertEquals(array_map('count', $a), array_map('count', $b), "$n players, pairs");
        }
    }

    public function test_short_seats_go_to_players_with_fewest_short_groups()
    {
        // 13 players: 3 groups of 3 and 1 of 4, so 9 short seats. Exactly
        // 9 players have no short group yet, so they must get the short seats,
        // even though they have all played each other.
        $list = $this->players(13);
        $three = [];
        $matched = [];
        for ($i = 10; $i <= 13; $i++) {
            $three['P'.$i] = 1;
        }
        for ($i = 1; $i <= 9; $i++) {
            for ($j = 1; $j <= 9; $j++) {
                if ($i !== $j) {
                    $matched['P'.$i][] = 'P'.$j;
                }
            }
        }
        for ($k = 0; $k < 20; $k++) {
            $groups = (new BalancedGreedyPairingFair($list, $matched, 4, $three))->build()['groups'];
            foreach ($groups as $g) {
                foreach ($g as $p) {
                    $this->assertSame(count($g) === 4, isset($three[$p]), "$p in a group of ".count($g));
                }
            }
        }
    }

    public function test_spread_stays_at_most_one_over_an_event()
    {
        foreach ([5, 6, 7, 9, 10, 11, 13, 14, 15, 18, 19, 22, 23] as $n) {
            $list = $this->players($n);
            $opp = [];
            $three = [];
            for ($r = 0; $r < 8; $r++) {
                $groups = (new BalancedGreedyPairingFair($list, $opp, 4, $three))->build()['groups'];
                $placed = [];
                foreach ($groups as $g) {
                    foreach ($g as $p) {
                        $placed[] = $p;
                        foreach ($g as $q) {
                            if ($p !== $q) {
                                $opp[$p][] = $q;
                            }
                        }
                        if (count($g) < 4) {
                            $three[$p] = ($three[$p] ?? 0) + 1;
                        }
                    }
                }
                sort($placed);
                $expected = array_values($list);
                sort($expected);
                $this->assertEquals($expected, $placed, "$n players, round $r: everyone placed once");

                $counts = array_map(fn ($p) => $three[$p] ?? 0, array_keys($list));
                $this->assertLessThanOrEqual(1, max($counts) - min($counts), "$n players, round $r");
            }
        }
    }

    public function test_cost_matches_parent()
    {
        $list = $this->players(12);
        $matched = ['P1' => ['P2', 'P2', 'P3', 'P5'], 'P2' => ['P1', 'P1', 'P4'], 'P3' => ['P1'], 'P4' => ['P2'], 'P5' => ['P1']];
        $three = ['P1' => 1, 'P4' => 2];
        $old = new BalancedGreedyPairing($list, $matched, 4, $three);
        $new = new BalancedGreedyPairingFair($list, $matched, 4, $three);
        foreach ([['P1', 'P2'], ['P1', 'P2', 'P3'], ['P2', 'P1', 'P4', 'P5'], ['P3', 'P6', 'P1'], ['P7', 'P8']] as $g) {
            $this->assertSame($old->cost_for_players($g, false), $new->cost_for_players($g, false));
            $this->assertSame($old->cost_for_players($g, true), $new->cost_for_players($g, true));
        }
    }
}
