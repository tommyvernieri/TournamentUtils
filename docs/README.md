# Pairing and arena assignment docs

These docs support work on improving how players are grouped and how arenas
(machines) are assigned in match-play pinball tournaments, using the code in
this repository, which is the open-source utility library behind
[Match Play Events](https://matchplay.events/) (MPE).

Proposals 1 and 2 each have a pull request on the upstream repository.
Each proposal page covers what adopting it would involve, what players and
directors would notice, how it was tested, and what couldn't be checked
from outside MPE.

## Current proposals

Read these in order. Each can be taken or declined on its own.

| Proposal | What it is |
| --- | --- |
| [upstream-proposal.md](upstream-proposal.md) | **Proposal 1, start here.** One pull request that adds two classes and changes no existing file: `BalancedGreedyArenaFair` (fewer repeat machine plays, faster rounds, optional Label banks input) and `BalancedGreedyPairingFair` (fairer 3-player groups, optional standings for skill mix). Both use MPE's existing method signatures and need no new settings. |
| [upstream-proposal-label-planner.md](upstream-proposal-label-planner.md) | **Proposal 2.** `LabelPlanner`: a faster, more flexible way to balance machine groupings, including in single-game rounds. Needs a planning step in MPE's round generation. Explains how it relates to proposal 1. |
| [upstream-proposal-combined-fix.md](upstream-proposal-combined-fix.md) | **Small bug fix.** The "Combined algorithm (experimental)" checkbox leaves players without a game in some field sizes (3 of 9 players in a live test event) and gives a group the same machine for every game of a round. Not needed if MPE takes proposal 1's checkbox alternative. Also fixes `HeadToHeadStrictSwissPairing` pairing two players a third time when it can be avoided, which makes an existing upstream test fail about 1 run in 230. |

Patches, diffs and the proposal benchmark are in [upstream/](upstream/).

## Background

Research and evidence the proposals build on, in [background/](background/):

| Doc | What it covers |
| --- | --- |
| [mpe-access-rules.md](background/mpe-access-rules.md) | The rules for how this project may and may not touch Match Play Events. |
| [upstream-mpe-assumptions.md](background/upstream-mpe-assumptions.md) | What we know and what we assume about which library files live MPE runs for each setting, with evidence. All three proposals depend on it. |
| [mpe-test-events.md](background/mpe-test-events.md) | Test events run on MPE to check assumptions, including the checkbox bug (287112, 287116). |
| [goals.md](background/goals.md) | What players and tournament directors want from pairings, turned into measurable targets. |
| [existing-code.md](background/existing-code.md) | What is in the repo today, how the grouping and arena classes work, and the issues found while reviewing them. |
| [mpe-api-data.md](background/mpe-api-data.md) | What data the Match Play API provides for replaying real events, and what it shows about MPE's current settings. |
| [mpe-replay-findings.md](background/mpe-replay-findings.md) | What replaying real MPE events through each class shows about which classes MPE uses. |
| [benchmark-plan.md](background/benchmark-plan.md) | How to measure the behavior (quality) and performance (speed) of the algorithms. |
| [benchmark-results.md](background/benchmark-results.md) | First benchmark results: the baseline's gaps, and the `BalancedGreedyArena` speed and quality gain. |
| [three-player-groups.md](background/three-player-groups.md) | Fair 3-player groups (spread at most 1), with benchmark results. |
| [skill-mix.md](background/skill-mix.md) | Skill mix from this event's standings, with benchmark results. |
| [label-arena-results.md](background/label-arena-results.md) | Label-aware arena assignment: Label banks in lanes, the label planner, and their benchmark results. |
| [algorithm-improvement-plan.md](background/algorithm-improvement-plan.md) | How to design, evaluate, and ship improved algorithms. |

## Archive

Older per-piece previews, now folded into the proposals above, are in
[archive/](archive/). They keep extra detail and evidence, and the
proposals link to them where it helps.
