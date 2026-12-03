# Preview: Label banks in lanes upstream (not sent)

> **Folded into [upstream-proposal.md](../upstream-proposal.md).** Label banks in
> lanes now ships inside `BalancedGreedyArenaFair`, behind its optional 5th
> and 6th arguments (labels and slot order), without stagger mode (second
> commit of [upstream/proposal.patch](../upstream/proposal.patch)). This page
> keeps the detail and evidence.

This is a **preview for the project owner only**. Nothing goes upstream until
the owner has reviewed it (see [mpe-access-rules.md](../background/mpe-access-rules.md)).
It shows what a pull request to `haugstrup/tournamentutils` would contain if
the owner decides to propose it.

## The problem, in the author's terms

With Label banks, every group plays one game per label each round in the
director's order (for example NEW, MID, OLD). When a label has fewer machines
than there are groups, several groups are given the same machine in the same
game slot and queue for it. Today the sharing isn't lined up from one slot
to the next: groups that shared a NEW machine in game 1 are given different
MID machines in game 2, each shared with other groups, so groups queue again
at every game.

Test event 287030, run on MPE for this purpose: 48 players (12 groups), 6
rounds, 4 machines per label. Every group played NEW, MID, OLD in that order,
every machine was given to 3 groups in each slot (144 shared slot
assignments), and some pairs of groups shared a machine in two slots of the
same round. Counting each game as one time unit, with each machine serving
its groups first come, first served, the event takes **38 game-lengths**.

## The fix: share in lanes

Every group still plays the director's order, so in every game slot all
groups are on the label the director picked for that game. Only the choice of
machine changes. When a label has fewer machines than groups, the groups are
split into **lanes**, one per machine: the groups that share a NEW machine in
game 1 also share a MID machine in game 2 and an OLD machine in game 3. The
first group of a lane plays NEW while the second waits; when the first moves
on to MID, the second starts NEW, and so on. The lane flows like a pipeline
instead of queueing again at every game.

287030 in lanes, with every game taking the same time: **30 game-lengths**
instead of 38, with the same groups, the same label order and equal label
counts. With realistic, varying game times the gain is a few percent (see
below).
With 3 groups per machine and one label per slot, 5 game-lengths per round
is the least possible (the last group in a lane starts 2 games late), and
lanes reach it.

When every label has at least as many machines as groups, nothing is
shared, and the result is the same as running the greedy arena class per
slot (the three real Label banks events, 236037, 275183 and 286840).

## What the pull request would add

The original stand-alone version (`src/LabelBanksArena.php`, still in this fork),
3 files, all additions. Applies cleanly to upstream `cfa66a9`; the upstream
suite plus the new tests pass.

- `src/LabelBanksArena.php` (new): arena assignment for Label banks.
  - **Input:** the round's groups, available arenas, `arena_plays` (as the
    balanced classes take it), each arena's labels (`[arena_id => label]`
    or `[arena_id => [label, ...]]`), and the director's label order (one
    label per game). All of these are things MPE already has.
  - **Which labels count:** only the labels named in the director's label
    order. A machine counts for one of them when it carries it in any
    position, so "R1 Old, Old, R1" (shown as "R1 Old") is an "Old" machine.
    Labels used for notes or locations ("EB Off", "Row 2", "Annex") are
    ignored. The director already names the grouping labels when choosing
    the order, so no new input is needed.
  - **Machines within a label:** `BalancedGreedyArena` with one game,
    called once per slot with that label's machines, with the round's
    earlier slots added to the history so a group doesn't repeat a machine
    across slots. When the label is short, it is called with one merged
    "group" per lane, so a lane's machine avoids what all its players have
    played. Lanes are spread evenly (lane sizes differ by at most one).
    `$arena_class` can name another class with the same constructor (for
    example the patched greedy class from the
    [greedy arena preview](upstream-preview-greedy-arena.md)).
  - **Output:** `['groups' => [group_index => [arena per game]], 'labels' =>
    [group_index => [label per game]], 'staggered' => bool]`. `groups` has
    the same shape the arena classes return today; `labels` is the
    director's order for every group; `staggered` is false.
  - **Optional `$mode = 'stagger'`** (off by default): groups start on
    different labels so nobody shares a machine. It departs from the label
    the director picked for each game, so it would need a new Label banks
    option. It could be left out of the upstream
    pull request to keep it smaller.
- `tests/LabelBanksArenaTest.php` (new): each group plays each label once;
  by default every group keeps the director's order; 12 groups on 4
  machines per label form 4 lanes of 3 that share all their machines;
  stagger mode avoids sharing; a too-small label is shared evenly; machines
  a group already played are avoided; string labels and non-zero group keys
  work.
