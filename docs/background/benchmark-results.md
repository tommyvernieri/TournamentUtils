# First benchmark results

The harness in `bench/` (see [bench/README.md](../../bench/README.md)) simulates
whole events with each algorithm configuration and scores them against the
goals in [goals.md](goals.md). Full tables: [bench/baselines/2026-12-02.md](../../bench/baselines/2026-12-02.md).

Configurations:

| Name | Pairing | Arenas | Why |
| --- | --- | --- | --- |
| `baseline` | `BalancedGreedyPairing` | `BalancedArena` | What MPE's "Balanced" settings do today ([mpe-replay-findings.md](mpe-replay-findings.md)) |
| `greedy_arena` | `BalancedGreedyPairing` | `BalancedGreedyArena` | The quick win: swap the arena class |
| `greedy_arena_fast` | `BalancedGreedyPairing` | `BalancedGreedyArena` + speed patch | Same choices as `greedy_arena`, cheaper bookkeeping |
| `greedy_arena_spread` | `BalancedGreedyPairing` | `BalancedGreedyArena` + speed patch + least-used tie-breaker | Also uses every machine |
| `legacy` | `BalancedPairing` | `BalancedArena` | The older pairing class, for reference |
| `random` | random groups | random machines | Floor |

Scenarios: the 9 anonymized MPE fixtures (real attendance per round, real
machines, real games per round, final standings as the skill proxy) and 12
synthetic ones: league nights of 5, 9, 13, 18, 24 and 30 players over 4 to 6
rounds (one with 3 games per round, one with late arrivals and drop-outs),
large events of 64, 130 and 256 players, and three label scenarios (Label
banks with enough machines per label, Label banks with a 10/6/4 split for 10
groups, and the same 10/6/4 machines with labels ignored). Each scenario runs
10 seeds. Pairing and arena steps use separate random streams, so `baseline`
and `greedy_arena` get identical groups and differ only in machines.

All numbers are from one 4-core cloud container (PHP 8.3.6, Xeon 2.1 GHz).
Compare times only within a run.

## Quick win: `BalancedGreedyArena`

### Machine variety: a large gain

Repeat machine plays per event (a player sent to a machine they already
played), mean over 10 seeds:

| Scenario | Baseline | Greedy arena |
| --- | --- | --- |
| mpe-233031 (144 players, 20 rounds, 50 machines) | 301 | 0 |
| mpe-202988 (140 players, 20 rounds, 43 machines) | 365 | 10 |
| big-130 (15 rounds, 40 machines) | 172 | 0 |
| big-256 (12 rounds, 72 machines) | 103 | 0 |
| mpe-236037 (Label banks, 3 games per round) | 86 | 1.6 |
| labels-even-banks (Label banks, 3 games per round) | 65 | 18 |
| league-24-x3 (3 games per round, 12 machines) | 75 | 53 |
| league-30-churn | 8.7 | 2.6 |
| mpe-255774, league-5, league-9, league-18 (few machines) | 4 to 14 | about the same |

In small events with only a handful of machines, repeats can't be avoided
and both classes land in the same place.

### Machine usage: no machine is singled out

The greedy class spreads games over machines about as evenly as the baseline
in most scenarios (coefficient of variation of games per machine within 0.03).
The exception is events with 2.5 to 3 times more machines than groups and
few rounds (mpe-282604, mpe-275183, mpe-286840), where it is slightly less
even. In mpe-282604 over 40 seeds:

| | CV of games per machine | Busiest machine / mean | Machines never used |
| --- | --- | --- | --- |
| Baseline | 0.40 | 1.79 | 1.2 |
| Greedy arena | 0.45 | 1.91 | 1.7 |
| Uniform random | 0.48 | 1.98 | 1.8 |

So the greedy class behaves like a uniform draw among the machines nobody in
the group has played: nothing is overused on purpose, but it leaves slightly
more machines unplayed than the baseline. Players and TDs want every machine
used, so the next section adds a tie-breaker.

### Machine coverage: least-used tie-breaker

`greedy_arena_spread` keeps the greedy cost exactly as it is and adds one
rule: among machines with the same cost for a group, take the machine played
least so far in the event (ties stay random). Usage comes from the
`arena_plays` input MPE already passes (summed over players), plus the
games handed out in the round's earlier game slots, so no new input is
needed. Code: `bench/lib/BalancedGreedyArenaSpread.php`.

