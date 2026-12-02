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

    public function test_scarce_labels_are_staggered_without_sharing()
    {
        // 12 groups, 4 machines per label: today every group would want NEW
        // first and 3 groups would share each NEW machine.
        $labels = $this->arenas(4);
        $result = (new LabelBanksArena($this->groups(12), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']))->build();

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

    public function test_shares_the_least_shared_machine_when_a_label_is_too_small()
    {
        // 9 groups, OLD has only 2 machines: 3 groups play OLD in each slot.
        $labels = $this->arenas(4);
        unset($labels[303], $labels[304]);
        $result = (new LabelBanksArena($this->groups(9), array_keys($labels), [], $labels, ['NEW', 'MID', 'OLD']))->build();

        foreach ($result['groups'] as $arenas) {
            $this->assertNotContains(null, $arenas);
        }
        for ($slot = 0; $slot < 3; $slot++) {
            $old = array_filter(array_map(fn ($arenas) => $arenas[$slot], $result['groups']), fn ($a) => $a >= 300);
            $counts = array_count_values($old);
            $this->assertLessThanOrEqual(1, max($counts) - min($counts), "slot $slot: OLD sharing should be even");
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
}
