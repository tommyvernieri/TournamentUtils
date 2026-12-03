# Proposal for the MPE author (not sent)

This is the primary proposal for incremental changes to the pairing and
arena assignment algorithms. It combines all the upstream work that uses
MPE's existing method signatures into a single pull request, and covers
what changes, what adopting each part would involve on the MPE side, what
users would notice, how it was tested, and what we could not check from
outside. Nothing here has been sent: per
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
| `BalancedGreedyArenaFair` | `BalancedArena` ("Balanced" arena assignment) | Same constructor arguments and same return shape as `BalancedGreedyArena` (and `BalancedArena`) | `$arena_labels`, `$slot_labels` (5th and 6th): each machine's labels and the label for each game of the round, for Label banks |
| `BalancedGreedyPairingFair` | `BalancedGreedyPairing` ("Balanced pairing") | Same constructor arguments and same return shape as `BalancedGreedyPairing` | `$standings` (6th argument): this event's standings, for a fairer strength of schedule |

These classes use the existing method signatures to make adoption
straightforward.

**No new settings in MPE.** Each class is meant to replace the class
behind an existing option ("Balanced" arena assignment and "Balanced
pairing"), not to be a new option. The optional label inputs come from
the existing Label banks setup. Standings need no setting either, unless
you'd like directors to be able to turn skill mixing off, in which case
it would be one new option.

**Alternative: use the "Combined algorithm (experimental)" checkbox.** If
you'd rather not change what "Balanced" does for everyone at once, the
checkbox shown when starting a round could select these two classes in
place of `BalancedPlayerArenaPairing`, which it uses today. Directors who
tick it get the new classes; everyone else keeps today's. Two suggestions
if you go this way:

- **Rename the checkbox** so directors can tell it's new and improved
  rather than the experimental option they may have tried before, for
  example "Improved pairing and arena assignment (new)", with a line
  saying what it does: fairer 3-player groups, fewer repeat machine plays
  and every machine used.
- **Make its state sticky**, the way the new Label banks settings are
  remembered while the page stays open, so a director who turns it on
  doesn't have to tick it again every round.

**The two classes are independent.** The arena class works with groups
from any pairing class, and the pairing class doesn't know how machines
are assigned. Either can be adopted without the other. The arena class
has the larger payoff (far fewer repeat machine plays and much faster
rounds), so it comes first here and is the first commit in the patch.

## What adopting each part would involve

We can't see MPE's code, so this is our best understanding.

**1. "Balanced" arena assignment → `BalancedGreedyArenaFair`, no new inputs.**

- *Code:* construct the new class where "Balanced" arena assignment
  constructs `BalancedArena`, with the same arguments. Replays suggest that
  is one call site, but we can't confirm it, or whether other formats or
  the "across series" option share it. The Assign arena button's
  "Automatically pick arena" for a waiting game looks like a separate path:
  its picks in two test events (287112, 287186) fit `ArenaSelector`, and
  one pick in 287186 doesn't fit `BalancedArena`'s cost.
- *What users would see:* different machines. Far fewer repeat plays of the
  same machine, and plays spread over every machine in the bank, including
  ones that sat unused.
- *Testing we'd suggest:* the unit tests and random-input checks below, a
  replay of a few of MPE's own recent events through both classes, then a
  handful of test or low-stakes events before any wider use. We can run
  test events and replays and report back.
- *Rollback:* restore the original class at the call site. Events already
  in progress keep their earlier rounds; later rounds would get machines
  from the original class with the same history.

**2. "Balanced pairing" → `BalancedGreedyPairingFair`, no new inputs.**

- *Code:* construct the new class where "Balanced pairing" constructs
  `BalancedGreedyPairing`, with the same arguments. The same caveats about
  call sites apply.
- *What users would see:* different groups from the same history. 3-player
  groups rotate strictly (nobody gets a second before everyone has had
  one), and late arrivals aren't put in 3-player groups round after round.
  In some small, crowded leagues that costs extra repeat opponents (see the
  trade-off under "The case").
- *Testing and rollback:* same as part 1.

**3. Optional inputs.** These are real integration work, not swaps:

- *Label information (arena class):* MPE can pass two more arguments so
  that arena assignment follows the Label banks setting. The 5th argument
  gives each machine's labels. The 6th gives the label for each game of
  the round, in order, which the director already sets up for Label banks
  (for example `['New', 'Mid', 'Old']` for 3 games per round). Each group
  then plays one game on a machine with each of those labels, in that
  order, so every player plays the same number of games from each label.
  A label can appear more than once for an unequal mix: `['Old', 'Old',
  'New']` gives every player 2 Old games and 1 New game per round, on
  different machines. The groups themselves come from the pairing step
  and aren't changed.
  Only labels named in the 6th argument count. A machine counts for a
  label when it has that label anywhere in its list, and its other labels
  are ignored, so a machine labelled "Row 1 Old EB Off, Old, Row 1" is an
  "Old" machine and "Row 1 Old EB Off" and "Row 1" play no part.
- *Standings for skill mix (pairing class):* MPE would compute each
  player's standing so far in this event, as points, points per game or
  standings position, for the players in the round, and pass it as the
  6th pairing argument. Only the order is used, and either direction
  works equally well (higher is stronger, or 1 = first place). This lets
  the pairing make adjustments so each player's strength of schedule falls
  into a narrower range. Points per game is fairer to late arrivals than
  total points. Choosing the score and handling players with no games yet
  are design decisions for the code that builds this list; a player
  missing from it is treated as mid-field. Without standings the class
  does no skill mixing.

The label arguments only apply to Label banks, where every round has
several games and the director names a label for each one. Events with one
game per round have no such list, so there is no way to tell which labels
are groupings. Balancing labels across single-game rounds also means
changing how groups are formed, not just which machine they get. That is
the separate label planner proposal
([upstream-proposal-label-planner.md](upstream-proposal-label-planner.md)).

## What each class does

**`BalancedGreedyArenaFair`** (extends `BalancedGreedyArena`, ~335 lines
with comments):

- **The greedy algorithm** instead of `BalancedArena`'s, which is what
  removes most repeat machine plays.
- **Speed:** costs are computed once per build instead of in every
  iteration. On its own this picks exactly what `BalancedGreedyArena` picks.
- **Every machine used:** among machines with the same cost, the
  least-played one wins.
- **With labels (optional), Label banks:** every group plays one game per
  label in the director's order, so every game of the round is on the
  label the director picked for it. When a label has fewer machines than
  groups, some groups have to share. The class keeps the same groups
  sharing a machine for every game of the round where the machine counts
  allow, so they move through the bank one behind the other instead of
  queueing again at each game.
- Its `solution()`, `cost_for_selection()` and `build()` follow the
  parent's code line by line, so comparing each with the parent's shows
  only the changes.

**`BalancedGreedyPairingFair`** (extends `BalancedGreedyPairing`, ~710
lines with comments):

- **Fair 3-player groups.** 3-player group spots go to the players with the
  fewest 3-player groups so far. Late arrivals are compared by 3-player
  groups per round played, worked out from the history MPE already passes.
- **A swap pass** after the random restarts lowers the repeat-opponent
  cost of the best solution, within the 3-player rule.
- **Speed:** opponent counts are tallied once per build, not in every cost
  call. Its cost function returns exactly the parent's values.
- **With standings (optional):** a second swap pass evens out how strong
  each player's opponents have been, never at the cost of a repeat opponent
  or a 3-player group. Standings must come from this event only, never
  outside ratings.
- `$max_spread = 2` relaxes the 3-player rule, close to today's balance.
  It may be a useful setting for events with few players, to avoid extra
  repeat opponents.

## Why one PR with two classes

- **Each class lines up with one existing MPE setting**, so each can be
  evaluated, adopted or declined on its own.
- **No existing file changes**, so the PR can be reviewed without
  re-checking anything MPE runs today.
- **No chain to follow.** Each class is one level below an existing class.
  The earlier fork-only classes (`BalancedGreedyPairingMix`,
  `LabelBanksArena`, a combined-checkbox class) are folded in or left out.
- **Two commits**, one per class (arena first), so they can be reviewed
  separately, or split into two PRs if you prefer.

What's left out, and why:

- **The label planner** (single-game rounds that keep the IFPA label rule).
  It needs a new planning step in MPE's round generation, and a way for the
  director to say which labels are groupings, since single-game rounds have
  no Label banks slot order to tell. It is the separate second proposal:
  [upstream-proposal-label-planner.md](upstream-proposal-label-planner.md).
- **Fixing `BalancedPlayerArenaPairing`**, the class behind the "Combined
  algorithm (experimental)" checkbox today. It's rarely used, and if the
  checkbox selects the new classes instead (the alternative above), the
  fix isn't needed. It is ready
  ([upstream-preview-combined-fix.md](upstream-preview-combined-fix.md))
  if wanted.
- **Label banks stagger mode**: groups would play the labels in a different order than the director set for each game.

## What we could not check from outside

- Where and how often MPE constructs each class, and whether other
  settings or the series options share those call sites.
- Whether MPE uses the returned `cost` for anything (shows it, logs it, or
  compares it with a limit). The arena class's cost is on a different
  scale from `BalancedArena`'s: like `BalancedGreedyArena`, it adds a term
  for each player's plays on other machines. So the number for the same
  round is larger. Which machines get picked doesn't depend on it, but
  anything in MPE that reads the number would see different values. The
  pairing class's cost is on the same scale as `BalancedGreedyPairing`'s.
  Both classes return groups in the same order as the classes they
  replace.
- How the history MPE passes is built in edge cases (withdrawn players,
  edited results, rounds regenerated after a mistake). The random-input
  checks include inconsistent histories, but not MPE's actual ones.
- Real play. The benchmarks replay real attendance, machines and settings,
  but game results are simulated.

## The case

The three questions to answer before adopting this, with the evidence and
the commands that reproduce it.

### Is the code reliable?

- **Same choices as code you can read.** Without labels, the arena class
  picks exactly what the reviewed patch of `BalancedGreedyArena` picks for
  the same random state, and its speed part alone picks exactly what your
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

### Is it fast?

Yes, overall: both classes are faster than what they replace at every size
we measured, and the arena class by the most. The one step that gets slower
is pairing with standings in large events, and it adds about 1 to 2 ms to
a round that is 25 to 650 ms faster overall.

Each round runs two steps, pairing then arena assignment. Median time per
round in ms, from [upstream/benchmark.md](upstream/benchmark.md) (PHP 8.3
on one cloud machine; only the ratios carry over to MPE's servers):

| Players, games per round, machines | Pairing today | Pairing, new class | Pairing, new class with standings | Arena today | Arena, new class |
| --- | --- | --- | --- | --- | --- |
| 16, 1 game, 5 machines | 7.0 | 2.5 | 3.3 | 2.8 | 0.3 |
| 32, 3 games, 11 machines | 32.8 | 7.8 | 6.5 | 22.1 | 2.9 |
| 64, 3 games, 40 machines | 1.5 | 0.7 | 0.8 | 70.0 | 12.4 |
| 128, 1 game, 40 machines | 0.4 | 0.3 | 1.2 | 26.1 | 0.1 |
| 256, 3 games, 160 machines | 0.9 | 0.7 | 2.5 | 648.3 | 0.8 |

- **Arena class:** 4 to 800 times faster per round at the median. Today's
  arena step is the slow one in large events because `BalancedArena`
  scores up to 1,000 random assignments. The new class builds up to 100
  assignments greedily, reuses its cost calculations between them, and
  stops as soon as one has no repeats. Its worst round in the whole run
  was 34 ms (256 players, 3 games, 80 machines), against 462 ms today for
  the same setup.
- **Pairing class, no standings:** 1.1 to 4 times faster at the median,
  and the slow rounds improve most (64 players: worst round 95 → 13 ms).
- **Pairing class with standings:** the extra swap pass makes the pairing
  step 2 to 3 times as slow as today's at 128 to 256 players (for example
  0.4 → 1.2 ms and 0.9 → 2.5 ms, so 0.6 to 1.7 ms more). In those same
  rounds the arena step drops from 26–648 ms to 0.1–16 ms, so the round
  as a whole is still 7 to 200 times faster. At 64 players and below,
  pairing with standings is faster than today's pairing.
- **Many small events at once:** 200 league nights back to back (1,002
  rounds) take 2.4 CPU seconds instead of 8.2, 70% less; with standings,
  2.5 seconds.

### What would users notice?

- **Fewer of the most visible complaints.** In real events replayed with
  their real attendance and machines, repeat machine plays fall from 304 to
  0 (144 players, 20 rounds) and 369 to 11 (140 players); in Label banks
  events, 84 to 3, and the 26 machines that one event never used are all
  used. This is the arena class alone.
- **A trade-off some players may notice.** In a few small, crowded leagues,
  fair 3-player groups cost extra repeat opponents over the event (an
  18-player, 6-round league: 12.6 to 17.4 repeat opponents; a 26-player,
  11-round event on 7 machines: 39.6 to 44.0). In exchange nobody plays 3
  three-player groups while someone else plays 1. A league that cares more
  about opponents could be run with `$max_spread = 2`.
- **Label banks sharing saves a little time.** With realistic game lengths
  it shortens rounds where a label has fewer machines than groups by 2 to
  8%, and one uneven setup (5/4/3 machines) is 3% longer
  ([label-arena-results.md](label-arena-results.md)). The clearer gains in
  Label banks are fewer repeat machine plays, every machine used, and
  correct handling of machines with several labels. Groups sharing a
  machine would benefit from being told who starts, as TDs already do with
  hand-made banks.
- **Same return shape**, so we don't expect the round view, printouts or
  scorekeeping to need changes. With labels, the arena class also returns
  each group's label per game.

## Recommended documentation

Suggested changes to
[Common configuration options](https://docs.matchplay.events/configuring-a-tournament/common-configuration-options),
in that page's layout: each setting is a collapsible section, Player
pairing options are `####` headings, Arena assignment options are bold
lines, and the default has "(default)" in its name. Only the options that
change are shown. Text in *italics* is the page's current wording, kept as
it is; the rest is new. The new wording is ours and yours to change.

### If the new classes replace the Balanced ones (main proposal)

Under **Player pairing**, Balanced keeps its current text and gains two
paragraphs:

> #### Balanced (default)
>
> *A thorough attempt will be made to pair players with random opponents
> they haven't faced before in the tournament. However, there are no
> guarantees, and a few players may end up with repeat opponents. This
> typically happens in small tournaments using four-player groups.*
>
> When a round needs three-player groups, they go to the players who have
> played the fewest three-player groups so far, so nobody plays a second
> three-player group before everyone has played one. Players who join the
> tournament late are compared by three-player groups per round played, so
> they aren't put in a three-player group round after round.
>
> Players are also mixed using the current tournament standings, so that
> over the tournament each player's opponents are about as strong as
> everyone else's. This never adds a repeat opponent or a three-player
> group.

The last paragraph applies only if MPE passes standings. If you add a way
to turn skill mixing off, it would end with "You can turn this off with
**Mix opponent strength**."

Under **Arena assignment**, Balanced changes. The current text says arena
balancing "will not be as effective as the player pairing balancing",
which is much less true with the new class (in replays, 304 repeat arena
plays in a 144-player, 20-round event went to 0), so we'd replace it:

> **Balanced (default)**
>
> *Match Play will make a thorough attempt to avoid assigning the same
> arena to the same player multiple times.* When several arenas are equally
> good for a group, the arena that has been played the fewest times in the
> tournament is picked, so every arena gets used. Because arenas are
> assigned after players are paired with each other, a few repeats may
> still happen in smaller tournaments and those with fewer arenas available.

Label banks keeps its current text and gains a paragraph:

> **Label banks**
>
> *Each group of players will be assigned arenas from a specific label for
> each game in the round. When the round is started you choose which label
> is used for each game. Each arena may be assigned to multiple groups.
> Label banks only really make sense when the tournament is configured to
> have more than one game per round.*
>
> An arena counts for a label when it has that label among its labels, so
> an arena labelled both "Row 1" and "Old" is used for Old games. When a
> label has fewer arenas than there are groups, the same groups share an
> arena for each game of the round where possible, so they move through the
> bank one behind the other.

**Balances across series** stays as it is unless you also use the new
arena class there.

### If the new classes go behind the checkbox (alternative)

No docs page covers the **Start next round** window or the "Combined
algorithm (experimental)" checkbox today. We'd add one paragraph at the end
of both **Player pairing → Balanced** and **Arena assignment → Balanced**:

> **Improved pairing and arena assignment (new)**: tick this box when you
> start a round to use Match Play's improved Balanced pairing and arena
> assignment for that round. Three-player groups are shared out evenly,
> players are given the arenas they have played the fewest times, and every
> arena gets used. Match Play remembers your choice for the next round.

In this design, the new paragraphs in the main proposal above move under
this heading instead of describing the default.

## UI mockups

Low-fidelity text mockups, laid out like the current MPE windows: a title,
radio options each with a name and a one-line description, then
**Learn more**, **Cancel** and **Update**. `(•)` is the selected option,
`( )` an unselected one, `[x]` a ticked box. Changed or new text is marked
with `◀ new` or `◀ changed`.

### Main proposal: descriptions only

No new settings. The only change we'd suggest is the descriptions, so
directors can see what Balanced does now.

```
┌─ Update Player pairing ─────────────────────────────────────────┐
│ (•) Balanced pairing                                            │
│     Players will be paired with the opponents they have faced   │ ◀ changed
│     least, and 3-player groups are shared out evenly.           │
│ ( ) Swiss pairing                                               │
│     Players will be paired against players with the same       │
│     win-loss record.                                            │
│ ( ) Random pairing  …  (other options unchanged)                │
│                                                                 │
│ Learn more ↗                              [ Cancel ] [ Update ] │
└─────────────────────────────────────────────────────────────────┘

┌─ Update Arena assignment ───────────────────────────────────────┐
│ (•) Balanced                                                    │
│     Each group gets the arena its players have played least,    │ ◀ changed
│     and every arena gets used.                                  │
│ ( ) Random  …  (other options unchanged)                        │
│                                                                 │
│ Learn more ↗                              [ Cancel ] [ Update ] │
└─────────────────────────────────────────────────────────────────┘
```

If you'd like directors to be able to turn skill mixing off, one checkbox
under Balanced pairing, ticked by default:

```
┌─ Update Player pairing ─────────────────────────────────────────┐
│ (•) Balanced pairing                                            │
│     Players will be paired with the opponents they have faced   │
│     least, and 3-player groups are shared out evenly.           │
│                                                                 │
│     [x] Mix opponent strength                                   │ ◀ new
│         Uses this tournament's standings so every player's      │
│         opponents are about as strong as everyone else's.       │
│ ( ) Swiss pairing  …                                            │
└─────────────────────────────────────────────────────────────────┘
```

### Alternative: the Start next round checkbox

Today the window shows "Combined algorithm (experimental): Pairs players
and assigns arenas in a combined operation." The suggestion is a new name
and description, and remembering the box's state between rounds.

```
┌─ Start next round ──────────────────────────────────────────────┐
│ Limit arenas to…                                                │
│ [ Any category                                             ▾ ]  │
│                                                                 │
│ [x] Publish round immediately (recommended)                     │
│     A round must be published to save results.                  │
│                                                                 │
│ [x] Improved pairing and arena assignment (new)                 │ ◀ changed
│     Shares out 3-player groups evenly, gives players the        │
│     arenas they have played least, and uses every arena.        │
│     Remembered for the next round.                              │
│                                                                 │
│                                       [ Cancel ] [ Start round ]│
└─────────────────────────────────────────────────────────────────┘
```

If MPE also passes the Label banks labels to the new arena class, the same
checkbox would sit under the **Game #1**, **Game #2**, **Game #3** label
pickers when Label banks is on.

## What we assume about MPE

Full list with evidence: [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md).
The ones this proposal leans on:

1. "Balanced" arena assignment constructs `BalancedArena`, and "Balanced
   pairing" constructs `BalancedGreedyPairing`, each in one place, with the
   default iteration counts. (Confirmed by replaying real events.)
2. Label banks is MPE's own code today, not a library call (test event
   287030 shares machines in a way neither library class does), and it has
   the machines' labels and the director's label per game.
3. The opponent history passed to pairing has one entry per game played
   together, and the 3-player counts count rounds in a 3-player group.
   (Only matters for working out rounds played for late arrivals.)

## Draft message to the MPE author

If both proposals go together, use the combined message in
[upstream-proposal-label-planner.md](upstream-proposal-label-planner.md#sending-the-two-together)
instead. This one is for sending the first proposal alone.

> Hi, I've been benchmarking the pairing and arena classes against replays
> of real events exported through the API, and I put together a PR that I
> think improves things. It adds two classes and changes no existing file.
> They're independent, so either can be used without the other:
>
> - `BalancedGreedyArenaFair`, with the same constructor and return shape
>   as `BalancedGreedyArena`: in replays it avoids almost every repeat
>   machine play (144 players over 20 rounds: 304 repeats down to 0), uses
>   every machine, and is much faster. It can optionally take machine
>   labels and the label for each game for Label banks.
> - `BalancedGreedyPairingFair`, with the same constructor and return shape
>   as `BalancedGreedyPairing`: 3-player groups rotate fairly and it's
>   faster. It can optionally take this event's standings to even out
>   opponent strength for a narrower strength of schedule.
>
> Together, round creation drops from 10 ms to 3 ms for 16 players and
> from 124 ms to 17 ms for 128 players with 3 games per round.
>
> I know adopting either would mean testing on your side and possibly
> changes I can't see, so I've written up what I think it would involve,
> what players would notice (including one trade-off), how I tested it,
> and what I couldn't check. I'm happy to run test events, replay any
> events you choose, add tests, or split or reshape the PR. You can find
> the PR here...

## Draft pull request description

> **Add BalancedGreedyArenaFair and BalancedGreedyPairingFair**
>
> Two new classes and no existing file changes. Each has the same
> constructor arguments and return shape as an existing class, takes
> optional extra inputs, and can be used without the other.
>
> 1. **`BalancedGreedyArenaFair`** (same interface as
>    `BalancedGreedyArena`). Computes costs once per build (on its own, the
>    same choices as `BalancedGreedyArena`) and prefers the least-played
>    machine among equal-cost ones. With optional labels and the label for
>    each game it does Label banks: every group plays the labels in that
>    order, and a machine counts for a label when it has that label
>    anywhere in its list.
> 2. **`BalancedGreedyPairingFair`** (same interface as
>    `BalancedGreedyPairing`). 3-player groups rotate fairly (nobody gets a
>    second before everyone has had one; late arrivals aren't put in
>    3-player groups round after round), a swap pass lowers repeat-opponent
>    cost, and it's faster. Optional 6th argument `$standings` (this
>    event's standings only) evens out strength of schedule.
>
> **Results, from simulation:** in replays of real events (real attendance
> and machines, simulated results), using the arena class where "Balanced"
> uses `BalancedArena` cut repeat machine plays from 304 to 0 (144 players,
> 20 rounds), and 200 league nights took 2.4 CPU s instead of 8.2.
> **Trade-off:** in small, crowded leagues the fair 3-player rule costs
> some extra repeat opponents (18 players, 6 rounds: 12.6 repeat opponents
> goes to 17.4); `$max_spread = 2` relaxes it.
>
> **Testing:** `vendor/bin/phpunit` (113 tests, no existing test changed;
> the arena tests include every `BalancedGreedyArenaTest` case). In my
> fork,
> [`bench/check-proposal.php`](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/check-proposal.php)
> compares the arena class with the code it's based on and checks
> invariants on 2,000 random events, and
> [the benchmark](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream/benchmark.md)
> has the full tables.
>
> **What adopting it would involve, as far as I can tell,** and **what I
> couldn't check** (call sites, other callers, how history is built in
> edge cases, real play) are written up in
> [the proposal](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-proposal.md),
> with [what I know and assume about how MPE uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-mpe-assumptions.md).
> Please correct anything I've got wrong. I'm happy to run test events,
> add tests, or split the PR.

## The patch

[upstream/proposal.patch](upstream/proposal.patch) is a `git format-patch`
series of two commits against upstream `cfa66a9`, arena class first (one
per class, each with its tests and one `require_once` line in
`tests/autoload.php`). To review it as a branch:
`git checkout cfa66a9 && git am docs/upstream/proposal.patch`. The full
suite passes after each commit (101 tests with the arena class, 113 with
both), and with the pairing commit alone on `cfa66a9` (97 tests).

The fork's own copies are `src/BalancedGreedyArenaFair.php` and
`src/BalancedGreedyPairingFair.php`. Background on each piece:
[benchmark-results.md](benchmark-results.md) (the greedy arena class),
[label-arena-results.md](label-arena-results.md) (Label banks),
[three-player-groups.md](three-player-groups.md),
[skill-mix.md](skill-mix.md), and the older per-piece previews
([greedy arena](upstream-preview-greedy-arena.md),
[Label banks](upstream-preview-label-banks.md),
[fair pairing](upstream-preview-fair-pairing.md)).
