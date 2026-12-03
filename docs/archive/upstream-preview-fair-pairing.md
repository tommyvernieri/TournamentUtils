# Preview: fairer 3-player groups for "Balanced pairing" (not sent)

> **Folded into [upstream-proposal.md](../upstream-proposal.md).** The class now
> also carries skill mix behind its optional 6th argument, `$standings`
> (first commit of [upstream/proposal.patch](../upstream/proposal.patch)). This
> page keeps the detail and evidence for the 3-player part.

This is a **preview for the project owner only**. Per
[mpe-access-rules.md](../background/mpe-access-rules.md), nothing goes upstream until the owner
has reviewed it. The other previews are
[greedy arena](upstream-preview-greedy-arena.md) and the
[combined-algorithm fix](upstream-preview-combined-fix.md). Fork write-up and
full benchmark tables: [three-player-groups.md](../background/three-player-groups.md).

## The change

1. **Library:** add one new file, `src/BalancedGreedyPairingFair.php`, plus its
   test `tests/BalancedGreedyPairingFairTest.php` (and one `require_once` line
   in `tests/autoload.php`). No existing file changes. The class extends
   `BalancedGreedyPairing` and takes the **same constructor arguments**
   (`$list, $previously_matched, $group_size, $three_player_group_counts`),
   returns the **same `build()` shape**, and needs **no new input**.
2. **MPE's own code** (private): where "Balanced pairing" constructs
   `BalancedGreedyPairing`, construct `BalancedGreedyPairingFair` instead.
   Same arguments; MPE's testing would decide whether anything else is needed.

### Why a new class and not an edit to `BalancedGreedyPairing`

