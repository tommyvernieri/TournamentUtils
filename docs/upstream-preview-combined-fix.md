# Preview: fixing `BalancedPlayerArenaPairing` upstream (not sent)

> **Held, not part of the proposal.** [upstream-proposal.md](upstream-proposal.md)
> fixes the checkbox by giving it a new class built from the greedy classes
> (PR 1) instead of patching `BalancedPlayerArenaPairing`. This fix stays
> ready in case the MPE author prefers to keep the old class. The live bug
> evidence below is what PR 1 leads with.

This is a **preview for the project owner only**. Nothing goes upstream until
the owner has reviewed it (see [mpe-access-rules.md](mpe-access-rules.md)).
It shows what a pull request to `haugstrup/tournamentutils` would contain if
the owner decides the fix for the "Combined algorithm (experimental)" class is
worth sending.

## What the pull request would change

Two parts, so the author can take the first without the second.

**Part 1 (the fix):** [upstream-preview-combined-fix.diff](upstream-preview-combined-fix.diff),
2 files, applies cleanly to upstream `cfa66a9`.

- `src/BalancedPlayerArenaPairing.php`
  - **Every player gets a group.** Group sizes come from a new
    `group_sizes()` method and always add up to the player count. Today, with
    groups of 4, 5 players return one group of 3 (2 players left out), 9
    return [3, 3] (3 left out) and 13 return [3, 3, 3] (4 left out). With the
    fix they return [3, 2], [3, 3, 3] and [4, 3, 3, 3], the same as
    `BalancedGreedyPairing`. The same method also covers the class's
    groups-of-2 option, where an odd count used to create one group too many
    (5 players: slots for 2 + 2 + 3) and now gives [2, 3]. MPE probably
    never uses that option: in head-to-head play MPE gives the odd player a
    bye (owner), not a 3-player group, so this part only matters to other
    users of the library.
  - **A group never gets the same machine twice in a round.** With more
    than one game per round, each game's machine was picked on its own, so a
    group could get the same machine twice (2 of 4 groups in one 16-player,
    12-machine, 3-game run). Now a machine already given to the group is
    skipped, as `BalancedGreedyArena` does.
  - **The new 2-player group counts as short.** With groups of 4, the
    3-player-group penalty now also applies to the 2-player group that
    5 players produce. A 3-player group gets the penalty as before, for both
    group sizes.
- `tests/BalancedPlayerArenaPairingTest.php` (new): group sizes for 1 to 17
  and 21 players with groups of 4, and 1 to 9 with groups of 2; every player
  placed exactly once; every group has a machine at 5, 9 and 13 players; no
  group gets a machine twice; no machine goes to two groups in the same game.

**Part 2 (test fixes, optional):** [upstream-preview-combined-tests.diff](upstream-preview-combined-tests.diff),
2 existing test files.

- `BalancedPairingArenaIntegrationTest` and `BalancedPairingComparisonTest`
  pass `array_keys($group)` to the arena classes. Groups hold player values,
  so those keys are seat numbers (0 to 3), not player ids, and arena history
  ends up recorded against seats. The fix maps each value back to its
  player id.
- With real ids, two assertions no longer hold, because they only held
  because of the seat numbers: "combined is never worse than separate"
  (separate usually reaches zero repeat opponents for 16 players over 5
  rounds, combined doesn't) and "there must be some repeat opponents" (a
  schedule with none exists, and the greedy classes find it). Part 2 removes
  them and says why in a comment.

Part 1 passes the existing upstream tests unchanged (90 tests, 15 runs in a
row with no failure), so Part 2 isn't needed for Part 1 to land.

## Same as the fork

The fork's first fix (commit `6d1c536`) also dropped the 3-player-group
penalty for the 3-player group the class makes with groups of 2 and an odd
count. Part 1 keeps that penalty, and the fork now does too, with a test
(`test_three_player_group_penalty_applies_with_two_player_groups`). So Part
1 matches the fork's `src/BalancedPlayerArenaPairing.php`.

