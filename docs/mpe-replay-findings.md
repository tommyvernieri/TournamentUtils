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
| 233031 | `group_matchplay` | pairing `balanced`, arenaAssignment `balanced`, gamesPerRound 1 | 144 players, 20 rounds, 50 machines |
| 282604 | `group_matchplay` | pairing `balanced`, arenaAssignment `balanced`, gamesPerRound 1 | 63 players, 8 rounds, 46 machines (labels `Old` / `New`) |
| 272804 | `pace_matchplay` | pairing `balanced`, arenaAssignment `balanced` | 26 players, 11 rounds, 7 machines |
| 255774 | `group_matchplay` | pairing `balanced`, arenaAssignment `balanced`, gamesPerRound 1 | 18 players, 5 rounds, 7 machines |
| 286840 | `group_matchplay` | pairing `swiss`, arenaAssignment `category_banks` (Label banks), gamesPerRound 2 | 58 players, 4 rounds, 107 machines (`Modern` / `Classic`) |
| 236037 | `group_matchplay` | pairing `tiers`, arenaAssignment `category_banks`, gamesPerRound 3 | 64 players, 8 rounds, 72 machines (`NEW` / `MID` / `OLD`) |
| 275183 | `group_matchplay` | pairing `tiers`, arenaAssignment `category_banks`, gamesPerRound 2 | 46 players, 5 rounds, 50 machines (no labels left on the machines at export time) |

## Arena assignment "Balanced" behaves like `BalancedArena`, not `BalancedGreedyArena`

Repeat machine plays (a player getting a machine they already played),
given MPE's actual groups:

| Event | Actual | `BalancedArena` median | `BalancedGreedyArena` median | Rounds inside `BalancedArena` range | Inside `BalancedGreedyArena` range |
| --- | --- | --- | --- | --- | --- |
| 210709 | 14 | 13 | 0 | 10 of 10 | 4 of 10 |
| 202988 | 353 | 359 | 3 | 17 of 19 | 2 of 19 |
| 233031 | 330 | 302 | 0 | 13 of 19 | 3 of 19 |
| 282604 | 6 | 6 | 0 | 7 of 7 | 4 of 7 |
| 272804 | 68 | 61 | 52 | 8 of 10 | 2 of 10 |
| 255774 | 15 | 14 | 14 | 3 of 4 | 3 of 4 |

(10 to 30 simulated runs per round. Rounds without prior history are
skipped. With only 7 machines, as in 255774, every class ends up with about
the same number of repeats, so small events can't tell the classes apart.)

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

Switching MPE's arena step to the greedy class would cut repeat machine
plays by roughly 95 percent in large events (233031: 330 to about 0) with no
new algorithm at all. That is the first, cheapest win to show.

## Player pairing "Balanced" behaves like `BalancedGreedyPairing`

Repeat opponent pairs (two players in a group who had already met), given
the same history:

| Event | Actual | `BalancedPairing` median | `BalancedGreedyPairing` median | Rounds inside `BalancedPairing` range | Inside `BalancedGreedyPairing` range |
| --- | --- | --- | --- | --- | --- |
| 233031 | 1 | 552 | 0 | 2 of 19 | 19 of 19 |
| 282604 | 0 | 75 | 0 | 2 of 7 | 7 of 7 |
| 272804 (pace) | 38 | 90 | 38 | 4 of 10 | 10 of 10 |
| 255774 | 5 | 20 | 4 | 1 of 4 | 4 of 4 |

So the current default is **`BalancedGreedyPairing` for players plus
`BalancedArena` for machines**. That pairing is the newer, stronger class,
but the arena step is the older random-restart class, which explains the
large number of repeat machine plays in big events. That is the baseline to
beat. The same pairing behavior shows up in pace match play.

For comparison, the Swiss (`swiss`) and tiered (`tiers`) events fall outside
both balanced classes' ranges, as expected (89 repeat pairs in 210709 against
medians of 36 and 11).

## Label banks (`category_banks`)

Three events used Label banks. The label is chosen per game slot: in
236037 every group played game 1 on a `NEW` machine, game 2 on `OLD` and
game 3 on `MID`, in every round; in 286840 game 1 was `Modern` and game 2
`Classic`. The API reports the setting as `arenaAssignment:
category_banks`; `bankId` is null on these games. On games, `set` is the
group number in the round and `index` the game within it.

| Event | Groups per round | Machines (active) | Machine shared by two groups in the same slot | Repeat machine plays |
| --- | --- | --- | --- | --- |
| 236037 | 16 | 72 (57) | 2 times in 8 rounds | 82 of 1,500 player-games (5.5%) |
| 275183 | 12 | 50 (44) | 1 time in 5 rounds | 2 of 460 |
| 286840 | 15 | 107 (106) | never | 0 of 464 |

