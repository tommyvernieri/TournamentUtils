# Benchmarks

Plain PHP 8.3, no dependencies. Run from the repository root.

| Command | What it does |
| --- | --- |
| `php bench/run.php --suite=quality [--seeds=10] [--only=mpe-] [--md=out.md] [--csv=out.csv]` | Simulates every scenario (9 MPE fixtures + 12 synthetic) with each configuration and reports quality metrics and time. About 15 minutes with 10 seeds. |
| `php bench/run.php --suite=scaling` | Time per round by field size (8 to 256), games per round (1, 3) and machine supply. |
| `php bench/run.php --suite=leagues` | 200 small league nights back to back; CPU time and rounds per CPU second. |
| `php bench/run.php --suite=all` | All three. |
| `php bench/run.php --suite=labels` | IFPA label rule: each Label banks event (3 real, 7 synthetic) as Label banks and as single-game rounds, with the label-aware configurations ([docs/background/label-arena-results.md](../docs/background/label-arena-results.md)). |
| `php bench/run.php --suite=planner` | The two upstream proposals alone and together in single-game rounds with groupings: today's classes, the first proposal, the label planner with today's classes, and the planner with the first proposal's classes ([docs/upstream-proposal-label-planner.md](../docs/upstream-proposal-label-planner.md), [baseline](baselines/2026-12-03-label-planner.md)). |
| `php bench/run.php --suite=labelspeed` | Time per round of the label-aware paths against the baseline, and 150 small labelled events back to back. |
| `php bench/check-labels.php [cases]` | Random-event checks for `LabelPlanner` and `LabelBanksArena` (valid buckets, equal final label counts, no shared machine in a slot unless a label is too small). |
| `php bench/label-banks-queue.php <fixture>` | Replays a real Label banks event through a queue model (machines shared within a slot make groups wait) and runs the label prototypes on the same field. |
| `php bench/check-fast-arena.php` | Checks that the speed-patched greedy arena class makes exactly the same choices as `src/BalancedGreedyArena.php`. |
| `php bench/check-fair-pairing.php` | Checks `src/BalancedGreedyPairingFair.php`: same cost as the parent, same groups when the new rule can't apply, and a 3-player spread of at most 1 over random events. |
| `php bench/check-proposal.php [--cases=2000]` | Checks the two classes in the upstream proposal (`src/BalancedGreedyPairingFair.php`, `src/BalancedGreedyArenaFair.php`): same choices as the reviewed arena patch and `LabelBanksArena`, and invariants on random events with labels, notes and standings. |
| `php bench/replay.php fixtures/mpe/tournament-<id>.json` | Replays a real event and compares MPE's actual choices with each class ([docs/background/mpe-replay-findings.md](../docs/background/mpe-replay-findings.md)). |

`--configs=baseline,greedy_arena,greedy_arena_fast,greedy_arena_spread,fair3,legacy,random` (label configurations: `label_banks_lanes`, `label_banks_staggered`, `label_rounds_arena`, `label_rounds_planned`, `label_rounds_mixed`) picks the
configurations (defined in `lib/Simulator.php`). `baseline` is MPE's current
"Balanced" setup: `BalancedGreedyPairing` + `BalancedArena`. `fair3` is
`BalancedGreedyPairingFair` + `BalancedArena` ([docs/background/three-player-groups.md](../docs/background/three-player-groups.md));
`fair3_rate` passes rounds played explicitly (same results as `fair3`, which infers them), `fair3_gap2` uses the relaxed rule.
`proposed` is the upstream proposal (`BalancedGreedyPairingFair` + `BalancedGreedyArenaFair`, with labels in Label banks events) and `proposed_mix` adds standings ([docs/upstream/benchmark.md](../docs/upstream/benchmark.md)). `mix` is `BalancedGreedyPairingFair` with standings ([docs/background/skill-mix.md](../docs/background/skill-mix.md)), which also gets
the simulated standings. The simulator plays every game (hidden skill plus noise, 7/5/3/1
points); pairing classes see only points per round played, never the hidden skill.

Files:

- `lib/Scenario.php`: scenarios from fixtures (real attendance, machines,
  games per round, Label banks slot order, standings as skill) and synthetic
  ones (field size, rounds, machines with labels, churn).
- `lib/Simulator.php`: plays an event round by round, feeding history back
  the way MPE does. Pairing and arena steps get separate random streams, so
  configurations with the same pairing class get identical groups.
- `lib/Metrics.php`: the metrics from [docs/background/goals.md](../docs/background/goals.md),
  plus validity checks (any nonzero "Invalid" is a bug).
- `lib/BalancedGreedyArenaFast.php`: the speed-only variant of
  `BalancedGreedyArena` (same choices).
- `lib/BalancedGreedyArenaSpread.php`: speed variant plus a tie-breaker
  toward the least-played machine (the proposed upstream behavior).
- `../src/LabelPlanner.php` (moved to `src/` for the second upstream proposal): plans each player's label for a single-game round (the IFPA rule); pairing then runs once per label. `lib/LabelArenas.php` has `Labels`, which treats every machine's first label as its grouping, as the bench scenarios do.
- `lib/LabelArenas.php`: `LabelBalancedArena` (arena-only label choice, for comparison). Label banks in lanes (default) and staggered mode live in `src/LabelBanksArena.php`; the simulator runs both with the least-used tie-breaker class.
- `baselines/`: checked-in results. Results from different machines are not
  comparable; rerun the baseline on the same machine before comparing.

Write ad-hoc output to `bench/results/` (git-ignored).
