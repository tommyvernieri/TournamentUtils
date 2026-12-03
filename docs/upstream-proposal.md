# Proposal for the MPE author (not sent)

This is the one place to start. It pulls all the upstream work into a
single pull request and tries to give a careful maintainer everything needed
to judge it: what changes, what adopting each part would involve on the MPE
side, what users would notice, how it was tested, and what we could not
check from outside. Nothing here has been sent: per
[mpe-access-rules.md](mpe-access-rules.md), nothing goes upstream until the
project owner has reviewed it.

A second, separate proposal, the label planner
([upstream-proposal-label-planner.md](upstream-proposal-label-planner.md)),
is meant to be sent at the same time. The two share no code and each can be
taken without the other; that page explains how they relate and has a
combined first message for sending both.

## The proposal

**One pull request that adds two classes and changes no existing file.**

| New class | Intended to replace | Interface | Optional inputs |
| --- | --- | --- | --- |
| `BalancedGreedyPairingFair` | `BalancedGreedyPairing` ("Balanced pairing") | Same constructor arguments and same return shape as `BalancedGreedyPairing` | `$standings` (6th argument): this event's scores, for a fair mix of opponent strengths |
| `BalancedGreedyArenaFair` | `BalancedArena` ("Balanced" arena assignment) | Same constructor arguments and same return shape as `BalancedGreedyArena` (and `BalancedArena`) | `$arena_labels`, `$slot_labels` (5th and 6th): the machines' labels and the director's label for each game, for Label banks |

Matching interfaces keep the integration surface small, but they don't make
adoption free. Merging the PR on its own changes no behavior, because nothing
in MPE calls the new classes. Each part is a separate decision, with its own
testing, and can be taken or left on its own.

## What adopting each part would involve

We can't see MPE's code, so this is our best understanding, for the
maintainer to correct.

**1. "Balanced pairing" → `BalancedGreedyPairingFair`, no new inputs.**

- *Code:* construct the new class where "Balanced pairing" constructs
  `BalancedGreedyPairing`, with the same arguments. Replays suggest that is
  one call site, but we can't confirm it, or whether other formats or the
  "across series" option share it.
- *What users would see:* different groups from the same history. 3-player
  groups rotate strictly (nobody gets a second before everyone has had
  one), and late arrivals aren't put short round after round. In some
  small, crowded leagues that costs extra repeat opponents (see the
  trade-off under "The case").
- *Testing we'd suggest:* the unit tests and random-input checks below, a
  replay of a few of MPE's own recent events through both classes, then a
  handful of test or low-stakes events before any wider use. The project
  owner can run test events and replays and report back.
- *Rollback:* restore the original class at the call site. Events already in
  progress keep their earlier rounds; later rounds would be paired by the
  original class from the same history.

**2. "Balanced" arena assignment → `BalancedGreedyArenaFair`, no new inputs.**

- *Code:* construct the new class where "Balanced" arena assignment
  constructs `BalancedArena`, with the same arguments. The same caveats
  about call sites apply, plus one more: we don't know whether the Arena
  button's "Automatically pick arena" for a waiting game goes through the
  same call. Its picks in two test events (287112, 287186) fit
  `ArenaSelector`, a separate class, and one pick in 287186 doesn't fit
  `BalancedArena`'s cost.
- *What users would see:* different machines. Far fewer repeat plays of the
  same machine, and plays spread over every machine in the bank, including
  ones that sat unused.
- *Testing and rollback:* as for part 1.

**3. Optional inputs, later and only if wanted.** These are real integration
work, not switches:

- *Standings for skill mix:* MPE would compute each player's score so far in
  this event (points, or points per game) for the players in the round, and
  pass it as the 6th pairing argument. Choosing the score, handling players
  with no games yet, and making sure no outside rating is ever passed are
  design decisions for the maintainer. Without standings the class does no
  skill mixing.
- *Label banks through the library:* Label banks is MPE's own code today.
  Using this class there means calling it with the round's groups, free
  machines, arena history, each machine's labels and the director's label
  for each game, then creating each group's games from the returned
  machines. Only the labels named in the slot order count; a machine
  counts for one of them when it carries it in any position ("R1 Old, Old,
  R1" is an "Old" machine), and other labels (notes such as "EB Off",
  locations such as "Row 2") are ignored. This needs its own testing with
  the TDs who use Label banks.

