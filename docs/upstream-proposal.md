# Proposal for the MPE author (not sent)

This is the one place to start. It pulls all the upstream work into a
single pull request that a busy, careful maintainer can adopt one setting at
a time. Nothing here has been sent: per [mpe-access-rules.md](mpe-access-rules.md),
nothing goes upstream until the project owner has reviewed it.

## The proposal in plain words

**One pull request that adds two classes and changes no existing file.**

| New class | Replaces, for MPE | Works with what MPE sends today | Optional new input |
| --- | --- | --- | --- |
| `BalancedGreedyPairingFair` | `BalancedGreedyPairing` ("Balanced pairing") | Yes: same constructor, same output | `$standings` (6th argument): this event's scores, for a fair mix of opponent strengths |
| `BalancedGreedyArenaFair` | `BalancedArena` ("Balanced" arena assignment) | Yes: same constructor as `BalancedGreedyArena`, which `BalancedArena` shares, and same output | `$arena_labels`, `$slot_labels` (5th and 6th): the machines' labels and the director's label for each game, for Label banks |

For MPE, adopting it is a class-name swap per setting, and switching back is
the same line:

1. "Balanced pairing": construct `BalancedGreedyPairingFair` instead of
   `BalancedGreedyPairing`, same arguments.
2. "Balanced" arena assignment: construct `BalancedGreedyArenaFair` instead
   of `BalancedArena`, same arguments.
3. Whenever he likes, not needed for 1 and 2: pass standings as the 6th
   pairing argument, and call the arena class from Label banks with the
   machines' labels and the slot order.

He can take step 1 or 2 alone, on one setting or one event first.

## What each class does

**`BalancedGreedyPairingFair`** (extends `BalancedGreedyPairing`, ~710 lines
with comments). Three changes, all with the parent's inputs:

- **Fair 3-player groups.** Short-group seats go to the players with the
  fewest short groups so far, so nobody gets a second 3-player group before
  everyone has had one. Today a small league can end with some players on 3
  and others on 1. Late arrivals are compared by short groups per round
  played (worked out from the history), so they aren't put short round
  after round to catch up.
- **A swap pass** after the random restarts lowers the repeat-opponent
  cost of the best solution, within the 3-player rule.
- **Faster:** opponent counts are tallied once per build, not in every cost
  call. Its cost function returns exactly the parent's values.
- **With standings (optional):** a second swap pass evens out how strong
  each player's opponents have been, never at the cost of a repeat opponent
  or a 3-player group. Standings must come from this event only, never
  outside ratings. Without standings, nothing changes.

**`BalancedGreedyArenaFair`** (extends `BalancedGreedyArena`, ~335 lines with
comments). With the inputs `BalancedArena` gets today:

- **Repeat machine plays nearly disappear**, because it is the greedy
  class, not `BalancedArena` (replays of real events show MPE runs
  `BalancedArena` for "Balanced").
- **Faster:** costs are computed once per build instead of in every
  iteration. On its own this picks exactly what `BalancedGreedyArena` picks.
- **Every machine gets used:** among machines with the same cost, the
  least-played one wins.
- **With labels (optional), Label banks:** every group plays one game per
  label in the director's order, so the round view stays as it is. A machine
  counts for a label it carries in any position ("R1 Old, Old, R1" is an
  "Old" machine), and labels that aren't in the slot order, like notes and
  locations, are ignored. When a label has fewer machines than groups,
  groups share machines in fixed lanes instead of queueing again at every
  game.

## Why one PR with two classes

- **One switch per MPE setting.** Each class is a drop-in for one call MPE
  already makes, so there's nothing new to wire up before trying it.
- **Nothing changes until he flips it.** No existing file is touched, so
  merging is safe on its own.
- **No chain to follow.** Each class is one level below his own class.
  The earlier fork-only classes (`BalancedGreedyPairingMix`,
  `LabelBanksArena`, a combined-checkbox class) are folded in or left out.
- **Two commits**, one per class, so he can review them separately or take
  only one.

What's left out, and why:

- **The label planner** (single-game rounds that keep the IFPA label rule;
  see [label-arena-results.md](label-arena-results.md)). It needs a new
  planning step in MPE's round generation, and a way for the director to
  say which labels are groupings, since single-game rounds have no Label
  banks slot order to tell. A later conversation, if he's interested.
