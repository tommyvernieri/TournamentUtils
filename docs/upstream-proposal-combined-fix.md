# Proposal: fix the "Combined algorithm (experimental)" checkbox (not sent)

A small bug fix to `BalancedPlayerArenaPairing`, the class behind the
"Combined algorithm (experimental)" checkbox in the Start next round
window. It is separate from the two larger proposals and can be taken or
declined on its own. Nothing here has been sent: per
[mpe-access-rules.md](background/mpe-access-rules.md), nothing goes
upstream until the project owner has reviewed it.

## The bugs

With the checkbox ticked, two things go wrong on Match Play Events today.
Both were reproduced in test events:

- **Players get no game.** With groups of 4, the class caps the number of
  groups for some field sizes. In test event 287112, a 9-player round came
  back as two groups of 3, so 3 of 9 players (33%) got no game, and a
  5-player round came back as one group of 3, so 2 of 5 players (40%) got
  no game. MPE showed no error. The same happens at 13 players (three
  groups of 3, so 4 of 13 players get no game).
- **A group plays the same machine for every game of the round.** With
  more than one game per round, each game's machine is picked on its own.
  In test event 287116, with 3 games per round, every group in both
  combined rounds played one machine for all 3 games.

## The fix

[upstream/combined-fix.diff](upstream/combined-fix.diff) changes
`src/BalancedPlayerArenaPairing.php` and adds
`tests/BalancedPlayerArenaPairingTest.php`. It applies cleanly to upstream
`cfa66a9`.

- **Every player gets a group.** Group sizes always add up to the player
  count, using the same sizes as `BalancedGreedyPairing`: 5 players give
  3 + 2, 9 give 3 + 3 + 3, and 13 give 4 + 3 + 3 + 3.
- **A group never gets the same machine twice in a round.** A machine
  already given to the group is skipped, as `BalancedGreedyArena` does.
- **The 2-player group from a 5-player field counts as a 3-player group
  would** in the cost, so the same players don't keep landing in it.

The constructor and output shape don't change. The existing upstream tests
pass unchanged (90 tests, 15 runs in a row). The new test file checks group
sizes for 1 to 17 and 21 players, that every player is placed exactly once, that
every group gets a machine, and that no group gets the same machine twice.

An optional second diff, [upstream/combined-fix-tests.diff](upstream/combined-fix-tests.diff),
fixes two existing comparison tests that pass positions in the group
instead of player ids to the arena classes. The fix doesn't need it.

## How it relates to the first proposal

[upstream-proposal.md](upstream-proposal.md) offers, as an alternative,
pointing the checkbox at its two new classes instead of
`BalancedPlayerArenaPairing`. If you take that alternative, this fix isn't
needed for MPE. If the checkbox keeps running `BalancedPlayerArenaPairing`,
this fix stops it from leaving players without a game.

## What this assumes about MPE

- The checkbox runs `BalancedPlayerArenaPairing` with groups of 4 and the
  number of games per round. The two test events match what the upstream
  class does exactly, so this is very likely, but we can't see MPE's code.
- MPE never runs this class with groups of 2, since head-to-head play gives
  the odd player a bye instead.

Full detail, including the test events and every assumption with its
evidence:
[archive/upstream-preview-combined-fix.md](archive/upstream-preview-combined-fix.md),
[background/upstream-mpe-assumptions.md](background/upstream-mpe-assumptions.md)
and [background/mpe-test-events.md](background/mpe-test-events.md).