## What this assumes about MPE

From [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md), the rows
this change depends on:

| What | Status | Evidence |
| --- | --- | --- |
| The "Combined algorithm (experimental)" checkbox in the Start next round dialog runs `BalancedPlayerArenaPairing` | Owner | The checkbox text, and the author merging the class (PR #12) then renaming and reordering its arguments over the next two days. |
| MPE uses the groups it returns as they are | Confirmed by test event | 287112: 9 players came back as 3 + 3 and 5 players as one group of 3, matching upstream exactly; MPE showed no error and didn't fall back. |
| MPE passes `amount` = matches per round, and arena history | Confirmed by test event | 287116 (3 matches per round): all 8 combined groups got one machine for all 3 games, as upstream does in simulation (800 of 800 groups repeat; 0 with the fix). Each pick was the group's least-played machine. |
| When the checkbox is on, the round's pairing and arena settings are not used | Assumed | Setting text only. |
| The class is only used for group match play with groups of 4, never with groups of 2 | Assumed | In head-to-head play MPE gives an odd player a bye (owner), while this class would make a 3-player group. |
| MPE runs the class as it is upstream, not a private copy | Assumed | Can't be checked from outside. |

Both bugs are live on MPE (see [mpe-replay-findings.md](mpe-replay-findings.md)).
In test event 287112 the checkbox left 3 of 9 players, then 2 of 5, without a
game. In test event 287116, with 3 matches per round, every group in both
combined rounds played the same machine for all 3 games.

## Draft pull request description

> **Fix BalancedPlayerArenaPairing leaving players out at 5, 9 and 13 players**
>
> With groups of 4, `BalancedPlayerArenaPairing` caps the number of groups
> for small fields, so 5 players come back as one group of 3, 9 as two groups
> of 3 and 13 as three groups of 3. The players who don't fit are left out
> with no error. With more than one game per round, a group can also get the
> same machine twice, because each game's machine is chosen on its own.
>
> This PR:
>
> - computes group sizes so they always add up to the player count, using
>   the same sizes as `BalancedGreedyPairing` (5 → 3 + 2, 9 → 3 + 3 + 3,
>   13 → 4 + 3 + 3 + 3) (the same method fixes the groups-of-2 option
>   making one group too many for an odd count);
> - skips machines already given to the group, like `BalancedGreedyArena`;
> - treats the 2-player group from a 5-player field as short in the cost;
> - adds `tests/BalancedPlayerArenaPairingTest.php`.
>
> Nothing else changes: same constructor, same output shape, same cost
> otherwise. All existing tests pass unchanged.
>
> **What I assumed about Match Play Events,** since I can't see that code.
> Please correct any of these:
>
> 1. The "Combined algorithm (experimental)" checkbox runs this class, with
>    groups of 4 and `amount` set to matches per round. I reproduced the
>    first bug on Match Play Events in a test event (287112): with the
>    checkbox on, a 9-player round came back as two groups of 3 and a
>    5-player round as one group of 3, with no error. I reproduced the
>    second in another (287116): with 3 matches per round, every group
>    played one machine for all 3 games.
> 2. MPE never runs this class with groups of 2 (head-to-head gives the odd
>    player a bye instead).
>
> More detail is in my fork:
> [this change and its tests](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-preview-combined-fix.md),
> [what I know and assume about how Match Play Events uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-mpe-assumptions.md),
> and [my review of the class](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/existing-code.md#issues-found-during-review).
>
> There's a separate, optional fix for the two existing comparison tests:
> they pass seat numbers (`array_keys($group)`) to the arena classes instead
> of player ids, so their arena history and printed numbers are off. Happy
> to send it as its own PR.

## Verification

- `git apply --check` of both diffs against upstream `cfa66a9`: clean.
- Upstream `cfa66a9` plus Part 1: `vendor/bin/phpunit` passes (90 tests) in
  15 runs in a row, with the existing upstream test files unchanged.
- Upstream `cfa66a9` plus Parts 1 and 2: passes (90 tests).
