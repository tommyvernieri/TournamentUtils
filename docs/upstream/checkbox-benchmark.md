# Benchmark: the combined checkbox, today and proposed

Reproduce with `php bench/checkbox.php --seeds=5` (about 2 minutes). Each row
is 5 simulated events with the same players every round; history is fed
back the way MPE records it. Times are from one cloud machine and are only
comparable within a row group. "Repeat opponents" counts pairs of players
meeting again in a later round; "Repeat machine plays" counts a player
getting a machine they already played. "3-player spread" is the largest gap
in 3-player groups between two players at the end (worst of the 5 events).

Configurations:

- **today**: upstream `BalancedPlayerArenaPairing` (`cfa66a9`), what the
  "Combined algorithm (experimental)" checkbox runs now.
- **new**: `BalancedGreedyPlayerArenaPairing` after PR 1's first commit
  (`BalancedGreedyPairing` + `BalancedGreedyArena`, both unchanged).
- **new+arena**: after all of PR 1 (adds the `BalancedGreedyArena` speed
  patch and least-played tie-breaker). **This is what PR 1 proposes.**
- **new+fair**: after PR 2 (`BalancedGreedyPairingFair` as the pairing step).
- **default**: MPE's "Balanced" settings today (`BalancedGreedyPairing` +
  `BalancedArena`), the speed bar new code must meet.

In the 9- and 13-player rows, "today" leaves 3 and 4 players out of every
round, so its repeat counts are for fewer players and aren't comparable.