## What each class does

**`BalancedGreedyPairingFair`** (extends `BalancedGreedyPairing`, ~710 lines
with comments):

- **Fair 3-player groups.** Short-group spots go to the players with the
  fewest short groups so far. Late arrivals are compared by short groups per
  round played, worked out from the history MPE already passes.
- **A swap pass** after the random restarts lowers the repeat-opponent
  cost of the best solution, within the 3-player rule.
- **Speed:** opponent counts are tallied once per build, not in every cost
  call. Its cost function returns exactly the parent's values.
- **With standings (optional):** a second swap pass evens out how strong
  each player's opponents have been, never at the cost of a repeat opponent
  or a 3-player group. Standings must come from this event only, never
  outside ratings.
- `$max_spread = 2` relaxes the 3-player rule, close to today's balance.

**`BalancedGreedyArenaFair`** (extends `BalancedGreedyArena`, ~335 lines with
comments):

- **The greedy algorithm** instead of `BalancedArena`'s, which is what
  removes most repeat machine plays.
- **Speed:** costs are computed once per build instead of in every
  iteration. On its own this picks exactly what `BalancedGreedyArena` picks.
- **Every machine used:** among machines with the same cost, the
  least-played one wins.
- **With labels (optional), Label banks:** every group plays one game per
  label in the director's order, so every game slot is on one label as the
  round view shows it. When a label has fewer machines than groups, groups
  share machines in fixed lanes instead of queueing again at every game.
- Its `solution()`, `cost_for_selection()` and `build()` follow the
  parent's code line by line, so comparing each with the parent's shows
  only the changes.

## Why one PR with two classes

- **Each class lines up with one existing MPE setting**, so each can be
  evaluated, adopted or declined on its own.
- **No existing file changes**, so the PR can be reviewed without
  re-checking anything MPE runs today.
- **No chain to follow.** Each class is one level below an existing class.
  The earlier fork-only classes (`BalancedGreedyPairingMix`,
  `LabelBanksArena`, a combined-checkbox class) are folded in or left out.
- **Two commits**, one per class, so they can be reviewed separately, or
  split into two PRs if the maintainer prefers.

What's left out, and why:

- **The label planner** (single-game rounds that keep the IFPA label rule).
  It needs a new planning step in MPE's round generation, and a way for the
  director to say which labels are groupings, since single-game rounds have
  no Label banks slot order to tell. It is the separate second proposal:
  [upstream-proposal-label-planner.md](upstream-proposal-label-planner.md).
- **Fixing the "Combined algorithm (experimental)" checkbox.** It's rarely
  used. The fix is ready
  ([upstream-preview-combined-fix.md](upstream-preview-combined-fix.md))
  if wanted.
- **Label banks stagger mode**: MPE's round view can't show it.

## What we could not check from outside

- Where and how often MPE constructs each class, and whether other
  settings or the series options share those call sites.
- Whether MPE stores, logs or displays the returned `cost`, or relies on
  group order beyond what the existing classes guarantee.
- How the history MPE passes is built in edge cases (withdrawn players,
  edited results, rounds regenerated after a mistake). The random-input
  checks include inconsistent histories, but not MPE's actual ones.
- Real play. The benchmarks replay real attendance, machines and settings,
  but game results are simulated.

## The case

The three questions a careful maintainer will ask, with the evidence and
the commands that reproduce it.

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

### What would users notice?

- **No change from merging alone.** Players see a difference only in
  events where MPE calls a new class.
- **Fewer of the most visible complaints.** In real events replayed with
  their real attendance and machines, repeat machine plays fall from 304 to
  0 (144 players, 20 rounds) and 369 to 11 (140 players); in Label banks
  events, 84 to 3, and the 26 machines that one event never used are all
  used.
- **A trade-off some players may notice.** In a few small, crowded leagues,
  fair 3-player groups cost extra repeat meetings over the event (an
  18-player, 6-round league: 12.6 to 17.4 second meetings; a 26-player,
  11-round event on 7 machines: 39.6 to 44.0). In exchange nobody plays 3
  three-player groups while someone else plays 1. A league that cares more
  about opponents could be run with `$max_spread = 2`.