- **Fixing the "Combined algorithm (experimental)" checkbox.** It's rarely
  used. The fix is ready
  ([upstream-preview-combined-fix.md](upstream-preview-combined-fix.md)) if
  he wants it, and the live bugs make a good aside.
- **Label banks stagger mode**: MPE's round view can't show it.

## The case

The three questions a careful maintainer will ask, with how he can check
each answer himself in a few minutes.

### Is the code reliable?

- **Same choices as code he can read.** Without labels, the arena class
  picks exactly what the reviewed patch of `BalancedGreedyArena` picks for
  the same random state, and its speed part alone picks exactly what his
  `BalancedGreedyArena` picks. With labels it matches the separately tested
  Label banks class. Without standings, the pairing class's cost function
  returns exactly the parent's values, and with no 3-player history and its
  swap pass off it builds the same groups as the parent.
  (`php bench/check-proposal.php`, 2,000 random cases each, 0 differences;
  `php bench/check-fast-arena.php`; `php bench/check-fair-pairing.php`.)
- **Invariants on random inputs.** 2,000 random events (1 to 60 players, 0
  to 30 machines, 1 to 3 games, random and even inconsistent histories,
  with and without standings, labels with notes and locations mixed in):
  every player placed exactly once with the parent's group sizes, no
  machine twice for a group or twice in one game, no group without a
  machine while one is free, Label banks groups always on the slot's label
  and sharing evenly only when a label is short. Same command.
- **Unit tests.** Upstream `cfa66a9` plus the patch passes the full suite
  (113 tests, 10 runs in a row), with no existing test changed.
  `BalancedGreedyArenaFairTest` also runs every test from
  `BalancedGreedyArenaTest` against the new class.
- **Writing these checks caught two edge cases**, both fixed and tested:
  the pairing class warned with 1 or 2 players, and Label banks only looked
  at a machine's first label.

### Is it fast?

From [upstream/benchmark.md](upstream/benchmark.md), against the default
"Balanced" path today:

- **Every round size measured is faster at the median**, for pairing and
  arenas, and the slowest rounds drop most: 256 players with 3 games per
  round, arena step 648 → 0.8 ms median; 64 players, pairing worst round
  95 → 13 ms.
- **Many small events at once:** 200 league nights back to back take 2.4 CPU
  seconds instead of 8.2 (3.4 times as many rounds per CPU second).
- **With standings** the pairing step costs about 1 to 2 ms more per round
  at 128 to 256 players, still far below today's total.

### Will it make users angry?

- **Nothing changes until he swaps a class name**, and switching back is
  the same line.
- **The visible failures go away.** In real events replayed with their
  real attendance and machines, repeat machine plays fall from 304 to 0
  (144 players, 20 rounds) and 369 to 11 (140 players); in Label banks
  events, 84 to 3, and the 26 machines that one event never used are all
  used.
- **One trade-off to state plainly.** In a few small, crowded leagues, fair
  3-player groups cost some extra repeat meetings over the event (an
  18-player, 6-round league: 12.6 to 17.4 second meetings; a 26-player,
  11-round event on 7 machines: 39.6 to 44.0). In exchange nobody plays 3
  three-player groups while someone else plays 1. Setting `$max_spread = 2`
  on the class relaxes the rule to today's balance if he prefers.
- **Label banks lanes are a modest gain in time.** With realistic game
  lengths they shorten scarce-label rounds by only 2 to 8%, and one
  uneven setup (5/4/3 machines) is 3% longer
  ([label-arena-results.md](label-arena-results.md)). The clear wins in
  Label banks are fewer repeat machine plays, every machine used, and
  correct handling of multi-label machines.
- **Output is the same shape**, so the round view, printouts and scorekeeping
  need no change. In Label banks the class also returns each group's label
  per game, which is the director's order for every group.

## What we assume about MPE

Full list with evidence: [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md).
The ones this proposal leans on, for him to confirm or correct:

1. "Balanced pairing" constructs `BalancedGreedyPairing`, and "Balanced"
   arena assignment constructs `BalancedArena`, each in one place, with the
   default iteration counts. (Confirmed by replaying real events.)