- `tests/autoload.php`: one `require_once` line.

It changes no existing file's behavior.

## What MPE's own code would need

This part is in MPE's private code, so it is a description for the author,
not part of the diff.

1. Where Label banks assigns arenas today, construct `LabelBanksArena` with
   the round's groups, the free machines, the same arena history the
   Balanced setting uses, the machines' labels, and the director's label per
   game, and create each group's games with the returned machines.
2. Nothing else changes: game N is still label X for every group, as the
   director set up, and printouts and scorekeeping stay as they are.
3. Optional: tell the groups in a lane who goes first (for example "group
   with the lower number starts"), as TDs already do with hand-made banks.

## Assumptions this relies on

These extend [upstream-mpe-assumptions.md](../background/upstream-mpe-assumptions.md),
which lists how we think live MPE uses this library.

1. **Label banks is private code that doesn't call an arena class from this
   library as written.** Confirmed as far as data can show: 287030 shares
   each machine among 3 groups per slot, which neither `BalancedArena` nor
   `BalancedGreedyArena` ever does. If MPE does call a library class
   per slot, `LabelBanksArena` replaces that loop.
2. **A group plays its games in game-index order, and groups sharing a
   machine take turns as they arrive.** Inferred: games carry an `index`
   within the group, and 287030 is consistent, but its results were entered
   quickly, so start times can't confirm the order of play. If groups may
   play the bank in any order, lanes still help (fewer distinct groups to
   wait for), but the time gain is smaller than modelled.
3. **The director's label order is available as a list, one label per
   game.** Owner (the setting picks a label per game). 236037 and 287030
   match.
4. **Machine labels come from the tournament arena's labels.** Confirmed:
   in 236037, 286840 and 287030 every game in a slot was on a machine whose
   `tournamentArena.labels` is that slot's label (126, 60 and 72 games per
   slot, no exceptions).
5. **`available_arenas` holds only free, active machines**, as for the
   Balanced setting (see the assumptions page). Not tested for Label banks.
6. **Label banks gives every group the director's label for each game.**
   Lanes keep to this; stagger mode doesn't, which is why it isn't
   proposed here. (Corrected 2026-12-03: MPE's round view lists each group's machine for each game and doesn't show labels, so it can show groups on different labels in the same game. The fixed part is Label banks' setup, where the director picks one label for each game.)

## Evidence and numbers

From [label-arena-results.md](../background/label-arena-results.md).

287030 replayed with a unit time per game (`bench/label-banks-queue.php`,
10 seeds for the prototypes):

| Structure | Event time (games) | Shared slot assignments | Repeat machine plays |
| --- | --- | --- | --- |
| MPE Label banks (actual) | 38.0 | 144 | 324 |
| Lanes (this proposal) | **30.0** | 144 | 342 |
| Staggered (departs from the director's label per game) | 18.0 | 0 | 314 |

With random game lengths (mean 1, about 30% spread) the gain is smaller,
because a lane only flows while its groups' games take about the same time.
Simulated over 10 seeds, groups identical in each row:

| Event | Today (shared machines) | Lanes | Machine repeats today / lanes |
| --- | --- | --- | --- |
| 48 players, 4/4/4 machines | 39.1 | 36.5 | 354 / 346 |
| 47 players, 5/4/3 machines | 41.6 | 42.9 | 359 / 343 |
| 64 players, 5/5/5 machines | 35.7 | 33.5 | 268 / 243 |
| 40 players, 10/6/4 machines | 32.8 | 32.1 | 190 / 160 |
| 32 players, 2 labels, 4/4 | 23.1 | 21.3 | 153 / 149 |
| 30 players, 4 labels, 3/3/2/2 | 32.3 | 31.4 | 208 / 208 |

Event time in average game lengths. So lanes are a modest
improvement: usually a few percent shorter, even sharing, fewer repeat
machine plays, equal label counts, and the same round layout (one label per game
slot) players and scorekeepers see today. With 5/4/3 machines the labels have different numbers of
lanes, so lanes can't line up across slots and the event is 3% longer in
this model. The large time gains for scarce labels need a different round
structure (single-game rounds with label planning,
[label-arena-results.md](../background/label-arena-results.md)), not a different arena
choice.

Speed: a few milliseconds per round in every case measured, the same order
as today's Label banks (`bench/run.php --suite=labelspeed`).

## How the fork differs

None of the logic differs. The fork's benchmark runs the class with
`$arena_class` set to `bench/lib/BalancedGreedyArenaSpread.php` (the greedy
class plus the least-used tie-breaker from the greedy arena preview); the
upstream diff defaults to the plain `BalancedGreedyArena`, which upstream
already has.
