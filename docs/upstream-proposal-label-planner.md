# Second proposal for the MPE author: the label planner (not sent)

This is a second upstream proposal, separate from the first one in
[upstream-proposal.md](upstream-proposal.md) (`BalancedGreedyPairingFair`
and `BalancedGreedyArenaFair`). The two are written to be read together, so
the maintainer can weigh them side by side and take either one, both, or
neither. Nothing here has been sent: per
[mpe-access-rules.md](mpe-access-rules.md), nothing goes upstream until the
project owner has reviewed it.

The most important difference: the first proposal offers classes with the
same interface as classes MPE already calls. This one offers a class that
MPE has nowhere to call today. Using it needs new work in MPE's own round
generation and a new tournament director setting. The library side is
ready to review; the MPE side is described below as well as we can from
outside, and it is the larger part.

## The problem

The IFPA machine-grouping rule, as we understand it: over the whole event,
every player plays the same number of games on each machine grouping (for
example New, Mid and Old). Round and order don't matter.

In MPE today, as far as we can tell, the only setting that keeps this rule
is Label banks, which needs rounds of several games with one game per
grouping. With single-game rounds and the "Balanced" settings, groupings
are ignored, and in our replays 21 to 58 players per event end with a
different mix of groupings (worst case 12 games apart on one grouping).

Choosing machines more carefully can't fix this in single-game rounds. We
tried an arena step that picks each group's grouping from what its members
need: once groups are formed without looking at groupings, a group's
members often need different ones, and 16 to 41 players per event still
end off ([label-arena-results.md](label-arena-results.md)). Who plays
together has to depend on who needs which grouping, so the decision has to
come before pairing.

## The proposal

**One pull request that adds one class, `LabelPlanner`, and changes no
existing file.** ~910 lines with comments, plus tests.