These events had about as many machines per label as groups, so sharing
was rare. Events with fewer machines per label are where the sharing
workaround, and the loss of opponent variety, shows up (see
[goals.md](goals.md)).

Side notes for later:

- `tiers` ran for 20 rounds, beyond the 3 to 6 round maps in
  `GroupTieredSwissPairing`, so MPE's tiered Swiss must extend or replace
  those maps. Within-group rank spread narrows from about 50 places in early
  rounds to about 14 by round 15, consistent with tiers that tighten.
- In both events, game index order follows standings (higher-scoring groups
  get lower game indexes in 70 to 100 percent of adjacent pairs).

## Test events: same machine twice in a group, and starting a round early

The owner ran two test events on MPE (fixtures in `fixtures/mpe-tests/`,
kept out of the benchmark suite) to check a 2024 report that "Balanced" arena
assignment sometimes gave a group the same machine for two of its games.

| Event | Setup | Groups with the same machine twice |
| --- | --- | --- |
| 287023 | 16 players, 7 machines, 3 games per round, 4 rounds, Balanced / Balanced | 0 of 16 group-rounds |
| 287025 | 16 players, 5 machines, 2 games per round, 7 rounds, Balanced / Balanced | 0 of 24 group-rounds |

If each game's machine were picked on its own, the chance of seeing no
duplicate at all would be about 0.04% (287023) and 0.5% (287025). So MPE
today keeps a group off the same machine within a round, as both arena
classes in this library do (`BalancedArena` since 2019,
`BalancedGreedyArena` since May 2024). Repeat machine plays again match
`BalancedArena` (287023: actual 92, `BalancedArena` median 92).

