# Benchmark: the proposed classes against MPE's default

Each cell is **baseline / proposed / proposed with standings**.

- **baseline**: what MPE's "Balanced" settings run today (`BalancedGreedyPairing`
  + `BalancedArena`; in Label banks events, machines shared within a slot
  the way test event 287030 showed).
- **proposed**: `BalancedGreedyPairingFair` + `BalancedGreedyArenaFair` with
  only the inputs MPE passes today (in Label banks events, plus the labels
  and slot order the Label banks setting already has).
- **proposed with standings**: the same, with this event's standings passed
  to the pairing class (skill mix).

Reproduce with `php bench/run.php --suite=quality --seeds=5 --configs=baseline,proposed,proposed_mix`
(about 10 minutes), then `--suite=scaling --seeds=12` and `--suite=leagues`
with the same configs. PHP 8.3.6 on one cloud machine, 2026-12-03. Times are
only comparable within this run. `mpe-` events replay real MPE attendance,
machines and settings; the others are synthetic. Columns are described in
[bench/README.md](../../bench/README.md) and [goals.md](../background/goals.md):
"Max 3-player gap" is the largest difference in 3-player groups between two
players at the end, "Opponent strength spread" is how unequal players'
schedules are (lower is fairer). No configuration produced an invalid
round (players left out or a machine given twice).

## Quality (means over 5 seeds)

