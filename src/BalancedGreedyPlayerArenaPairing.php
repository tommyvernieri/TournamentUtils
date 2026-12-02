<?php

namespace haugstrup\TournamentUtils;

require_once 'BalancedGreedyPairing.php';
require_once 'BalancedGreedyArena.php';

/**
 * Groups and machines for a round in one call: BalancedGreedyPairing, then
 * BalancedGreedyArena for the groups it made.
 *
 * Same constructor and output as BalancedPlayerArenaPairing, so a caller can
 * switch between the two by changing the class name. It reuses the two greedy
 * classes as they are, so it has their group sizes (every player is placed)
 * and their rule that a group never gets the same machine twice in a round.
 *
 * Output: ['cost' => int, 'groups' => [['players' => [player, ...],
 * 'arenas' => [arena or null per game], 'size' => int, 'cost' => int], ...]].
 * An arena is null when there are more groups than free machines, as in
 * BalancedGreedyArena.
 */
class BalancedGreedyPlayerArenaPairing
{
    /** The pairing class to run. Must take BalancedGreedyPairing's constructor. */
    public $pairing_class = BalancedGreedyPairing::class;

    /** The arena class to run. Must take BalancedGreedyArena's constructor. */
    public $arena_class = BalancedGreedyArena::class;

    public $players = [];

    public $arenas = [];

    public $opponent_counts = [];

    public $arena_counts = [];

    public $three_player_group_counts = [];

    public $group_size = 4;

    public $amount = 1;

    public $iterations = 100;

    /**
     * @param  array  $players  player objects, keyed by player id
     * @param  array  $arenas  arena ids that are free for this round
     * @param  array  $opponent_counts  player id => list of opponent ids, one entry per game played together
     * @param  array  $arena_counts  player id => [arena id => times played]
     * @param  array  $three_player_group_counts  player id => short groups so far
     * @param  int  $group_size  2 or 4
     * @param  int  $amount  games per round
     * @param  int  $iterations  random restarts for each of the two steps
     */
    public function __construct(
        $players,
        $arenas,
        $opponent_counts = [],
        $arena_counts = [],
        $three_player_group_counts = [],
        $group_size = 4,
        $amount = 1,
        $iterations = 100,
    ) {
        $this->players = $players;
        $this->arenas = $arenas;
        $this->opponent_counts = $opponent_counts;
        $this->arena_counts = $arena_counts;
        $this->three_player_group_counts = $three_player_group_counts;
        $this->group_size = $group_size;
        $this->amount = $amount;
        $this->iterations = $iterations;

        if ($group_size !== 2 && $group_size !== 4) {
            throw new \Exception('Group size must be 2 or 4');
        }
    }

    public function build()
    {
        // Step 1: groups. Pair on ids so the arena step can use them.
        $ids = array_keys($this->players);
        $pairing = new $this->pairing_class(
            array_combine($ids, $ids),
            $this->opponent_counts,
            $this->group_size,
            $this->three_player_group_counts
        );
        $pairing->iterations = $this->iterations;
        $groups = $pairing->build()['groups'];

        // Step 2: machines for those groups.
        $arena = new $this->arena_class($groups, $this->arenas, $this->amount, $this->arena_counts);
        $arena->iterations = $this->iterations;
        $arenas = $arena->build()['groups'];

        // Same shape as BalancedPlayerArenaPairing.
        $result = [];
        $total = 0;
        foreach ($groups as $index => $group) {
            $short = $this->group_size === 4 && count($group) < 4;
            $cost = $pairing->cost_for_players($group, $short);
            foreach ($arenas[$index] as $arena_id) {
                if ($arena_id !== null) {
                    $cost += $arena->cost_for_selection($group, $arena_id);
                }
            }
            $total += $cost;

            $result[] = [
                'players' => array_map(fn ($id) => $this->players[$id], $group),
                'arenas' => $arenas[$index],
                'size' => count($group),
                'cost' => $cost,
            ];
        }

        return ['cost' => $total, 'groups' => $result];
    }
}
