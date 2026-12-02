# Plan: devising improved algorithms

This plan builds on [goals.md](goals.md) (what "better" means) and
[benchmark-plan.md](benchmark-plan.md) (how we prove it). Every candidate is
scored on the same scenarios and seeds as the current classes, and nothing
ships unless it beats the baseline on quality **and is as fast as or faster
than the current default algorithm**, both for large tournaments and for many
small tournaments running at once. Speed is a hard requirement, not a
trade-off.

## Phase 0: fix what is broken

Small, uncontroversial fixes, each with a regression test. These live in
this fork. They are not expected to go upstream (see Phase 4).

- `BalancedPlayerArenaPairing`: compute group sizes the same way as
  `BalancedGreedyPairing` so no player is dropped at 5, 9, or 13 players.
- `BalancedPlayerArenaPairing`: never give a group the same arena twice in one
  round.
- Tests: pass real player ids to the arena classes in the integration and
  comparison tests, and seed or loosen the comparison assertion.
- Route all randomness through `Base` (or accept an injected seed) so tests
  can control it.

## Phase 1: one shared, configurable objective

Define a single cost model that every new algorithm uses, so the algorithms
differ only in how they search:

- **Hard constraints:** validity (everyone placed once, legal sizes, no arena
  double-booking or in-group repeats) and, when configured, the IFPA
  machine-grouping rule (the same label mix for every player).
- **Soft terms, each with a weight:**
  - 3-player fairness: a penalty that rises steeply with a player's 3-player
    count relative to the field's minimum, so the rotation is strictly fair;
  - repeat opponents: (meetings)² plus a spread term, as today;
  - machine repeats: (plays)² plus a spread term, as today, plus a bonus for
    arenas the player has never played;
  - category balance: how far each player's per-label counts are from target
    (used when quotas are soft, and as a tie-breaker when hard);
  - skill mixing: how far each player's running strength of schedule is from
    the field mean, and whether they have faced each skill band.
- **Normalization:** scale the terms so that weights mean the same thing at 16
  and 200 players.
- **Priority presets:** "balanced" (the default proposed in goals.md),
  "IFPA strict", and "legacy" (reproduces current behavior as closely as
  possible, for comparison).

Inputs gain two optional fields, both backward compatible: `player_ratings`
(`[player_id => rating]`) and `arena_labels` (`[arena_id => label]`).

## Phase 2: candidate algorithms

Try these roughly in order of effort. Each is a separate class implementing the
same interface, so the benchmark can compare them directly.

### A. Greedy plus local search (first choice)
Start from the current greedy solution, then repeatedly try improving moves
until time or iterations run out:
- swap two players between groups (keeping sizes legal),
- move the 3-player slot to a different group,
- swap arenas between two groups, or swap a group's arena for an unused one.

Accept only improvements (hill climbing) or occasionally worse moves
(simulated annealing or tabu search). Moves are cheap to score
incrementally, so this should scale to hundreds of players within the budget
and fix the "near miss" solutions that greedy and random restarts leave
behind.

### B. Exact arena assignment
For a fixed grouping and one game per group, choosing arenas is a classic
**assignment problem** (groups × arenas, cost = the group's play history on
that arena). The Hungarian algorithm or min-cost flow solves it optimally in
polynomial time. Multiple games per round become a sequence of assignments or
a single min-cost flow with "at most once per group" constraints. Category
quotas become per-group label capacities in the same flow. This replaces
randomized arena search with a guaranteed optimum for that step.

### C. Joint grouping and arenas
Alternate between (A) improving the grouping given arenas and (B) solving
arenas exactly given the grouping, until neither improves. This captures the
benefit `BalancedPlayerArenaPairing` was aiming for without its single-pass
limitations.

### D. Event-level planning
Some goals are about the whole event, not one round:
- **3-player rotation:** keep a fair queue of who is "due" for a 3-player
  slot, and treat it as a hard constraint per round (spread ≤ 1), which is
  always achievable.
- **Label quotas:** given rounds and games per round, compute each
  player's target label counts for the event up front, then in each round
  constrain arenas so that every player stays on track to meet the target.
- **Known schedules:** for fixed formats (known player count and rounds),
  look at precomputed near-optimal designs (social golfer and resolvable
  block-design style schedules) as starting points that guarantee no repeat
  opponents for as many rounds as mathematically possible. Fall back to
  per-round optimization when players arrive or leave.

