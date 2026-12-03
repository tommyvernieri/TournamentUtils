# Preview: switching "Balanced" arena assignment to the greedy class (not sent)

> **Folded into [upstream-proposal.md](../upstream-proposal.md).** The patch
> below now ships as the new class `BalancedGreedyArenaFair` (second commit
> of [upstream/proposal.patch](../upstream/proposal.patch)) instead of an edit
> to `BalancedGreedyArena`, so no existing file changes. This page keeps the
> evidence for it.

This is a **preview for the project owner only**. Per
[mpe-access-rules.md](../background/mpe-access-rules.md), nothing goes upstream until the owner
has reviewed it. A second preview, for the combined-algorithm bug fix, is in
[upstream-preview-combined-fix.md](upstream-preview-combined-fix.md).

## The change

1. In MPE's own code (private, not in this repo), use
   `BalancedGreedyArena` instead of `BalancedArena` for the "Balanced" arena
   assignment setting. Both classes take the same constructor arguments
   (`$groups, $available_arenas, $amount, $arena_plays`), set the same
   `skip_list` property and return the same `build()` shape, so the call
   site keeps its arguments. MPE's own testing would decide what else is
   needed.
2. Apply the arena changes (now shipped as `src/BalancedGreedyArenaFair.php`
   instead of an edit to `src/BalancedGreedyArena.php`). It does two things:
   - **Speed:** cheaper cost lookups. On its own
     ([upstream-preview-greedy-arena-speed.diff](upstream-preview-greedy-arena-speed.diff))
     this part doesn't change which machines are chosen.
   - **Use every machine:** among machines with the same cost for a group,
     pick the one played least so far in the event (ties stay random). No
     new input: usage is summed from `$arena_plays`.

## Why

From [benchmark-results.md](../background/benchmark-results.md):

- Repeat machine plays drop by about 95 to 100 percent in large events
  (144 players over 20 rounds: 301 to 0; 140 players: 365 to 10).
- Without step 2, the greedy class is slower than today's class for events
  with several games per round from about 32 players up (median round up to
  2.5 times slower, worst round up to 5 times). With step 2, it is faster in
  every case measured, including 200 back-to-back league nights (arena CPU
  6.7 s to 0.5 s).
- Every machine gets played: unused machines drop to about 0 (one Label
  banks event with 107 machines: 26 unused today, 0 with the patch), and the
  busiest machine gets closer to the average (2.08 to 1.22 times the mean in
  a 50-machine event).

## What this assumes about MPE

The full list, with evidence, is in
[upstream-mpe-assumptions.md](../background/upstream-mpe-assumptions.md). The rows this
change depends on:

| What | Status | Evidence |
| --- | --- | --- |
| "Balanced" player pairing runs `BalancedGreedyPairing` | Confirmed by replay | 4 events, inside the greedy class's range in 40 of 40 rounds. |
| "Balanced" arena assignment runs `BalancedArena`, not `BalancedGreedyArena` | Confirmed by replay | 6 events, inside `BalancedArena`'s range in 58 of 69 rounds and the greedy class's in 18 of 69. Test event 287023 matches too. |
| A group never gets the same machine twice in a round | Confirmed by test events | 287023 and 287025, 0 of 40 group-rounds. Both classes already guarantee it, so the switch keeps it. |
| Starting a round early gives machines only to some groups; the rest wait | Confirmed by test event | 287025, round 6. The greedy class does the same when there are more groups than free machines (it leaves `null`). |
| A waiting game gets its machine later, when the director clicks its Arena button and picks "Automatically pick arena", from `ArenaSelector` | Owner (the button), Assumed (the class) | One automatic pick in test event 287112 fits `ArenaSelector`. If that path calls `BalancedArena` instead, it would switch too and still work. |
| `BalancedArena` is constructed in one place | Assumed | Can't see MPE's code. |
| Label banks, arena banks and "across series" don't go through the same `BalancedArena` call | Assumed | Label banks shares machines within a game slot, which neither class here does, so it's private code. No export used the other two. |
| MPE runs these files as they are upstream, with default iteration counts | Assumed | Replays are consistent with that. |

If any of the "Assumed" rows is wrong, the change may need to touch more
than one call site, or may also change Label banks or series behavior.

## Draft pull request description

> **Make BalancedGreedyArena faster and spread plays across every machine**
>
> This PR changes only `src/BalancedGreedyArena.php`:
>
> - **Speed:** each (group, machine) cost and each player's total plays are
>   computed once per `build()` and reused by all 100 iterations, and the
>   skip lists become hash lookups. This part alone picks exactly the same
>   machines as today (checked on random inputs).
> - **Every machine gets used:** when several machines cost the same for a
>   group, pick the one played least so far in the event (ties stay random).
>   Usage is summed from `$arena_plays`, so there's no new argument.
>
> Same constructor, same `skip_list`, same output shape. Existing tests pass.
>
> **Why:** replays of real events (exported through the API) suggest the
> "Balanced" arena setting runs `BalancedArena`. Running `BalancedGreedyArena`
> on the same rounds would have avoided almost every repeat machine play
> (144 players over 20 rounds: about 300 repeats to 0). Without this patch
> the greedy class is slower than `BalancedArena` once there are several
> games per round and 32 or more players; with it, it's faster in every
> case measured, including 200 back-to-back league nights (6.7 s to 0.5 s).
>
> **What I assumed about Match Play Events,** since I can't see that code.
> Please correct any of these:
>
> 1. "Balanced" arena assignment calls `BalancedArena` in one place, and
>    switching it to `BalancedGreedyArena` keeps the same arguments.
> 2. Label banks, arena banks and the "across series" options don't share
>    that call, so they'd be unaffected unless you choose to switch them too.
> 3. When a game waits for a machine (round started early) and the director
>    uses "Automatically pick arena", that pick comes from `ArenaSelector`,
>    not from `BalancedArena`.
> 4. MPE uses these classes as they are in this repo, with default iteration
>    counts.
>
> More detail is in my fork:
> [this change and why](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/archive/upstream-preview-greedy-arena.md),
> [what I know and assume about how Match Play Events uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/background/upstream-mpe-assumptions.md),
> [the replays of real events](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/background/mpe-replay-findings.md)
> and [the benchmark results](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/background/benchmark-results.md).

## Draft message to the author

> Hi, I've been benchmarking the balanced classes against replays of
> real events. Replays suggest the "Balanced" arena setting runs
> `BalancedArena`. Switching it to `BalancedGreedyArena` would cut repeat
> machine plays by about 95% in large events (for a 144-player, 20-round
> event: about 300 repeats to 0). One catch: with several games per round
> `BalancedGreedyArena` can be slower than `BalancedArena`, so I'd pair the
> switch with a small patch to `BalancedGreedyArena` that makes it faster than
> `BalancedArena` everywhere I measured, and adds a tie-breaker toward the
> least-played machine so every machine in the bank gets used. Happy to open a
> PR with the patch and the benchmark if that's useful.

## Verification

- `php bench/check-fast-arena.php` compares the original class with the
  speed-only logic (`bench/lib/BalancedGreedyArenaFast.php`) on random inputs.
  The full patch was checked the same way against
  `bench/lib/BalancedGreedyArenaSpread.php` (1,000 cases, 0 differences).
- The existing `tests/BalancedGreedyArenaTest.php` passes against the patched
  file. Upstream `cfa66a9` plus the diff: `git apply --check` is clean and the
  full suite passes (85 tests).
- `php bench/run.php --suite=scaling` and `--suite=leagues` reproduce the
  timing tables.
