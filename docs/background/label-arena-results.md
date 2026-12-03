# Label-aware arena assignment (the IFPA grouping rule)

The IFPA rule, as clarified by the project owner ([goals.md](goals.md#5-comply-with-the-ifpa-machine-grouping-rule)):
over the whole event, every player plays the same number of games on each
machine grouping (arena label) as every other player. Round and order don't
matter.

This doc covers three prototypes and what the benchmark says about them.
Label banks in lanes and the label planner are in `src/`; arena-only labels
is a prototype in `bench/lib/`. Label banks in lanes is part of the first
upstream proposal ([upstream-proposal.md](../upstream-proposal.md)) and the
planner is the second
([upstream-proposal-label-planner.md](../upstream-proposal-label-planner.md)).
Neither has been sent.

| Prototype | What it changes | Code |
| --- | --- | --- |
| **Label banks in lanes** | Arena step only. Label banks as today (one game per label each round, every group on the same label in a game slot), but when a label has fewer machines than groups, the groups sharing a machine stay together for the whole round (a lane), so they move through the bank one behind the other instead of queueing again at every game. Machines within a label are chosen by the greedy arena class with the least-used tie-breaker. Optional `stagger` mode starts groups on different labels instead, which departs from the director's label for each game. | `src/LabelBanksArena.php` (with `tests/LabelBanksArenaTest.php`) |
| **Label planner** | A new step **between** pairing and arenas, for single-game rounds. It decides which label each player plays this round, pairs each label's players with the usual pairing class (`BalancedGreedyPairing`, unchanged, with the full opponent history), then picks machines within the label. | `src/LabelPlanner.php` (with `tests/LabelPlannerTest.php`), wired up in `bench/lib/Simulator.php` |
| **Arena-only labels** | Arena step only, for single-game rounds. Groups come from the label-blind pairing; the arena step picks each group's label from what its members need. | `LabelBalancedArena` in `bench/lib/LabelArenas.php` |

## Results in one paragraph

- **Arena-only can't meet the rule in single-game rounds.** Once groups are
  formed without looking at labels, a group's members often need different
  labels, and someone gets ahead. It does better than ignoring labels in
  most events (and worse in one), but 38 to 87% of players per event (17 of
  46 to 41 of 47) still end up with an unbalanced number of arenas from each
  label. The pairing step has to know about labels.
- **The label planner meets the rule exactly in every scenario** (0 players
  off), keeps every player within 1 game per label of the field after every
  round (so an event that stops early is still nearly balanced), and gives
  each player **1.5 to 2.8 times as many different opponents** as Label banks
  for the same games (about 2.3 times with 3 labels; with 2 labels the most
  possible is 2 times). It costs some repeat meetings, and single-game rounds
  take longer in total because the room waits for the slowest group more
  often (see below).
- **Lanes make scarce-machine Label banks faster, within what MPE's round
  view can show.** Test event 287030 (48 players, 4 machines per label)
  showed what MPE does today: every group plays the labels in the same order
  and each machine is given to 3 groups in the same game slot, with the
  sharing reshuffled every slot, so groups queue again at every game. In a
  queue model of the room where every game takes the same time, that event
  takes 38 game-lengths and lanes take 30, the least possible while every
  group is on the same label in a slot. **With realistic, varying game
  times the gain shrinks to 2 to 8%** (one case is 3% slower), because a
  lane only flows while its groups' games take about the same time. Lanes
  also cut repeat machine plays a little and spread sharing evenly.
  Staggering (groups start on different labels) would cut event time by
  about a third, but it departs from the label the director picked for
  each game, which is what Label banks asks for, so it is kept only as an
  optional mode. (Corrected 2026-12-03: MPE's round view lists each group's machine for each game and doesn't show labels, so it can show groups on different labels in the same game. The fixed part is Label banks' setup, where the director picks one label for each game.)
  When labels have enough machines, lanes make exactly the same choices as
  the greedy arena class.
- **Without changing Label banks' setup, the fix for scarce labels is single-game
  rounds with the planner, or the planner's rounds of several games with
  varied order.** They are 21 to 31% shorter than Label banks
  today in six of seven scarce events, give every game its own machine
  when labels have their share of machines, and give about 2.3 times the
  opponents. Each round has one game per group, so the round view has
  nothing new to show, but MPE's round generation needs the planning step.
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
5. **Opponent mixing (optional).** If the caller passes the opponent
   history (`$previously_matched`, the same array the pairing class takes),
   players with identical label counts are swapped between labels so each
   label's players have met each other as little as possible (cost: sum of
   times met, squared, over pairs in a label). Only identical players are
   swapped, so every count, bucket size and look-ahead check stays exactly
   as planned. Without the history, nothing changes.
6. **Fallback.** If no clean plan exists (only seen with 17 players, 4
   labels and one machine for some labels), it allows a few players one
   game ahead on a label and swaps players between labels to keep that
   number as small as possible.

`php bench/check-labels.php` runs 300 random events (6 to 130 players, 2 to
4 labels, scarce to plentiful machines, some with a player leaving and one
joining; every other event with opponent mixing on) and checks that every player is placed once in a valid bucket,
that final counts are equal, that Label banks in lanes keeps every group on
the slot's label and shares as evenly as possible, and that stagger mode
never double-books a machine when labels have their share of machines. Result: 0 failures; 4 of 2,798 rounds needed the
fallback (all in 17-player, 4-label events with one machine on some labels),
moving 3 or 4 players each time.

## Benchmark

Full tables: [bench/baselines/2026-12-02-labels.md](../../bench/baselines/2026-12-02-labels.md).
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
machine serves its groups one at a time, first come, first served; a round
ends when the last group finishes) and runs the prototypes on the same field
(10 seeds):

