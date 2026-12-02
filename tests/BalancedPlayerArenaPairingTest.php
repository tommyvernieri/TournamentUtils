<?php

use PHPUnit\Framework\TestCase;

class BalancedPlayerArenaPairingTest extends TestCase
{
    private function players($count)
    {
        $players = [];
        for ($i = 0; $i < $count; $i++) {
            $players[$i] = 'Player#'.($i + 1);
        }

        return $players;
    }

    public function test_places_every_player_with_four_player_groups()
    {
        $expected = [
            1 => [1],
            2 => [2],
            3 => [3],
            4 => [4],
            5 => [3, 2],
            6 => [3, 3],
            7 => [4, 3],
            8 => [4, 4],
            9 => [3, 3, 3],
            10 => [4, 3, 3],
            11 => [4, 4, 3],
            12 => [4, 4, 4],
            13 => [4, 3, 3, 3],
            14 => [4, 4, 3, 3],
            15 => [4, 4, 4, 3],
            16 => [4, 4, 4, 4],
            17 => [4, 4, 3, 3, 3],
            21 => [4, 4, 4, 3, 3, 3],
        ];

        foreach ($expected as $count => $sizes) {
            $players = $this->players($count);
            $builder = new haugstrup\TournamentUtils\BalancedPlayerArenaPairing($players, range(1, 10), [], [], [], 4, 1, 5);
            $result = $builder->build();

            $actual_sizes = array_map(fn ($group) => count($group['players']), $result['groups']);
            $this->assertEquals($sizes, $actual_sizes, "Group sizes for $count players");

            $placed = [];
            foreach ($result['groups'] as $group) {
                $placed = array_merge($placed, $group['players']);
            }
            sort($placed);
            $names = array_values($players);
            sort($names);
            $this->assertEquals($names, $placed, "Every one of $count players is placed once");
        }
    }

    public function test_places_every_player_with_two_player_groups()
    {
        $expected = [
            1 => [1],
            2 => [2],
            3 => [3],
            4 => [2, 2],
            5 => [2, 3],
            8 => [2, 2, 2, 2],
            9 => [2, 2, 2, 3],
        ];

        foreach ($expected as $count => $sizes) {
            $builder = new haugstrup\TournamentUtils\BalancedPlayerArenaPairing($this->players($count), range(1, 10), [], [], [], 2, 1, 5);
            $result = $builder->build();

            $actual_sizes = array_map(fn ($group) => count($group['players']), $result['groups']);
            $this->assertEquals($sizes, $actual_sizes, "Group sizes for $count players");
        }
    }

    public function test_three_player_group_penalty_applies_with_two_player_groups()
    {
        // 3 players with groups of 2 make one 3-player group. Each player
        // already has one 3-player group, so each adds (1 * 2)^2 = 4.
        $players = $this->players(3);
        $three_player_group_counts = [0 => 1, 1 => 1, 2 => 1];
        $builder = new haugstrup\TournamentUtils\BalancedPlayerArenaPairing($players, range(1, 10), [], [], $three_player_group_counts, 2, 1, 5);
        $result = $builder->build();

        $this->assertEquals([3], array_map(fn ($group) => count($group['players']), $result['groups']));
        $this->assertEquals(12, $result['cost']);
    }

    public function test_every_complete_group_gets_arenas()
    {
        foreach ([5, 9, 13] as $count) {
            $builder = new haugstrup\TournamentUtils\BalancedPlayerArenaPairing($this->players($count), range(1, 10), [], [], [], 4, 1, 5);
            $result = $builder->build();

            foreach ($result['groups'] as $group) {
                $this->assertNotNull($group['arenas'][0], "Group in a $count-player round has an arena");
            }
        }
    }

    public function test_does_not_assign_same_arena_more_than_once_to_group()
    {
        $players = $this->players(16);

        // Every player has played every arena except 1 and 2, so the cheapest
        // choice for every game would be the same arena if repeats were allowed.
        $arena_counts = [];
        foreach (array_keys($players) as $id) {
            for ($arena = 3; $arena <= 12; $arena++) {
                $arena_counts[$id][$arena] = 3;
            }
        }

        for ($run = 0; $run < 20; $run++) {
            $builder = new haugstrup\TournamentUtils\BalancedPlayerArenaPairing($players, range(1, 12), [], $arena_counts, [], 4, 3, 5);
            $result = $builder->build();

            foreach ($result['groups'] as $group) {
                $arenas = array_filter($group['arenas'], fn ($arena) => $arena !== null);
                $this->assertEquals(count($arenas), count(array_unique($arenas)), 'Group has no repeated arena');
            }
        }
    }

    public function test_never_assigns_an_arena_to_two_groups_in_the_same_game()
    {
        $builder = new haugstrup\TournamentUtils\BalancedPlayerArenaPairing($this->players(16), range(1, 12), [], [], [], 4, 3, 5);
        $result = $builder->build();

        for ($game = 0; $game < 3; $game++) {
            $used = array_filter(array_map(fn ($group) => $group['arenas'][$game], $result['groups']), fn ($arena) => $arena !== null);
            $this->assertEquals(count($used), count(array_unique($used)), "Game $game uses each arena once");
        }
    }
}
