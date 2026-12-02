# Preview: staggered Label banks upstream (not sent)

This is a **preview for the project owner only**. Nothing goes upstream until
the owner has reviewed it (see [mpe-access-rules.md](mpe-access-rules.md)).
It shows what a pull request to `haugstrup/tournamentutils` would contain if
the owner decides to propose staggered Label banks.

## The problem, in the author's terms

With Label banks, every group plays one game per label each round in the
director's order (for example NEW, MID, OLD). When a label has fewer machines
than there are groups, today every group still starts on the first label, so
several groups are given the same machine in the same game slot and queue
for it, while the machines of the other labels sit idle.

Test event 287030, run on MPE for this purpose: 48 players (12 groups), 6
rounds, 4 machines per label. Every group played NEW, MID, OLD in that order,
and every machine was given to 3 groups in each slot (144 shared slot
assignments). Counting each game as one time unit, with each machine serving
its groups one at a time, the event takes 40 game-lengths. The same groups
with staggered starts take 18.

## What the pull request would add

[upstream-preview-label-banks.diff](upstream-preview-label-banks.diff),
3 files, all additions. Applies cleanly to upstream `cfa66a9`; the upstream
suite plus the new tests pass (91 tests).

- `src/LabelBanksArena.php` (new): arena assignment for Label banks.
  - **Input:** the round's groups, available arenas, `arena_plays` (as the
    balanced classes take it), each arena's label (`[arena_id => label]`,
    or a list whose first entry is used), and the director's label order
    (one label per game).
  - **Stagger only when needed:** if every label has at least as many
    machines as groups, every group keeps the director's order, exactly as
    today. Otherwise groups are split as evenly as possible over the
    rotations of the order (NEW, MID, OLD / MID, OLD, NEW / OLD, NEW, MID),
    so each label serves about groups / labels groups per slot. Every group
    still plays each label once per round, so label counts stay equal for
    every player (the IFPA grouping rule).
  - **Machines within a label:** `BalancedGreedyArena` with one game, called
    once per (slot, label) with that label's machines, with the round's
    earlier slots added to the history so a group doesn't repeat a machine
    across slots. `$arena_class` can name another class with the same
    constructor (for example the patched greedy class from the
    [greedy arena preview](upstream-preview-greedy-arena.md)).
  - **If a label is still too small** (fewer machines than groups / labels),
    the extra groups are given the machine of that label shared by the
    fewest groups in that slot, so no game is left without a machine and the
    sharing is spread out, which MPE today does not do (287030 had pairs of
    groups sharing a machine in two slots of the same round).
  - **Output:** `['groups' => [group_index => [arena per game]], 'labels' =>
    [group_index => [label per game]], 'staggered' => bool]`. `groups` has the
    same shape the arena classes return today.
- `tests/LabelBanksArenaTest.php` (new): each group plays each label once;
  12 groups on 4 machines per label get 12 different machines in every slot;
  plentiful labels keep the director's order; a too-small label is shared
  evenly; machines a group already played are avoided; string labels and
  non-zero group keys work.
- `tests/autoload.php`: one `require_once` line.

It changes no existing file's behavior.

## What MPE's own code would need

This part is in MPE's private code, so it is a description for the author,
not part of the diff.

1. Where Label banks assigns arenas today, construct `LabelBanksArena` with
   the round's groups, the free machines, the same arena history the
   Balanced setting uses, the machines' labels, and the director's label per
   game.
2. Create each group's games in the returned order. With staggering, game 1
   of group A can be on a NEW machine while game 1 of group B is on a MID
   machine. Anything that assumes "game N is label X for every group" (round
   view, printouts, scorekeeper hints) would need to read the label from the
   game's machine instead.
3. Optional: a director setting to turn staggering off for events that want
   everyone on the same label at the same time.

## Assumptions this relies on

These extend [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md),
which lists how we think live MPE uses this library.

1. **Label banks is private code that doesn't call an arena class from this
   library as written.** Confirmed as far as data can show: 287030 shares
   each machine among 3 groups per slot, which neither `BalancedArena` nor
   `BalancedGreedyArena` ever does. If MPE does call a library class
   per slot, `LabelBanksArena` replaces that loop.
2. **A group plays its games in game-index order.** Inferred: games carry an
   `index` within the group, and 287030 is consistent, but its results were
   entered quickly, so start times can't confirm the order of play. If groups may play the bank in any order,
   staggering still helps, but the time gain is smaller than modelled.
3. **The director's label order is available as a list, one label per
   game.** Owner (the setting picks a label per game). 236037 and 287030
   match.
4. **Machine labels come from the tournament arena's labels.** Confirmed:
   in 236037, 286840 and 287030 every game in a slot was on a machine whose
   `tournamentArena.labels` is that slot's label (126, 60 and 72 games per
   slot, no exceptions).
5. **`available_arenas` holds only free, active machines**, as for the
   Balanced setting (see the assumptions page). Not tested for Label banks.
6. **MPE can show different label orders per group in a round** (point 2
   above). Unknown. This is the main question for the author.

## Evidence and numbers

From [label-arena-results.md](label-arena-results.md) (simulated with
random game lengths and a queue at each machine; 10 seeds; groups identical
between the two columns):

| Event | Today (shared machines) | Staggered |
| --- | --- | --- |
| 48 players, 4/4/4 machines | 41.2 | 25.2 |
| 47 players, 5/4/3 machines | 43.4 | 34.6 |
| 64 players, 5/5/5 machines | 36.7 | 24.6 |
| 40 players, 10/6/4 machines | 34.1 | 24.0 |
| 32 players, 2 labels, 4/4 | 24.3 | 16.1 |
| 30 players, 4 labels, 3/3/2/2 | 33.9 | 20.0 |

Event time in average game lengths. Repeat machine plays also drop (for
example 354 to 314 with 4/4/4, where 288 is the minimum), and label counts
are equal in every case. With enough machines per label (the three real
Label banks events 236037, 275183, 286840), nothing is staggered and the
result is the same as running the greedy arena class per slot.

Speed: a few milliseconds per round in every case measured, the same order
as today's Label banks (`bench/run.php --suite=labelspeed`).

## How the fork differs

None of the logic differs. The fork's benchmark runs the class with
`$arena_class` set to `bench/lib/BalancedGreedyArenaSpread.php` (the greedy
class plus the least-used tie-breaker from the greedy arena preview); the
upstream diff defaults to the plain `BalancedGreedyArena`, which upstream
already has.