For one single-game round, it decides which grouping each player plays.
MPE would then pair each grouping's players with the pairing class it uses
today (one call per grouping, with the full history) and choose machines
within each grouping with the arena class it uses today (one call per
grouping, given only that grouping's free machines).

| Input | What it is | Does MPE pass it to a library class today? |
| --- | --- | --- |
| `$players` | The players in this round | Yes (pairing) |
| `$arena_plays` | Each player's plays per machine | Yes (arena assignment) |
| `$arena_labels` | Each machine's labels, as a string or a list | We think MPE has them (Label banks and "Limit arenas to a category" use them), but no library class MPE calls today receives them |
| `$available_arenas` | Machines free this round | Yes (arena assignment) |
| `$grouping_labels` | **New.** The labels the director names as groupings, for example `['New', 'Mid', 'Old']` | No: MPE has no such setting today |
| `$previously_matched` (optional) | Opponent history, as the pairing classes take it | Yes (pairing) |
| `$three_player_group_counts` (optional) | 3-player groups so far, as the pairing classes take them | Yes (pairing) |

It returns `[grouping => [player ids]]`, or `[]` when no grouping labels
are given, in which case MPE would generate the round as it does today.

### Why the director has to name the groupings

MPE labels do several jobs. Directors use them for notes ("EB Off"), for
locations ("Row 2"), and for groupings, and a machine can carry several at
once ("R1 Old, Old, R1", with the first shown most prominently). Directors
also name groupings freely. So the planner can't work out the groupings
from the labels it sees; it has to be told. The class counts only the named
labels: a machine belongs to the first of its own labels that is a grouping
(so "R1 Old, Old, R1" is an Old machine when Old is a grouping), labels
that aren't groupings are ignored, and a machine with no grouping label is
left out of planned rounds.

This is new work on MPE's side: a place in event setup to name the
groupings, storage for it, and decisions on edge cases (see below). It is
also what keeps the feature from changing any event whose director hasn't
asked for it.

## What adopting it would involve

We can't see MPE's code, so this is our best understanding, for the
maintainer to correct. Each item is real work.

1. **A director setting naming the grouping labels**, off by default.
   Event setup, storage and validation. Questions for the maintainer: what
   to do with a grouping that has no machines, whether to allow a machine
   with two grouping labels (the class uses the first in the machine's own
   order; refusing it at setup may be clearer), and whether the same
   setting should also feed Label banks' slot order.
2. **A planning step in round generation**, for single-game rounds when
   groupings are set: call the planner, then the pairing class once per
   grouping, then the arena class once per grouping with that grouping's
   free machines, and put the round together from the results. How group
   numbers, round records and logging work across several pairing calls is
   for the maintainer to judge.
3. **Groups that wait for a machine.** The planner avoids planning more
   groups for a grouping than it has free machines, but when machines are
   short a group may still wait. When the director later gives that game a
   machine, it has to be one of the planned grouping, or the rule breaks.
   We know "Any <label> arena" exists in the Assign arena dialog; whether
   "Automatically pick arena" would need to know the game's grouping, and
   where that would be stored, we can't tell from outside.
4. **Which formats offer it.** The class supports group play with groups
   of 4 (and 3-player groups when the count needs them), one game per
   round. Head-to-head, other group sizes and multi-game rounds aren't
   covered; Label banks remains the way to keep the rule with multi-game
   rounds.
5. **Event length.** Exact equality needs each player's games to be a
   multiple of the number of groupings. Until then counts are within 1 of
   each other. MPE might want to warn when the configured rounds don't
   allow exact equality. Optional.
6. **Hand edits and late changes.** The planner works from the machines
   players actually played (`arena_plays`), not from its own earlier plans,
   so late arrivals, withdrawals and hand-moved players are planned from
   where they really stand. A hand edit can still put someone ahead on a
   grouping; later rounds then steer them away from it. Our random-input
   checks cover arrivals and departures, not hand edits.
7. **Testing on MPE's side.** Beyond the library tests below: integration
   tests of the new step, test events (the project owner can run these and
   report back), then a few events whose directors care about the rule
   before wider use.
8. **Rollback.** Turning the setting off returns rounds to today's
   generation. Rounds already played keep their machines, so an event
   switched mid-way may end with unequal counts.

## What players and directors would see

From [bench/baselines/2026-12-03-label-planner.md](../bench/baselines/2026-12-03-label-planner.md):
the three real Label banks events and nine synthetic ones, each run as
single-game rounds with the same games per player, 10 seeds, simulated
results. "Planner" below is the planner (with the optional history and
3-player counts) followed by the classes MPE uses today, once per grouping.

- **The rule is met.** 0 players off in all 12 events, and after every
  round each player's counts are within 1 of each other, so an event that
  stops early is still close. Today's single-game rounds: 21 to 58 players
  off per event.
- **Nothing new in the round view.** Each round has one game per group,
  and groups on different groupings in the same round is how single-game
  rounds already look.
- **About the same opponent variety as single-game rounds today, with some
  more repeat meetings.** Distinct opponents per player drop by 0 to 8%
  (236037: 59.3 to 57.7). Repeat meetings rise, because a player can only
  be grouped with players who need the same grouping: 236037 334 to 385
  (+15%), a 48-player event 218 to 249 (+14%), a 64-player event 22 to 32.
  The optional opponent history recovers 60 to 100% of the gap the planner
  would otherwise open ([label-arena-results.md](label-arena-results.md#opponent-mixing-in-the-planner)).
- **Compared with Label banks** (same games): 1.5 to 2.8 times as many
  different opponents. In the time model, single-game rounds take longer
  than Label banks when machines are plentiful (236037: +29%), and are 21
  to 31% shorter when a grouping has fewer machines than there are groups
  ([label-arena-results.md](label-arena-results.md)). This is a director's
  choice of format, not a replacement for Label banks.
- **Event length against single-game rounds today:** within 2.5% in 10 of
  12 events, and 6% shorter in one (30 players, 4 groupings). With 5/4/3
  machines for 47 players it is 17% longer (28.0 to 32.9 game-lengths),
  because one group per round waits for a machine of its grouping.
- **3-player groups are less even than without groupings.** This is the
  main cost, and it depends on which pairing class follows the planner:
  - With today's `BalancedGreedyPairing`, players with 2 or more 3-player
    groups more than the fewest: 47 players on 5/4/3 machines, 6.7 today
    to 27.0; a 50-player event with arrivals and departures, 2.4 to 10.5.
    Two events improve (30 players: 12.7 to 4.8 and 8.5 to 7.7).
  - With `BalancedGreedyPairingFair` from the first proposal: 0 to 5
    players, and the most-minus-fewest spread is up to 3 instead of the 1
    that class keeps without groupings. Groupings limit who can play
    together in a round, so the 3-player rotation can't always be as even.
  - The optional 3-player counts matter: without them, a 30-player,
    4-grouping event has 22 such players with today's pairing class and 13
    with the fair one, against 7.7 and 5.0 with them.
- **Speed:** planning plus pairing plus arenas is faster than today's
  single-game round in 11 of 12 events (236037: 164 to 56 ms per round),
  because pairing several small groups of players is cheaper than pairing
  the whole field. In the smallest event it is 2.2 to 2.9 ms.

## How the two proposals relate

| | First proposal only | Label planner only | Both |
| --- | --- | --- | --- |
| What MPE changes | Which class it constructs for "Balanced pairing" and "Balanced" arenas, after its own testing | A grouping setting and a planning step in round generation | Both of those |
| Single-game rounds with groupings | Groupings ignored, as today | Rule met; today's classes per grouping | Rule met; the new classes per grouping |
| Label banks | Optionally through `BalancedGreedyArenaFair` with labels and slot order | Unchanged | Optionally through `BalancedGreedyArenaFair` |
| Events without groupings | The new classes | Unchanged | The new classes |

- **Independent code.** The two pull requests share no code and change no
  existing file. Each patch applies to upstream `cfa66a9` on its own and on
  top of the other, in either order, and the full suite passes in all
  four states (85 tests upstream, 113 with the first, 93 with the planner,
  121 with both).
- **Independent decisions.** The planner calls no new class: it works with
  `BalancedGreedyPairing` and `BalancedArena` as they are. The first
  proposal doesn't need the planner.
- **Better together, in our simulations.** With both, repeat machine plays
  in planned rounds fall the way they do without groupings (236037: 14.5
  to 0.6), unused machines go to 0 (286840: 28 to 0), 3-player groups are
  much more even (above), and the round is fastest (236037: 9.3 ms against
  56 with the planner alone). Repeat meetings are a little higher with the
  fair pairing class (236037: 385 to 393), the same trade-off it makes
  without groupings.
- **No overlap in one round.** Label banks (multi-game rounds) and the
  planner (single-game rounds) never apply to the same round. If MPE adds
  the grouping setting, it could also supply `BalancedGreedyArenaFair`'s
  slot labels for Label banks; that's a design choice for the maintainer.
- **If only one is taken:** the first proposal alone leaves single-game
  rounds as they are for groupings; the planner alone works, but in fields
  with 3-player groups it spreads them less evenly than today in some
  events (above).
- **Order, if both:** the first proposal is the smaller change to MPE, so
  it may make sense to evaluate and test it first, but that's the
  maintainer's call.

## Evidence

- **Unit tests** (`tests/LabelPlannerTest.php`, 8 tests): a whole 48-player
  event ending with equal counts, within 1 after every round; every player
  in exactly one grouping with a size that splits into groups of 4 and 3;
  only named groupings count, with notes, locations, several labels per
  machine, plain-string labels and stray spaces; machines without a
  grouping left out; no grouping labels means no plan; opponent mixing
  keeps the planned sizes; short spots can go to players without a
  3-player group (a case where unbalanced planning fails 14 of 20 seeds).
- **Random-input checks** (`php bench/check-labels.php`): 300 random events
  (6 to 130 players, 2 to 4 groupings, scarce to plentiful machines, some
  with arrivals and departures, with and without the optional inputs).
  Every player placed once in a valid size, final counts equal: 0
  failures. 4 of 2,798 rounds had no clean plan (all 17 players, 4
  groupings, one machine for some groupings) and allowed 3 or 4 players
  one game ahead, which later rounds evened out.
- **Benchmarks:** `php bench/run.php --suite=planner` (the table above),
  `--suite=labels` and `--suite=labelspeed`
  ([label-arena-results.md](label-arena-results.md)).

## What we could not check from outside

Numbered assumptions 13 to 16 in
[upstream-mpe-assumptions.md](upstream-mpe-assumptions.md) cover these, for
the maintainer to confirm or correct.

- How MPE's round generation is structured, and how much of it the
  planning step touches (round records, group numbering, logging).
- How labels are stored and passed (a list, or one comma-separated string),
  and whether every machine's labels are at hand when a round is generated.
- How a waiting game later gets its machine, and whether that can be held
  to its planned grouping (see item 3).
- Whether `arena_plays` counts every game played, including games on
  machines that were later removed or deactivated. If not, counts drift.
- Hand edits to groups or machines after a round is generated.
- Real play: results are simulated, and event time is a rough model.

## Sending the two together

The owner's plan is to send both proposals at the same time so the
maintainer can evaluate them side by side. A combined first message:

> Hi, I've been benchmarking the pairing and arena classes against replays
> of real events exported through the API, and I have two separate
> proposals I'd like to offer for your review. They're independent: you
> could take either, both, or neither.
>
> 1. **Two new classes for the "Balanced" settings**,
>    `BalancedGreedyPairingFair` and `BalancedGreedyArenaFair`, with the
>    same constructors and return shapes as `BalancedGreedyPairing` and
>    `BalancedGreedyArena`. 3-player groups rotate fairly, repeat machine
>    plays nearly disappear in replays (144 players over 20 rounds: 304 to
>    0), and both are faster. Write-up: [proposal 1].
> 2. **A label planner for the IFPA grouping rule in single-game rounds.**
>    It decides which grouping each player plays before pairing, so every
>    player ends with the same games per grouping (0 players off in every
>    event I tried, against 21 to 58 today). This one is bigger on your
>    side: it needs a new director setting naming the grouping labels and
>    a planning step in round generation, which I can only describe from
>    outside. Write-up: [proposal 2].
>
> I know either would mean testing and work on your side, so each write-up
> covers what I think adopting it involves, what players would notice
> (including the trade-offs), how I tested it, and what I couldn't check.
> I'm happy to run test events, replay events you choose, add tests, or
> reshape either PR. Would you like me to open them?

## Draft pull request description

> **Add LabelPlanner: equal games per machine grouping in single-game rounds**
>
> One new class; no existing file changes, and nothing calls it until
> round generation is changed to use it.
>
> For one single-game round, `LabelPlanner` decides which grouping (arena
> label) each player plays, so that over the event every player plays the
> same number of games on each grouping, as the IFPA rule asks. The caller
> then pairs each grouping's players with the usual pairing class and
> picks machines within the grouping with the usual arena class.
>
> - Only the labels the caller names as groupings count (labels also hold
>   notes and locations, and a machine can carry several). A machine
>   belongs to the first of its labels that is a grouping. With no
>   grouping labels it plans nothing.
> - A player only plays a grouping they've played least, so counts stay
>   within 1 after every round and are equal once games are a multiple of
>   the number of groupings.
> - Optional opponent history and 3-player counts (the arrays the pairing
>   classes take) reduce repeat meetings and keep 3-player groups even.
> - Groups of 4 (with 3-player groups), one game per round.
>
> **What it would need from MPE**, as far as I can tell: a director setting
> naming the grouping labels, a planning step in round generation, and a
> way to keep a waiting game on its planned grouping. Written up, with what
> players would notice and the trade-offs (more repeat meetings, less even
> 3-player groups), in
> [the proposal](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-proposal-label-planner.md),
> with [what I know and assume about how MPE uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-mpe-assumptions.md).
>
> **Testing:** `vendor/bin/phpunit` (93 tests with this PR, no existing
> test changed). In my fork,
> [`bench/check-labels.php`](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/check-labels.php)
> checks 300 random events and
> [the benchmark](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/baselines/2026-12-03-label-planner.md)
> compares it alone and with the other proposal. Results are from
> simulation, not real play.
>
> This is independent of the PR adding `BalancedGreedyPairingFair` and
> `BalancedGreedyArenaFair`: each applies and passes on its own or on top
> of the other. Please correct anything I've got wrong; I'm happy to run
> test events, add tests or reshape it.

## The patch

[upstream/label-planner.patch](upstream/label-planner.patch) is one
`git format-patch` commit against upstream `cfa66a9` (the class, its tests,
and one `require_once` line in `tests/autoload.php`). To review it as a
branch: `git checkout cfa66a9 && git am docs/upstream/label-planner.patch`.
It also applies after [upstream/proposal.patch](upstream/proposal.patch),
and that patch applies after it.

The fork's copy is `src/LabelPlanner.php`. Background:
[label-arena-results.md](label-arena-results.md) (why the pairing step has
to know groupings, how the planner works, Label banks comparisons, opponent
mixing).