### D2. Label-aware round structure (the IFPA throughput problem)
[goals.md](goals.md#5-comply-with-the-ifpa-machine-grouping-rule) describes the
problem: running one label per round leaves other machines idle, while the
usual workaround (one game per label each round) cuts the number of
pairings by a factor of the number of labels. Ideas to evaluate, in the
simulator with real machine counts per label and realistic game lengths:
- **Label rotation with one game per round:** round *r* uses label *r* mod
  *n*. It complies and gives a fresh pairing every game. Throughput is
  limited by the label with the fewest machines, which the simulator
  measures. It works when labels have similar machine counts.
- **Several games per round, re-paired between games:** keep the workaround's
  "one game per label per round" shape but treat each game slot as its own
  pairing problem. This only helps if the rule and MPE's round model allow
  it; it is an open question in goals.md.
- **Group count matched to machines:** choose `gamesPerRound` and the label
  order per group so that groups needing a label never outnumber that
  label's machines, which minimizes waiting under the workaround.
- **Report the trade-off:** for each event shape (players, machines per
  label, games), report `pairings_per_game`, `machine_idle_share`, and
  `round_duration` for each structure, so a tournament director can pick the
  structure that suits their room.

Some of this is tournament *configuration* rather than an algorithm inside
`TournamentUtils`. The output may be a recommendation table or a small helper
class, not only a new pairing class.

### E. Skill mixing
Two approaches to compare:
- **Cost-based:** the skill-mixing term in the shared objective, which steers
  players whose schedule has been too hard or too easy toward the opposite.
- **Stratified seeding:** split the field into skill bands and build groups
  with one player per band (as `WCSGroups` and `GroupTieredSwissPairing` do
  for seeded formats), then let local search remove repeats. Rotate which
  bands share a group across rounds.

### F. Exact oracle (benchmark only)
A mixed-integer or constraint-programming model of a single round, for
example with Google OR-Tools CP-SAT in a separate Python tool under `bench/`.
It is too slow and heavy for production PHP, but it gives the true optimum on
small and medium scenarios, so we can report each heuristic's
**optimality gap** rather than only "better than before".

## Phase 3: evaluate and tune

- Run every candidate through the benchmark: all scenarios, 30+ seeds,
  reporting the mean and worst case for each metric, plus time.
- Tune weights and iteration or time limits per preset, under a hard cap of
  the current default's CPU time for the same scenario. Prefer a
  **deterministic work budget** (for example a cap on local-search moves
  scaled to the field size) over wall-clock limits. Wall-clock limits
  behave unpredictably when many small tournaments share a server.
- Where possible, find speedups that pay for quality improvements. Examples:
  build opponent-count lookups once per round instead of calling
  `array_count_values` and `in_array` inside the inner loops, score moves
  incrementally, and replace blind restarts with a few targeted
  improvement passes.
- Pick a default per format (group vs head-to-head; with or without
  categories) and document the trade-offs, including where it is worse than
  the baseline, if anywhere.

## Phase 4: deliver upstream only after owner review

The project owner keeps full control over what leaves this fork.

- **Nothing is proposed upstream without the owner's review.** No PR, issue,
  or comment goes to `haugstrup/tournamentutils` until the owner has reviewed
  a preview of the exact change (branch, diff, and PR description) in this
  fork and approved it.
- **Keep upstream changes minimal:** probably just one or two new algorithm
  classes. Bug fixes to existing classes (Phase 0) and the benchmark harness
  stay in this fork unless the owner decides otherwise.
- **Add new classes next to the old ones**, with the existing input and
  output shapes. New inputs (ratings, labels, work budget) are optional, so
  MPE can adopt a class one format at a time without other changes.
- **Each upstream preview includes its benchmark report**: quality against
  the current classes, plus speed and CPU against the current default for
  both large events and many small concurrent events.
- Testing on real events happens only through the owner's own tooling,
  following [mpe-access-rules.md](mpe-access-rules.md).

## Answered questions (2026-12-02)

- **IFPA rule text:** recorded in [goals.md](goals.md#5-comply-with-the-ifpa-machine-grouping-rule).
  MPE models groupings as arena labels, typically 2 to 4 per event.
- **Data on MPE's side:** player ratings, player labels, and arena labels all
  exist. See [mpe-api-data.md](mpe-api-data.md).
- **Time budget:** as fast as or faster than the current default, for large
  events and for many concurrent small events.
- **Upstream:** owner-reviewed previews only, kept minimal (see Phase 4).

## Open questions for the project owner

1. Which `TournamentUtils` classes MPE runs for which formats. The API shows
   only the `arenaAssignment` setting (`balanced` or `manual`). Until this is
   known, the benchmark treats `BalancedGreedyPairing` plus
   `BalancedGreedyArena` as the default.
2. The two IFPA interpretation questions in
   [goals.md](goals.md#5-comply-with-the-ifpa-machine-grouping-rule).
3. The largest field sizes that matter, so the scaling sweeps stop at the
   right size.
