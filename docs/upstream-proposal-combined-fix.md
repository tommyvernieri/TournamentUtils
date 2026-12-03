# Small fix: the "Combined algorithm (experimental)" checkbox

A small bug fix to `BalancedPlayerArenaPairing`, the class behind the
"Combined algorithm (experimental)" checkbox in the Start next round
window. The same diff also fixes a bug in `HeadToHeadStrictSwissPairing`
that makes one of your existing tests fail now and then (see
[The flaky head-to-head test](#the-flaky-head-to-head-test)). It is separate
from the two larger proposals and can be taken or declined on its own.
There's no pull request for it yet; I can open one if you want it.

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
`tests/BalancedPlayerArenaPairingTest.php`. It also carries the
head-to-head fix below (`src/HeadToHeadStrictSwissPairing.php` and one new
test in `tests/HeadToHeadStrictSwissPairingTest.php`). It applies cleanly to
upstream `cfa66a9`.

- **Every player gets a group.** Group sizes always add up to the player
  count, using the same sizes as `BalancedGreedyPairing`: 5 players give
  3 + 2, 9 give 3 + 3 + 3, and 13 give 4 + 3 + 3 + 3.
- **A group never gets the same machine twice in a round.** A machine
  already given to the group is skipped, as `BalancedGreedyArena` does.
- **The 2-player group from a 5-player field counts as a 3-player group
  would** in the cost, so the same players don't keep landing in it.

The constructor and output shape don't change. With the whole diff
applied, the test suite passes (91 tests, 200 runs in a row). The new test file checks group
sizes for 1 to 17 and 21 players, that every player is placed exactly once, that
every group gets a machine, and that no group gets the same machine twice.

An optional second diff, [upstream/combined-fix-tests.diff](upstream/combined-fix-tests.diff),
fixes two existing comparison tests that pass positions in the group
instead of player ids to the arena classes. The fix doesn't need it.

## The flaky head-to-head test

`HeadToHeadStrictSwissPairingTest::it_balances_repeat_pairings_in_knockout_tournaments`
fails in about 1 of every 230 runs on upstream `cfa66a9` (13 failures in
3,000 runs of that test file). The test's random results only decide
whether the bad case comes up. The cause is in `HeadToHeadStrictSwissPairing`.

**What goes wrong.** Late in a knockout, the class can pair two players for
the third time when a pairing with no third meeting exists. In one failing
run, 4 players were left, and two of the lower ranked ones had already met
twice. The class paired them again, so that the top player could avoid a
second meeting. Every other way to pair the four had only second meetings
or first meetings.

**Why.** A repeat pairing's penalty is
`importance * maxScoreBasedPenaltySum * maxEdgeCount^(meetings - 1)`, where
`importance = (higher pseudoscore + 1)^2`. The `maxEdgeCount^(meetings - 1)`
factor is meant to make one more meeting cost more than any set of fewer
meetings, but `importance` multiplies it. With few players left,
`maxEdgeCount` is small (2 for 4 players), while `importance` ranges from 1
to 9 or more. In the case above, the third meeting cost
`4 * S * 2 = 8S` and the top player's second meeting cost `9 * S`, so
the class picked the third meeting (S is `maxScoreBasedPenaltySum`).

**The fix.** A repeat pairing's penalty is now a base part plus a rank part:

- The base part is `(maxEdgeCount * maxPairingImportanceFactor + 1) * maxScoreBasedPenaltySum`,
  times `(maxEdgeCount + 1)^(meetings - 1)`. It's larger than the rank and
  score parts of every edge combined, and it grows enough per meeting that
  one more meeting always costs more than any set of fewer meetings.
- The rank part is `importance * maxScoreBasedPenaltySum`, as before for a
  second meeting. Among pairings with the same meeting counts, higher ranked
  players are still spared repeats first.

Score based penalties and bye edges don't change. Penalties get larger:
the largest edge weight we saw went from about 1.9 billion to about 300
billion (21 players, 50 Swiss rounds, the same setup as
`it_produces_valid_data`), and grew 10 to 100 times in the other setups we
ran. The weights were already floats (`ceil()` returns a float), and these
sizes are far below 2^53 (about 9 * 10^15), where floats stop holding whole
numbers exactly.

**Testing.**

- The new test,
  `it_does_not_give_a_lower_ranked_player_a_third_meeting_to_spare_a_higher_ranked_player_a_second`,
  is the 4-player case above with fixed inputs. It doesn't depend on the
  random results: it fails on every run of upstream `cfa66a9` and passes on
  every run with the fix.
- `HeadToHeadStrictSwissPairingTest.php` with the fix: 0 failures in 3,000
  runs (13 without it).
- The same knockout simulation as the flaky test, run with a fixed random
  seed per run: 0 failures in 20,000 seeds with the fix, 40 in 10,000
  without it.
- How often pairings change: we ran the original class through simulated
  events and, at every round, also ran the fixed class on the same input
  and random state. In 200 events each of 16, 21, 24 and 40 player Swiss
  (6 to 20 rounds), no round changed (8,800 rounds). In 3-strike and
  5-strike knockouts (32 and 50 players), 23 of 5,886 rounds (0.4%)
  changed. In 20 of those, the fix chose pairings with fewer or lower
  repeat meetings. In the other 3, the meeting counts were the same and the
  fix chose a different pairing among them.

**What this changes for MPE.** If MPE uses `HeadToHeadStrictSwissPairing`
for head-to-head Swiss or strikes, late knockout rounds with few players
left can pair differently than today, as measured above. We haven't run it
against real MPE events, so it needs your review and your own testing
before it ships. The `it_prefers_to_assign_repeat_pairings_to_lower_ranked_players`
test and the rest of the head-to-head tests pass unchanged.

If you'd rather not change the class, the other option is to seed the
random number generator in the test so it always runs a passing case. That
makes the test deterministic but leaves the third-meeting case in the
class, so we haven't included it.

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
