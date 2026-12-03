# Second proposal for the MPE author: machine groupings without a fixed label order (not sent)

This is a second upstream proposal, separate from the first one in
[upstream-proposal.md](upstream-proposal.md) (`BalancedGreedyArenaFair`
and `BalancedGreedyPairingFair`). The two are written to be read together,
and either one, both, or neither can be taken. Nothing here has been sent: per
[mpe-access-rules.md](mpe-access-rules.md), nothing goes upstream until the
project owner has reviewed it.

In short: a more flexible way to run events whose machines are split into
groupings by label (for example New, Mid and Old), the job Label banks
does today. The director names the groupings once, and the library keeps
every player on the same mix of groupings, round after round, without the
director picking a label for each game:

- **Any round format.** Rounds of one game or several. Single-game rounds
  give players 1.5 to 2.8 times as many different opponents as Label banks
  over the same games.
- **Any mix.** Equal games per grouping, or a ratio such as 1 New : 2 Old,
  whatever the games per round. Label banks can only give the mix that its
  per-game labels add up to (2 groupings with 3 games per round is 2:1 or
  1:2 in any one round).
- **Shorter rounds when a grouping is short of machines.** Groups play
  their games in different orders instead of queueing for the same few
  machines: 3 to 37% shorter events than Label banks in our simulations.
- **Fewer repeat machine plays**, and players who missed a round or were
  moved by hand are steered back (in single-game rounds).

It also meets the IFPA's grouping rule for events that need it (every
player plays the same games per grouping), though few events do.

