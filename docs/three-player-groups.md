# Fairer 3-player groups

Goal ([goals.md](goals.md#2-play-in-3-player-groups-only-as-often-as-necessary)):
each round uses the fewest 3-player groups its player count allows, and no
player gets a second 3-player group until everyone has had one (spread at
most 1 across the event).

The baseline (`BalancedGreedyPairing`, what MPE's "Balanced" pairing runs)
already uses the fewest short groups every round, but the spread reaches 2
in small events: league-18 (2.0 on every seed), mpe-255774, mpe-272804,
mpe-210709 and league-13 (2 on some seeds). It only discourages short groups
through its cost, `(count * 2)^2` per player, and that loses to the cost of
a repeat opponent and to the random order players are placed in.

## The change: `src/BalancedGreedyPairingFair.php`

A subclass of `BalancedGreedyPairing` with the same inputs and output. It
uses only `three_player_group_counts` and `previously_matched`, which MPE
already passes. Three changes:

1. **Hard rule for short seats.** Count the seats in short groups this
   round (3-player groups, plus the 2-player group at 5 players). Sort the
   players by short groups so far; the count of the player in the last short
   seat is the cut-off. Players below the cut-off must sit in a short group,
   players above it can't, and players at the cut-off compete for the
   remaining short seats on the usual cost. The players who must sit short
   are placed first; a seat check keeps enough full and short seats for the
   rest. With a stable field this keeps the spread at most 1 for the whole
   event, because every round tops up the players furthest behind.
2. **Swap pass.** After the random restarts, try swapping two players in
   different groups when that lowers the two groups' total cost (up to two
   passes, starting only from groups that have a cost). A swap between a
   short and a full group is allowed only between players with the same
   short-group count, so the rule still holds. A round that is already free
   of repeats skips it.
3. **Speed.** Opponent counts are tallied once per build instead of with
   `array_count_values` in every cost call. `cost_for_players()` returns
   exactly what the parent's does.

Late arrivals start at 0 short groups, so they take short seats until they
catch up with the field's count. That matches how the parent counts (totals,
not a rate per round played).

## Checks

- `php bench/check-fair-pairing.php`: the cost function matches the parent
  on 2,000 random histories; with the swap pass off and no short-group
  history, `build()` makes exactly the same groups as the parent for the same
  random state; with it on, the cost is never higher; over 200 random whole
  events (5 to 40 players, 3 to 15 rounds) the worst spread is 1.
- `tests/BalancedGreedyPairingFairTest.php`: group sizes match the parent
  for 4 to 40 players (and pairs for 2 to 21), the short seats go to the
  players with fewest short groups even when they have all met, the spread
  stays at most 1 for 13 awkward player counts over 8 rounds, and the cost
  matches the parent. The full suite passes (94 tests).

## Results

`php bench/run.php --suite=all --seeds=10 --configs=baseline,fair3`. `fair3`
is the new class with the baseline arena class, so differences come from
pairing only. Same container as [benchmark-results.md](benchmark-results.md);
compare times only within this run.

### Quality

| Scenario | 3p spread, mean (worst seed): baseline | fair | Repeat meetings: baseline | fair | Max meetings: baseline | fair | Pairing ms per event: baseline | fair |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| league-18 | 2.0 (2) | 0.0 (0) | 12.0 | 15.8 | 2.1 | 2.0 | 34 | 14 |
| mpe-272804 | 1.2 (2) | 1.0 (1) | 38.4 | 42.4 | 3.1 | 2.8 | 90 | 51 |
| mpe-255774 | 1.3 (2) | 1.0 (1) | 3.2 | 3.7 | 2.0 | 2.0 | 21 | 10 |
| mpe-210709 | 0.8 (2) | 0.5 (1) | 9.4 | 10.7 | 2.7 | 2.8 | 18 | 8 |
| league-13 | 1.1 (2) | 1.0 (1) | 11.5 | 9.3 | 2.1 | 2.0 | 15 | 12 |
| league-30-churn | 1.0 (1) | 1.0 (1) | 1.8 | 1.2 | 2.1 | 1.7 | 41 | 18 |
| big-64 | 0.0 (0) | 0.0 (0) | 0.6 | 0.2 | 1.3 | 1.1 | 89 | 29 |
| mpe-233031 | 1.0 (1) | 1.0 (1) | 0.7 | 0.0 | 1.5 | 1.0 | 556 | 109 |
| mpe-202988 | 1.0 (1) | 1.0 (1) | 0.8 | 0.0 | 1.4 | 1.0 | 501 | 128 |
| labels-ignored | 0.0 (0) | 0.0 (0) | 0.3 | 0.0 | 1.3 | 1.0 | 20 | 7 |
| labels-scarce-banks | 0.0 (0) | 0.0 (0) | 0.3 | 0.0 | 1.3 | 1.0 | 15 | 6 |
| big-130 | 1.0 (1) | 1.0 (1) | 0.0 | 0.0 | 1.0 | 1.0 | 85 | 28 |
| big-256 | 0.0 (0) | 0.0 (0) | 0.0 | 0.0 | 1.0 | 1.0 | 21 | 14 |
| league-5, league-9, league-24-x3, labels-even-banks, mpe-236037, mpe-275183, mpe-282604, mpe-286840 | same | same | same | same | same | same | 1 to 22 | 1 to 7 |

Spread counts only players who played every round; a spread of 1 is the
best possible whenever some but not all players sit short. Extra short
groups beyond the minimum: 0 in every run for both. Invalid rounds: 0.

- **3-player fairness:** the worst seed never exceeds 1 anywhere, down from
  2 in five scenarios. league-18 goes from 2.0 to 0.0 (everyone gets exactly
  the same number).
- **Repeat opponents: a trade-off in small, crowded events.** Forcing the
  rotation removes choices, so four scenarios have a few more repeat
  meetings over the event: league-18 +3.8 (18 players, 6 rounds), mpe-272804
  +4.0, mpe-210709 +1.3, mpe-255774 +0.5. The most times any pair meets
  stays the same or drops (except mpe-210709, 2.7 to 2.8). More restarts
  (300) or more swap passes (6) did not recover it (league-18 stays at
  15.7 to 15.9 over 30 seeds), so it looks like the price of the rotation in
  these field shapes rather than weak search. Everywhere else repeats are
  the same or lower, thanks to the swap pass (for example mpe-233031 0.7 to
  0.0, league-13 11.5 to 9.3). The proposed priority order in
  [goals.md](goals.md#constraints-that-apply-to-every-algorithm) ranks 3-player
  fairness above opponent repeats, which is why the rule is hard; if the
  trade-off isn't wanted, the cut-off could be relaxed to "spread at most 1
  unless that costs a repeat".

### Speed

Pairing is faster than the baseline in every cell of the scaling suite
(time per round, median / worst round):

| Players | Games/round | Machines | Baseline pairing | Fair pairing |
| --- | --- | --- | --- | --- |
| 8 | 1 | 5 | 4.3 / 5.3 ms | 1.2 / 2.2 ms |
| 16 | 3 | 7 | 17.7 / 33.8 ms | 4.6 / 5.1 ms |
| 32 | 1 | 10 | 33.5 / 102.4 ms | 9.2 / 14.8 ms |
| 32 | 3 | 11 | 53.4 / 144.0 ms | 9.3 / 16.5 ms |
| 64 | 1 | 20 | 2.0 / 121.5 ms | 1.4 / 35.2 ms |
| 64 | 3 | 20 | 2.3 / 211.5 ms | 1.1 / 32.0 ms |
| 128 | 3 | 40 | 0.9 / 14.3 ms | 0.6 / 6.4 ms |
| 256 | 1 | 160 | 1.1 / 19.0 ms | 0.9 / 4.8 ms |
| 256 | 3 | 80 | 1.4 / 8.7 ms | 0.9 / 5.7 ms |

Many small events (200 league nights, 1,002 rounds, one process):

| Config | CPU s | Rounds per CPU s | Pairing ms total |
| --- | --- | --- | --- |
| baseline | 11.8 | 85 | 5,314 |
| fair3 | 8.4 | 119 | 2,234 |

The worst rounds in 32 to 64 player fields drop the most, because the
baseline's cost lookups (`array_count_values` and `in_array` inside the inner
loops) dominate when all 100 restarts run.

## Not done

- Nothing here goes upstream. If it does later, it would be a preview for
  Tommy to review first, like [upstream-preview-greedy-arena.md](upstream-preview-greedy-arena.md).
- The skill-mix work (next) builds on this class.
