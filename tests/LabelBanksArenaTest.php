<?php

use haugstrup\TournamentUtils\LabelBanksArena;
use PHPUnit\Framework\TestCase;

class LabelBanksArenaTest extends TestCase
{
    /** 4 machines each for NEW (100s), MID (200s) and OLD (300s). */
    private function arenas(int $perLabel): array
    {
        $labels = [];
        foreach (['NEW' => 100, 'MID' => 200, 'OLD' => 300] as $label => $base) {
            for ($i = 1; $i <= $perLabel; $i++) {
                $labels[$base + $i] = [$label];
            }
        }

        return $labels;
    }

    private function groups(int $count): array
    {
        $groups = [];
        for ($g = 0; $g < $count; $g++) {
            $groups[] = [4 * $g + 1, 4 * $g + 2, 4 * $g + 3, 4 * $g + 4];
        }

        return $groups;
    }

    public function test_every_group_plays_each_label_once()
    {
        $labels = $this->arenas(4);
        $result = (new LabelBanksArena($this->groups(12), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']))->build();

        $this->assertCount(12, $result['groups']);
        foreach ($result['groups'] as $g => $arenas) {
            $this->assertCount(3, $arenas);
            $played = array_map(fn ($a) => $labels[$a][0], $arenas);
            sort($played);
            $this->assertEquals(['MID', 'NEW', 'OLD'], $played);
            $this->assertEquals(array_map(fn ($a) => $labels[$a][0], $arenas), $result['labels'][$g]);
        }
    }

    public function test_default_keeps_one_label_per_game_for_every_group()
    {
        $labels = $this->arenas(4);
        $result = (new LabelBanksArena($this->groups(12), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']))->build();

        $this->assertFalse($result['staggered']);
        foreach ($result['groups'] as $g => $arenas) {
            $this->assertEquals(['NEW', 'MID', 'OLD'], array_map(fn ($a) => $labels[$a][0], $arenas));
            $this->assertEquals(['NEW', 'MID', 'OLD'], $result['labels'][$g]);
        }
    }

    public function test_short_labels_are_shared_in_lanes()
    {
        // 12 groups, 4 machines per label: each machine takes 3 groups per
        // game, and the groups that share a NEW machine also share their MID
        // and OLD machines, so they move through the bank together.
        $labels = $this->arenas(4);
        $result = (new LabelBanksArena($this->groups(12), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']))->build();

        $lanes = [];
        foreach ($result['groups'] as $g => $arenas) {
            $lanes[implode(',', $arenas)][] = $g;
        }
        $this->assertCount(4, $lanes);
        foreach ($lanes as $members) {
            $this->assertCount(3, $members);
        }
        for ($slot = 0; $slot < 3; $slot++) {
            $used = array_count_values(array_map(fn ($arenas) => $arenas[$slot], $result['groups']));
            $this->assertCount(4, $used);
            $this->assertEquals(3, max($used));
        }
    }

    public function test_stagger_mode_avoids_sharing()
    {
        // 12 groups, 4 machines per label: with stagger, groups start on
        // different labels and nobody shares a machine in a game.
        $labels = $this->arenas(4);
        $builder = new LabelBanksArena($this->groups(12), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']);
        $builder->mode = 'stagger';
        $result = $builder->build();

        $this->assertTrue($result['staggered']);
        for ($slot = 0; $slot < 3; $slot++) {
            $used = array_map(fn ($arenas) => $arenas[$slot], $result['groups']);
            $this->assertCount(12, array_unique($used), "slot $slot shares a machine");
        }
    }

    public function test_plentiful_labels_keep_the_directors_order()
    {
        $labels = $this->arenas(12);
        $result = (new LabelBanksArena($this->groups(12), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']))->build();

        $this->assertFalse($result['staggered']);
        foreach ($result['labels'] as $order) {
            $this->assertEquals(['NEW', 'MID', 'OLD'], $order);
        }
    }

    public function test_shares_evenly_when_a_label_is_too_small()
    {
        // 9 groups; NEW and MID have 4 machines, OLD only 2.
        $labels = $this->arenas(4);
        unset($labels[303], $labels[304]);

        foreach (['lanes', 'stagger'] as $mode) {
            $builder = new LabelBanksArena($this->groups(9), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']);
            $builder->mode = $mode;
            $result = $builder->build();

            foreach ($result['groups'] as $arenas) {
                $this->assertNotContains(null, $arenas);
            }
            for ($slot = 0; $slot < 3; $slot++) {
                $byLabel = [];
                foreach ($result['groups'] as $arenas) {
                    $a = $arenas[$slot];
                    $byLabel[$labels[$a][0]][$a] = ($byLabel[$labels[$a][0]][$a] ?? 0) + 1;
                }
                foreach ($byLabel as $label => $counts) {
                    $this->assertLessThanOrEqual(1, max($counts) - min($counts), "$mode slot $slot: $label sharing should be even");
                }
            }
        }
    }

    public function test_avoids_machines_the_group_already_played()
    {
        $labels = $this->arenas(4);
        $groups = [[1, 2, 3, 4]];
        $plays = [];
        foreach ([1, 2, 3, 4] as $p) {
            $plays[$p] = [101 => 1, 102 => 1, 103 => 1, 201 => 1];
        }
        $result = (new LabelBanksArena($groups, array_keys($labels), $plays, $labels, ['NEW', 'MID', 'OLD']))->build();

        $this->assertEquals(104, $result['groups'][0][0]);
        $this->assertNotEquals(201, $result['groups'][0][1]);
    }

    public function test_accepts_plain_string_labels_and_keeps_group_keys()
    {
        $labels = [11 => 'A', 12 => 'A', 21 => 'B', 22 => 'B'];
        $groups = [5 => [1, 2, 3], 7 => [4, 5, 6]];
        $result = (new LabelBanksArena($groups, array_keys($labels), [], $labels, ['A', 'B']))->build();

        $this->assertEquals([5, 7], array_keys($result['groups']));
        foreach ($result['groups'] as $arenas) {
            $this->assertEquals(['A', 'B'], array_map(fn ($a) => $labels[$a], $arenas));
        }
    }

    public function test_machine_counts_for_a_slot_label_in_any_position_and_other_labels_are_ignored()
    {
        // "R1 Old, Old, R1": shown as "R1 Old", grouped as "Old". Notes and
        // locations ("EB Off", "Annex") are not groupings.
        $labels = [
            1 => ['R1 New', 'New', 'R1'],
            2 => ['EB Off', 'New'],
            3 => ['R1 Old', 'Old', 'R1'],
            4 => ['Annex', 'Old'],
            5 => ['Annex'],
        ];
        $result = (new LabelBanksArena([[11, 12, 13, 14], [21, 22, 23, 24]], [1, 2, 3, 4, 5], [], $labels, ['New', 'Old']))->build();

        foreach ($result['groups'] as $arenas) {
            $this->assertContains($arenas[0], [1, 2]);
            $this->assertContains($arenas[1], [3, 4]);
        }
        $this->assertNotSame($result['groups'][0][0], $result['groups'][1][0]);
        $this->assertNotSame($result['groups'][0][1], $result['groups'][1][1]);
    }
}