| Event | Opponent repeats | Max 3-player gap | Opponent strength spread | Machine repeats | Unused machines | ms per event |
| --- | --- | --- | --- | --- | --- | --- |
| mpe-202988: 140 players, 20 rounds, 43 machines, 1 game(s) per round | 1.2 / 0.0 / 0.0 | 1.0 / 1.0 / 1.0 | 0.029 / 0.029 / 0.015 | 368.6 / 10.8 / 12.4 | 0.0 / 0.0 / 0.0 | 940 / 98 / 135 |
| mpe-210709: 88 players, 11 rounds, 27 machines, 1 game(s) per round | 9.0 / 10.6 / 10.8 | 0.8 / 0.6 / 0.6 | 0.074 / 0.074 / 0.065 | 12.2 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 84 / 5 / 7 |
| mpe-233031: 144 players, 20 rounds, 50 machines, 1 game(s) per round | 0.6 / 0.0 / 0.0 | 1.0 / 1.0 / 1.0 | 0.028 / 0.028 / 0.015 | 304.2 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 1104 / 97 / 86 |
| mpe-236037: 64 players, 8 rounds, 72 machines, 3 game(s) per round, Label banks NEW/OLD/MID | 0.0 / 0.0 / 0.0 | 1.0 / 1.0 / 1.0 | 0.048 / 0.048 / 0.025 | 83.8 / 3.2 / 2.0 | 0.8 / 0.6 / 0.6 | 266 / 12 / 17 |
| mpe-255774: 18 players, 5 rounds, 7 machines, 1 game(s) per round | 3.6 / 3.4 / 3.8 | 1.0 / 1.0 / 1.0 | 0.048 / 0.047 / 0.047 | 13.4 / 13.2 / 11.8 | 0.0 / 0.0 / 0.0 | 30 / 10 / 10 |
| mpe-272804: 26 players, 11 rounds, 7 machines, 1 game(s) per round | 39.6 / 44.0 / 40.4 | 1.0 / 1.0 / 0.8 | 0.050 / 0.048 / 0.047 | 59.4 / 54.2 / 53.2 | 0.0 / 0.0 / 0.0 | 113 / 36 / 38 |
| mpe-275183: 46 players, 5 rounds, 50 machines, 2 game(s) per round, Label banks SLOT1/SLOT2 | 0.0 / 0.0 / 0.0 | 1.0 / 1.0 / 1.0 | 0.068 / 0.068 / 0.041 | 4.0 / 0.0 / 0.0 | 1.6 / 0.0 / 0.0 | 36 / 2 / 3 |
| mpe-282604: 63 players, 8 rounds, 46 machines, 1 game(s) per round | 0.0 / 0.0 / 0.0 | 1.0 / 1.0 / 1.0 | 0.052 / 0.052 / 0.031 | 5.8 / 0.0 / 0.0 | 1.0 / 1.2 / 1.2 | 78 / 4 / 9 |
| mpe-286840: 58 players, 4 rounds, 107 machines, 2 game(s) per round, Label banks Modern/Classic | 0.0 / 0.0 / 0.0 | 1.0 / 1.0 / 1.0 | 0.076 / 0.076 / 0.051 | 0.0 / 0.0 / 0.0 | 25.8 / 0.0 / 0.0 | 3 / 2 / 2 |
| league-5: 5 players, 4 rounds, 4 machines, 1 game(s) per round | 6.0 / 6.0 / 6.0 | 0.0 / 0.0 / 0.0 | 0.094 / 0.094 / 0.094 | 4.2 / 5.0 / 5.0 | 0.0 / 0.0 / 0.0 | 6 / 2 / 3 |
| league-9: 9 players, 5 rounds, 6 machines, 1 game(s) per round | 9.0 / 9.0 / 9.0 | 0.0 / 0.0 / 0.0 | 0.060 / 0.060 / 0.063 | 7.8 / 8.6 / 7.8 | 0.0 / 0.0 / 0.0 | 17 / 7 / 7 |
| league-13: 13 players, 5 rounds, 8 machines, 1 game(s) per round | 12.2 / 9.6 / 9.6 | 1.2 / 1.0 / 1.0 | 0.056 / 0.044 / 0.053 | 3.0 / 3.4 / 3.2 | 0.0 / 0.0 / 0.0 | 19 / 13 / 12 |
| league-18: 18 players, 6 rounds, 7 machines, 1 game(s) per round | 12.6 / 17.4 / 16.4 | 2.0 / 0.0 / 0.0 | 0.045 / 0.050 / 0.047 | 13.0 / 12.0 / 13.4 | 0.0 / 0.0 / 0.0 | 46 / 14 / 14 |
| league-24-x3: 24 players, 4 rounds, 12 machines, 3 game(s) per round | 0.0 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 0.059 / 0.059 / 0.051 | 74.0 / 52.0 / 54.0 | 0.0 / 0.0 / 0.0 | 53 / 11 / 10 |
| league-30-churn: 30 players, 6 rounds, 12 machines, 1 game(s) per round | 2.0 / 1.4 / 1.4 | 1.0 / 1.0 / 1.0 | 0.051 / 0.051 / 0.042 | 8.6 / 3.2 / 2.8 | 0.0 / 0.0 / 0.0 | 57 / 11 / 11 |
| league-21-late: 21 players, 7 rounds, 8 machines, 1 game(s) per round | 21.4 / 21.8 / 21.2 | 2.0 / 1.0 / 1.0 | 0.054 / 0.056 / 0.042 | 17.0 / 14.6 / 14.8 | 0.0 / 0.0 / 0.0 | 69 / 23 / 26 |
| league-14-late: 14 players, 6 rounds, 6 machines, 1 game(s) per round | 20.8 / 24.4 / 24.6 | 1.0 / 1.0 / 1.0 | 0.050 / 0.055 / 0.047 | 15.2 / 14.8 / 12.2 | 0.0 / 0.0 / 0.0 | 34 / 15 / 13 |
| big-64: 64 players, 10 rounds, 24 machines, 1 game(s) per round | 0.4 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 0.041 / 0.041 / 0.029 | 45.4 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 138 / 12 / 17 |
| big-130: 130 players, 15 rounds, 40 machines, 1 game(s) per round | 0.0 / 0.0 / 0.0 | 1.0 / 1.0 / 1.0 | 0.035 / 0.035 / 0.018 | 170.8 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 486 / 18 / 38 |
| big-256: 256 players, 12 rounds, 72 machines, 1 game(s) per round | 0.0 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 0.045 / 0.045 / 0.026 | 104.4 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 765 / 10 / 24 |
| labels-even-banks: 48 players, 6 rounds, 36 machines, 3 game(s) per round, Label banks NEW/MID/OLD | 0.0 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 0.053 / 0.053 / 0.031 | 64.4 / 17.0 / 18.6 | 0.0 / 0.0 / 0.0 | 107 / 8 / 9 |
| labels-scarce-banks: 40 players, 6 rounds, 20 machines, 3 game(s) per round, Label banks NEW/MID/OLD | 0.2 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 0.050 / 0.050 / 0.034 | 191.4 / 161.6 / 161.6 | 0.0 / 0.0 / 0.0 | 89 / 11 / 15 |
| labels-ignored: 40 players, 6 rounds, 20 machines, 1 game(s) per round | 0.2 / 0.0 / 0.0 | 0.0 / 0.0 / 0.0 | 0.051 / 0.051 / 0.045 | 5.0 / 0.0 / 0.0 | 0.2 / 0.0 / 0.0 | 36 / 3 / 5 |

## Speed per round

Median / worst round in ms, from `--suite=scaling`.