**Starting a round before the last one finishes** (287025, round 6 started
with 3 of round 5's 8 games still in progress): MPE assigned machines only
from the machines that were free. Round 5 still occupied 3 of the 5
machines, so only 2 were free. Two groups got both free machines (each
playing them in the opposite order), and the other two groups got no
machine yet. Presumably MPE assigns those games one at a time as
machines free up, which matches `ArenaSelector` (pick the least-played
available machine for one game). Round 6 alone can't show whether pairing
counted round 5's unfinished games, because with 16 players every pair had
already met by round 6.

Round 7 answers it. The owner entered some more results and started round 7
while 3 of round 5's games and 6 of round 6's were still unfinished. Scoring
the actual round 7 groups with `BalancedGreedyPairing`'s cost under different
assumptions about which games MPE counted (300 simulated runs each):

| History MPE counted | Actual round 7 cost | Simulated min / median / max |
| --- | --- | --- |
| Completed games only | 371 | 282 / 294 / 301 |
| Games with a machine assigned | 414 | 408 / 414 / 420 |
| Every game, finished or not | 456 | 456 / 456 / 456 |

"Completed games only" is ruled out: under it, MPE's grouping would be far
worse than every simulated run. So **pairing counts games as soon as they
are created, finished or not**. (The data can't separate "assigned" from
"all", because every grouping costs the same under full history here.)
The benchmark simulator already records history this way.

## Test event 287112: "Combined algorithm (experimental)" leaves players out

The owner ran a 9-player group match play event (6 machines, 1 match per
round, Balanced / Balanced) to check whether the combined checkbox
(`BalancedPlayerArenaPairing`) drops players on MPE today. Fixture:
`fixtures/mpe-tests/tournament-287112.json`.

| Round | Checkbox | Active players | Groups MPE made | Players with no game |
| --- | --- | --- | --- | --- |
| 1 | off | 9 | 3 + 3 + 3 | none |
| 2 | **on** | 9 | 3 + 3 | 3 (P001, P002, P007) |
| 3 | **on** | 5 (4 deactivated) | 3 | 2 (P003, P005) |

Upstream `BalancedPlayerArenaPairing` returns exactly these sizes: [3, 3] for
9 players and [3] for 5. MPE showed no error and didn't fall back to the
separate classes, so **the bug is live, and MPE uses the class's groups as
returned**. The fixed class gives [3, 3, 3] and [3, 2]. The checkbox is also
offered for round 1 (not used here).

In round 3 the owner added the missing group by hand (Actions, "Add
group..."), finished the first game, then had MPE choose a machine for the
new group. With all 6 machines free it picked Black Knight 2000, the machine
the first group had just used. Neither of the new group's players had played
it; 3 of the 6 machines were unplayed by both, so that fits "pick a random
machine nobody in the group has played", which is what `ArenaSelector` does.
One pick is weak evidence.

## Test event 287116: "Combined algorithm (experimental)" repeats machines within a group

Event B from [mpe-test-events.md](mpe-test-events.md): 16 players, 6
machines, 3 matches per round, 4 rounds, Balanced / Balanced. Fixture:
`fixtures/mpe-tests/tournament-287116.json`. Judging by the data, the
checkbox was on in rounds 2 and 4.

| Round | Groups with a machine more than once | Groups with the same machine for all 3 games |
| --- | --- | --- |
| 1 | 0 of 4 | 0 |
| 2 | **4 of 4** | 4 |
| 3 | 0 of 4 | 0 |
| 4 | **4 of 4** | 4 |

Running upstream `BalancedPlayerArenaPairing` 200 times on the same history
(round 1 for round 2, rounds 1 to 3 for round 4) gives a repeat in every
group too (800 of 800 in both rounds); the fixed class in this fork gives
none (0 of 800). It happens because each game slot picks the cheapest
machine for the group on its own, and the cheapest machine is usually the
same one, still free in the next slot.

Each machine MPE picked had the lowest prior plays for the group's players
of any machine, so MPE does pass arena history to the class. **Both bugs in
the class are live on MPE**, and MPE passes `amount` = matches per round.

## Test event 287186: how a waiting group gets its machine

Event C from [mpe-test-events.md](mpe-test-events.md): 16 players, 6
machines, 1 match per round, 5 rounds, Balanced / Balanced. Fixtures:
`fixtures/mpe-tests/tournament-287186-during-r4.json` (exported right after
the three picks below) and `fixtures/mpe-tests/tournament-287186.json` (end
of event).

Round 4 started with 1 machine free (Earthshaker), so group 4 got it and
groups 1 to 3 waited. Once Dirty Harry, Blackout, Barracora and Disney TRON:
Legacy were free (Alien Star still busy with a round-3 game), the owner
clicked **Assign arena**, "Automatically pick arena", for group 2, then
group 3, then group 1. The games' start times in the export match that
order.

Every free machine had been played by someone in each waiting group, so
`ArenaSelector`'s "a machine nobody in the group has played" branch didn't
come up; each pick tests its least-played branch. For each free machine:
plays by the group so far, players in the group who had played it, and the
`BalancedArena` cost (sum of squared plays).

| Pick | Free machine | Plays | Players | `BalancedArena` cost |
| --- | --- | --- | --- | --- |
| Group 2 got **Barracora** | Dirty Harry | 2 | 2 | 2 |
| | Blackout | 3 | 2 | 5 |
| | **Barracora** | 2 | 1 | 4 |
| | Disney TRON: Legacy | 2 | 2 | 2 |
| Group 3 got **Blackout** | Dirty Harry | 2 | 1 | 4 |
| | **Blackout** | 1 | 1 | 1 |
| | Disney TRON: Legacy | 2 | 1 | 4 |
| Group 1 got **Disney TRON: Legacy** | Dirty Harry | 2 | 2 | 2 |
| | **Disney TRON: Legacy** | 1 | 1 | 1 |

What this shows:

- **Not `BalancedArena`'s cost.** For group 2 it would have picked Dirty
  Harry or Disney TRON: Legacy (cost 2), not Barracora (cost 4): one player
  had played Barracora twice.
- **Fits `ArenaSelector`.** Barracora is tied for fewest plays (2) with
  Dirty Harry and Disney TRON: Legacy, so a random pick among the three
  gives it; counting players instead of plays makes it the only choice.
  Groups 3 and 1 got their machine with the fewest plays, the only choice
  either way.
- `BalancedGreedyArena`'s cost would also have picked these three machines,
  so this event doesn't tell `ArenaSelector` apart from it. That doesn't
  matter for the proposal: neither class in it is used for this button
  unless MPE's code routes it through the "Balanced" call, which still needs
  the author's answer.
- Counting round 3's unfinished game (Alien Star) or not changes no pick.

## API facts confirmed from real responses

- The tournament object carries the settings directly: `seeding`,
  `firstRoundPairing`, `pairing` (seen: `balanced`, `swiss`, `tiers`), `playerOrder`,
  `playerOrderOpen`, `arenaAssignment` (seen: `balanced`, `category_banks`), `gamesPerRound`, `scoring`, `type`.
  So the pairing setting **is** exposed, contrary to the earlier note.
- Arena labels: `arena.tournamentArena.labels` (list of strings). Player
  labels: `player.tournamentPlayer.labels`.
- `/api/tournaments/{id}/games` returned all games (up to 720) on the first
  page with no `meta` block.
- Games also carry `userIds`, `scorekeeperId` and `suggestions` (with player
  ids as object keys). The exporter drops these.