It is meant as a **replacement with the same interface** for what "Balanced pairing" calls,
if the MPE author agrees it's better. Shipping it as a separate class next
to the old one (the approach in
[algorithm-improvement-plan.md](../background/algorithm-improvement-plan.md#phase-4-deliver-upstream-only-after-owner-review))
means:

- merging it changes no behavior until MPE's code calls it, so the author
  can test it on one setting or a few events first;
- switching back means restoring the original class at the call site;
- the old class stays available for comparison and for other callers.

If the author would rather fold the changes into `BalancedGreedyPairing`
itself, the new class's `solution()`, `cost_for_players()` and `solve()`
can replace the parent's; the result is the same.

### What the class does differently

- **3-player groups rotate fairly.** The spots in short groups go to the
  players with the fewest short groups so far; nobody gets a second one
  until everyone has had one (spread at most 1). The old class only
  discourages repeats through its cost, so in small leagues some players
  got 3 while others got 1.
- **Late arrivals don't catch up all at once.** Players who missed rounds
  are compared by short groups per round played, so a late arrival doesn't
  play in a 3-player group round after round. Rounds played are worked out
  from `$previously_matched` and `$three_player_group_counts` (see
  assumptions 11 and 12), so MPE passes nothing new.
- **A swap pass** after the random restarts swaps players between groups
  when that lowers the repeat-opponent cost, without breaking the 3-player
  rule.
- **Faster:** opponent counts are tallied once per build instead of in every
  cost call. `cost_for_players()` returns exactly the parent's values
  (checked on random inputs).

## Why

From [three-player-groups.md](../background/three-player-groups.md) (10 seeds per scenario,
real MPE attendance for the `mpe-` fixtures):

- **3-player fairness:** worst seed never has a spread above 1, down from
  2 in five scenarios. An 18-player, 6-round league goes from "2 players get
  3 three-player groups while 2 get 1" to "everyone gets exactly 2".
- **Late arrivals:** in a league where 4 players join at round 4, the
  longest run of back-to-back 3-player groups for a late arrival drops from
  3 to 1.
- **Repeat opponents:** the same or fewer in most events (144-player event:
  0.7 to 0.0). The trade-off: in a few small, crowded events, a few more
  second meetings over the whole event (18-player league: 12.0 to 15.8),
  never a third meeting where there wasn't one before.
- **Speed:** pairing is faster in every field size measured (32 players,
  3 games per round: median 43 to 9 ms, worst round 115 to 25 ms; 200
  league nights: 10.5 to 7.9 CPU s).

## What this assumes about MPE

The full list, with evidence, is in
[upstream-mpe-assumptions.md](../background/upstream-mpe-assumptions.md). The rows this
change depends on:

| What | Status | Evidence |
| --- | --- | --- |
| "Balanced pairing" runs `BalancedGreedyPairing` | Confirmed by replay | 4 events, inside the greedy class's range in 40 of 40 rounds. |
| Opponent history passed to pairing counts every game created in this tournament | Confirmed by test event | 287025, round 7. |
| `$previously_matched` has one entry per game played together (3 games per round in a group of 4 = 3 entries for each opponent) | Inferred | How the library's own tests and the simulator build it; MPE's exports have one game record per game. Matters only for working out rounds played. |
| `$three_player_group_counts` counts rounds in a short group (3-player, or the 2-player group at 5 players), not games | Inferred | The parent class treats both sizes as short groups, per round. Matters only for working out rounds played. |
| `$list` holds only the players in this round, and players who sat out a round simply have fewer history entries | Inferred | Fits the exports (players appear and disappear between rounds). |
| "Balanced pairing across series" passes history from every event in the series, and 3-player counts from the same span | Inferred | Setting text only. If the counts cover only this event but the history covers the series, the worked-out rounds are off and `$infer_rounds = false` should be set there. |
| MPE uses the default 100 iterations | Assumed | Replays fit it. |

## Draft pull request description

> **Add BalancedGreedyPairingFair: fair 3-player groups, same inputs**
>
> This PR adds `src/BalancedGreedyPairingFair.php` (and a test). It extends
> `BalancedGreedyPairing` with the same constructor and output, so switching
> "Balanced pairing" to it keeps the same arguments. No existing file changes.
>
> - **3-player groups rotate fairly:** short-group spots go to the players
>   with the fewest short groups so far, so nobody gets a second one before
>   everyone has had one. Today, small leagues can end with some players on
>   3 short groups and others on 1.
> - **Late arrivals** are compared by short groups per round played, so
>   they aren't put in 3-player groups round after round to catch up.
>   Rounds played are worked out from `$previously_matched` and the 3-player
>   counts; no new argument.
> - **A swap pass** after the restarts lowers repeat-opponent cost without
>   breaking the rule, and the cost lookups are tallied once per build, so
>   it's faster than `BalancedGreedyPairing` in every case I measured
>   (32 players, 3 games per round: worst round 115 ms to 25 ms).
>
> Trade-off: in a few small, crowded leagues, the strict rotation costs a
> few extra second meetings over an event (an 18-player, 6-round league:
> about 4 more). An optional `$max_spread = 2` relaxes the rule if you'd
> rather keep today's balance there.
>
> **What I assumed about Match Play Events,** since I can't see that code.
> Please correct any of these:
>
> 1. "Balanced pairing" constructs `BalancedGreedyPairing` in one place, with
>    the default iteration count.
> 2. `$previously_matched` has one entry per game played together, counting
>    every game created in the tournament.
> 3. `$three_player_group_counts` counts rounds in a 3-player (or 2-player)
>    group in this tournament.
> 4. For "across series", the history and the 3-player counts cover the same
>    events. If not, set `$infer_rounds = false` there.

## Draft message to the author

> Hi, another one from the benchmarking: `BalancedGreedyPairing`
> sometimes gives a player 3 three-player groups while another gets 1 in
> small leagues, and late arrivals get 3-player groups several rounds in a
> row to catch up. I have a subclass, `BalancedGreedyPairingFair`, with the
> same constructor and output, that rotates the 3-player spots fairly,
> spaces out late arrivals, and is faster than the current class at every
> size I tested. It's a new file only, with the same interface. I know
> trying it would mean testing on your side; I'm happy to open a PR with
> the class, tests and the benchmark, and to help with test events.

## Later: skill mix (fork PR #8, not merged yet)

`BalancedGreedyPairingMix` ([skill-mix.md](../background/skill-mix.md)) extends this class
and also evens out opponent strength using this event's standings. It needs
**one new optional input** (standings so far), so it would be a separate,
later proposal: MPE would have to pass the standings. Without them it
behaves exactly like `BalancedGreedyPairingFair`. It would assume
(a) MPE can pass points so far for players in the round, and (b) nothing
outside the event (ratings, IFPA rank) is ever passed in that argument.

## Verification

- On a clean checkout of upstream `cfa66a9`, adding the two files and the
  `require_once` line: the full suite passes (92 tests).
  `src/BalancedGreedyPairing.php`, `RandomOptimizer.php` and `Base.php` are
  unchanged in this fork since `cfa66a9`.
- `php bench/check-fair-pairing.php`: the cost function matches the parent
  on random inputs; with the swap pass off and no 3-player history, groups
  are identical to the parent's for the same random state; the cost is
  never higher with it on; worst spread 1 over 200 random events.
- `php bench/run.php --suite=all --configs=baseline,fair3` reproduces the
  tables in [three-player-groups.md](../background/three-player-groups.md).
