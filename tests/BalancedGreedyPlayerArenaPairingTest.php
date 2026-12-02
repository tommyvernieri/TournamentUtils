<?php

use haugstrup\TournamentUtils\BalancedGreedyPlayerArenaPairing;
use haugstrup\TournamentUtils\BalancedPlayerArenaPairing;
use PHPUnit\Framework\TestCase;

class BalancedGreedyPlayerArenaPairingTest extends TestCase
{
    private function players($count)
    {
        $players = [];
        for ($i = 0; $i < $count; $i++) {
            $players[100 + $i] = 'Player#'.($i + 1);
        }

        return $players;
    }

    public function test_places_every_player_exactly_once()
    {
        foreach ([1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17, 21, 50] as $count) {
            $players = $this->players($count);
            $result = (new BalancedGreedyPlayerArenaPairing($players, range(1, 30)))->build();

            $placed = [];
            foreach ($result['groups'] as $group) {
                $this->assertSame($group['size'], count($group['players']));
                $this->assertLessThanOrEqual(4, $group['size']);
                $placed = array_merge($placed, $group['players']);
            }
            sort($placed);
            $expected = array_values($players);
            sort($expected);
            $this->assertSame($expected, $placed, "$count players");
        }
    }

    public function test_short_fields_that_the_old_class_got_wrong()
    {
        // Upstream BalancedPlayerArenaPairing returned [3], [3, 3] and
        // [3, 3, 3] here and left the other players out.
        $expected = [5 => [2, 3], 9 => [3, 3, 3], 13 => [3, 3, 3, 4]];
        foreach ($expected as $count => $sizes) {
            $result = (new BalancedGreedyPlayerArenaPairing($this->players($count), range(1, 10)))->build();
            $got = array_map(fn ($g) => $g['size'], $result['groups']);
            sort($got);
            $this->assertSame($sizes, $got, "$count players");
        }
    }

    public function test_same_output_shape_as_balanced_player_arena_pairing()
    {
        $args = [$this->players(16), range(1, 8), [], [], [], 4, 2];
        $old = (new BalancedPlayerArenaPairing(...$args))->build();
        $new = (new BalancedGreedyPlayerArenaPairing(...$args))->build();

        $this->assertSame(array_keys($old), array_keys($new));
        $this->assertIsInt($new['cost']);
        $this->assertSame(array_keys($old['groups']), array_keys($new['groups']));
        foreach ($new['groups'] as $i => $group) {
            $this->assertSame(array_keys($old['groups'][$i]), array_keys($group));
            $this->assertCount(2, $group['arenas']);
        }
    }

    public function test_a_group_never_gets_a_machine_twice_and_no_machine_is_shared_in_a_game()
    {
        for ($run = 0; $run < 20; $run++) {
            $result = (new BalancedGreedyPlayerArenaPairing($this->players(16), range(1, 12), [], [], [], 4, 3))->build();
            $per_game = [[], [], []];
            foreach ($result['groups'] as $group) {
                $this->assertSame(count($group['arenas']), count(array_unique($group['arenas'])));
                foreach ($group['arenas'] as $game => $arena) {
                    $this->assertNotNull($arena);
                    $per_game[$game][] = $arena;
                }
            }
            foreach ($per_game as $arenas) {
                $this->assertSame(count($arenas), count(array_unique($arenas)));
            }
        }
    }

    public function test_more_groups_than_machines_leaves_null_arenas()
    {
        $result = (new BalancedGreedyPlayerArenaPairing($this->players(16), [1, 2]))->build();
        $arenas = array_map(fn ($g) => $g['arenas'][0], $result['groups']);
        $this->assertCount(4, $arenas);
        $this->assertSame(2, count(array_filter($arenas, fn ($a) => $a !== null)));
    }

    public function test_avoids_repeat_opponents_and_machines_from_history()
    {
        // 8 players, 2 groups. Players 100-103 and 104-107 met last round on
        // machines 1 and 2; machines 3 and 4 are new to everyone.
        $opponents = [];
        $plays = [];
        foreach ([[100, 101, 102, 103], [104, 105, 106, 107]] as $index => $group) {
            foreach ($group as $id) {
                $opponents[$id] = array_values(array_diff($group, [$id]));
                $plays[$id] = [$index + 1 => 1];
            }
        }

        $result = (new BalancedGreedyPlayerArenaPairing($this->players(8), [1, 2, 3, 4], $opponents, $plays))->build();

        $ids = array_flip($this->players(8));
        foreach ($result['groups'] as $group) {
            $members = array_map(fn ($p) => $ids[$p], $group['players']);
            sort($members);
            $this->assertNotSame([100, 101, 102, 103], $members, 'last round\'s group is not repeated');
            $this->assertNotSame([104, 105, 106, 107], $members, 'last round\'s group is not repeated');
            $this->assertContains($group['arenas'][0], [3, 4]);
        }
    }

    public function test_rejects_other_group_sizes()
    {
        $this->expectException(Exception::class);
        new BalancedGreedyPlayerArenaPairing($this->players(6), [1, 2], [], [], [], 3);
    }
}