| Players, rounds, games/round, machines | Config | Players left out | Repeat opponents | Repeat machine plays | Group got a machine twice | Machines never used | 3-player spread | Median ms/round | Worst ms/round |
| --- | --- | ---: | ---: | ---: | ---: | ---: | ---: | ---: | ---: |
| 9, 6, 1, 8 (9 players: today leaves 3 out) | today | 18 | 5.6 | 0 | 0 | 0 | 2 | 10.8 | 19.3 |
| 9, 6, 1, 8 (9 players: today leaves 3 out) | new | 0 | 18 | 6.6 | 0 | 0 | 0 | 2.5 | 3.3 |
| 9, 6, 1, 8 (9 players: today leaves 3 out) | new+arena | 0 | 18 | 5.6 | 0 | 0 | 0 | 1.9 | 2.5 |
| 9, 6, 1, 8 (9 players: today leaves 3 out) | new+fair | 0 | 18 | 5.6 | 0 | 0 | 0 | 1.6 | 1.7 |
| 9, 6, 1, 8 (9 players: today leaves 3 out) | default | 0 | 18 | 5.4 | 0 | 0 | 0 | 2.8 | 4.4 |
| 13, 6, 1, 8 (13 players: today leaves 4 out) | today | 24 | 4 | 0.8 | 0 | 0 | 1 | 16.8 | 29.0 |
| 13, 6, 1, 8 (13 players: today leaves 4 out) | new | 0 | 20 | 5.2 | 0 | 0 | 2 | 2.4 | 4.9 |
| 13, 6, 1, 8 (13 players: today leaves 4 out) | new+arena | 0 | 20.2 | 6.6 | 0 | 0 | 1 | 3.2 | 6.2 |
| 13, 6, 1, 8 (13 players: today leaves 4 out) | new+fair | 0 | 19.2 | 5.8 | 0 | 0 | 1 | 1.8 | 2.5 |
| 13, 6, 1, 8 (13 players: today leaves 4 out) | default | 0 | 22.8 | 5.8 | 0 | 0 | 1 | 3.2 | 5.8 |
| 18, 8, 1, 10 (small league night) | today | 0 | 48.6 | 7.8 | 0 | 0 | 1 | 72.1 | 148.8 |
| 18, 8, 1, 10 (small league night) | new | 0 | 44.8 | 11.2 | 0 | 0 | 1 | 7.2 | 12.3 |
| 18, 8, 1, 10 (small league night) | new+arena | 0 | 45.4 | 11.4 | 0 | 0 | 1 | 6.7 | 10.3 |
| 18, 8, 1, 10 (small league night) | new+fair | 0 | 48.2 | 12.4 | 0 | 0 | 1 | 3.1 | 4.1 |
| 18, 8, 1, 10 (small league night) | default | 0 | 44.2 | 15 | 0 | 0 | 1 | 9.9 | 13.3 |
| 16, 6, 3, 12 (3 games per round) | today | 0 | 30.2 | 141 | 20 | 0 | 0 | 480.9 | 652.9 |
| 16, 6, 3, 12 (3 games per round) | new | 0 | 24.8 | 102.4 | 0 | 0 | 0 | 15.8 | 28.1 |
| 16, 6, 3, 12 (3 games per round) | new+arena | 0 | 25.2 | 100.2 | 0 | 0 | 0 | 1.5 | 11.0 |
| 16, 6, 3, 12 (3 games per round) | new+fair | 0 | 24.4 | 100.4 | 0 | 0 | 0 | 1.4 | 4.3 |
| 16, 6, 3, 12 (3 games per round) | default | 0 | 24.6 | 120 | 0 | 0 | 0 | 10.6 | 32.5 |
| 32, 8, 1, 16 | today | 0 | 12.4 | 0 | 0 | 0 | 0 | 18.3 | 744.8 |
| 32, 8, 1, 16 | new | 0 | 13 | 2.2 | 0 | 0 | 0 | 1.5 | 44.9 |
| 32, 8, 1, 16 | new+arena | 0 | 14 | 3.8 | 0 | 0 | 0 | 1.2 | 29.6 |
| 32, 8, 1, 16 | new+fair | 0 | 12.6 | 2.2 | 0 | 0 | 0 | 0.5 | 7.9 |
| 32, 8, 1, 16 | default | 0 | 12.4 | 15.6 | 0 | 0 | 0 | 9.4 | 53.8 |
| 32, 6, 3, 24 (3 games per round) | today | 0 | 2.6 | 150.2 | 27.8 | 0 | 0 | 64.4 | 4221.2 |
| 32, 6, 3, 24 (3 games per round) | new | 0 | 1.2 | 37.8 | 0 | 0 | 0 | 19.1 | 81.0 |
| 32, 6, 3, 24 (3 games per round) | new+arena | 0 | 1.2 | 43.6 | 0 | 0 | 0 | 4.8 | 25.4 |
| 32, 6, 3, 24 (3 games per round) | new+fair | 0 | 0.8 | 43.6 | 0 | 0 | 0 | 4.7 | 11.2 |
| 32, 6, 3, 24 (3 games per round) | default | 0 | 1 | 112.6 | 0 | 0 | 0 | 27.1 | 47.6 |
| 64, 10, 1, 30 | today | 0 | 0.2 | 0 | 0 | 0 | 0 | 9.0 | 1295.7 |
| 64, 10, 1, 30 | new | 0 | 0.4 | 0 | 0 | 0 | 0 | 0.3 | 31.9 |
| 64, 10, 1, 30 | new+arena | 0 | 0.4 | 0 | 0 | 0 | 0 | 0.5 | 38.0 |
| 64, 10, 1, 30 | new+fair | 0 | 0 | 0 | 0 | 0 | 0 | 0.3 | 10.3 |
| 64, 10, 1, 30 | default | 0 | 0.6 | 29.8 | 0 | 0 | 0 | 13.0 | 45.2 |
| 128, 12, 1, 40 (large event) | today | 0 | 0 | 0 | 0 | 0 | 0 | 10.1 | 92.4 |
| 128, 12, 1, 40 (large event) | new | 0 | 0 | 0 | 0 | 0 | 0 | 0.6 | 25.1 |
| 128, 12, 1, 40 (large event) | new+arena | 0 | 0 | 0 | 0 | 0 | 0 | 0.7 | 25.0 |
| 128, 12, 1, 40 (large event) | new+fair | 0 | 0 | 0 | 0 | 0 | 0 | 0.4 | 7.9 |
| 128, 12, 1, 40 (large event) | default | 0 | 0 | 94 | 0 | 0 | 0 | 33.0 | 43.5 |
| 128, 8, 3, 40 (large event, 3 games per round) | today | 0 | 0.4 | 432.4 | 92.2 | 0 | 0 | 35.1 | 8754.7 |
| 128, 8, 3, 40 (large event, 3 games per round) | new | 0 | 0 | 64.8 | 0 | 0 | 0 | 1.2 | 314.0 |
| 128, 8, 3, 40 (large event, 3 games per round) | new+arena | 0 | 0 | 61.8 | 0 | 0 | 0 | 1.1 | 20.1 |
| 128, 8, 3, 40 (large event, 3 games per round) | new+fair | 0 | 0 | 61.8 | 0 | 0 | 0 | 0.9 | 16.2 |
| 128, 8, 3, 40 (large event, 3 games per round) | default | 0 | 0 | 582.6 | 0 | 0 | 0 | 126.3 | 130.9 |
