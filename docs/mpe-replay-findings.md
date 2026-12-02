# What real tournaments show about MPE's algorithms

Real events were exported with `tools/mpe-export` (run by the owner with
their own token, anonymized) and replayed with `bench/replay.php`. For each
round the replay rebuilds the history MPE had, then runs each balanced class
on that same history and compares the spread of its results with what MPE
actually produced. A class MPE really uses should land in its own range.

Fixtures: `fixtures/mpe/tournament-<id>.json`.

| Event | Format | Settings from the API | Size |
| --- | --- | --- | --- |
| 210709 | `group_knockout` | seeding `random`, firstRoundPairing `slaughter`, pairing `swiss`, playerOrder `balanced`, arenaAssignment `balanced` | 88 players, 11 rounds, 27 machines |
| 202988 | `group_matchplay` | seeding `random`, firstRoundPairing `random`, pairing `tiers`, playerOrder `balanced`, arenaAssignment `balanced`, gamesPerRound 1 | 140 players, 20 rounds, 43 machines (some labelled `ANNEX`) |

## Arena assignment "Balanced" behaves like `BalancedArena`, not `BalancedGreedyArena`

Repeat machine plays (a player getting a machine they already played),
given MPE's actual groups:

| Event | Actual | `BalancedArena` median | `BalancedGreedyArena` median | Rounds inside `BalancedArena` range | Inside `BalancedGreedyArena` range |
| --- | --- | --- | --- | --- | --- |
| 210709 | 14 | 13 | 0 | 10 of 10 | 4 of 10 |
| 202988 | 353 | 359 | 3 | 17 of 19 | 2 of 19 |

(20 and 10 simulated runs per round. Rounds without prior history are
skipped.)

The greedy class would have avoided almost every repeat; MPE's real
assignments look like the random-restart class. This holds even under the
tightest assumption about free machines (`--available=used`: only the 35
machines the round actually used, for 35 groups): greedy still gets a
median total of 9 repeats against MPE's 353.

Caveats:

- MPE's private code may differ from this repo. The finding is "MPE's
  results are consistent with `BalancedArena` and not with
  `BalancedGreedyArena` as written here", not proof of which file runs.
- Machines that were turned off part way through can't be seen (only the
  final active/inactive status is exported). That can only make the greedy
  class look better than it would have, so it doesn't weaken the finding.
- In 202988 all 35 games of a round started at the same moment, so arenas
  were assigned for the whole round at once, not one game at a time
  (`ArenaSelector`).

If this holds for Balanced-pairing events too, switching MPE to the greedy
class would cut repeat machine plays by roughly 95 percent in large events
with no new algorithm at all. That is the first, cheapest win to show.

## Pairing: neither event used Balanced pairing

210709 used `swiss` and 202988 used `tiers`, so these events cannot confirm
which balanced pairing class runs. (As expected, their groupings fall outside
both balanced classes' ranges: 89 repeat pairs in 210709 against medians of
36 and 11.) Events with **Player pairing = Balanced** are needed.

Side notes for later:

- `tiers` ran for 20 rounds, beyond the 3 to 6 round maps in
  `GroupTieredSwissPairing`, so MPE's tiered Swiss must extend or replace
  those maps. Within-group rank spread narrows from about 50 places in early
  rounds to about 14 by round 15, consistent with tiers that tighten.
- In both events, game index order follows standings (higher-scoring groups
  get lower game indexes in 70 to 100 percent of adjacent pairs).

## API facts confirmed from real responses

- The tournament object carries the settings directly: `seeding`,
  `firstRoundPairing`, `pairing` (seen: `swiss`, `tiers`), `playerOrder`,
  `playerOrderOpen`, `arenaAssignment`, `gamesPerRound`, `scoring`, `type`.
  So the pairing setting **is** exposed, contrary to the earlier note.
- Arena labels: `arena.tournamentArena.labels` (list of strings). Player
  labels: `player.tournamentPlayer.labels`.
- `/api/tournaments/{id}/games` returned all games (145 and 700) on the first
  page with no `meta` block.
- Games also carry `userIds`, `scorekeeperId` and `suggestions` (with player
  ids as object keys). The exporter drops these.