The main difference from the first proposal: that one offers classes with
the same interface as classes MPE already calls. This one needs new work
in MPE's round generation and, in the main design, a new tournament
setting. [An alternative with no new setting](#alternative-no-new-setting-every-label-is-a-grouping)
is at the end of the proposal section. The MPE side is described below as
well as we can from outside, and it is the larger part.

## What Label banks can't do today

Label banks, as far as we can tell, is MPE's only way to give every
player the same mix of groupings. It needs rounds of several games, and
the director picks the label for each game at the start of every round,
so keeping the mix right is up to the director, round by round. Every
group plays the same label in the same game, so when a label has fewer
machines than groups, groups share and queue for those machines (test
event 287030: each machine went to 3 groups in every game).

With single-game rounds and the "Balanced" settings, groupings are
ignored. In our simulations of three real events, most players ended
up with an unbalanced number of arenas from each label: 58 of 64 players
(91%), 31 of 46 (67%) and 39 of 58 (67%), and two players could end up
as many as 11 games apart on one grouping.

Choosing machines more carefully can't fix single-game rounds. We tried
an arena step that picks each group's grouping from what its members
need: once groups are formed without looking at groupings, a group's
members often need different ones. It helped, but 38 to 87% of players
per event still ended up with an unbalanced number of arenas from each
label (real event 236037: 37 of 64 players, against 58 of 64 without it;
[label-arena-results.md](label-arena-results.md)). Who plays
together has to depend on who needs which grouping, so the decision has
to come before pairing.

The IFPA grouping rule, as we understand it, asks for the same thing:
over the whole event, every player plays the same number of games on each
grouping as every other player. Round and order don't matter, and the
groupings don't have to be played equally.

## The proposal

**One pull request that adds three classes and changes no existing file.**
MPE keeps making one pairing call and one arena call per round. When the
director has named grouping labels, it calls two new classes in those
places instead, passing a few more inputs:

| New class | Used in place of | Interface | What it does |
| --- | --- | --- | --- |
| `LabelPlannedPairing` | `BalancedGreedyPairing` ("Balanced pairing") | `BalancedGreedyPairing`'s 4 arguments, then optional `$arena_plays`, `$arena_labels`, `$available_arenas`, `$grouping_labels`, `$grouping_weights`, `$games_per_round` | Single-game rounds: plans which grouping each player plays this round, pairs each grouping's players with `BalancedGreedyPairing`, and returns all groups in one list, plus `'labels'`: each group's grouping. Several games per round: pairs as `BalancedGreedyPairing` does |
| `LabelPlannedArena` | `BalancedArena` ("Balanced" arena assignment) | `BalancedArena`'s 4 arguments, then optional `$arena_labels`, `$grouping_labels`, `$group_labels` (the `'labels'` from the pairing call), `$grouping_weights` | Single-game rounds: gives each group a machine from its own grouping, chosen by `BalancedArena` among that grouping's free machines. Several games per round: chooses the round's groupings, the same for every group, and gives each group a machine of the right grouping for each game |
| `LabelPlanner` | Nothing; the pairing class calls it | See below | The planning itself (~1,020 lines with comments) |

Both wrappers are about 100 lines. Without grouping labels they do
exactly what `BalancedGreedyPairing` and `BalancedArena` do (tested with
the same random state). Each wrapper's inner class is a property, so the
first proposal's classes can be used inside them instead.

The pairing class returns groups grouping by grouping. Within a grouping
they come in `BalancedGreedyPairing`'s order, with 3-player groups last,
so 3-player groups are not all at the end of the round as they are today.

`LabelPlanner`'s inputs, all passed through by `LabelPlannedPairing`:

| Input | What it is | Does MPE pass it to a library class today? |
| --- | --- | --- |
| `$players` | The players in this round | Yes (pairing) |
| `$arena_plays` | Each player's plays per machine | Yes (arena assignment) |
| `$arena_labels` | Each machine's labels, as a string or a list | We think MPE has them (Label banks and "Limit arenas to a category" use them), but no library class MPE calls today receives them |
| `$available_arenas` | Machines free this round | Yes (arena assignment) |
| `$grouping_labels` | **New.** The labels the director names as groupings, for example `['New', 'Mid', 'Old']` | No: MPE has no such setting today |
| `$previously_matched` (optional) | Opponent history, as the pairing classes take it | Yes (pairing) |
| `$three_player_group_counts` (optional) | 3-player groups so far, as the pairing classes take them | Yes (pairing) |
| `$grouping_weights` (optional) | **New.** Each grouping's share, in whole numbers, for example `['New' => 1, 'Old' => 2]` for one New game per two Old. Default: equal shares | No: part of the new setting |

The planner returns `[grouping => [player ids]]`, or `[]` when no grouping
labels are given, in which case the pairing class pairs the whole round as
today.

### Alternative design: MPE loops over the groupings

An earlier version of this proposal had only `LabelPlanner`, and MPE would
call it, then call the pairing class once per grouping and the arena class
once per grouping, and put the round together. That keeps the library
smaller but puts a new loop into MPE's round generation, along with
questions about group numbering, round records and logging across several
pairing calls. The wrappers do the same work in the same order (our
benchmark gives identical rounds either way), so MPE can use whichever
fits its code better.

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

### Equal or unequal shares

By default every grouping gets the same share. The director can instead
give each grouping a share as a ratio (New 1, Old 2). We suggest a ratio
rather than a target count such as "5 New, 10 Old", because a ratio still
works when an event ends early or a player arrives late and plays fewer
games. MPE could let the director enter counts and turn them into a ratio.

The planner keeps each player at or below their share at every point: a
player's target for a grouping after t games is weight × t ÷ total weight,
rounded up, and they only play the groupings they are furthest below. Once
a player's games are a multiple of the total weight (3 for 1:2), their
counts are exactly in the ratio. With equal shares this is the same rule as
before, and the planner makes exactly the same plans (checked on 1,377
random rounds). Each grouping needs machines roughly in proportion to its
share, or more groups wait for a machine.

### Rounds of several games

With several games per round, every group plays the same groupings, as
with Label banks, so no group spends the round on long New games while
another plays quicker Old ones. The differences are that the library
chooses each round's groupings instead of the director fixing one order
for the event, and that groups can play them in different orders. It picks the mix that brings the round's players
closest to their shares and spreads each grouping's games through the
round. Two groupings with three games per round alternate New, Old, New
and Old, New, Old, so players end 1:1 after every two rounds; three
groupings with two games per round rotate New and Mid, New and Old, Mid
and Old. When the shares fit the games per round (1:2 with three games),
every round has the same mix, which is what Label banks gives today.

When a grouping has fewer free machines than the groups that would play
it in the same game, groups play the round's games in different orders
(rotations of it: New, Old, Old for some groups and Old, New, Old or Old,
Old, New for others), so each game spreads them over the groupings'
machines instead of queueing them on the same few. With enough machines,
or with `$stagger` set to false, every group plays the same order. The
round view lists each group's machines, so nothing new has to be shown,
and every group's round still has the same games.

Every player in a round plays the same mix, so players who have been
present for every round always have identical counts. A player who missed
a round stays off by the games they missed; catching them up would mean
giving their group a different mix from the others. Pairing is unchanged
(`BalancedGreedyPairing` on the whole field), and when a grouping has
fewer free machines than groups, groups share its machines in that game,
as Label banks does, only when varying the order isn't enough.

If a grouping has no free machine at all, the round's mix leaves it out
and every group plays the other groupings. Everyone falls behind on it
together, so players stay equal with each other. The following rounds
catch up gradually: a grouping gets at most one game more than its usual
share of a round, so with two groupings and three games per round, a round
without New is followed by three New, Old, New rounds rather than one
round of only New games.

This is new work on MPE's side: a place in event setup to name the
groupings and their shares, storage for it, and decisions on edge cases
(see below). It is
also what keeps the feature from changing any event whose director hasn't
asked for it.

### What changes in MPE's settings

- **One new tournament setting**, off by default: the grouping labels and,
  optionally, their shares. This is the only new setting.
- **No new pairing or arena options.** With the setting on, MPE constructs
  `LabelPlannedPairing` where "Balanced pairing" constructs
  `BalancedGreedyPairing`, and `LabelPlannedArena` where "Balanced" arena
  assignment constructs `BalancedArena`. With it off, nothing changes. The
  two classes also do exactly what today's classes do when no grouping
  labels are passed.
- **Label banks stays as it is.** A director uses Label banks or the
  grouping setting for a round, not both.
- **Only with the Balanced options.** Inside, the two classes call a
  Balanced-style pairing class (`BalancedPairing`,
  `BalancedGreedyPairing` or the first proposal's
  `BalancedGreedyPairingFair`) and a Balanced-style arena class
  (`BalancedArena`, `BalancedGreedyArena` or
  `BalancedGreedyArenaFair`), which share constructor arguments. The
  Swiss, head-to-head and other pairing options group players by
  standings or a fixed scheme, which pairing within each grouping would
  undo, so the grouping setting would be hidden or turned off for them.

### Alternative: no new setting, every label is a grouping

If a new setting is more than MPE has time for, the same classes can ship
with **one new choice in the existing arena assignment options** (next to
Balanced and Label banks), for example "Balanced by label":

- Choosing it means every machine label in the event is a grouping, with
  equal shares. MPE passes all of the event's labels as
  `$grouping_labels` and calls the two planned classes in place of the
  Balanced ones. No new setting page, storage or validation.
- The trade-off for directors: with this option they can't use labels for
  notes or locations ("Row 2", "EB Off"), because those would become
  groupings, and there's no ratio between groupings. A machine with two
  labels counts for the first one.
- It has to be a choice the director makes, not a change to the existing
  Balanced option: events that use labels for notes today would otherwise
  start being grouped by them.
- The library code is the same in both designs, so the grouping setting
  can be added later without changing it.

## What adopting it would involve

We can't see MPE's code, so this is our best understanding. Each item is
real work.

1. **A tournament setting naming the grouping labels and, optionally,
   their shares**, off by default. Event setup, storage and validation.
   (The [alternative](#alternative-no-new-setting-every-label-is-a-grouping)
   replaces this with one new arena assignment choice.) It is separate
   from Label banks, where the director chooses the label
   for each game round by round. Decided on the tournament side:
   - A machine may carry two grouping labels; it belongs to the first one
     in its own label order, so the director controls it by the order.
   - If a grouping has no free machine in a round, the players who need it
     play another grouping that round and catch up in later rounds, rather
     than sitting out.
2. **The two calls in round generation**, when groupings are set: construct `LabelPlannedPairing` where "Balanced
   pairing" constructs `BalancedGreedyPairing`, and `LabelPlannedArena`
   where "Balanced" arena assignment constructs `BalancedArena`, passing
   the extra inputs and handing the pairing result's `'labels'` to the
   arena call. Pairing needs the arena history, labels and free machines,
   which today only the arena call gets, and the games per round. With
   several games per round the arena call also returns `'labels'`, each
   group's grouping for each game, which MPE could show or log.
3. **Groups that wait for a machine.** The planner avoids planning more
   groups for a grouping than it has free machines, but when machines are
   short a group may still wait. When it later gets a machine, the machine
   has to be from the group's grouping. MPE doesn't have to store the
   grouping on the waiting game: calling `LabelPlannedArena` for just that
   group, with the free machines, the history and the labels but no group
   labels, works the grouping out from the players' counts (one game per
   round, so they haven't changed) and picks a free machine from it, or
   leaves the game waiting if none is free. When the director assigns a
   machine and none is free, MPE today says "No arena was available. Enter
   results for matches in progress or add more arenas to the tournament."
   With groupings on, the message could name the grouping ("add more
   arenas with label 'Old'"). In 12,413 random checks the
   grouping it works out always kept the rule (in 2,582 it chose a
   different grouping than the plan that the players also needed, which is
   just as good). The director can still pick any machine by hand. This
   would be the "Automatically pick arena" path for these events.

   With several games per round, groups play in different orders and, if
   that isn't enough, share a machine instead of waiting, as Label banks
   does; a game has no machine only when no grouping has a free machine.
   Working the grouping out from counts doesn't apply there: by the middle
   of the round the group has played some of the round's games, so its
   counts have changed and could point to a different grouping. A group
   given a machine from the wrong grouping would end one game off every
   other player, and since every group gets the same mix afterwards it
   would never catch up. So when a machine is replaced mid-round (for
   example when it breaks), MPE passes the game's grouping, which it knows
   from the machine being replaced, as the group's label:
   `new LabelPlannedArena([$group], $free, 1, $arena_plays, $arena_labels,
   $grouping_labels, ['Old'])`. Nothing new is stored.
4. **Which formats offer it.** Group match play with groups of 4 (and
   3-player groups when the count needs them), with one or several games
   per round.
   Head-to-head can come later: the IFPA rule doesn't apply to it, so it
   would only be for directors who want this style anyway. With several
   games per round the setting is an alternative to Label banks: the
   director gives the groupings and shares once instead of a label order,
   and the library works out each round's order.
5. **Event length.** Exact counts need each player's games to be a
   multiple of the number of groupings (or, with shares, of the total
   weight). Otherwise counts end within 1 of each other (or of the share),
   which the IFPA rule accepts, so no warning is needed.
6. **Hand edits and late changes.** The planner works from the machines
   players actually played (`arena_plays`), not from its own earlier plans,
   so late arrivals, withdrawals and hand-moved players are planned from
   where they really stand. A hand edit can still put someone ahead on a
   grouping; later rounds then steer them away from it. Our random-input
   checks cover arrivals and departures, not hand edits.

   Editing a machine's labels mid-event is different from deactivating
   one machine and adding another. Counts come from each machine's labels
   as they are now, so moving a machine from Old to Mid also turns every
   game already played on it into a Mid game. Players who played it then
   count as one game ahead on Mid and one behind on Old, and later rounds
   steer them back. Early in an event that evens out; near the end a few
   players could finish one game off. Deactivating a machine leaves its
   past games counted as they were. MPE could warn the director when a
   grouping label is edited on a machine that has already been played.
7. **Testing on MPE's side.** Beyond the library tests below: integration
   tests of the new step, test events (we can run these and report back),
   then a few events whose directors care about the rule
   before wider use.
8. **Turning it on or off mid-event.** No restriction is needed, but the
   result differs by format. Turned off, rounds go back to today's
   generation from that round on, which may let players' counts drift
   again. This is also the rollback.
   - *Single-game rounds, turned on late:* the planner works from the
     machines players actually played, so it steers each player toward
     their share: a player who happened to play 5 Old games in a row in an
     Old/New event plays New until caught up, then roughly alternates. If
     too few rounds remain, some players end short, but every round moves
     them closer.
   - *Several games per round, turned on late:* each round's mix is chosen
     for the whole field, and every group plays it, so the field's average
     moves to the shares (at most one extra game of a grouping per round),
     but differences between players stay as they were: a player with 3
     New and 9 Old and one with 6 and 6 gain the same games every round.
     It works fully when the event used Label banks before, since everyone
     then has the same counts. A director who wants individual players
     caught up can run single-game rounds for a while, which do that, and
     then go back to several games per round.
9. **Group order.** Today 3-player groups come last in the round. With the
   planner they come last within each grouping instead. Nothing depends on
   it in the library, but players will notice and may ask.

## What players and directors would see

From [bench/baselines/2026-12-03-label-planner.md](../bench/baselines/2026-12-03-label-planner.md):
the three real Label banks events and fourteen synthetic ones (five with
unequal shares), each run as single-game rounds with the same games per
player, 10 seeds, simulated results. "Planner" below is
`LabelPlannedPairing` and `LabelPlannedArena` with the optional history
and 3-player counts, using the classes MPE uses today inside.

- **Every player gets the same mix.** No player ended up with an
  unbalanced number of games from each grouping in any of the 12 events
  with equal shares (30 to 64 players each), and after every round each
  player's counts are within 1 of each other, so an event that stops
  early is still close. With today's single-game rounds, 65 to 91% of
  players end up unbalanced (for example 58 of 64 players in real event
  236037, 21 of 32 in a 32-player event).
- **Unequal shares work too.** In five events with shares of 1:1:2, 1:2,
  3:2, 3:2:1 and 2:1:1, every player present for the whole event ended
  exactly in the ratio (today: 60 to 84% of players unbalanced, for
  example 45 of 54).
- **3-player groups are shared out at least as fairly as today.** Players
  with 2 or more 3-player groups more than someone else, among players
  present every round:
  - 0 in 14 of 17 events. Today's classes, without groupings, have up to
    12.7 such players in the same events (in a 30-player event, so 42% of
    the field).
  - 1.9 of 58 players in one real event, where today has 0; 2.1 of 30 in
    an event with 4 groupings (today 8.5 of 30); 0.3 of 66 in an event
    with arrivals and departures (today 0).
  - How: in each grouping, the players with the fewest 3-player groups per
    game played (field wide) are put in its 3-player groups, choosing
    among equals those who have met least. In small fields the planner
    also plans the rest of each cycle of groupings, so its last round
    doesn't need extra 3-player groups. Without that, the same players
    could land in those extra groups every cycle.
- **Nothing new in the round view.** Each round has one game per group,
  and groups on different groupings in the same round is how single-game
  rounds already look.
- **More repeat meetings.** This is the main cost. A player can only be
  grouped with players who need the same grouping that round, and 3-player
  groups are filled from a small set of players. Distinct opponents per
  player drop by 0 to 10% (real event 236037: 59.3 to 57.5). Repeat
  meetings: 236037 334 to 392 (+18%), a 48-player event 218 to 249
  (+14%), a 47-player event 204 to 250 (+23%), and a 30-player event 87
  to 128 (+47%), the worst case. Per player, in 236037 (24 rounds): the
  player with the most repeat meetings has about 17, against 15 today;
  a typical player has 13, against 11; in both, no player meets the same
  opponent more than about 3 times. The largest per-player cost is in
  small fields with 3-player groups every round (30 players, 3 groupings,
  12 rounds): most 11 against 8 today, typical 9 against 6. Most of
  that comes from spreading 3-player groups evenly (without it:
  most 9, typical 6), so it's the price of every player getting the same
  number of 3-player groups. In events with no 3-player groups the
  3-player changes cost nothing
  ([per-player table](../bench/baselines/2026-12-03-label-planner.md#repeat-meetings-per-player-single-game-rounds)).
  The optional opponent history recovers
  60 to 100% of the gap the planner would otherwise open
  ([label-arena-results.md](label-arena-results.md#opponent-mixing-in-the-planner)).
- **Compared with Label banks** (same games): 1.5 to 2.8 times as many
  different opponents. In the time model, single-game rounds take longer
  than Label banks when machines are plentiful (236037: +29%), and are 21
  to 31% shorter when a grouping has fewer machines than there are groups
  ([label-arena-results.md](label-arena-results.md)).
- **Event length against single-game rounds today:** within 2.5% in 12 of
  17 events and 4% shorter in one (30 players, 4 groupings). Longer in
  three where a grouping is short of machines for its share, so groups
  wait: 47 players with 5, 4 and 3 machines in the three groupings, 28.0 to 35.4 game-lengths (+26%);
  shares 3:2:1 (+11%) and 2:1:1 (+12%).
- **Speed:** planning plus pairing plus arenas is faster than today's
  single-game round in 15 of 17 events (236037: 174 to 58 ms per round),
  because pairing several small groups of players is cheaper than pairing
  the whole field. Slower in two: 3.8 to 5.1 ms in the smallest event and
  11.3 to 20.3 ms in the 66-player event with shares.
- **Rounds of several games** (ten synthetic events, 20 seeds, against
  Label banks with the director's fixed order on the same machines): every
  player present for the whole event ends in the shares, including the
  cases Label banks can't express (2 groupings, 3 games per round: 9 New
  and 9 Old games instead of 12 and 6; 3 groupings, 2 games per round: 4
  of each instead of 6, 6 and 0, with 4 machines unused; shares 3:2 with
  2 games per round: 12 New and 8 Old instead of 10 and 10). Opponents
  are the same, because pairing is unchanged.
  - **Event length:** when a grouping is short of machines, varying the
    order makes events 3 to 37% shorter in the time model (4 machines
    per grouping for 12 groups, like test event 287030: 39.2 to 25.3
    game-lengths; 5 per grouping for 16 groups: 35.6 to 24.8). With one
    order for every group, lengths stay within 2.5% of Label banks. One
    event is longer with varied order: 7% (2 groupings, 3 games per
    round, 31.5 to 33.6 game-lengths).
    The time model doesn't make New games longer than Old ones; every
    group plays the same groupings each round either way.
  - **Repeat machine plays:** the same or fewer in every event (up to 37%
    fewer, 238 to 147, where Label banks never used one grouping; 268 to
    206 with 5 machines per grouping for 16 groups).
  - **Speed**, pairing plus arenas per round, against Label banks with
    today's classes: varied order is faster in all 10 events (16 groups:
    18.3 ms today, 9.8 ms; slowest event: 32.0 ms today, 31.1 ms). One
    order is within 10% either way (worst 15.3 ms today, 16.7 ms). Varied
    order calls the arena class once per game and grouping, each with a
    share of its usual random search in proportion to its share of the
    groups. With the first proposal's `BalancedGreedyArenaFair` inside,
    the arena step takes about 3 ms per round against 17 ms today (two
    events checked).

## Recommended documentation

Suggested changes to
[Common configuration options](https://docs.matchplay.events/configuring-a-tournament/common-configuration-options)
and [Player & arena labels](https://docs.matchplay.events/additional-features/player-and-arena-labels),
in those pages' layout: each setting is a collapsible section, options are
bold lines, and the default has "(default)" in its name. Text in *italics*
is the current wording, kept as it is; the rest is new. The new wording is
ours and yours to change, including the setting's name: we've called it
**Arena groupings** because Match Play calls machines arenas.

### Main design: a new Arena groupings setting

A new section on Common configuration options, after **Arena assignment**:

> <details>
>
> <summary>Arena groupings</summary>
>
> Arena groupings use labels to split your arenas into groups, for example
> New, Mid and Old, and make sure every player plays the same number of
> games on each grouping as every other player. Some rulesets, such as the
> IFPA's grouping rule, require this. You choose which labels are
> groupings once, and Match Play works out which grouping each player plays
> every round. You don't choose a label when you start a round.
>
> Arena groupings work with **Balanced** player pairing and **Balanced**
> arena assignment. They can't be used with the other pairing options or
> with label banks.
>
> **Off (default)**
>
> Arenas are assigned without looking at their labels.
>
> **On**
>
> Choose the labels that are groupings. Other labels, such as a location
> or a note like "EB Off", are ignored. An arena with more than one
> grouping label belongs to the first one in its list of labels. Arenas
> without a grouping label will not be assigned while arena groupings are
> on.
>
> By default every grouping gets the same number of games. To play them in
> a ratio, give each grouping a share: New 1 and Old 2 gives every player
> one New game for every two Old games. Each grouping needs arenas roughly
> in proportion to its share, or groups will wait for an arena.
>
> With **one game per round**, Match Play picks a grouping for each player
> every round and pairs players who need the same grouping. After every
> round, each player is within one game of their share on every grouping.
> Players who miss a round or join late catch up in later rounds.
>
> With **more than one game per round**, every group plays the same
> groupings in a round, chosen to keep everyone at their shares. When a
> grouping has fewer arenas than there are groups, groups play the round's
> games in different orders so they don't wait for the same arenas.
> Players who miss a round stay behind by the games they missed.
>
> Because players can only be paired with players who need the same
> grouping, there will be a few more repeat opponents than with balanced
> pairing alone.
>
> If you change the grouping label on an arena that has already been
> played, its earlier games count for the new grouping, and Match Play
> steers the players who played it back toward their shares. To keep
> earlier games where they are, deactivate the arena and add a new one
> instead.
>
> </details>

Under **Arena assignment → Label banks**, after the current text:

> To give every player the same mix of labels without choosing a label for
> each game, or with one game per round, see **Arena groupings**.

On Player & arena labels, one more example in *How to use labels*:

> * Labels for arena groupings, such as "New", "Mid" and "Old", so every
>   player plays the same number of games on each (see **Arena
>   groupings**)

and one sentence after *Starting rounds using labels*, whose current text
is: *When you start a round in a tournament, you can limit the arenas used
in that round to those with a specific label. ...*

> If your tournament uses arena groupings, Match Play chooses the
> grouping for each group, and you can't limit a round to one label.

### Alternative design: one new Arena assignment option

If you take the [alternative with no new setting](#alternative-no-new-setting-every-label-is-a-grouping),
a new option under **Arena assignment**, after Label banks:

> **Balanced by label**
>
> Every label in the tournament is an arena grouping, and every player
> plays the same number of games on each label. Match Play works out which
> label each player plays every round, with one game per round or more.
> Because every label counts, don't use labels for locations or notes in a
> tournament with this option. An arena with more than one label belongs
> to the first one. Balanced by label only works with **Balanced** player
> pairing.

The pointer under Label banks and the labels page then name **Balanced by
label** instead of Arena groupings.

## UI mockups

Low-fidelity text mockups, laid out like the current MPE windows: a title,
radio options each with a name and a one-line description, then
**Learn more**, **Cancel** and **Update**. `(•)` is the selected option,
`[x]` a ticked box, `[ 2 ]` a number field. New or changed text is marked
`◀ new` or `◀ changed`. The arena counts are examples.

### Config tab

A new row after Arena assignment, showing the groupings and shares when on:

```
  Arena assignment
  Balanced

  Arena groupings                                ◀ new
  New, Mid, Old (equal)        or: New 1 : Old 2, or: Off

  Matches each round
  One match per round
```

When Player pairing isn't Balanced pairing, the row reads "Off (needs
Balanced pairing)" and can't be changed, or is hidden.

### Update Arena groupings

```
┌─ Update Arena groupings ────────────────────────────────────────┐
│ ( ) Off                                                         │
│     Arenas are assigned without looking at their labels.        │
│ (•) On                                                          │
│     Every player plays the same number of games on each         │
│     grouping.                                                   │
│                                                                 │
│     Groupings                                     Share         │
│     [x] New        5 arenas                       [ 1 ]         │
│     [x] Mid        4 arenas                       [ 1 ]         │
│     [x] Old        8 arenas                       [ 1 ]         │
│     [ ] Row 1      6 arenas                                     │
│     [ ] EB Off     1 arena                                      │
│                                                                 │
│     2 arenas have no grouping label and won't be used.          │
│                                                                 │
│ Learn more ↗                              [ Cancel ] [ Update ] │
└─────────────────────────────────────────────────────────────────┘
```

- The label list is every label used on the tournament's arenas, with how
  many active arenas carry it as their first grouping label.
- Shares default to 1. Leaving them all equal means equal games per
  grouping.
- The line under the list names what won't be used. Two more warnings we'd
  suggest: fewer than 2 groupings ticked ("Choose at least two labels"),
  and a grouping with too few arenas for its share ("Mid has 4 arenas for
  a third of the games: some groups may wait for an arena").

### Start next round

With arena groupings on there is nothing to choose per round. The window
says so instead of showing **Limit arenas to…** (one game per round) or
the **Game #1**, **Game #2** label pickers (Label banks):

```
┌─ Start next round ──────────────────────────────────────────────┐
│ Arena groupings are on: New, Mid, Old.                          │ ◀ new
│ Match Play picks each group's grouping to keep players even.    │
│                                                                 │
│ [x] Publish round immediately (recommended)                     │
│     A round must be published to save results.                  │
│                                                                 │
│                                       [ Cancel ] [ Start round ]│
└─────────────────────────────────────────────────────────────────┘
```

### Round view

Nothing has to change: each group card already shows its arena. An
optional addition is the grouping beside the arena name, which helps
players find the right bank and helps the director check a round:

```
┌─────────────────────────────┐  ┌─────────────────────────────┐
│ Earthshaker   Old    ◷ 00:20│  │ Dirty Harry   New    ◷ 01:13│  ◀ new: grouping
├─────────────────────────────┤  ├─────────────────────────────┤
│ Player A                    │  │ Player E                    │
│ Player B                    │  │ Player F                    │
│ Player C                    │  │ Player G                    │
│ Player D                    │  │ Player H                    │
├─────────────────────────────┤  ├─────────────────────────────┤
│ [Enter results] View details│  │ [Enter results] View details│
└─────────────────────────────┘  └─────────────────────────────┘
```

A group waiting for an arena shows "No arena" as today, and could add its
grouping ("No arena · Old") so the director knows which kind of arena it
needs.

### No arena available

Today: "No arena was available. Enter results for matches in progress or
add more arenas to the tournament." With groupings on, naming the
grouping:

```
┌─ Something went wrong ──────────────────────────────────────────┐
│ No Old arena was available. Enter results for matches in        │ ◀ changed
│ progress or add more arenas with the label "Old" to the         │
│ tournament.                                                     │
│                                                       [ Okay ]  │
└─────────────────────────────────────────────────────────────────┘
```

### Editing a played arena's labels

When the director changes a grouping label on an arena that has already
been played in the tournament:

```
┌─ Change grouping? ──────────────────────────────────────────────┐
│ Earthshaker has been played 6 times in this tournament.         │ ◀ new
│ Changing its grouping from Old to Mid also counts those games   │
│ as Mid games. To keep them as Old games, deactivate this arena  │
│ and add a new one instead.                                      │
│                                         [ Cancel ] [ Change ]   │
└─────────────────────────────────────────────────────────────────┘
```

### Alternative design: Update Arena assignment

```
┌─ Update Arena assignment ───────────────────────────────────────┐
│ ( ) Balanced  …                                                 │
│ ( ) Label banks                                                 │
│     Each group will be assigned arenas from a specific label    │
│     for each game in the round. …                               │
│ (•) Balanced by label                                           │ ◀ new
│     Every label is a grouping, and every player plays the same  │
│     number of games on each label. Don't use labels for notes   │
│     or locations with this option.                              │
│ ( ) Balanced across series  …                                   │
│                                                                 │
│ Learn more ↗                              [ Cancel ] [ Update ] │
└─────────────────────────────────────────────────────────────────┘
```

No Arena groupings row or window in this design. The Start next round,
round view and error message mockups above apply the same way.

## How the two proposals relate

| | First proposal only | Label planner only | Both |
| --- | --- | --- | --- |
| What MPE changes | Which class it constructs for "Balanced pairing" and "Balanced" arenas, after its own testing | A grouping setting, and the two planned classes with extra inputs when it is on | Both of those |
| Single-game rounds with groupings | Groupings ignored, as today | Rule met; today's classes per grouping | Rule met; the new classes per grouping |
| Rounds of several games with groupings | Label banks, optionally through `BalancedGreedyArenaFair` with labels and slot order | Label banks as today, or the grouping setting choosing each round's order | Either; the planned arena class can use `BalancedGreedyArenaFair` inside |
| Events without groupings | The new classes | Unchanged | The new classes |

- **Independent code.** The two pull requests share no code and change no
  existing file. Each patch applies to upstream `cfa66a9` on its own and on
  top of the other, in either order, and the full suite passes in all
  four states (85 tests upstream, 113 with the first, 107 with the planner,
  135 with both).
- **Independent decisions.** The planned classes use
  `BalancedGreedyPairing` and `BalancedArena` inside by default; with both
  proposals, set their `pairing_class` and `arena_class` to the first
  proposal's classes. The first proposal doesn't need the planner.
- **Better together, in our simulations.** With both, repeat machine plays
  in planned rounds fall the way they do without groupings (236037: 14.2
  to 0.6), unused machines go to 0 (286840: 27 to 0), and the round is
  fastest (236037: 13.9 ms against 58 with the planner alone). Repeat
  meetings are a little higher with the fair pairing class (236037: 392 to
  400), the same trade-off it makes without groupings.
- **No overlap in one round.** A round uses either Label banks or the
  grouping setting, never both.
- **If only one is taken:** the first proposal alone leaves single-game
  rounds as they are for groupings; the planner alone works with today's
  pairing and arena classes inside.
- **Order, if both:** the first proposal is the smaller change to MPE, so
  it may make sense to evaluate and test it first.

## Evidence

- **Unit tests for the two calls** (`tests/LabelPlannedTest.php`, 12
  tests): without groupings both match today's classes; every group on a
  machine of its grouping; a whole event ending with equal counts; a
  waiting game getting a machine from its grouping with nothing stored; a
  machine with two grouping labels serving only its first; with several
  games per round, every group on the same groupings, pairing identical
  to today's, machines shared when a grouping is short, and players ending
  equal (2 groupings, 3 games) or exactly in 3:2:1 shares; varied order
  avoiding machine sharing that one order needs; a grouping with no free
  machine left out of the round, then caught up over the next rounds
  without a round of only that grouping; a machine replaced mid-round
  coming from the game's own grouping; in a 47-player event over 15
  single-game rounds (5, 4 and 3 machines in the three groupings), 3-player group spots going to the players with the fewest so
  far, so no player has more than 2 and nearly all have exactly 1.
- **Unit tests for the planner** (`tests/LabelPlannerTest.php`, 10 tests): a whole 48-player
  event ending with equal counts, within 1 after every round; a 42-player
  event with shares 1:1:2 ending exactly in the ratio, never above a share
  after any round; equal weights planning exactly as no weights; every player
  in exactly one grouping with a size that splits into groups of 4 and 3;
  only named groupings count, with notes, locations, several labels per
  machine, plain-string labels and stray spaces; machines without a
  grouping left out; no grouping labels means no plan; opponent mixing
  keeps the planned sizes; 3-player group spots can go to players without
  a 3-player group (a case where unbalanced planning fails 14 of 20 seeds).
- **Random-input checks** (`php bench/check-labels.php`): 300 random events
  (6 to 130 players, 2 to 4 groupings, scarce to plentiful machines, some
  with arrivals and departures, with and without the optional inputs, and
  every fourth event with random shares of 1 to 3 per grouping). Every
  player placed once in a valid size, final counts equal (or exactly in
  the ratio): 0 failures. 4 of 3,243 rounds had no clean plan (all 17
  players, 4 groupings, one machine for some groupings) and allowed 3 or 4
  players one game ahead, which later rounds evened out.
- **Benchmarks:** `php bench/run.php --suite=planner` (the tables above),
  `--suite=labels` and `--suite=labelspeed`
  ([label-arena-results.md](label-arena-results.md)).

## What we could not check from outside

Numbered assumptions 13 to 17 in
[upstream-mpe-assumptions.md](upstream-mpe-assumptions.md) cover these, for
you to confirm or correct.

- How MPE's round generation is structured: whether the pairing call can
  be given the arena history, labels and free machines, and whether
  anything in MPE relies on 3-player groups being last in the round.
- How labels are stored and passed (a list, or one comma-separated string),
  and whether every machine's labels are at hand when a round is generated.
- Whether "Automatically pick arena" for a waiting game can call
  `LabelPlannedArena` with the labels (see item 3).
- Whether MPE accepts the same machine for two groups in one game from a
  library call, as its own Label banks code does when machines are short.
- Whether `arena_plays` counts every game played, including games on
  machines that were later removed or deactivated. If not, counts drift.
- Hand edits to groups or machines after a round is generated.
- Real play: results are simulated, and event time is a rough model.

## Sending the two together

The plan is to send both proposals at the same time so they can be
evaluated side by side. A combined first message:

> Hi, I've been benchmarking the pairing and arena classes against replays
> of real events exported through the API, and I put together two
> separate proposals that I think improve things. They're independent:
> you could take either, both, or neither.
>
> 1. **Two new classes for the "Balanced" settings**,
>    `BalancedGreedyArenaFair` and `BalancedGreedyPairingFair`, with the
>    same constructors and return shapes as `BalancedGreedyArena` and
>    `BalancedGreedyPairing`, each usable without the other. Repeat machine
>    plays nearly disappear in replays (144 players over 20 rounds: 304
>    repeats down to 0), 3-player groups rotate fairly, and both are
>    faster: round creation drops from 10 ms to 3 ms for 16 players and
>    from 124 ms to 17 ms for 128 players with 3 games per round.
>    Write-up: [proposal 1].
> 2. **A more flexible way to run machine groupings (an improvement on
>    the job Label banks does).** The director names the groupings once, and every player
>    gets the same mix of them without the director picking a label for
>    each game: in single-game rounds (1.5 to 2.8 times the different
>    opponents of Label banks), in rounds of several games, and with any
>    ratio such as 1 New : 2 Old. When a grouping is short of machines,
>    groups play their games in different orders instead of queueing, and
>    events ran 3 to 37% shorter than with Label banks in my simulations.
>    It also meets the IFPA's new grouping rule for the events that need
>    it. This one is bigger on your side: a new director setting naming
>    the groupings (or, if that's too much for now, one new arena
>    assignment choice where every label counts as a grouping), and two new
>    classes in place of the Balanced ones when it's on. Write-up:
>    [proposal 2].
>
> I know either would mean testing and work on your side, so each write-up
> covers what I think adopting it involves, what players would notice
> (including the trade-offs), how I tested it, and what I couldn't check.
> I'm happy to run test events, replay events you choose, add tests, or
> reshape either PR. You can find the PRs here...

## Draft pull request description

> **Add label-planned pairing and arenas: machine groupings without a fixed label order**
>
> Three new classes and no existing file changes.
>
> A more flexible alternative to Label banks: every player gets the same
> mix of machine groupings (arena labels), in single-game rounds or rounds
> of several games, with any ratio between groupings, and without the
> director picking a label for each game. This also meets the IFPA grouping
> rule for events that need it.
>
> For single-game rounds, `LabelPlannedPairing` decides which grouping
> each player plays, so that over the event every player plays the same
> number of games on each grouping as every other player. It pairs each grouping's players with the usual
> pairing class and returns all groups with each group's grouping.
> `LabelPlannedArena` then picks each group's machine within its grouping
> with the usual arena class. Each takes the arguments of the class it
> stands in for, plus optional label inputs; without them it does exactly
> what that class does. The planning itself is in `LabelPlanner`.
>
> - Only the labels the caller names as groupings count (labels also hold
>   notes and locations, and a machine can carry several). A machine
>   belongs to the first of its labels that is a grouping. With no
>   grouping labels, the round is paired and given machines exactly as
>   "Balanced" pairing and arenas do today (a unit test checks this).
> - A player only plays a grouping they've played least, so counts stay
>   within 1 after every round and are equal once games are a multiple of
>   the number of groupings.
> - Optional shares per grouping (for example 1 New : 2 Old): a player
>   only plays the groupings they are furthest below their share on, and
>   counts are exactly in the ratio once games are a multiple of the total
>   weight. Equal shares plan exactly as before.
> - Optional opponent history and 3-player counts (the arrays the pairing
>   classes take) reduce repeat meetings and keep 3-player groups even.
> - Rounds of several games: every group plays the same groupings, chosen
>   each round from the players' counts and shares. When a grouping is
>   short of machines, groups play them in different orders so they don't
>   queue for the same machines, and share a machine only if that isn't
>   enough. Pairing is unchanged.
> - Groups of 4 (with 3-player groups).
>
> **What it would need from MPE**, as far as I can tell: a director setting
> naming the grouping labels (or, as a smaller first step, one new arena
> assignment choice where every label counts as a grouping), the extra
> inputs on the pairing and arena calls, and the planned arena class for a
> waiting game. Written up, with what
> players would notice and the trade-offs (mainly more repeat meetings), in
> [the proposal](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-proposal-label-planner.md),
> with [what I know and assume about how MPE uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-mpe-assumptions.md).
>
> **Testing:** `vendor/bin/phpunit` (107 tests with this PR, no existing
> test changed). In my fork,
> [`bench/check-labels.php`](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/check-labels.php)
> checks 300 random events and
> [the benchmark](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/baselines/2026-12-03-label-planner.md)
> compares it alone and with the other proposal. Results are from
> simulation, not real play.
>
> This is independent of the PR adding `BalancedGreedyArenaFair` and
> `BalancedGreedyPairingFair`: each applies and passes on its own or on top
> of the other. Please correct anything I've got wrong; I'm happy to run
> test events, add tests or reshape it.

## The patch

[upstream/label-planner.patch](upstream/label-planner.patch) is one
`git format-patch` commit against upstream `cfa66a9` (the three classes,
their tests, and three `require_once` lines in `tests/autoload.php`). To review it as a
branch: `git checkout cfa66a9 && git am docs/upstream/label-planner.patch`.
It also applies after [upstream/proposal.patch](upstream/proposal.patch),
and that patch applies after it.

The fork's copies are `src/LabelPlanner.php`, `src/LabelPlannedPairing.php`
and `src/LabelPlannedArena.php`. Background:
[label-arena-results.md](label-arena-results.md) (why the pairing step has
to know groupings, how the planner works, Label banks comparisons, opponent
mixing).