| Players | Games/round | Machines | baseline pairing med/max | baseline arena med/max | proposed pairing med/max | proposed arena med/max | proposed_mix pairing med/max | proposed_mix arena med/max |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| 8 | 1 | 3 (tight) | 2.6 / 3.9 | 2.6 / 2.9 | 1.4 / 1.8 | 0.3 / 0.4 | 1.5 / 1.6 | 0.3 / 0.4 |
| 8 | 1 | 5 (plentiful) | 2.3 / 3.8 | 2.0 / 3.4 | 1.0 / 1.1 | 0.3 / 0.5 | 1.0 / 1.7 | 0.3 / 0.6 |
| 8 | 3 | 5 (tight) | 2.4 / 5.3 | 4.8 / 9.5 | 1.0 / 1.9 | 0.8 / 1.5 | 1.3 / 1.8 | 1.0 / 1.9 |
| 8 | 3 | 5 (plentiful) | 3.0 / 4.4 | 4.9 / 9.3 | 1.0 / 2.3 | 0.7 / 1.2 | 1.0 / 1.4 | 0.7 / 0.9 |
| 16 | 1 | 5 (tight) | 7.0 / 10.9 | 2.8 / 5.5 | 2.5 / 3.7 | 0.3 / 0.5 | 3.3 / 5.0 | 0.4 / 0.6 |
| 16 | 1 | 10 (plentiful) | 8.9 / 13.5 | 3.8 / 6.6 | 3.5 / 6.0 | 0.7 / 1.5 | 4.4 / 6.4 | 0.9 / 1.1 |
| 16 | 3 | 7 (tight) | 14.9 / 30.3 | 10.3 / 15.7 | 3.9 / 5.8 | 1.4 / 2.2 | 3.9 / 4.9 | 1.4 / 1.6 |
| 16 | 3 | 10 (plentiful) | 11.4 / 17.5 | 10.9 / 20.4 | 4.0 / 4.6 | 1.9 / 2.3 | 3.9 / 4.8 | 1.9 / 4.3 |
| 32 | 1 | 10 (tight) | 28.5 / 84.5 | 7.3 / 13.0 | 7.4 / 16.5 | 0.8 / 1.5 | 8.0 / 16.6 | 0.9 / 1.3 |
| 32 | 1 | 20 (plentiful) | 28.8 / 64.1 | 7.7 / 10.9 | 7.7 / 12.7 | 0.0 / 1.8 | 8.6 / 12.5 | 0.0 / 1.7 |
| 32 | 3 | 11 (tight) | 32.8 / 80.0 | 22.1 / 25.5 | 7.8 / 14.1 | 2.9 / 3.7 | 6.5 / 14.5 | 2.3 / 3.5 |
| 32 | 3 | 20 (plentiful) | 28.3 / 89.4 | 25.1 / 35.6 | 8.3 / 18.4 | 5.6 / 9.0 | 6.8 / 25.7 | 4.9 / 10.1 |
| 64 | 1 | 20 (tight) | 1.9 / 94.9 | 12.4 / 23.2 | 0.5 / 13.0 | 0.1 / 1.9 | 0.6 / 13.3 | 0.1 / 2.0 |
| 64 | 1 | 40 (plentiful) | 1.2 / 69.6 | 13.1 / 13.7 | 0.5 / 13.1 | 0.0 / 0.1 | 0.6 / 13.0 | 0.0 / 0.1 |
| 64 | 3 | 20 (tight) | 1.3 / 156.3 | 40.3 / 52.4 | 0.7 / 16.8 | 7.7 / 8.0 | 1.2 / 18.3 | 7.8 / 9.0 |
| 64 | 3 | 40 (plentiful) | 1.5 / 106.3 | 70.0 / 81.8 | 0.7 / 17.8 | 12.4 / 17.2 | 0.8 / 13.3 | 8.8 / 13.5 |
| 128 | 1 | 40 (tight) | 0.4 / 7.4 | 26.1 / 37.6 | 0.3 / 3.0 | 0.1 / 0.2 | 1.2 / 5.6 | 0.1 / 0.3 |
| 128 | 1 | 80 (plentiful) | 0.5 / 9.3 | 34.3 / 45.4 | 0.2 / 2.6 | 0.1 / 0.2 | 1.1 / 3.4 | 0.1 / 0.2 |
| 128 | 3 | 40 (tight) | 0.5 / 10.1 | 123.0 / 133.0 | 0.3 / 3.1 | 16.3 / 24.0 | 1.3 / 3.3 | 16.4 / 23.8 |
| 128 | 3 | 80 (plentiful) | 0.5 / 10.6 | 203.1 / 241.1 | 0.3 / 2.8 | 0.4 / 0.9 | 1.2 / 2.3 | 0.4 / 0.8 |
| 256 | 1 | 80 (tight) | 0.9 / 4.8 | 82.1 / 120.5 | 0.8 / 3.1 | 0.2 / 0.4 | 2.5 / 9.2 | 0.2 / 0.5 |
| 256 | 1 | 160 (plentiful) | 1.0 / 5.9 | 116.1 / 162.6 | 0.7 / 2.6 | 0.2 / 0.3 | 2.3 / 3.7 | 0.2 / 0.5 |
| 256 | 3 | 80 (tight) | 1.0 / 5.4 | 384.0 / 462.4 | 0.7 / 2.9 | 0.8 / 34.1 | 2.7 / 5.1 | 0.8 / 34.0 |
| 256 | 3 | 160 (plentiful) | 0.9 / 5.4 | 648.3 / 781.7 | 0.7 / 2.6 | 0.8 / 1.8 | 2.5 / 5.1 | 0.7 / 1.3 |

## Many small events at once

| Config | Rounds | CPU s | Rounds per CPU s | Pairing ms total | Arena ms total |
| --- | --- | --- | --- | --- | --- |
| baseline | 1002 | 8.16 | 123 | 3593 | 4584 |
| proposed | 1002 | 2.42 | 413 | 1779 | 621 |
| proposed_mix | 1002 | 2.48 | 403 | 1897 | 608 |
