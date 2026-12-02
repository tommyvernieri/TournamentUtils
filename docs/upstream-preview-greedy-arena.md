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
2. Apply [upstream-preview-greedy-arena-speed.diff](upstream-preview-greedy-arena-speed.diff)
   to `src/BalancedGreedyArena.php` in the library. It changes only how costs
   are looked up, not which machines are chosen.

## Why

From [benchmark-results.md](benchmark-results.md):

- Repeat machine plays drop by about 95 to 100 percent in large events
  (144 players over 20 rounds: 301 to 0; 140 players: 365 to 10).
- Without step 2, the greedy class is slower than today's class for events
  with several games per round from about 32 players up (median round up to
  2.5 times slower, worst round up to 5 times). With step 2, it is faster in
  every case measured, including 200 back-to-back league nights (arena CPU
  6.7 s to 0.5 s).
- Machine usage stays about as even as today; in events with far more machines
  than groups the busiest machine gets about 0.4 more games per event.

## Draft message to the author

> Hi Andreas, I've been benchmarking the balanced classes against replays of
> real events. Replays suggest the "Balanced" arena setting runs
> `BalancedArena`. Switching it to `BalancedGreedyArena` would cut repeat
> machine plays by about 95% in large events (for a 144-player, 20-round
> event: about 300 repeats to 0). One catch: with several games per round
> `BalancedGreedyArena` can be slower than `BalancedArena`, so I'd pair the
> switch with a small speed patch to `BalancedGreedyArena` that keeps its
> choices identical (checked on 3,000 random cases) and makes it faster than
> `BalancedArena` everywhere I measured. Happy to open a PR with the patch and
> the benchmark if that's useful.

## Verification

- `php bench/check-fast-arena.php` compares the original class with the
  patched logic (`bench/lib/BalancedGreedyArenaFast.php`) on random inputs.
- The existing `tests/BalancedGreedyArenaTest.php` passes against the patched
  file.
- `php bench/run.php --suite=scaling` and `--suite=leagues` reproduce the
  timing tables.
