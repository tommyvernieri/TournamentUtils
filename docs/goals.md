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

- **Skill input:** a rating per player (for example MPE/Glicko rating, IFPA
  rank, or seed). The repo already includes `GlickoCalculator`.
- **Target:** each player's average opponent rating (strength of schedule)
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

### 5. Comply with IFPA machine-category rules
New IFPA rules require that players play the same number of machines from each
category or label, for example "old", "mid", and "new" era games. Today
arenas have no category information at all.

- **Input:** a label per arena (one label per arena to start; supporting
  several label sets later is a stretch goal).
- **Target:** every player's count per label matches the required quota, as a
  hard constraint. Where quotas cannot be met exactly (for example a round with
  fewer games than labels), counts never differ by more than 1, and they come
  out even by the end of the event.
- **Metrics:** `category_violations` (players whose label counts break the
  rule), `category_max_deviation`.
- **Open question:** we need the exact IFPA rule text (which formats it
  applies to, whether it is per round or per event, and how it handles odd
  game counts) before treating any reading as final.

## Constraints that apply to every algorithm

- **Validity (hard):** every present player is placed exactly once; group sizes
  are valid (4s and 3s for group play, 2s for head-to-head); no arena is used by
  two groups in the same game slot; no group plays the same arena twice in a
  round.
- **Speed:** a round has to be generated while players wait. A working budget
  is under 1 second for 200 players on typical server hardware; to be confirmed.
- **Compatibility:** new algorithms should keep the current input and output
  shapes (or add new classes next to the old ones) so MPE can adopt them
  without a rewrite.
- **Priority order when goals conflict (proposal):** validity, then IFPA
  categories, then 3-player fairness, then opponent repeats, then machine
  variety, then skill balance. Each weight should be configurable.
