# Pairing and arena assignment docs

These docs support work on improving how players are grouped and how arenas
(machines) are assigned in match-play pinball tournaments, using the code in
this repository, which is the open-source utility library behind
[Match Play Events](https://matchplay.events/) (MPE).

| Doc | What it covers |
| --- | --- |
| [upstream-proposal.md](upstream-proposal.md) | **Start here for upstream.** The one proposal for the MPE author: what to send first (fix the combined checkbox with one opt-in class), what later, what not at all, and the evidence a reviewer can check. Patches in [upstream/](upstream/). |
| [mpe-access-rules.md](mpe-access-rules.md) | **Read first.** The rules for how this project may and may not touch Match Play Events. |
| [existing-code.md](existing-code.md) | What is in the repo today, how the grouping and arena classes work, and the issues found while reviewing them. |
| [mpe-api-data.md](mpe-api-data.md) | What data the Match Play API provides for replaying real events, and what it shows about MPE's current settings. |
| [mpe-replay-findings.md](mpe-replay-findings.md) | What replaying real MPE events through each class shows about which classes MPE uses. |
| [goals.md](goals.md) | What players and tournament directors want from pairings, turned into measurable targets. |
| [benchmark-plan.md](benchmark-plan.md) | How to measure the behavior (quality) and performance (speed) of the current algorithms. |
| [benchmark-results.md](benchmark-results.md) | First benchmark results: the baseline's gaps, and the `BalancedGreedyArena` quick win. |
| [upstream-preview-greedy-arena.md](upstream-preview-greedy-arena.md) | Evidence for the `BalancedGreedyArena` patch (now part of PR 1 in the proposal). |
| [label-arena-results.md](label-arena-results.md) | Label-aware arena assignment for the IFPA grouping rule: Label banks in lanes, the label planner for single-game rounds, and their benchmark results. |
| [upstream-preview-combined-fix.md](upstream-preview-combined-fix.md) | Held: patching `BalancedPlayerArenaPairing` itself. The proposal replaces the class instead; the live bug evidence is here. |
| [upstream-preview-label-banks.md](upstream-preview-label-banks.md) | Detail for PR 3 in the proposal: Label banks in lanes (`src/LabelBanksArena.php`). |
| [upstream-preview-fair-pairing.md](upstream-preview-fair-pairing.md) | Detail for PR 2 in the proposal: `BalancedGreedyPairingFair`. |
| [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md) | What we know and what we assume about which library files live MPE runs for each setting, with evidence. The proposal depends on it. |
| [mpe-test-events.md](mpe-test-events.md) | Test events the owner can run on MPE to check assumptions 4 and 7 (combined checkbox dropping players; how a waiting group gets its machine). |
| [three-player-groups.md](three-player-groups.md) | `BalancedGreedyPairingFair`: 3-player groups rotate fairly (spread at most 1), with benchmark results. |
| [skill-mix.md](skill-mix.md) | `BalancedGreedyPairingMix`: a fair mix of opponent strengths from this event's standings, with benchmark results. |
| [algorithm-improvement-plan.md](algorithm-improvement-plan.md) | How to design, evaluate, and ship improved algorithms. |
