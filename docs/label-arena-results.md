# Label-aware arena assignment (the IFPA grouping rule)

The IFPA rule, as clarified by the project owner ([goals.md](goals.md#5-comply-with-the-ifpa-machine-grouping-rule)):
over the whole event, every player plays the same number of games on each
machine grouping (arena label) as every other player. Round and order don't
matter.

This doc covers three prototypes and what the benchmark says about them.
Code is in `bench/lib/` (prototypes, not in `src/` yet). Nothing has been
proposed upstream.

| Prototype | What it changes | Code |
| --- | --- | --- |
| **Staggered Label banks** | Arena step only. Label banks as today (one game per label each round), but when a label has fewer machines than groups, groups start on different labels so each label serves about groups / labels groups per game slot. Machines within a label are chosen by the greedy arena class with the least-used tie-breaker. | `src/LabelBanksArena.php` (with `tests/LabelBanksArenaTest.php`) |
| **Label planner** | A new step **between** pairing and arenas, for single-game rounds. It decides which label each player plays this round, pairs each label's players with the usual pairing class (`BalancedGreedyPairing`, unchanged, with the full opponent history), then picks machines within the label. | `bench/lib/LabelPlanner.php`, wired up in `bench/lib/Simulator.php` |
| **Arena-only labels** | Arena step only, for single-game rounds. Groups come from the label-blind pairing; the arena step picks each group's label from what its members need. | `LabelBalancedArena` in `bench/lib/LabelArenas.php` |

## Results in one paragraph

- **Arena-only can't meet the rule in single-game rounds.** Once groups are
  formed without looking at labels, a group's members often need different
  labels, and someone gets ahead. It does better than ignoring labels in
  most events (and worse in one), but 16 to 41 players per event still end with a different
  label mix. The pairing step has to know about labels.
- **The label planner meets the rule exactly in every scenario** (0 players
  off), keeps every player within 1 game per label of the field after every
  round (so an event that stops early is still nearly balanced), and gives
  each player **1.5 to 2.8 times as many different opponents** as Label banks
  for the same games (about 2.3 times with 3 labels; with 2 labels the most
  possible is 2 times). It costs some repeat meetings, and single-game rounds
  take longer in total because the room waits for the slowest group more
  often (see below).
- **Staggered Label banks fixes the scarce-machine case for Label banks** with
  no change to pairing. Test event 287030 (48 players, 4 machines per label)
  showed what MPE does today: every group plays the labels in the same order
  and each machine is given to 3 groups in the same game slot, so groups
  queue. In a queue model of the room that event takes 40 game-lengths;
  staggering gives every game its own machine and takes 18, with the same
  opponents and equal label counts. When labels have enough machines, it
  makes exactly the same choices as the greedy arena class.
- **Speed:** both new paths are faster per round than the current default on
  the same event shape (details below).

## How the planner works

It uses only what MPE already passes to the arena step: each player's plays
per machine (`arena_plays`), the machine labels, and the machines available
this round. No outside ratings.

1. **Needs.** A player may only play a label they have played least so far.
   This is the whole rule in one line: counts stay within 1 of each other,
   and are equal whenever a player's games are a multiple of the number of
   labels.
2. **Bucket sizes.** It picks how many players play each label this round:
   each size must split into groups of 3 and 4, with no more 3-player groups
   than the round needs, no more groups than the label has machines (a group
   beyond that waits), and close to each label's demand. A size vector is
   only kept if the players can actually be placed (Hall's condition over
   the 2 to 4 labels).
3. **Look-ahead to the end of the label cycle.** In small fields with 3 or 4
   labels, a careless split can leave, for example, 5 players who all still
   need the same label in the last round of the cycle, which can't be
   grouped. For fields under 16 players per label, it checks that the rest
   of the cycle can still be planned cleanly before accepting a split.
4. **Fill.** Players are placed by type (which labels they need), spread
   over their labels so next round's needs stay mixed, with a small max-flow
   to finish. Players within a type are chosen at random.
5. **Fallback.** If no clean plan exists (only seen with 17 players, 4
   labels and one machine for some labels), it allows a few players one
   game ahead on a label and swaps players between labels to keep that
   number as small as possible.

`php bench/check-labels.php` runs 300 random events (6 to 130 players, 2 to
4 labels, scarce to plentiful machines, some with a player leaving and one
joining) and checks that every player is placed once in a valid bucket,
that final counts are equal, and that staggered Label banks never
double-books a machine. Result: 0 failures; 4 of 2,798 rounds needed the
fallback (all in 17-player, 4-label events with one machine on some labels),
moving 3 or 4 players each time.

## Benchmark

Full tables: [bench/baselines/2026-12-02-labels.md](../bench/baselines/2026-12-02-labels.md).
Run with `php bench/run.php --suite=labels` and `--suite=labelspeed`.

Each Label banks event (the three real ones and seven synthetic ones) runs
as it was, n games per round with one per label, and again as single-game
rounds with the same games per player. 10 seeds each. Pairing is
`BalancedGreedyPairing` everywhere.

- **Label off:** players whose games-per-label mix differs from the most
  common mix among players with the same number of games. 0 means compliant.
- **Worst gap:** the largest per-label gap between two players with the
  same number of games after any round.
- **Waits:** games that had no free machine of their label at all (the new
  paths only): the game is played later in the round on its planned label
  and counts toward the label totals.
- **Label banks, today** follows what test event 287030 showed MPE does
  (next section): every group plays the labels in the TD's order, the arena
  class picks a machine per game slot within the slot's label, and a group
  that doesn't get a free machine is given one another group already has in
  that slot (the least shared one). Those groups queue.
- **Time:** simulated event length in average games. Each game takes a
  random time (mean 1, about 30% spread). Groups play their games in slot
  order and each machine serves one group at a time, so a machine shared in
  a slot, or reused by another group in the next slot, makes groups wait. A
  round ends when its last group finishes. It is a rough model.

### What MPE actually does: test event 287030

Tommy ran a test event on MPE built for this case: 48 players (12 groups), 6
rounds of 3 games, Label banks with game 1 New, game 2 Mid, game 3 Old, and
only 4 machines per label. Fixture: `fixtures/mpe-tests/tournament-287030.json`.

- Every group played New, Mid, Old in that order in every round. **No
  staggering.**
- Every machine was given to **3 groups in the same game slot** (144 shared
  slot assignments over the event, 12 per round), so 8 of 12 groups wait at
  each step. MPE does not spread the sharing out: some pairs of groups were
  given the same machine in two slots of the same round.
- Label counts are equal for everyone (it is Label banks), opponents are all
  new (18 distinct per player), and repeat machine plays are 324 (the
  minimum possible with 18 games on 12 machines is 288).

`php bench/label-banks-queue.php fixtures/mpe-tests/tournament-287030.json`
replays the event through a queue model (each game takes one unit; each
machine serves its groups one at a time in game-slot order; a round ends
when the last group finishes) and runs the prototypes on the same field
(10 seeds):

| Structure | Event time (games) | Machine shared in a slot | Repeat machine plays | Distinct opponents | Label off |
| --- | --- | --- | --- | --- | --- |
| MPE Label banks (actual) | 40.0 | 144 | 324 | 18.0 | 0 |
| Label banks, staggered (prototype) | **18.0** | 0 | 314 | 18.0 | 0 |
| Label banks, simulator model of today | 38.2 | 144 | 357 | 18.0 | 0 |
| Single-game rounds, label planner (prototype) | **18.0** | 0 | 314 | **41.3** | 0 |

The unit-time queue model favours single-game rounds (with equal game
lengths, the "wait for the slowest group" cost disappears), so compare
staggered banks and the planner using the random-length model in the tables
below. The simulator's "Label banks, today" now shares machines the same way
and lands close to the real event (41.2 game-lengths with random game times
against 40 in the unit model).

### Scarce labels (synthetic)

Means over 10 seeds.

Label banks (today and staggered) always keeps label counts equal, so the
Label off and Worst gap columns only matter for single-game rounds.

| Event | Structure | Label off | Worst gap | Distinct opponents | Opponent repeats | Waits | Time |
| --- | --- | --- | --- | --- | --- | --- | --- |
| 48 players, 4/4/4 machines (12 groups) | Label banks, today | 0 | 0 | 18.0 | 0 | 0 | 41.2 |
| | Label banks, staggered | 0 | 0 | 18.0 | 0 | 0 | **25.2** |
| | Single-game, labels ignored | 39.4 | 7 | 44.9 | 218 | 0 | 28.0 |
| | Single-game, arena-only labels | 32.2 | 4 | 44.9 | 218 | 0 | 28.0 |
| | Single-game, planned | **0** | 1 | **41.1** | 309 | 0 | 28.0 |
| 47 players, 5/4/3 machines | Label banks, today | 0 | 0 | 17.6 | 0 | 0 | 43.4 |
| | Label banks, staggered | 0 | 0 | 17.6 | 0 | 0 | **34.6** |
| | Single-game, planned | **0** | 1 | **40.2** | 261 | 18 | 33.4 |
| 64 players, 5/5/5 machines (16 groups) | Label banks, today | 0 | 0 | 15.0 | 0 | 0 | 36.7 |
| | Label banks, staggered | 0 | 0 | 15.0 | 0 | 0 | **24.6** |
| | Single-game, planned | **0** | 1 | **42.5** | 80 | 15 | 32.3 |
| 40 players, 10/6/4 machines | Label banks, today | 0 | 0 | 18.0 | 0.3 | 0 | 34.1 |
| | Label banks, staggered | 0 | 0 | 18.0 | 0.3 | 0 | **24.0** |
| | Single-game, planned | **0** | 1 | **36.0** | 360 | 0 | 27.7 |
| 32 players, 2 labels, 4/4 machines | Label banks, today | 0 | 0 | 17.9 | 1.4 | 0 | 24.3 |
| | Label banks, staggered | 0 | 0 | 17.9 | 1.4 | 0 | **16.1** |
| | Single-game, planned | **0** | 1 | **27.0** | 143 | 0 | 17.9 |
| 30 players, 4 labels, 3/3/2/2 machines | Label banks, today | 0 | 0 | 11.2 | 0 | 0 | 33.9 |
| | Label banks, staggered | 0 | 0 | 11.2 | 0 | 0 | **20.0** |
| | Single-game, planned | **0** | 1 | **26.0** | 282 | 0 | 22.0 |
| 50 players, 4/4/4, 3 late arrivals, 3 leave | Label banks, today | 0 | 0 | 16.9 | 0 | 0 | 40.8 |
| | Label banks, staggered | 0 | 0 | 16.9 | 0 | 0 | **26.2** |
| | Single-game, planned | **0** | 1 | **40.2** | 264 | 6 | 31.0 |

Staggered Label banks cuts the event time by 20 to 41% against today's Label
banks in every scarce case, with identical groups and equal label counts. It
also lowers repeat machine plays (for example 354 to 314 with 4/4/4, where 288
is the minimum), because MPE's sharing piles groups onto the same machines.

Where a label has fewer machines than its share of the groups (5/4/3 has 3
OLD machines for 12 groups, so 4 OLD games per slot; 5/5/5 has 16 groups),
staggered Label banks still shares that label's machines, spread as evenly
as possible, and the single-game planner makes a group wait. Some waiting is
unavoidable under any structure that keeps the rule. The 5/4/3 case gains the
least (20%).

### Real Label banks events

These had about one machine per label per group, so there was nothing to
stagger: staggered Label banks makes the same choices as the greedy arena
class (machine repeats 86 to 1.7 in 236037, unused machines 25.8 to 0 in
286840, as in [benchmark-results.md](benchmark-results.md)).

| Event | Structure | Label off | Distinct opponents | Opponent repeats | Time |
| --- | --- | --- | --- | --- | --- |
| 236037 (64 players, 24 games, NEW/MID/OLD) | Label banks | 0 | 23.2 | 0 | 30.6 |
| | Single-game, labels ignored | 57.3 | 59.3 | 334 | 39.4 |
| | Single-game, arena-only labels | 36.7 | 59.3 | 334 | 39.4 |
| | Single-game, planned | **0** | **55.2** | 467 | 39.4 |
| 275183 (46 players, 10 games, 2 labels) | Label banks | 0 | 14.3 | 0 | 13.1 |
| | Single-game, planned | **0** | **27.9** | 19 | 14.9 |
| 286840 (58 players, 8 games, Modern/Classic) | Label banks | 0 | 11.6 | 0 | 10.8 |
| | Single-game, planned | **0** | **23.2** | 0.6 | 12.0 |

275183's machines lost their labels before the export, so each machine is
labelled by the game slot it was always used in (no machine was used in
two slots).

### The trade-off of single-game rounds

- **More opponents:** 1.5 to 2.8 times as many different opponents per
  player, which is the whole point.
- **More repeat meetings than label-blind single-game rounds** (for example
  309 against 218 in the 4/4/4 event). Within a round, a player can only be
  grouped with players who need the same label, so the pairing class has a
  smaller pool. A smarter choice of which players go to which label (today
  it is random within each type) is the obvious next improvement.
- **Longer events in the time model:** 24 rounds of 1 game wait for the
  slowest group 24 times, while 8 rounds of 3 games wait 8 times, and a
  group's 3-game total varies less than a single game. In 236037 that is
  39.4 against 30.6 (+29%). In the scarce events, single-game planned rounds
  are still faster than Label banks today (28 against 41 with 4/4/4), but
  slower than staggered Label banks (28 against 25). The model is rough; real
  events with a "start the next round when ready" habit may lose less.

So there is a real choice for the tournament director: staggered Label banks
when time matters most, planned single-game rounds when opponent variety
matters most. A hybrid (planned 2-game rounds) is a possible middle ground
not built yet.

## Speed

From `--suite=labelspeed` (same machine, PHP 8.3.6). Pairing plus arena time
per round, median / worst round, 3 seeds, 2 to 4 labels.

- **Single-game rounds:** the planned path (planner + pairing per label +
  arena per label) is faster than the current default (`BalancedGreedyPairing`
  + `BalancedArena`, labels ignored) in 29 of 30 cells at the median,
  because pairing several small buckets is cheaper than pairing the whole
  field. Examples: 32 players, 3 labels, scarce: 60.6 / 143 ms baseline
  against 16.7 / 24 ms planned; 256 players, 3 labels, plentiful:
  156 / 285 ms against 4.7 / 11 ms. The one exception is 128 players with 4
  labels and plentiful machines at the median (12.8 against 13.9 ms), where
  the worst round is still far better (116 against 30 ms). Worst-round time
  is a little higher than the baseline in 2 cells of 64 players with 2 or 4
  labels and scarce machines (161 against 187 ms, 124 against 126 ms).
- **Label banks:** staggered Label banks is faster than today's Label banks
  per round in most cells (for example 256 players, 4 labels, plentiful:
  231 / 484 ms against 3.0 / 4.9 ms). In some scarce cells today's version is
  faster at the median (for example 64 players, 4 labels: 0.6 against
  7.1 ms), because today it assigns only as many groups as there are machines
  and skips the rest. Both are a few milliseconds.
- **Many small events** (150 events of 12 to 40 players, 2 to 4 labels,
  back to back): planned single-game rounds use 8.3 ms of CPU per round
  against 14.4 ms for the default on the same rounds. Per game played,
  Label banks is far cheaper (0.4 ms) because it pairs once per n games.
  Single-game rounds pair n times as often by design, which is the price of
  n times as many pairings. Staggered Label banks costs the same as today's
  Label banks (0.41 against 0.46 ms per game).

## What this would need from MPE

All three use inputs MPE already has. The differences are where they plug in:

- **Staggered Label banks:** the arena step for Label banks would receive
  the label order and the machine labels, and return a machine per game slot
  per group as today. The slot order then differs between groups when a
  label is scarce, so scorekeeping and the round view must allow group A to
  play OLD first while group B plays NEW first. That is how TDs already run
  the sharing workaround by hand, but we don't know how MPE's private Label
  banks code orders games.
- **Label planner:** needs a step between pairing and arenas, called once
  per round: plan labels, call the pairing class once per label, then the
  arena step once per label. That is a change in MPE's private round
  generation, not in this library alone. Pairing classes don't change.
- **Event sizing warning:** exact equality needs each player's total games
  to be a multiple of the number of labels. MPE could warn when the
  configured rounds don't allow that.

## Open questions and next steps

- Better mixing inside the planner (choose which players of a type go to
  which label by opponent history) to cut the extra repeat meetings.
- A hybrid structure (planned 2-game rounds) for events that want fewer,
  longer rounds.
- Move the chosen prototype into `src/` with PHPUnit tests once the owner
  picks a direction.