| Scenario | Machines never used: baseline / greedy / greedy + tie-breaker | Busiest machine / mean: baseline / greedy / greedy + tie-breaker |
| --- | --- | --- |
| mpe-286840 (107 machines, Label banks) | 25.8 / 27.4 / 0.0 | 2.83 / 3.09 / 1.77 |
| mpe-275183 (50 machines, 12 groups) | 2.9 / 3.4 / 0.1 | 2.08 / 2.25 / 1.22 |
| mpe-282604 (46 machines, 16 groups) | 0.8 / 1.4 / 0.7 | 1.72 / 1.94 / 1.25 |
| mpe-233031 (144 players) | 0.0 / 0.2 / 0.0 | 1.26 / 1.27 / 1.11 |
| big-256 | 0 / 0 / 0 | 1.12 / 1.12 / 1.03 |
| labels-ignored | 0.1 / 0.0 / 0.0 | 1.53 / 1.63 / 1.33 |

Repeat machine plays stay essentially where the greedy class has them (for
example 0 in mpe-233031, 9.9 to 10.9 in mpe-202988, 4.3 to 5.0 in league-5).
The tie-breaker costs a sort of the machine list per game slot, so it is a
little slower than the speed patch alone but still far faster than the
baseline in every cell (see Speed below). The few machines still unused in
mpe-282604 and mpe-236037 may be machines that were only briefly active;
the exports can't show that.

One more caveat: with very few machines (mpe-255774: 18 players on 7
machines; league-18), the most times any one player plays the same machine
is 2.5 on average against 2.0 for the baseline, although total repeats are
equal or lower. Groups placed last in the greedy pass get the leftovers.

### Speed: faster for 1 game per round, slower for some multi-game events

With 1 game per round, the greedy class is faster everywhere, often by a lot,
because it usually finds a zero-cost assignment in the first iteration and
stops (`RandomOptimizer` exits on cost 0). Arena time per event:
mpe-233031 1,086 ms to 9 ms, big-256 1,289 ms to 2 ms, mpe-202988 896 ms to
172 ms.

With several games per round and no zero-cost answer, it runs all 100
iterations and is **slower** than the baseline in mid-size and large events
(time per round, median / worst round):

| Players | Games/round | Machines | Baseline | Greedy arena | Greedy arena + speed patch |
| --- | --- | --- | --- | --- | --- |
| 32 | 3 | 20 | 32 / 52 ms | 79 / 168 ms | 4 / 6 ms |
| 64 | 3 | 20 | 61 / 99 ms | 150 / 206 ms | 6 / 11 ms |
| 64 | 3 | 40 | 84 / 140 ms | 106 / 699 ms | 7 / 17 ms |
| 128 | 3 | 40 | 171 / 244 ms | 250 / 1,156 ms | 13 / 23 ms |
| 256 | 3 | 80 | 480 / 678 ms | 1 / 740 ms | 0.4 / 24 ms |

With the tie-breaker on top (a later run, so compare within its own table in
the baseline file): 128 players, 3 games, 40 machines: 18 / 34 ms against
the baseline's 217 / 242 ms in that run; 256 players, 3 games, 80 machines:
0.8 / 40 ms against 577 / 702 ms.