| Structure | Event time (games) | Machine shared in a slot | Repeat machine plays | Distinct opponents | Label off |
| --- | --- | --- | --- | --- | --- |
| MPE Label banks (actual) | 38.0 | 144 | 324 | 18.0 | 0 |
| Label banks in lanes (proposed) | **30.0** | 144 | 342 | 18.0 | 0 |
| Label banks, staggered (needs a per-group label order) | 18.0 | 0 | 314 | 18.0 | 0 |
| Label banks, simulator model of today | 36.5 | 144 | 357 | 18.0 | 0 |
| Single-game rounds, label planner (prototype) | **18.0** | 0 | 314 | **41.3** | 0 |

Lanes can't do better than 30 here: with 12 groups on 4 machines of the
slot's label, the third group on a machine can't start its first game until
two games have been played on it, so each round takes at least 5 games.
Lanes repeat machines a little more than MPE (342 against 324), because a
lane's machine has to suit all of its groups' players at once.

The unit-time queue model favours single-game rounds (with equal game
lengths, the "wait for the slowest group" cost disappears), so compare
Label banks and the planner using the random-length model in the tables
below. The simulator's "Label banks, today" shares machines the same way
MPE does and lands close to the real event (36.5 against 38 in the unit
model).

### Scarce labels (synthetic)

Means over 10 seeds.

Label banks (today, lanes and staggered) always keeps label counts equal, so the
Label off and Worst gap columns only matter for single-game rounds.