2. The opponent history passed to pairing has one entry per game played
   together, and the 3-player counts count rounds in a short group. (Only
   matters for working out rounds played for late arrivals.)
3. Label banks is MPE's own code today, not a library call (test event
   287030 shares machines in a way neither library class does), and it has
   the machines' labels and the director's label per game.

## Draft message to the MPE author

> Hi, I've been benchmarking the pairing and arena classes against replays
> of real events exported through the API. I have one PR that adds two
> classes and changes no existing file:
>
> - `BalancedGreedyPairingFair`, a drop-in for `BalancedGreedyPairing`:
>   3-player groups rotate fairly, and it's faster. Optionally, pass this
>   event's standings and it also evens out opponent strength.
> - `BalancedGreedyArenaFair`, a drop-in for `BalancedArena`: in replays it
>   avoids almost every repeat machine play (144 players over 20 rounds: 304
>   to 0), uses every machine, and is faster. Optionally, pass machine labels
>   and the slot order and it does Label banks.
>
> Trying either is a class-name change on your side, and you can try one
> setting at a time. Tests, random-input checks and benchmarks are each one
> command. Would you like me to open it?

## Draft pull request description

> **Add BalancedGreedyPairingFair and BalancedGreedyArenaFair**
>
> Two new classes, no existing file changes. Each is a drop-in for a class
> Match Play Events calls today, so trying one is a class-name change, and
> each takes optional extra inputs you can start passing later.
>
> 1. **`BalancedGreedyPairingFair`**, same constructor and output as
>    `BalancedGreedyPairing`. 3-player groups rotate fairly (nobody gets a
>    second before everyone has had one; late arrivals aren't put short
>    round after round), a swap pass lowers repeat opponents, and it's
>    faster. Optional 6th argument `$standings` (this event's scores only)
>    adds a fair mix of opponent strengths.
> 2. **`BalancedGreedyArenaFair`**, same constructor and output as
>    `BalancedGreedyArena`. Computes costs once per build (on its own, the
>    same choices as `BalancedGreedyArena`), prefers the least-played machine
>    among equal-cost ones, and with optional labels and slot order does
>    Label banks: every group plays the director's label order, a machine
>    counts for a label it carries anywhere in its list, and short labels
>    are shared in fixed lanes.
>
> In replays of real events, switching "Balanced" from `BalancedArena` to
> this class cuts repeat machine plays from 304 to 0 (144 players, 20
> rounds), and 200 league nights take 2.4 CPU s instead of 8.2. One
> trade-off: in small, crowded leagues the fair 3-player rule costs a few
> extra second meetings; `$max_spread = 2` relaxes it.
>
> **Check it yourself:** `vendor/bin/phpunit` (113 tests, none changed), and
> from my fork
> [`bench/check-proposal.php`](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/check-proposal.php)
> (same choices as the reviewed code, invariants on 2,000 random events) and
> [the benchmark](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream/benchmark.md).
>
> **What I assumed about Match Play Events,** since I can't see that code:
> "Balanced pairing" and "Balanced" arena assignment each construct their
> class in one place with default iterations, and Label banks is your own
> code with the machines' labels and the slot order at hand. Please correct
> me if not.
>
> More detail:
> [the proposal](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-proposal.md),
> [what I know and assume about how MPE uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-mpe-assumptions.md),
> [the replays](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/mpe-replay-findings.md).

## The patch

[upstream/proposal.patch](upstream/proposal.patch) is a `git format-patch`
series of two commits against upstream `cfa66a9` (one per class, each with
its tests and one `require_once` line in `tests/autoload.php`). To review it
as a branch: `git checkout cfa66a9 && git am docs/upstream/proposal.patch`.
The full suite passes after each commit.

The fork's own copies are `src/BalancedGreedyPairingFair.php` and
`src/BalancedGreedyArenaFair.php`. Background on each piece:
[three-player-groups.md](three-player-groups.md),
[skill-mix.md](skill-mix.md),
[benchmark-results.md](benchmark-results.md) (the greedy arena class),
[label-arena-results.md](label-arena-results.md) (Label banks), and the older
per-piece previews
([fair pairing](upstream-preview-fair-pairing.md),
[greedy arena](upstream-preview-greedy-arena.md),
[Label banks](upstream-preview-label-banks.md)).
