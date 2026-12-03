# Plan: benchmarking the current algorithms

The goal is a repeatable harness that answers two questions for any grouping
or arena algorithm:

1. **Behavior:** how well does it meet the goals in [goals.md](goals.md) over a
   whole simulated event?
2. **Performance:** how long does it take, and how does that grow with field
   size, games per round, and iteration count?

The same harness will later score the new algorithms, so the current classes
become the baseline to beat.

## 1. Harness design

Add a `bench/` directory (PHP, no new runtime dependencies):

```
bench/
  run.php              # CLI entry: run scenarios × algorithms × seeds
  Scenario.php         # loads/generates a scenario
  Simulator.php        # plays an event round by round, feeding history back
  adapters/            # one adapter per algorithm, all with the same interface
  Metrics.php          # computes every metric in goals.md from a finished event
  scenarios/*.json     # synthetic and anonymized real scenarios
  results/             # CSV/JSON output (git-ignored, except checked-in baselines)
```

**Adapter interface.** Each adapter takes the current state (present players,
history, available arenas with labels, games per round) and returns groups
with arenas. Adapters wrap the current classes:

| Adapter | Classes |
| --- | --- |
| `random` | Pure random grouping and arenas (floor for comparison) |
| `balanced_random` | `BalancedPairing` + `BalancedArena` |
| `balanced_greedy` | `BalancedGreedyPairing` + `BalancedGreedyArena` |
| `combined` | `BalancedPlayerArenaPairing` |
| `greedy_pairing_random_arena` and other mixes | for isolating which half matters |

**Simulator.** For each round: call the adapter, validate the result (hard
constraints in goals.md; a failure is recorded, not hidden), then update
opponent, 3-player, and arena history exactly the way MPE would. Game results
are not needed for balanced formats. For Swiss-style formats, results can be
drawn from each player's hidden skill with a simple win-probability model.

**Reproducibility.** Each run sets `mt_srand($seed)`; PHP's `shuffle()` and
`array_rand()` use that generator, so runs are repeatable without changing the
library. Every configuration runs over many seeds (for example 30) and
reports the mean, p95, and worst case, because the algorithms are randomized
and averages hide bad draws, which is what players complain about.

## 2. Scenarios

### Synthetic (default, safe to commit)

A generator with these parameters:

- **Players:** 6 to 256, including the awkward counts (5, 6, 7, 9, 10, 11, 13,
  14, 15, and 4k+1 to 4k+3 at larger sizes).
- **Rounds:** 3 to 20. **Games per round** (`amount`): 1 to 5.
- **Arenas:** count relative to groups (scarce: fewer arenas than groups;
  tight: about equal; plentiful: 2 to 3 times as many), with arena labels
  (for example old, mid, and new in even or uneven splits).
- **Arena labels:** 2 to 4 labels (the typical range), with machine counts per
  label that are both even and uneven (for example 10 new, 6 mid, 4 old), so
  the "idle machines" problem in [goals.md](goals.md) shows up.
- **Hidden skill:** normal or skewed distributions, used only to score skill
  mixing and to simulate game results. Algorithms never see it; they may use
  only results so far in the simulated tournament.
- **Churn:** late arrivals, withdrawals, and arenas going out of service
  mid-event. These are common in real events and are where myopic
  algorithms do worst.

### Real (anonymized, owner-generated)

Per [mpe-access-rules.md](mpe-access-rules.md), real data is fetched only by a
local exporter script the project owner runs with their own API key. The
exporter writes a scenario JSON with players (opaque ids; ratings only for scoring, never as algorithm input),
arenas (ids and labels), and per-round attendance. Real pairings, if
exported, give a "what MPE actually did" baseline to compare against.
Only anonymized files get committed.

Fields the exporter needs (names as seen by the owner's companion client; see
[mpe-api-data.md](mpe-api-data.md)): tournament `type`, `gamesPerRound`, and
`arenaAssignment`; players with `tournamentPlayer.seed`, `status`, `labels`, and
`claimedBy` (used to look up ratings); arenas with their tournament status and
labels; rounds; and games with `roundId`, `arenaId`, `playerIds`, and
`resultPositions`.