| Event | Structure | Label off | Worst gap | Distinct opponents | Opponent repeats | Machine repeats | Waits | Time |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 48 players, 4/4/4 machines (12 groups) | Label banks, today | 0 | 0 | 18.0 | 0 | 354 | 0 | 39.1 |
| | Label banks in lanes | 0 | 0 | 18.0 | 0 | 346 | 0 | **36.5** |
| | Label banks, staggered (not in MPE's view) | 0 | 0 | 18.0 | 0 | 314 | 0 | 25.2 |
| | Single-game, labels ignored | 39.4 | 7 | 44.9 | 218 | | 0 | 28.0 |
| | Single-game, arena-only labels | 32.2 | 4 | 44.9 | 218 | | 0 | 28.0 |
| | Single-game, planned | **0** | 1 | **41.1** | 309 | 312 | 0 | **28.0** |
| 47 players, 5/4/3 machines | Label banks, today | 0 | 0 | 17.6 | 0 | 359 | 0 | 41.6 |
| | Label banks in lanes | 0 | 0 | 17.6 | 0 | 343 | 0 | 42.9 |
| | Label banks, staggered (not in MPE's view) | 0 | 0 | 17.6 | 0 | 316 | 0 | 30.5 |
| | Single-game, planned | **0** | 1 | **40.2** | 261 | 255 | 18 | **33.4** |
| 64 players, 5/5/5 machines (16 groups) | Label banks, today | 0 | 0 | 15.0 | 0 | 268 | 0 | 35.7 |
| | Label banks in lanes | 0 | 0 | 15.0 | 0 | 243 | 0 | **33.5** |
| | Label banks, staggered (not in MPE's view) | 0 | 0 | 15.0 | 0 | 191 | 0 | 24.2 |
| | Single-game, planned | **0** | 1 | **42.5** | 80 | 155 | 15 | **32.3** |
| 40 players, 10/6/4 machines | Label banks, today | 0 | 0 | 18.0 | 0.3 | 190 | 0 | 32.8 |
| | Label banks in lanes | 0 | 0 | 18.0 | 0.3 | 160 | 0 | **32.1** |
| | Label banks, staggered (not in MPE's view) | 0 | 0 | 18.0 | 0.3 | 137 | 0 | 24.0 |
| | Single-game, planned | **0** | 1 | **36.0** | 360 | 135 | 0 | **27.7** |
| 32 players, 2 labels, 4/4 machines | Label banks, today | 0 | 0 | 17.9 | 1.4 | 153 | 0 | 23.1 |
| | Label banks in lanes | 0 | 0 | 17.9 | 1.4 | 149 | 0 | **21.3** |
| | Label banks, staggered (not in MPE's view) | 0 | 0 | 17.9 | 1.4 | 141 | 0 | 16.1 |
| | Single-game, planned | **0** | 1 | **27.0** | 143 | 139 | 0 | **17.9** |
| 30 players, 4 labels, 3/3/2/2 machines | Label banks, today | 0 | 0 | 11.2 | 0 | 208 | 0 | 32.3 |
| | Label banks in lanes | 0 | 0 | 11.2 | 0 | 208 | 0 | **31.4** |
| | Label banks, staggered (not in MPE's view) | 0 | 0 | 11.2 | 0 | 194 | 0 | 20.0 |
| | Single-game, planned | **0** | 1 | **26.0** | 282 | 192 | 0 | **22.0** |
| 50 players, 4/4/4, 3 late arrivals, 3 leave | Label banks, today | 0 | 0 | 16.9 | 0 | 347 | 0 | 39.0 |
| | Label banks in lanes | 0 | 0 | 16.9 | 0 | 338 | 0 | **37.2** |
| | Label banks, staggered (not in MPE's view) | 0 | 0 | 16.9 | 0 | 305 | 0 | 26.0 |
| | Single-game, planned | **0** | 1 | **40.2** | 264 | 288 | 6 | **31.0** |

With random game lengths, **lanes gain much less than in the unit-time
replay**: 2 to 8% shorter than today in six of seven scarce events, and 3%
longer with 5/4/3 machines. A lane only flows if its groups' games take
about the same time; once one game runs long, the lane behind it waits just
as it does today. With 5/4/3 the labels have different numbers of lanes
(5, 4 and 3), so lanes can't line up across slots. Lanes do cut repeat
machine plays (up to 16% fewer, 190 to 160 with 10/6/4), spread sharing
evenly, and never pile two shared slots on the same pair of groups.

**Planned single-game rounds fix scarce labels without changing Label
banks' setup**: 21 to 31% shorter than Label banks today in six
of seven scarce events (28.0 against 39.1 with 4/4/4), with equal label
counts and about 2.3 times the opponents, at the cost of more repeat
meetings. Each round has one game per group, so the round view shows
nothing new; groups on different labels in the same round is how single-game
rounds with the Balanced setting already look. Staggered Label banks would
be faster still, but it departs from the director's label for each game.
The label planner's rounds of several games now vary the order this way
([upstream-proposal-label-planner.md](../upstream-proposal-label-planner.md)).

### Real Label banks events

These had about one machine per label per group, so nothing is shared:
Label banks in lanes makes the same choices as the greedy arena class
(machine repeats 86 to 2.6 in 236037, unused machines 25.8 to 0 in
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
- **More repeat meetings than label-blind single-game rounds**, because
  within a round a player can only be grouped with players who need the
  same label, so the pairing class has a smaller pool. Opponent mixing
  closes most of that gap; see the next section.
- **Longer events in the time model:** 24 rounds of 1 game wait for the
  slowest group 24 times, while 8 rounds of 3 games wait 8 times, and a
  group's 3-game total varies less than a single game. In 236037 that is
  39.4 against 30.6 (+29%). In the scarce events, single-game planned rounds
  are faster than Label banks today or in lanes (28 against 39 and 36.5
  with 4/4/4). The model is rough; real events with a "start the next round
  when ready" habit may lose less.

So for the tournament director: Label banks (in lanes) when machines are
plentiful and fewer, longer rounds matter most; planned single-game rounds
when machines are scarce or opponent variety matters most. A hybrid
(planned 2-game rounds) is a possible middle ground not built yet.

### Opponent mixing in the planner

Same scenarios and seeds (10), single-game rounds. "Labels ignored" is the
label-blind single-game run (it breaks the rule) for reference.

| Event | Labels ignored | Planned | Planned + mixing | Distinct opponents (planned / + mixing) |
| --- | --- | --- | --- | --- |
| 236037 (64 players, 24 games) | 334 | 467 | **382** | 55.2 / 57.8 |
| 275183 (46 players, 10 games) | 3.0 | 18.8 | **4.2** | 27.9 / 28.5 |
| 286840 (58 players, 8 games) | 0 | 0.6 | **0** | 23.2 / 23.2 |
| 48 players, 12/12/12 machines | 218 | 309 | **249** | 41.1 / 43.6 |
| 48 players, 4/4/4 machines | 218 | 309 | **249** | 41.1 / 43.6 |
| 40 players, 10/6/4 machines | 307 | 360 | **327** | 36.0 / 37.7 |
| 47 players, 5/4/3 machines | 204 | 261 | **204** | 40.2 / 42.6 |
| 64 players, 5/5/5 machines | 22 | 80 | **32** | 42.5 / 44.0 |
| 32 players, 2 labels, 4/4 | 105 | 143 | **119** | 27.0 / 28.6 |
| 30 players, 4 labels, 3/3/2/2 | 238 | 282 | **251** | 26.0 / 28.1 |
| 50 players, 4/4/4, churn | 169 | 264 | **203** | 40.2 / 42.7 |

Opponent repeats (pairs meeting again, summed over the event). Mixing cuts
the planner's repeats by 9 to 78% and recovers 60 to 100% of the gap to
label-blind rounds, with label counts still exactly equal (0 players off,
worst gap 1) and event time unchanged within noise. It also makes pairing
faster, because the pairing class finds good groups sooner.

## Speed

From `--suite=labelspeed` (same machine, PHP 8.3.6). Pairing plus arena time
per round, median / worst round, 3 seeds, 2 to 4 labels.

- **Single-game rounds:** the planned path (planner with opponent mixing +
  pairing per label + arena per label) is faster than the current default (`BalancedGreedyPairing`
  + `BalancedArena`, labels ignored) in 29 of 30 cells at the median,
  because pairing several small buckets is cheaper than pairing the whole
  field. With mixing it is faster in all 30 cells, at the median and the
  worst round. Examples: 32 players, 3 labels, scarce: 41.7 / 77 ms
  baseline against 14.0 / 32 ms; 256 players, 3 labels, plentiful:
  150 / 199 ms against 8.3 / 37 ms. Mixing adds a few ms per round at 256
  players (worst rounds 37 to 45 ms against 6 to 15 without it).
- **Label banks:** lanes are faster than the simulated Label banks today
  (`BalancedArena` per slot) in all 30 cells, at the median and the worst
  round (for example 256 players, 4 labels, plentiful: 231 / 450 ms
  against 1.7 / 2.9 ms). Lanes take at most about 8 / 13 ms per round.
- **Many small events** (150 events of 12 to 40 players, 2 to 4 labels,
  back to back): planned single-game rounds with mixing use 5.9 ms of CPU
  per round against 11.6 ms for the default on the same rounds. Per game played,
  Label banks is far cheaper (0.31 ms) because it pairs once per n games.
  Single-game rounds pair n times as often by design, which is the price of
  n times as many pairings. Label banks in lanes costs less than the
  simulated Label banks today (0.31 against 1.72 ms per game).

## What this would need from MPE

All three use inputs MPE already has. The differences are where they plug in:

- **Label banks in lanes:** the arena step for Label banks would receive
  the label order and the machine labels, and return a machine per game slot
  per group as today. Every group keeps the director's order, so the round
  view and scorekeeping don't change. This is the upstream proposal
  ([upstream-preview-label-banks.md](../archive/upstream-preview-label-banks.md)).
- **Stagger mode:** group A plays OLD while group B plays NEW in the same
  game, which departs from the label the director picked for each game in
  Label banks, so stagger is not proposed for Label banks. (Corrected 2026-12-03: MPE's round view lists each group's machine for each game and doesn't show labels, so it can show groups on different labels in the same game. The fixed part is Label banks' setup, where the director picks one label for each game.)
- **Label planner:** needs a step between pairing and arenas, called once
  per round: plan labels, call the pairing class once per label, then the
  arena step once per label. That is a change in MPE's private round
  generation, not in this library alone. Pairing classes don't change. It
  also needs the director to name which labels are groupings, since labels
  also hold notes and locations. Now a separate upstream proposal:
  [upstream-proposal-label-planner.md](../upstream-proposal-label-planner.md).
- **Event sizing warning:** exact equality needs each player's total games
  to be a multiple of the number of labels. MPE could warn when the
  configured rounds don't allow that.

## Open questions and next steps

- Mixing could also swap players of different types when both may play
  both labels; that changes next round's needs, so it would need the
  look-ahead re-checked. Not tried.
- A hybrid structure (planned 2-game rounds) for events that want fewer,
  longer rounds.
- Move the chosen prototype into `src/` with PHPUnit tests once the owner
  picks a direction.
