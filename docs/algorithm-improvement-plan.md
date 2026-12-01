# Plan: devising improved algorithms

This plan builds on [goals.md](goals.md) (what "better" means) and
[benchmark-plan.md](benchmark-plan.md) (how we prove it). Every candidate is
scored on the same scenarios and seeds as the current classes, and nothing
ships unless it beats the baseline on quality while staying inside the time
budget.

## Phase 0: fix what is broken

Small, uncontroversial fixes, each with a regression test. These are good
candidates for upstream PRs on their own.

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
  double-booking or in-group repeats) and, when configured, IFPA category
  quotas.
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
- **Category quotas:** given rounds and games per round, compute each
  player's target label counts for the event up front, then in each round
  constrain arenas so that every player stays on track to meet the target.
- **Known schedules:** for fixed formats (known player count and rounds),
  look at precomputed near-optimal designs (social golfer and resolvable
  block-design style schedules) as starting points that guarantee no repeat
  opponents for as many rounds as mathematically possible. Fall back to
  per-round optimization when players arrive or leave.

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
- Tune weights and iteration or time limits per preset. Prefer a **time
  budget** (for example "improve for up to 300 ms") over fixed iteration
  counts, so quality scales with available time instead of field size.
- Pick a default per format (group vs head-to-head; with or without
  categories) and document the trade-offs, including where it is worse than
  the baseline, if anywhere.

## Phase 4: deliver to MPE

- Add new classes next to the old ones; do not change existing classes'
  behavior beyond the Phase 0 bug fixes, so MPE can switch format by format.
- Keep the existing input and output shapes; new inputs (ratings, labels,
  time budget) are optional.
- Open focused PRs upstream to `haugstrup/tournamentutils`: bug fixes first,
  then the benchmark harness, then each new algorithm with its benchmark
  report in the PR description.
- Testing on real events happens only through MPE's own deployment or the
  owner's local tooling, following [mpe-access-rules.md](mpe-access-rules.md).

## Open questions for the project owner

1. The exact IFPA category rule text: per round or per event, which formats,
   and how it treats game counts not divisible by the number of labels.
2. Which classes MPE uses today for which formats, and whether arena labels
   and player ratings are already available on MPE's side.
3. The time budget MPE can afford per round, and the largest field sizes that
   matter.
4. Whether upstream (the MPE author) is open to these changes, and in what
   shape (bug-fix PRs first is the suggested starting point).