- **Label banks lanes are a modest gain in time.** With realistic game
  lengths they shorten scarce-label rounds by only 2 to 8%, and one uneven
  setup (5/4/3 machines) is 3% longer
  ([label-arena-results.md](label-arena-results.md)). The clearer gains in
  Label banks are fewer repeat machine plays, every machine used, and
  correct handling of multi-label machines. Groups sharing a lane would
  benefit from being told who starts, as TDs already do with hand-made
  banks.
- **Same return shape**, so we don't expect the round view, printouts or
  scorekeeping to need changes, though that's for the maintainer to judge.
  In Label banks the class also returns each group's label per game.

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

If both proposals go together, use the combined message in
[upstream-proposal-label-planner.md](upstream-proposal-label-planner.md#sending-the-two-together)
instead. This one is for sending the first proposal alone.

> Hi, I've been benchmarking the pairing and arena classes against replays
> of real events exported through the API, and I have a PR I'd like to
> offer for your review. It adds two classes and changes no existing file:
>
> - `BalancedGreedyPairingFair`, with the same constructor and return shape
>   as `BalancedGreedyPairing`: 3-player groups rotate fairly and it's
>   faster. It can optionally take this event's standings to even out
>   opponent strength.
> - `BalancedGreedyArenaFair`, with the same constructor and return shape
>   as `BalancedGreedyArena`: in replays it avoids almost every repeat
>   machine play (144 players over 20 rounds: 304 to 0), uses every
>   machine, and is faster. It can optionally take machine labels and the
>   slot order for Label banks.
>
> I know adopting either would mean testing on your side and possibly
> changes I can't see, so I've written up what I think it would involve,
> what players would notice (including one trade-off), how I tested it, and
> what I couldn't check. I'm happy to run test events, replay any events
> you choose, add tests, or split or reshape the PR. Would you like me to
> open it?

## Draft pull request description

> **Add BalancedGreedyPairingFair and BalancedGreedyArenaFair**
>
> Two new classes; no existing file changes, so merging alone doesn't
> change behavior. Each has the same constructor arguments and return shape
> as an existing class, and each takes optional extra inputs.
>
> 1. **`BalancedGreedyPairingFair`** (same interface as
>    `BalancedGreedyPairing`). 3-player groups rotate fairly (nobody gets a
>    second before everyone has had one; late arrivals aren't put short
>    round after round), a swap pass lowers repeat-opponent cost, and it's
>    faster. Optional 6th argument `$standings` (this event's scores only)
>    adds a fair mix of opponent strengths.
> 2. **`BalancedGreedyArenaFair`** (same interface as
>    `BalancedGreedyArena`). Computes costs once per build (on its own, the
>    same choices as `BalancedGreedyArena`) and prefers the least-played
>    machine among equal-cost ones. With optional labels and slot order it
>    does Label banks: every group plays the director's label order, a
>    machine counts for a label it carries anywhere in its list, and short
>    labels are shared in fixed lanes.
>
> **Results, from simulation:** in replays of real events (real attendance
> and machines, simulated results), using this arena class where
> "Balanced" uses `BalancedArena` cut repeat machine plays from 304 to 0
> (144 players, 20 rounds), and 200 league nights took 2.4 CPU s instead
> of 8.2. **Trade-off:** in small, crowded leagues the fair 3-player rule
> costs some extra second meetings (18 players, 6 rounds: 12.6 to 17.4);
> `$max_spread = 2` relaxes it.
>
> **Testing:** `vendor/bin/phpunit` (113 tests, no existing test changed;
> the arena tests include every `BalancedGreedyArenaTest` case). In my fork,
> [`bench/check-proposal.php`](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/check-proposal.php)
> compares the arena class with the code it's based on and checks
> invariants on 2,000 random events, and
> [the benchmark](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream/benchmark.md)
> has the full tables.
>
> **What adopting it would involve, as far as I can tell,** and **what I
> couldn't check** (call sites, other callers, how history is built in edge
> cases, real play) are written up in
> [the proposal](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-proposal.md),
> with [what I know and assume about how MPE uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-mpe-assumptions.md).
> Please correct anything I've got wrong. I'm happy to run test events,
> add tests, or split the PR.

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
