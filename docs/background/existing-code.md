# What exists in this repository

This repo is a fork of
[`haugstrup/tournamentutils`](https://github.com/haugstrup/tournamentutils),
the PHP utility library written by the author of Match Play Events. It is a
plain PHP library (namespace `haugstrup\TournamentUtils`, PSR-4 autoloaded from
`src/`), with PHPUnit tests in `tests/` and runnable examples in `example/`.
There is no app, database, or network code: every class takes arrays in and
returns arrays out.

Reviewed at upstream commit `cfa66a9` ("Fix bad bracket map", 2026-03-19).

## Inventory

| Class | Kind | Summary |
| --- | --- | --- |
| `Base` | helper | Wraps `array_rand` and `shuffle` so tests can stub randomness. |
| `RandomOptimizer` | helper | Generic "try N random solutions, keep the cheapest" loop. Subclasses implement `solution()` and `cost()`. Stops early on cost 0. |
| **`BalancedPairing`** | grouping | Random-restart grouping that minimizes repeat opponents and repeat 3-player groups. Default 1000 iterations. |
| **`BalancedGreedyPairing`** | grouping | Randomized greedy grouping with a richer cost. Default 100 iterations. |
| **`BalancedArena`** | arenas | Random-restart arena assignment that minimizes repeat machine plays. Default 1000 iterations. |
| **`BalancedGreedyArena`** | arenas | Randomized greedy arena assignment. Default 100 iterations. |
| **`BalancedPlayerArenaPairing`** | both | Newest class (contributed July 2025): grouping and arena assignment in one greedy pass. |
| `ArenaSelector` | arenas | Picks one arena for one group: random unplayed arena, else the least-played. |
| `BalancedPlayerOrder` | order | Random-restart assignment of play order (positions 1 to 4) that balances how often each player gets each position. |
| `AdjacentPairing`, `CrossPairing`, `SlaughterPairing` | seeded grouping | Classic deterministic seed-based pairings (1v2, 1v(n/2+1), 1vN). |
| `RoundRobinPairing` | schedule | Single or double round robin schedules. |
| `GroupTieredSwissPairing` | seeded grouping | Pinburgh-style tiered Swiss for 4-player groups, driven by hard-coded tier maps per player count (3 to 6 rounds, 16 to 160 players). |
| `WCSGroups` | seeded grouping | Snake-like seeded groups with extras placed from the bottom or top. |
| `HeadToHeadSwissPairing` | Swiss | Simple head-to-head Swiss within score groups. |
| `HeadToHeadStrictSwissPairing` | Swiss | Head-to-head Swiss solved exactly as a maximum-weight matching (uses `MaxWeightMatching`). |
| `MaxWeightMatching` | solver | PHP port of the Edmonds blossom maximum-weight matching algorithm, O(n³). |
| `SingleEliminationBracket` | brackets | Bracket math, including double-bye maps. |
| `GlickoCalculator` | ratings | Glicko rating updates, with a group-size adjustment for multiplayer games. |
| `GolfHole` | scoring | Score-to-strokes conversion for golf-style formats. |

The focus of this project is the bold classes: the "balanced" grouping and
arena classes. Which classes MPE calls for which tournament formats is not
visible from this repo or from the API (see [mpe-api-data.md](mpe-api-data.md)).

## How MPE settings map to these classes

This mapping is for **group match play**, based on the tournament settings MPE
shows a tournament director (screenshots shared by the project owner on
2026-12-02). A **confident** entry means the setting's description matches
the class one-to-one. A **likely** entry is an inference that needs
confirming.

| MPE setting | Option | Class | Confidence |
| --- | --- | --- | --- |
| Seeding | Random, Manual, IFPA, IFPA (Women's), Match Play Rating (lower bound or rating), Series position | None: this produces the seed order that the seeded classes use. MPR ratings come from MPE's Glicko system (`GlickoCalculator` here). | confident |
| First round pairing | Random | None (shuffle) | confident |
| | Adjacent | `AdjacentPairing` | confident |
| | Slaughter | `SlaughterPairing` | confident |
| Player pairing | Balanced pairing | `BalancedGreedyPairing`. Real events match it and not `BalancedPairing`; see [mpe-replay-findings.md](mpe-replay-findings.md) | confirmed by replay |
| | Balanced pairing across series | The same balanced class, with opponent history from every tournament in a **series** (linked tournaments, for example a weekly league). The MPE author does not recommend it: a player who misses a week comes back with very poor pairings, because their sparse history makes everyone else look like a fresh opponent and vice versa | likely |
| | Swiss pairing | `AdjacentPairing` on current standings (group 1 is ranks 1 to 4, group 2 is ranks 5 to 8, and so on), per the project owner. `HeadToHeadSwissPairing` and `HeadToHeadStrictSwissPairing` fit head-to-head formats | confirmed by owner |
| | Random pairing | None (shuffle) | confident |
| | Tiered swiss | `GroupTieredSwissPairing` (the description, "no attempts are made to match players who have not faced each other", matches the code) | confident |
| Player order | Balanced | `BalancedPlayerOrder` | confident |
| Arena assignment | Balanced | `BalancedArena` (random restarts). Real events match it and not `BalancedGreedyArena`; see [mpe-replay-findings.md](mpe-replay-findings.md) | confirmed by replay |
| | Balanced across series | The same balanced class, with arena history from every tournament in the series | likely |
| | Random, Manual, Arenas not assigned | None | confident |
| | Arena banks (balanced) | Predates label banks. Before the first round the director creates banks by hand; each bank is an ordered list of machines, with as many machines as games per round. Each group then plays one bank per round. Most likely a balanced arena class (amount 1) choosing among bank ids instead of machine ids, with history kept per bank or per machine. Unconfirmed which | likely |
| | Arena banks (manual) | None | confident |
| | Label banks (API value `category_banks`) | **Not in this repo.** A new feature that lives only in MPE's private code. When starting a round, the director picks a label for each game (for example Game 1 OLD, Game 2 MID, Game 3 NEW). Each group gets arenas from that label, balanced, and an arena may go to more than one group in a round. This is the "one game per label" workaround in [goals.md](goals.md). The arena classes here never reuse an arena within a game slot | confirmed by owner |
| Matches each round | 1 to 9 | The `amount` argument of the arena classes (games per group per round) | confident |
| Number of rounds | No set duration, or 1 or more | Needed for the `GroupTieredSwissPairing` maps. Balanced pairing works one round at a time | likely |
| Start next round dialog | Limit arenas to a category | Filters `available_arenas` to one label for that round (option 1 in the IFPA plan) | likely |
| | Combined algorithm (experimental) | `BalancedPlayerArenaPairing`, which users have rejected in practice | confident |

Not offered in group match play: `CrossPairing`, `WCSGroups`,
`RoundRobinPairing`, `SingleEliminationBracket`, and the head-to-head Swiss
classes. These likely back other MPE formats (head-to-head, round robin,
brackets and group brackets).

Two consequences for this project:

- The baseline to beat is "Balanced pairing" followed by "Balanced" arena
  assignment. Replays of real events show these behave like
  `BalancedGreedyPairing` plus `BalancedArena` (not `BalancedGreedyArena`).
- "Label banks" and "Limit arenas to category" are MPE's current tools for the
  IFPA rule. A label-aware algorithm here would give MPE a better option
  for that same job.

## How the balanced classes work

### Shared inputs

All balanced classes take history as plain arrays built by the caller (MPE):

- **Players:** `[id => player]`. The ids are what the history arrays refer to.
- **Opponent history** (`previously_matched` / `opponent_counts`):
  `[player_id => [opponent_id, opponent_id, ...]]`, with an opponent id listed
  once per meeting.
- **3-player history** (`three_player_group_counts`): `[player_id => count]`.
- **Arena history** (`arena_plays` / `arena_counts`):
  `[player_id => [arena_id => times_played]]`.
- **Arenas:** a list of available arena ids. `amount` is how many games
  (arenas) each group plays this round.
- **Skip list** (arena classes): `"group_index,game_index"` strings for slots
  that should not get an arena.

Nothing carries a player rating or an arena label.

### Group sizes

With `group_size = 4`, every grouping class computes the number of 3-player
groups from `player_count % 4` (0 → none, 3 → one, 2 → two, 1 → three), which
is the per-round minimum. Small counts are special-cased: 5 players become a
3 and a 2 in the two pairing classes, 6 is 3+3, and 9 is 3+3+3. With
`group_size = 2` and an odd count, the pairing classes create a 1-player
group (a bye), while `BalancedPlayerArenaPairing` creates a 3-player group.
MPE's head-to-head play gives the odd player a bye (owner), so MPE most
likely never runs the combined class with groups of 2.

### `BalancedPairing` (random restarts)

Each iteration shuffles players into groups with `array_rand`. The cost is:

- for each ordered pair of players in a group: (times they have met)², and
- for each player in a short group who already has a 3-player group:
  (their 3-player count + 12)².

The +12 makes a second 3-player group much more expensive than a repeat
opponent. Players missing from the 3-player history pay nothing, but a player listed with a count of 0 still pays 12² = 144.
It keeps the cheapest of 1000 random groupings. Because the search is blind,
quality drops quickly as the field grows: the chance that a random grouping
avoids all repeats is tiny for large fields late in an event.

### `BalancedGreedyPairing` (randomized greedy)

Each iteration shuffles the players, creates empty groups of the right sizes,
then places players one at a time into whichever open group adds the least
cost (stopping early on a zero-cost group). The group cost is:

- for each unordered pair: (times met)²;
- a "spread" penalty: if a player gets a repeat opponent, add the counts of
  all their *other* past opponents, so players with many repeats already are
  protected first; and
- in short groups, (2 × 3-player count)² per player.

It keeps the best of 100 iterations and returns groups with the 3-player
groups last.

### `BalancedArena` (random restarts)

Each iteration shuffles groups and arenas and gives each group `amount`
random distinct arenas, never using an arena twice in the same game slot.
The cost is the sum over players and assigned arenas of (times played)². It
keeps the best of 1000 iterations. When there are more groups than arenas,
some groups get `null` (they wait for a machine).

### `BalancedGreedyArena` (randomized greedy)

For each game slot (`amount`), it shuffles arenas and groups, then gives each
group the open arena with the lowest cost. A per-group skip list stops a
group from getting the same arena twice. The cost per player is
(times played this arena)², plus a spread penalty (the sum of their other
arena counts) when the arena is a repeat for them. It keeps the best of 100
iterations.

### `BalancedPlayerArenaPairing` (combined greedy)

This class places players one at a time like `BalancedGreedyPairing`. When a
player would complete a group, it also tries up to 10 shuffled greedy arena
assignments for that group and adds the arena cost to the decision. Arenas
are reserved as soon as a group fills. It keeps the best of `iterations`
(default 100) runs.

## Issues found during review

These were reproduced locally with small PHP scripts against `cfa66a9`.
Bugs 1 and 2 and the test issues are fixed in this fork, with regression
tests in `tests/BalancedPlayerArenaPairingTest.php`. A preview of sending
them upstream is in [upstream-preview-combined-fix.md](../archive/upstream-preview-combined-fix.md);
whether to send it is the owner's call.

### Bugs in `BalancedPlayerArenaPairing`

1. **Players are silently dropped at 5, 9, and 13 players** (group size 4).
   A special case caps the number of groups (≤5 players → 1 group,
   ≤9 → 2, ≤13 → 3) without matching the 3-player-group count, so:

   | Players | Groups returned | Players left out |
   | --- | --- | --- |
   | 5 | [3] | 2 |
   | 9 | [3, 3] | 3 |
   | 13 | [3, 3, 3] | 4 |

   The other two grouping classes return [3, 2], [3, 3, 3] and
   [4, 3, 3, 3] for the same counts.
2. **A group can get the same arena more than once** when `amount > 1`.
   Each game slot is chosen independently with no per-group exclusion (unlike
   `BalancedGreedyArena`). In one 16-player, 12-arena, 3-game run, 2 of 4
   groups got a duplicate arena.
3. **With groups of 2, an odd count gets a 3-player group** instead of a
   bye, which differs from the other classes. MPE gives a bye in head-to-head
   play (owner), so it most likely never uses this option of the combined
   class. Left as is; the fix kept this behavior, including the 3-player
   penalty for that group.

### Test issues

- `BalancedPairingArenaIntegrationTest` and `BalancedPairingComparisonTest`
  pass `array_keys($group)` to the arena classes. Groups are lists of player
  values, so the keys are always `0..3`, not player ids. Arena history is
  therefore recorded against positions, not players, and the comparison
  numbers these tests print do not measure what they claim.
- The comparison test asserted that the combined approach is never worse than
  the separate approach. That only held because of the `array_keys` bug.
  With real player ids, the separate approach (`BalancedGreedyPairing` plus
  `BalancedGreedyArena`) usually reaches **zero repeat opponents** for 16
  players over 5 rounds. The combined approach typically gets several repeat
  pairs. It does somewhat better on arena repeats (about 10 to 25 percent fewer
  in five runs), but its total score was 33 to 87 percent worse in 4 of 5
  runs. So the case for the combined class does not hold up yet. The
  assertion has been replaced by a comment, and the benchmark will measure
  this properly.
- The integration test asserted that some opponent repeats must happen.
  They don't have to: a no-repeat schedule exists for 16 players over 5
  rounds, and the greedy classes find it, so that assertion was removed.

### Design limitations relative to the goals

- **No arena labels.** Nothing can balance "old / mid / new" plays, so
  the IFPA machine-grouping rule cannot be enforced today.
- **No skill input.** Opponent variety is measured only by repeat counts. A
  player can face the four strongest players in the field in every round with
  zero cost.
- **Pairing and arenas are mostly decided separately.** The grouping is fixed
  before machines are considered, so a group of players who have all played
  the same few machines can be formed even when a different grouping would
  give everyone fresh machines.
- **Single-round, myopic decisions.** Each round is optimized alone. Nothing
  plans 3-player rotations or category quotas across the event.
- **Search quality.** Random restarts and single-pass greedy have no local
  improvement step (for example swapping two players between groups), so they
  stop at the first decent solution and can miss easy improvements.
- **Inconsistent cost functions.** The three grouping classes weight
  3-player history differently ((c+12)², (2c)², (2c)²) and define the spread
  penalty differently, so switching classes changes behavior in ways that are
  hard to predict.
- **Hard to reproduce.** The greedy classes call PHP's `shuffle()` directly
  instead of `Base::shuffle()`, so tests cannot stub them. Seeding PHP's global
  generator with `mt_srand()` does make runs repeatable, which the benchmark
  harness will rely on.
- **Hard-coded iteration counts** (1000 or 100) regardless of field size, so
  run time and quality both depend on field size in ways nobody has measured.

## Running the tests

```sh
composer install
vendor/bin/phpunit
```

All 85 tests pass at `cfa66a9`. The integration test's own output shows the
group-position bug described above ("Player 0 faced Player 1 20 times"). In
environments where Composer's normal downloads stall,
`composer install --prefer-source` works.
