# Goals for grouping and arena assignment

These are the complaints and requirements we are trying to address, followed
by how each one can be measured. The metric names are used in
[benchmark-plan.md](benchmark-plan.md).

## What players want

### 1. Play a wider variety of machines
Players dislike being sent to the same machine again while other machines in
the bank go unplayed.

- **Target:** no player repeats a machine until they have played every machine
  available to them (when the format allows), and repeats are spread evenly
  across players instead of piling up on a few.
- **Metrics:** `arena_distinct_ratio` (distinct machines ÷ games played, per
  player), `arena_repeat_excess` (repeats beyond the unavoidable minimum),
  `arena_max_plays` (most times any player played one machine).

### 2. Play in 3-player groups only as often as necessary
4-player groups are preferred. When the player count is not divisible by 4,
some 3-player groups are unavoidable. Those 3-player slots should go to
different people each round.

- **Target:** each round uses the minimum number of 3-player groups for its
  player count, and across the event no player gets a second 3-player group
  until everyone has had one (spread is at most 1).
- **Metrics:** `three_player_groups_excess` (3-player groups beyond the
  minimum), `three_player_spread` (max − min 3-player groups per player),
  `three_player_overloaded` (players above the fair share, rounded up).

### 3. Play a wide variety of opponents
Repeat opponents feel unfair and boring, especially early in an event.

- **Target:** no repeated pairs until repeats are mathematically unavoidable;
  after that, repeats are spread evenly and no pair meets far more than others.
- **Metrics:** `opponent_distinct_ratio`, `opponent_repeat_pairs`,
  `opponent_max_meetings`, `first_forced_repeat_round` against the
  theoretical earliest round.

### 4. Play opponents across a range of skill levels
Players want their overall schedule to be fair: a mix of stronger and weaker
opponents, not an "unlucky draw" of all top players (or all beginners).
Today's balanced algorithms ignore skill entirely.

- **Rule: pairings use only information from within this tournament**
  (project owner, 2026-12-02). In later rounds a pairing algorithm may use
  each player's results so far in this tournament (points, positions,
  standings). It must **never** use outside ratings such as the Match Play
  (Glicko) rating or IFPA rank, because those come from other tournaments.
  The one exception sits outside the pairing algorithms: the TD can choose
  how the first round is seeded (IFPA rank, Match Play rating, manual, and so
  on), and that seed order is an input MPE prepares, not something a pairing
  class looks up.
- **Skill input for pairing:** in-tournament results only. Round 1 has none,
  so it is pure variety; from round 2 on, a player's standing so far is the
  skill signal.
- **Skill for measuring:** the benchmark may score schedules against a
  hidden "true skill" (final standings for real events, a generated value for
  synthetic ones). That is evaluation only and is never passed to an
  algorithm.
- **Target:** each player's average opponent skill (strength of schedule)
  is close to the field average, and each player meets opponents from several
  skill bands.
- **Metrics:** `sos_spread` (standard deviation across players of mean
  opponent rating), `sos_worst_gap` (largest gap from the field mean),
  `skill_band_coverage` (share of skill quartiles each player has faced).

> Note: for formats that are meant to group players by strength (Swiss,
> tiered Swiss, brackets), skill *mixing* is not the goal. This goal applies to
> "balanced" formats, where pairing should be fair rather than performance
> based.

## What tournament directors want

### 5. Comply with the IFPA machine-grouping rule
The IFPA rule, as provided by the project owner:

> "Events with direct play qualifying that choose to not split machines into
> groupings during qualifying will not be allowed to split them into
> groupings for finals either (typically groupings are split per era). In
> qualifying, all players must play from the same grouping of games each
> round if groupings exist."

**What it means in practice** (clarified by the project owner): over the whole
tournament, every player must play the same number of games from each
grouping as every other player. It does **not** matter whether players play
those games in the same round, or in the same order.

**How MPE models it:** groupings are **arena labels**. An event that uses
groupings typically has 2 to 4 labels (for example "old", "mid", "new"), and
each label covers several machines. Every player should end up with the same
mix of machines by label.

**The hard part is machine throughput, not the assignment itself.** If a
round uses only one label, the machines in the other labels sit idle while
groups wait for machines in the active label. The common workaround is to
play *n* games per round, where *n* is the number of labels, one game per
label, and let groups start on different machines so they share machines
within the round. That workaround costs opponent variety. For example, an
event with 24 games and 3 labels runs as 8 rounds of 3 games (8 pairings)
instead of 24 rounds of 1 game (24 pairings), so each player meets far fewer
different opponents. It is also messy to run.

- **Input:** `arena_labels` (`[arena_id => label]`) and the number of machines per
  label.
- **Targets:**
  - *Compliance (hard):* by the end of qualifying, every player has the same
    count per label as every other player. Rounds can mix labels freely.
  - *Robustness:* if an event ends early or players leave, label counts
    should already be as even as possible, so plans keep every player
    within 1 of the others per label throughout.
  - *Opponent variety under compliance:* get as many distinct pairings as
    possible out of the event's games, rather than the n-times-fewer
    pairings of the workaround.
  - *Throughput:* keep machines in every label busy, with little waiting.
  - *Machine variety within each label:* the goal 1 rules, applied per label.
- **Metrics:** `category_violations` (players whose final label counts differ from the field),
  `category_max_deviation`, `pairings_per_game` (distinct pairings ÷ games each
  player plays; 1.0 means a fresh grouping every game), `machine_idle_share`
  (simulated share of machine-time idle), and `round_duration` (simulated time
  to finish a round, given machine counts and game lengths).
- **Event sizing:** the total games per player should be a multiple of the
  number of labels, or exact equality is impossible. The planner should warn
  the director when it isn't.

## Constraints that apply to every algorithm

- **Validity (hard):** every present player is placed exactly once; group sizes
  are valid (4s and 3s for group play, 2s for head-to-head); no arena is used by
  two groups in the same game slot; no group plays the same arena twice in a
  round.
- **Speed (hard requirement):** a new algorithm must be **as fast as or faster
  than the current default algorithm**. That applies to large tournaments and
  to many small tournaments running at the same time. Quality improvements
  must fit inside the current algorithm's time and CPU cost; they cannot
  trade speed for quality.
- **Compatibility:** new algorithms should keep the current input and output
  shapes (or add new classes next to the old ones) so MPE can adopt them
  without a rewrite.
- **Priority order when goals conflict (proposal):** validity, then the IFPA
  grouping rule, then 3-player fairness, then opponent repeats, then machine
  variety, then skill balance. Each weight should be configurable.