A starter set: a weekly league night (about 16 to 30 players, 4 to 6 rounds),
a large qualifying event (100+ players), and a small event with an odd count.

## 3. Metrics

Computed per player and aggregated over the event (mean, worst player, and
spread across players):

| Goal | Metrics |
| --- | --- |
| Machine variety | `arena_distinct_ratio`, `arena_repeat_excess` (repeats beyond the unavoidable minimum given the player's games and available arenas), `arena_max_plays`, unplayed-arena coverage |
| 3-player groups | `three_player_groups_excess` vs the per-round minimum, `three_player_spread`, `three_player_overloaded` |
| Opponent variety | `opponent_distinct_ratio`, `opponent_repeat_pairs`, `opponent_max_meetings`, `first_forced_repeat_round` vs the theoretical bound |
| Skill variety | `sos_spread`, `sos_worst_gap`, `skill_band_coverage` |
| IFPA grouping rule | `category_violations`, `category_max_deviation`, `pairings_per_game`, `machine_idle_share`, `round_duration` (needs simulated game lengths per machine) |
| Validity | dropped or duplicated players, invalid group sizes, arena double-booking, duplicate arena in a group (any nonzero value is a failure) |

Where possible, compare against a **lower bound** so we know how much room is
left. For example, opponent repeats are zero until total pairs exceed what a
round-robin-like design allows, and 3-player spread can always be ≤1. For
small scenarios, an exact solver (see the
[algorithm-improvement-plan.md](algorithm-improvement-plan.md) oracle) gives
the true optimum for a single round.

## 4. Performance measurements

**The bar:** a new algorithm must be **as fast as or faster than the current
default algorithm**. That applies to large tournaments and to the load of
many small tournaments running at the same time on one server. Quality gains
do not justify a slowdown. So every performance report compares against the
current default on the same machine. Replaying real events showed the
default is `BalancedGreedyPairing` plus `BalancedArena`
([mpe-replay-findings.md](mpe-replay-findings.md)), so that is the `baseline`
configuration. First results: [benchmark-results.md](benchmark-results.md).

- Wall time per round (`hrtime`), median and p95 across seeds, and peak memory
  (`memory_get_peak_usage`).
- **Scaling sweeps:** players (8 to 256, or higher if MPE has larger events),
  games per round (1 to 5), arenas, and rounds played (history size grows, and
  cost functions scan history).
- **Iteration sweeps:** quality vs time curves for iterations = 10, 100, 1000,
  and 5000, to see whether the hard-coded defaults are under- or
  over-spending.
- **Early-exit effect:** `RandomOptimizer` stops on cost 0, so early rounds are
  fast and late rounds are slow. Report time per round number, not just
  totals.
- **Concurrent small events:** run a batch of many small scenarios (for
  example 200 leagues of 12 to 24 players) back to back and in parallel
  processes, and report total CPU time and throughput (rounds per second).
  This catches per-call overhead (setup, allocation, history scans) that a
  single large event hides.
- **CPU, not just wall time:** report `getrusage` CPU time as well, because
  MPE pays for CPU across all tenants.
- Run on a fixed PHP version (8.3) and record CPU and model in the results
  header. Treat results from different machines as non-comparable.

## 5. Output and reporting

- `bench/run.php` writes one CSV row per (scenario, algorithm, seed) and a
  summary JSON.
- A small report script renders a markdown table per scenario (algorithms ×
  key metrics) and, optionally, charts of quality vs time.
- Check in a `bench/baselines/` snapshot of the current algorithms so every
  future change shows a before and after.
- Optional: a CI job that runs a fast subset (a few scenarios, 5 seeds) and
  fails on validity errors or on large regressions.

## 6. Steps

1. Fix the validity bugs in `BalancedPlayerArenaPairing` and the test
   `array_keys` mix-up, or at least make the harness detect them
   (see [existing-code.md](existing-code.md)).
2. Build the simulator, metrics, and adapters for the current classes, using
   synthetic scenarios only.
3. Produce the first baseline report: quality and time by field size, games
   per round, and arena scarcity.
4. Write the local MPE exporter for the owner to run, then add anonymized
   real scenarios.
5. Add the lower bounds and the exact-solver oracle for small cases.
6. Freeze the baseline; all new algorithms are judged against it.
