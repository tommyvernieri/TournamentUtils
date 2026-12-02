# Pairing and arena assignment docs

These docs support work on improving how players are grouped and how arenas
(machines) are assigned in match-play pinball tournaments, using the code in
this repository, which is the open-source utility library behind
[Match Play Events](https://matchplay.events/) (MPE).

| Doc | What it covers |
| --- | --- |
| [mpe-access-rules.md](mpe-access-rules.md) | **Read first.** The rules for how this project may and may not touch Match Play Events. |
| [existing-code.md](existing-code.md) | What is in the repo today, how the grouping and arena classes work, and the issues found while reviewing them. |
| [mpe-api-data.md](mpe-api-data.md) | What data the Match Play API provides for replaying real events, and what it shows about MPE's current settings. |
| [mpe-replay-findings.md](mpe-replay-findings.md) | What replaying real MPE events through each class shows about which classes MPE uses. |
| [goals.md](goals.md) | What players and tournament directors want from pairings, turned into measurable targets. |
| [benchmark-plan.md](benchmark-plan.md) | How to measure the behavior (quality) and performance (speed) of the current algorithms. |
| [benchmark-results.md](benchmark-results.md) | First benchmark results: the baseline's gaps, and the `BalancedGreedyArena` quick win. |
| [upstream-preview-greedy-arena.md](upstream-preview-greedy-arena.md) | Preview (not sent) of the proposed arena change for the MPE author. |
| [label-arena-results.md](label-arena-results.md) | Label-aware arena assignment for the IFPA grouping rule: staggered Label banks, the label planner for single-game rounds, and their benchmark results. |
| [upstream-preview-combined-fix.md](upstream-preview-combined-fix.md) | Preview (not sent) of sending the `BalancedPlayerArenaPairing` bug fix upstream. |
| [upstream-preview-label-banks.md](upstream-preview-label-banks.md) | Preview (not sent) of adding staggered Label banks (`src/LabelBanksArena.php`) upstream. |
| [upstream-preview-fair-pairing.md](upstream-preview-fair-pairing.md) | Preview (not sent) of proposing `BalancedGreedyPairingFair` as what "Balanced pairing" calls. |
| [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md) | What we know and what we assume about which library files live MPE runs for each setting, with evidence. Both previews depend on it. |
| [mpe-test-events.md](mpe-test-events.md) | Test events the owner can run on MPE to check assumptions 4 and 7 (combined checkbox dropping players; how a waiting group gets its machine). |
| [three-player-groups.md](three-player-groups.md) | `BalancedGreedyPairingFair`: 3-player groups rotate fairly (spread at most 1), with benchmark results. |
| [skill-mix.md](skill-mix.md) | `BalancedGreedyPairingMix`: a fair mix of opponent strengths from this event's standings, with benchmark results. |
| [algorithm-improvement-plan.md](algorithm-improvement-plan.md) | How to design, evaluate, and ship improved algorithms. |
