# Skill mix from in-tournament results

> Skill mix now lives in `BalancedGreedyPairingFair` (optional 6th argument `$standings`); the separate `BalancedGreedyPairingMix` class was folded in. See [upstream-proposal.md](../upstream-proposal.md).

Goal ([goals.md](goals.md#4-play-opponents-across-a-range-of-skill-levels)):
each player's average opponent strength (strength of schedule) should be
close to the field average, so nobody gets an unlucky run of all top players
or all beginners. Today's balanced classes ignore skill.

**Rule:** pairing uses only information from this tournament. No Match Play
rating, IFPA rank or results from other events. Round 1 has no signal, so it
is pure variety. Round 1 seeding is the TD's configuration and sits outside
the pairing classes.

## The change: `src/BalancedGreedyPairingMix.php`

A subclass of `BalancedGreedyPairingFair` ([three-player-groups.md](three-player-groups.md)),
so it keeps the fair 3-player rotation. One new optional input, the 6th
constructor argument:

```php
new BalancedGreedyPairingMix($list, $previously_matched, 4, $three_player_group_counts,
    $rounds_played, $standings);   // $standings: [player_id => score so far in THIS event]
```

Points, points per game or standings position all work; only the order is
used, and either direction gives the same quality of mix (in a check over 60
simulated 24-player, 8-round events, passing standings position instead of
points gave the same opponent strength spread, 0.029 either way, against
0.035 with no standings). Points per game is fairer to late arrivals than
total points. With no standings it makes exactly the same groups as
`BalancedGreedyPairingFair` (tested).

How it works:

1. Each player's **strength** is their percentile in the standings so far
   (0 weakest, 1 strongest; ties share the average).
2. Each player's **schedule balance** is the sum of their past opponents'
   current strengths minus what an average schedule would give
   (`meetings × mean strength of everyone else`). Positive means their
   opponents so far have been strong. Opponents are re-valued every round
   from the current standings, so the balance follows the standings as they
   settle. Past opponents come from `$previously_matched`, which MPE already
   passes.
3. After the usual greedy groups and the repeat-opponent swap pass, one
   **skill swap pass** swaps two players between groups when that lowers
   the sum of squared balances after this round. A swap is taken only if it
   does **not** raise the two groups' repeat-opponent / 3-player cost and
   keeps the 3-player rule. So skill never costs a repeat opponent or a
   3-player group in that round.
4. **Speed:** each swap is scored in constant time from per-group sums. In
   rounds with more than 5 groups, each group tries swaps only with the 4
   groups whose balance is furthest from its own (most "too hard" against
   most "too easy"), so the work grows linearly with the field.

## Simulated results in the harness

Skill mix needs results, so the simulator now plays each game: every player
scores hidden skill plus noise (normal, sd 0.35 in skill-percentile units,
so a player 0.5 percentile above another wins a head-to-head game about 84%
of the time), and the group is awarded 7/5/3/1 points (7/4/1 in 3-player
groups). The pairing class sees only the points per round played so far.
The hidden skill is used only to score the schedule (`sos_spread`: the
standard deviation across players of their mean opponent skill;
`sos_worst_gap`: the largest distance from the field mean). Results use
their own random stream, so the groups and machines of other configurations
are unchanged.

## Results

`php bench/run.php --suite=all --seeds=10 --configs=baseline,fair3_rate,mix`.
`fair3_rate` is PR 5's class with rounds played; `mix` adds standings. Both
use the baseline arena class.

### Strength of schedule

| Scenario | SoS spread: baseline / fair / mix | Worst gap: baseline / fair / mix | Repeat meetings: baseline / fair / mix |
| --- | --- | --- | --- |
| mpe-233031 (144 players, 20 rounds) | 0.028 / 0.028 / **0.015** | 0.084 / 0.083 / **0.044** | 0.7 / 0.0 / 0.0 |
| mpe-202988 (140 players, 20 rounds) | 0.028 / 0.028 / **0.015** | 0.081 / 0.081 / **0.045** | 0.8 / 0.0 / 0.0 |
| big-256 | 0.044 / 0.044 / **0.026** | 0.131 / 0.131 / **0.082** | 0 / 0 / 0 |
| big-130 | 0.035 / 0.035 / **0.019** | 0.090 / 0.090 / **0.054** | 0 / 0 / 0 |
| big-64 | 0.041 / 0.041 / **0.028** | 0.103 / 0.104 / **0.067** | 0.6 / 0.2 / 0.0 |
| mpe-236037 | 0.048 / 0.048 / **0.025** | 0.123 / 0.123 / **0.066** | 0 / 0 / 0 |
| mpe-282604 | 0.049 / 0.049 / **0.032** | 0.141 / 0.141 / **0.090** | 0 / 0 / 0 |
| mpe-275183 | 0.068 / 0.068 / **0.042** | 0.171 / 0.171 / **0.098** | 0 / 0 / 0 |
| mpe-286840 | 0.074 / 0.074 / **0.052** | 0.194 / 0.194 / **0.134** | 0 / 0 / 0 |
| labels-even-banks | 0.056 / 0.056 / **0.030** | 0.133 / 0.133 / **0.075** | 0 / 0 / 0 |
| labels-scarce-banks | 0.052 / 0.052 / **0.033** | 0.126 / 0.126 / **0.081** | 0.3 / 0.0 / 0.0 |
| league-30-churn | 0.051 / 0.051 / 0.043 | 0.120 / 0.120 / 0.108 | 1.8 / 1.2 / 1.2 |
| league-24-x3 | 0.061 / 0.061 / 0.050 | 0.131 / 0.131 / 0.125 | 0 / 0 / 0 |
| league-21-late | 0.057 / 0.056 / 0.047 | 0.152 / 0.133 / 0.113 | 20.8 / 22.3 / 21.8 |
| league-14-late | 0.045 / 0.060 / 0.048 | 0.095 / 0.134 / 0.096 | 21.3 / 25.4 / 25.3 |
| mpe-272804 | 0.050 / 0.049 / 0.047 | 0.149 / 0.154 / 0.145 | 38.4 / 42.4 / 41.0 |
| mpe-210709 | 0.073 / 0.073 / 0.068 | 0.225 / 0.225 / 0.205 | 9.4 / 10.7 / 10.9 |
| league-18 | 0.044 / 0.048 / 0.047 | 0.086 / 0.096 / 0.106 | 12.0 / 15.8 / 16.4 |
| league-13 | 0.054 / 0.049 / 0.054 | 0.115 / 0.097 / 0.113 | 11.5 / 9.3 / 9.7 |
| league-9, league-5, mpe-255774 | about the same | about the same | about the same |

- **Events of about 40 players and up:** the spread of strength of
  schedule drops by 35 to 50%, and the unluckiest player's gap from the
  field average roughly halves. Repeat opponents stay at 0 or drop.
- **Small leagues (5 to 18 players):** little or no change. Players there
  meet most of the field anyway, standings after 2 or 3 rounds are mostly
  noise, and the swap may not cost a repeat, so there is little room. The
  differences in the table (for example league-13 0.049 to 0.054, league-18
  repeats 15.8 to 16.4) are within seed-to-seed noise at 10 seeds.
- 3-player groups: same spread as the fair class (0 or 1). Invalid rounds: 0.

### Speed

Pairing time per round, median / worst round:

| Players | Games/round | Machines | Baseline | Fair (PR 5) | Mix |
| --- | --- | --- | --- | --- | --- |
| 16 | 1 | 10 | 11.1 / 22.6 ms | 4.2 / 7.3 ms | 3.2 / 6.6 ms |
| 32 | 3 | 11 | 43.2 / 115.1 ms | 9.4 / 24.6 ms | 10.6 / 31.1 ms |
| 64 | 1 | 20 | 1.8 / 103.4 ms | 0.9 / 20.5 ms | 1.6 / 20.9 ms |
| 128 | 1 | 40 | 0.6 / 10.9 ms | 0.4 / 3.6 ms | 1.5 / 6.7 ms |
| 256 | 1 | 80 | 1.0 / 6.8 ms | 0.9 / 3.3 ms | 3.2 / 5.8 ms |
| 256 | 3 | 160 | 1.2 / 10.5 ms | 1.0 / 3.8 ms | 3.5 / 11.0 ms |

Many small events (200 league nights): baseline 10.5 CPU s, fair 7.9, mix 8.1.

**Where it is slower:** in fields of 128 to 256 players the median round
takes 1 to 2.3 ms more than the baseline's pairing step (the swap pass runs
every round, while the baseline usually finds a repeat-free grouping on its
first try). The worst rounds stay at or below the baseline's, and the
arena step that follows takes 40 to 1,000 ms per round in those fields with
the current arena class. Everywhere else, and for many small events, it is
faster than the baseline. If the median matters, the partner count can drop
from 4 to 2 for large fields (about 1 ms less per round at 256 players, at
some loss of mixing).

## Caveats

- The results model is ours. Real pinball results are noisier in some
  formats; with more noise, standings carry less signal and the mix helps
  less.
- Standings early in an event are a weak signal. The balance re-values past
  opponents every round, so early misjudgements correct themselves.
- Strength of schedule is scored against fixtures' final standings for the
  real events, which partly reflect who players met.
- MPE would need to pass standings (points so far), the one new input. It
  can't be worked out from the inputs the class gets today, which hold no
  results. It is in-event data MPE already has. Without it the class
  behaves exactly like `BalancedGreedyPairingFair`.
