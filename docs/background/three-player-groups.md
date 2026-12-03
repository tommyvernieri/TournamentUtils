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

1. **Hard rule for short spots.** Count the spots in short groups this
   round (3-player groups, plus the 2-player group at 5 players). Sort the
   players by short groups so far; the count of the player in the last short
   spot is the cut-off. Players below the cut-off must play in a short group,
   players above it can't, and players at the cut-off compete for the
   remaining short spots on the usual cost. The players who must play in a short group
   are placed first; a spot check keeps enough full and short spots for the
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

The class needs no inputs beyond the parent's. Two optional extras:

- **`$rounds_played`** (optional 5th constructor argument,
  `[player_id => rounds played so far in this event]`). Not needed: when it
  is missing, the class works it out from `$previously_matched` and the
  3-player counts. See [Late arrivals](#late-arrivals).
- **`$max_spread = 2`** relaxes the rule: a player may fall 2 behind when the
  usual cost prefers it, never 3. See [Strict or a gap of 2](#strict-or-a-gap-of-2).

## Checks

- `php bench/check-fair-pairing.php`: the cost function matches the parent
  on 2,000 random histories; with the swap pass off and no short-group
  history, `build()` makes exactly the same groups as the parent for the same
  random state; with it on, the cost is never higher; over 200 random whole
  events (5 to 40 players, 3 to 15 rounds) the worst spread is 1.
- `tests/BalancedGreedyPairingFairTest.php`: group sizes match the parent
  for 4 to 40 players (and pairs for 2 to 21), the short spots go to the
  players with fewest short groups even when they have all met, the spread
  stays at most 1 for 13 awkward player counts over 8 rounds, and the cost
  matches the parent. It also checks that late arrivals never play in a short group in back-to-back rounds (with rounds played passed or inferred), that inferred rounds played match the real ones, and that the relaxed rule never lets the spread reach 3. The full suite passes (97 tests).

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
best possible whenever some but not all players play in a short group. Extra short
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

## Late arrivals

Counting only totals, a late arrival starts at 0 short groups and the
strict rule sends them to short groups round after round until they reach
the field's count. In league-21-late (17 players for 3 rounds, then 4 join,
9 short spots in every round) a late arrival played in a short group 3 rounds in a row in
nearly every seed.

The class now ranks players who missed rounds by rate: their
count is scaled up to the rounds the longest-present players have played
(`round(count * most / played)`), and a player in their first round gets
the field's average count. A late arrival who just played in a short group now looks
ahead of the field and waits. Players who played every round keep their
plain count, so the strict rule and its ties among them don't change.

**Rounds played come from the existing inputs**, so MPE doesn't have to
pass anything new. In a group of 4 a player gets 3 opponent entries per
game and in a group of 3 they get 2, so their entries in
`$previously_matched` are `games per round x (3 x rounds - short groups)`.
Games per round is the greatest common divisor of all opponent counts
(every meeting adds one entry per game). So
`rounds = (entries / games per round + short groups) / 3`, exact for groups
of 3 and 4 (the 2-player group at 5 players is off by a third and rounds
away). `tests/BalancedGreedyPairingFairTest.php` checks the inferred value
against the real one round by round, with late arrivals, for 1 and 3 games
per round. In the simulations it gives exactly the same groups as passing
rounds played explicitly. A caller can still pass `$rounds_played`, or set
`$infer_rounds = false` to rank by plain totals.

10 seeds (40 for the two late scenarios gave the same picture):

| Scenario | Longest run of back-to-back short groups for a late arrival or early leaver: totals only / by rate | Highest short groups per round played for those players | Repeat meetings |
| --- | --- | --- | --- |
| league-21-late | 3.0 / 1.0 | 0.75 / 0.50 | 23.5 / 22.3 |
| league-14-late (11 players, 3 join at round 3) | 2.1 / 1.0 | 0.60 / 0.50 | 21.6 / 25.4 |
| league-30-churn (3 join at round 2) | 1.0 / 1.0 | 0.24 / 0.24 | 1.2 / 1.2 |
| mpe-272804 (real attendance) | 2.0 / 2.0 | 0.40 / 0.40 | 42.4 / 42.4 |
| all other scenarios | same | same | same |

So late arrivals never play in a short group twice in a row in the synthetic
scenarios, and nobody who played every round is affected (their spread is
still at most 1). The cost: in league-14-late, 3 more repeat meetings over
the event, because the late arrivals' scaled counts break up the ties the
greedy search chooses among. In mpe-272804 the run of 2 belongs to players
who left and came back; the export can't tell that apart from a late start.

`fair3` in `bench/run.php` now uses the inferred rounds; `fair3_rate`
passes the simulator's real rounds played and gives the same results. Two
scenarios were added for this: league-21-late and league-14-late.

## Strict or a gap of 2

The question: is it better for players to get the 3-player groups strictly
evenly, or to let a couple of players fall 2 behind when that avoids a
repeat opponent? `fair3_gap2` runs the relaxed rule (`$max_spread = 2`),
10 seeds:

| Scenario | Players 2+ short groups ahead of someone: strict / gap 2 / baseline | Repeat meetings: strict / gap 2 / baseline | Players with any repeat opponent: strict / gap 2 / baseline |
| --- | --- | --- | --- |
| league-18 (18 players, 6 rounds) | 0 / 2.3 / 2.3 | 15.8 / 12.3 / 12.0 | 16.6 / 14.6 / 15.1 |
| league-21-late | 0 / 1.2 / 3.1 | 23.5 / 18.3 / 20.8 | 17.3 / 15.6 / 17.7 |
| league-13 | 0 / 1.4 / 0.7 | 9.3 / 9.9 / 11.5 | 11.5 / 11.4 / 11.8 |
| mpe-272804 | 0 / 0 / 0.2 | 42.4 / 40.1 / 38.4 | 18.9 / 16.6 / 17.1 |
| mpe-255774 | 0 / 0.3 / 0.3 | 3.7 / 3.0 / 3.2 | 6.7 / 5.7 / 6.0 |
| mpe-210709 | 0 / 0.2 / 0.2 | 10.7 / 9.4 / 9.4 | 8.4 / 7.9 / 7.9 |
| all others | 0 / 0 / 0 | same | same |

In league-18 the choice is between:

- **Strict:** all 18 players get exactly 2 three-player groups. About 2 more
  players meet someone a second time (16.6 of 18 instead of 14.6), and the
  most anyone meets one opponent stays 2.
- **Gap of 2:** about 2 players get 3 three-player groups while about 2 get
  only 1, which is what the baseline does today.

**Recommendation: keep strict.** In a small league, meeting someone twice
is already normal (15 of 18 players do with either rule) and nobody meets
anyone a third time, so a few more second meetings are hard to notice.
Getting 3 three-player groups while someone else gets 1 is easy to notice:
it shows on every round's group list and is the kind of thing players ask
the TD about. The relaxed rule mostly reproduces today's behavior in the
events where it differs. It stays available as `$max_spread = 2` if a TD
or MPE prefers it.

## Not done

- Nothing here goes upstream. If it does later, it would be a preview for
  Tommy to review first, like [upstream-preview-greedy-arena.md](../archive/upstream-preview-greedy-arena.md).
- The skill-mix work (next) builds on this class.