So the plain one-line swap does **not** meet the speed bar ("as fast or
faster than the current default") for multi-game rounds in events of about 32
players and up. The cause is bookkeeping, not the algorithm:

- the "this group already has this machine" list is an `in_array` scan over
  a list of strings that grows with every assignment,
- each repeat cost loops over the player's whole machine history,
- the cost of a (group, machine) pair is recomputed in all 100 iterations,
  although the history doesn't change during a build.

The speed patch (`bench/lib/BalancedGreedyArenaFast.php`, and as a diff in
[upstream-preview-greedy-arena-speed.diff](../archive/upstream-preview-greedy-arena-speed.diff))
fixes those three things. `bench/check-fast-arena.php` confirms it makes
**exactly the same choices** as the original for the same random state
(3,000 random cases, including string ids and skip lists, 0 differences), and
the existing `BalancedGreedyArenaTest` passes against the patched class. With
it, the greedy arena step is faster than the baseline in every scaling cell
(see the table above and the full scaling table).

Many small events (200 league nights, 1,002 rounds, one process):

| Config | CPU s | Rounds per CPU s | Arena ms total |
| --- | --- | --- | --- |
| baseline | 12.0 | 83 | 6,726 |
| greedy_arena | 9.2 | 110 | 4,016 |
| greedy_arena_fast | 6.0 | 166 | 519 |
| greedy_arena_spread (later run; baseline was 13.6 s there) | 7.2 | 140 | 922 |

### Recommendation

Propose to the MPE author: use `BalancedGreedyArena` for the "Balanced" arena
setting, **together with** a patch to `BalancedGreedyArena.php` that (1) makes
it faster without changing its choices and (2) adds the least-used tie-breaker
so every machine gets played. The swap alone is a big quality gain and is
faster for 1 game per round, but it is up to 2.5 times slower on the median
round (5 times on the worst round) for multi-game rounds in larger events,
and it leaves a few more machines unplayed. With the patch, it is faster
than the baseline in every case measured and uses machines more evenly than
the baseline. The full patch is
in `src/BalancedGreedyArenaFair.php` (see [upstream-proposal.md](../upstream-proposal.md));
`bench/check-fast-arena.php` style checks confirm the patched file makes the
same choices as `bench/lib/BalancedGreedyArenaSpread.php` (1,000 random
cases), and the existing `BalancedGreedyArenaTest` passes against it. A preview is in
[upstream-preview-greedy-arena.md](../archive/upstream-preview-greedy-arena.md); nothing
has been sent upstream.

## What the baseline leaves on the table

These are the gaps the new algorithms should close, from the same run.

- **Repeat machines** (above): the biggest gap, and the quick win closes most of it.
- **IFPA label balance:** when labels exist but the arena step ignores them
  (labels-ignored: 10/6/4 machines, 1 game per round, 6 rounds), 32 of 40
  players end up with a different mix of games per label than the most common
  mix. Neither balanced class looks at labels.
- **Scarce labels:** modelling Label banks as "game slot i draws only from
  label i", the 10/6/4 split for 10 groups leaves 60 of 180 games per event
  with no machine (MID and OLD can't serve every group at once). MPE's real
  Label banks code shares machines between groups instead, which is the
  workaround that cuts opponent variety (see [goals.md](goals.md)). This is the
  case for label-aware planning later.
- **3-player groups:** never more short groups than the minimum, but the
  spread across players is sometimes 2 instead of the ideal 1 (league-18: 2.0;
  mpe-255774: 1.3; league-13: 1.1).
- **Opponent variety:** `BalancedGreedyPairing` is already strong: near zero
  repeat meetings in every large event, against 520 to 550 for the older
  `BalancedPairing` in the 140-player events (which is also 10 times slower).
  Small leagues have repeats that are hard to avoid (league-13: 11.5 repeat
  meetings over 5 rounds).
- **Skill mix:** the balanced classes ignore skill. The spread of
  strength of schedule across players (0.03 to 0.09 in skill percentile) is
  lower than random only because players meet more distinct opponents. Any
  fix may use only results from within the tournament, never outside
  ratings ([goals.md](goals.md#4-play-opponents-across-a-range-of-skill-levels)).
- **Pairing time:** `BalancedGreedyPairing` is slowest in mid-size fields
  (32 to 64 players: worst round 100 to 230 ms), because it rarely reaches
  zero cost and runs all 100 iterations. Large fields reach zero cost quickly.

## Caveats

- Skill for scoring is final standings for fixtures (which partly reflect
  who the player met) and a random percentile for synthetic players. It is
  used only to score schedules; no algorithm sees it.
- Fixtures replay the real attendance and machines but not the real
  pairing format: Swiss, tiered and knockout events are simulated as if
  they were balanced, to reuse their field shapes.
- The Label banks model is ours; MPE's real code is private.
- Machines that were switched off part way through an event can't be seen
  in the exports.
- Not done yet from [benchmark-plan.md](benchmark-plan.md): iteration sweeps, lower
  bounds and the exact-solver oracle, parallel-process throughput, Swiss
  formats with simulated results, and `BalancedPlayerArenaPairing` (rejected
  by users in practice).
