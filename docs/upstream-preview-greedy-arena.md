# Preview: proposed change for the MPE author (not sent)

This is a **preview for the project owner only**. Per
[mpe-access-rules.md](mpe-access-rules.md), nothing goes upstream until the owner
has reviewed it.

## The change

1. In MPE's own code (private, not in this repo), use
   `BalancedGreedyArena` instead of `BalancedArena` for the "Balanced" arena
   assignment setting. Both classes take the same constructor arguments
   (`$groups, $available_arenas, $amount, $arena_plays`), set the same
   `skip_list` property and return the same `build()` shape, so this is a
   one-line swap of the class name.
2. Apply [upstream-preview-greedy-arena.diff](upstream-preview-greedy-arena.diff)
   to `src/BalancedGreedyArena.php` in the library. It does two things:
   - **Speed:** cheaper cost lookups. On its own
     ([upstream-preview-greedy-arena-speed.diff](upstream-preview-greedy-arena-speed.diff))
     this part doesn't change which machines are chosen.
   - **Use every machine:** among machines with the same cost for a group,
     pick the one played least so far in the event (ties stay random). No
     new input: usage is summed from `$arena_plays`.

## Why

From [benchmark-results.md](benchmark-results.md):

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

## Draft message to the author

> Hi Andreas, I've been benchmarking the balanced classes against replays of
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
  file.
- `php bench/run.php --suite=scaling` and `--suite=leagues` reproduce the
  timing tables.
