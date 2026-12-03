# Benchmark results

PHP 8.3.6, Intel(R) Xeon(R) Processor @ 2.10GHz, 10 seeds per scenario, run 2026-12-03 09:19 UTC.

Rerun 2026-12-03 after two changes to how 3-player groups are chosen with
groupings: `LabelPlannedPairing` now picks each grouping's 3-player group
players field-wide (fewest 3-player groups per game played, then those who
have met least), and `LabelPlanner` scores the rest of the cycle in small
fields (`$cycle_cost`) so the cycle's last round doesn't need extra
3-player groups. Events w112-48 to w211-66-churn use the director's shares
(`$grouping_weights`, shown in the name: 1:1:2, 1:2, 3:2, 3:2:1, 2:1:1; the
last has 4 late arrivals and 3 departures). "planner" and "both" run
through `LabelPlannedPairing` and `LabelPlannedArena`, one pairing call and
one arena call per round.

## Upstream proposals alone and together (single-game rounds)

today = BalancedGreedyPairing + BalancedArena, labels ignored. proposal 1 = BalancedGreedyPairingFair + BalancedGreedyArenaFair, labels ignored. planner = label planner with opponent mixing and 3-player balance, then BalancedGreedyPairing + BalancedArena per label. both = label planner with opponent mixing and 3-player balance, then BalancedGreedyPairingFair + BalancedGreedyArenaFair per label. Means over seeds, except 3p spread (worst seed). 3p spread: most minus fewest 3-player groups among players present every round. Behind 2+: players with 2 or more 3-player groups more than the fewest. ms/round: pairing (with planning) plus arena time per round.

Label off: players who ended up with an unbalanced number of arenas from each label (their games per grouping differ from the most common mix among players with the same number of games). Worst gap: the most games two such players are apart on one grouping. Field sizes: mpe-236037 64 players, mpe-275183 46, mpe-286840 58; the synthetic events carry the field size in their names or in the notes above (labels-even-banks 48, labels-scarce-banks 40, scarce-churn 50 including 3 late arrivals, short-30-3labels 30).

| Event | Config | Label off | Worst gap | Distinct opp | Opp repeats | Machine repeats | Unused machines | 3p spread | Behind 2+ | Waits | Time | ms/round |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| mpe-236037 | today | 58.2 | 12 | 59.3 | 333.5 | 93.2 | 1.6 | 3 | 2.9 | 0.0 | 39.4 | 174.4 |
| mpe-236037 | proposal 1 | 57.2 | 11 | 59.1 | 340.2 | 0.0 | 0.7 | 1 | 0.0 | 0.0 | 39.4 | 24.0 |
| mpe-236037 | planner | 0.0 | 1 | 57.5 | 392.0 | 14.2 | 0.8 | 1 | 0.0 | 0.0 | 39.4 | 57.8 |
| mpe-236037 | both | 0.0 | 1 | 57.3 | 399.6 | 0.6 | 0.6 | 1 | 0.0 | 0.0 | 39.4 | 13.9 |
| mpe-275183 | today | 30.8 | 6 | 28.6 | 3.0 | 4.0 | 2.8 | 2 | 0.6 | 0.0 | 15.1 | 26.6 |
| mpe-275183 | proposal 1 | 32.3 | 8 | 28.6 | 2.9 | 0.0 | 0.1 | 1 | 0.0 | 0.0 | 15.1 | 8.7 |
| mpe-275183 | planner | 0.0 | 1 | 28.3 | 10.1 | 0.2 | 2.6 | 1 | 0.0 | 0.0 | 14.9 | 10.3 |
| mpe-275183 | both | 0.0 | 1 | 28.3 | 9.8 | 0.0 | 0.3 | 1 | 0.0 | 0.0 | 14.9 | 5.1 |
| mpe-286840 | today | 38.7 | 7 | 23.2 | 0.0 | 0.0 | 27.5 | 1 | 0.0 | 0.0 | 12.2 | 3.8 |
| mpe-286840 | proposal 1 | 40.7 | 8 | 23.2 | 0.0 | 0.0 | 0.0 | 1 | 0.0 | 0.0 | 12.2 | 1.4 |
| mpe-286840 | planner | 0.0 | 1 | 23.2 | 0.2 | 0.0 | 27.2 | 2 | 1.9 | 0.0 | 12.0 | 5.1 |
| mpe-286840 | both | 0.0 | 1 | 23.2 | 0.2 | 0.0 | 0.0 | 2 | 1.9 | 0.0 | 12.0 | 4.1 |
| labels-even-banks | today | 42.6 | 10 | 44.9 | 218.1 | 70.7 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 95.5 |
| labels-even-banks | proposal 1 | 42.6 | 9 | 44.8 | 220.2 | 0.3 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 15.3 |
| labels-even-banks | planner | 0.0 | 1 | 43.6 | 249.4 | 16.1 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 32.2 |
| labels-even-banks | both | 0.0 | 1 | 43.3 | 257.0 | 9.9 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 5.6 |
| labels-scarce-banks | today | 34.9 | 10 | 38.6 | 307.2 | 154.9 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 68.1 |
| labels-scarce-banks | proposal 1 | 32.8 | 7 | 38.6 | 308.9 | 74.7 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 13.3 |
| labels-scarce-banks | planner | 0.0 | 1 | 37.5 | 329.5 | 138.7 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 32.8 |
| labels-scarce-banks | both | 0.0 | 1 | 37.5 | 330.9 | 135.1 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 10.0 |
| scarce-48-4x3 | today | 41.7 | 8 | 44.9 | 218.1 | 351.9 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 87.5 |
| scarce-48-4x3 | proposal 1 | 39.8 | 7 | 44.8 | 220.2 | 292.5 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 13.9 |
| scarce-48-4x3 | planner | 0.0 | 1 | 43.6 | 249.4 | 329.1 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 32.5 |
| scarce-48-4x3 | both | 0.0 | 1 | 43.3 | 257.0 | 311.1 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 6.2 |
| scarce-47-543 | today | 40.3 | 9 | 44.2 | 203.9 | 342.0 | 0.0 | 4 | 6.7 | 0.0 | 28.0 | 82.5 |
| scarce-47-543 | proposal 1 | 39.4 | 6 | 43.8 | 213.5 | 286.9 | 0.0 | 1 | 0.0 | 0.0 | 28.0 | 15.9 |
| scarce-47-543 | planner | 0.0 | 1 | 42.2 | 250.3 | 263.1 | 0.0 | 1 | 0.0 | 18.0 | 35.4 | 41.7 |
| scarce-47-543 | both | 0.0 | 1 | 41.8 | 259.4 | 252.9 | 0.0 | 1 | 0.0 | 18.0 | 35.8 | 11.5 |
| scarce-64-5x3 | today | 52.4 | 8 | 44.3 | 21.9 | 223.5 | 0.0 | 0 | 0.0 | 15.0 | 31.1 | 67.8 |
| scarce-64-5x3 | proposal 1 | 50.4 | 6 | 44.6 | 13.4 | 122.6 | 0.0 | 0 | 0.0 | 15.0 | 30.1 | 9.1 |
| scarce-64-5x3 | planner | 0.0 | 1 | 44.0 | 31.7 | 163.3 | 0.0 | 0 | 0.0 | 15.0 | 31.1 | 29.8 |
| scarce-64-5x3 | both | 0.0 | 1 | 44.1 | 29.8 | 154.3 | 0.0 | 0 | 0.0 | 15.0 | 32.1 | 6.2 |
| scarce-32-2labels | today | 20.9 | 7 | 29.4 | 105.2 | 149.7 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 39.0 |
| scarce-32-2labels | proposal 1 | 19.4 | 5 | 29.3 | 107.9 | 132.8 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 8.9 |
| scarce-32-2labels | planner | 0.0 | 1 | 28.6 | 119.0 | 144.6 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 21.6 |
| scarce-32-2labels | both | 0.0 | 1 | 28.5 | 120.0 | 137.0 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 6.0 |
| scarce-30-4labels | today | 26.5 | 6 | 28.9 | 237.9 | 199.4 | 0.0 | 2 | 8.5 | 0.0 | 23.3 | 41.6 |
| scarce-30-4labels | proposal 1 | 26.0 | 5 | 28.9 | 237.9 | 180.5 | 0.0 | 1 | 0.0 | 0.0 | 23.3 | 10.2 |
| scarce-30-4labels | planner | 0.0 | 1 | 27.1 | 266.2 | 196.6 | 0.0 | 2 | 2.1 | 0.0 | 22.4 | 25.7 |
| scarce-30-4labels | both | 0.0 | 1 | 27.0 | 267.7 | 192.3 | 0.0 | 2 | 2.1 | 0.0 | 22.3 | 21.5 |
| scarce-churn | today | 37.4 | 7 | 44.0 | 168.9 | 321.9 | 0.0 | 2 | 2.4 | 6.0 | 30.6 | 83.4 |
| scarce-churn | proposal 1 | 36.7 | 7 | 43.8 | 173.5 | 262.9 | 0.0 | 1 | 0.0 | 6.0 | 31.3 | 15.1 |
| scarce-churn | planner | 0.0 | 1 | 42.2 | 212.8 | 301.2 | 0.0 | 1 | 0.0 | 6.0 | 30.9 | 36.3 |
| scarce-churn | both | 0.0 | 1 | 42.0 | 219.1 | 287.2 | 0.0 | 1 | 0.0 | 6.0 | 30.6 | 9.9 |
| short-30-3labels | today | 24.6 | 6 | 27.8 | 86.7 | 80.0 | 0.0 | 3 | 12.7 | 0.0 | 17.3 | 35.7 |
| short-30-3labels | proposal 1 | 22.8 | 6 | 27.3 | 94.5 | 53.9 | 0.0 | 1 | 0.0 | 0.0 | 17.3 | 8.6 |
| short-30-3labels | planner | 0.0 | 1 | 25.1 | 127.6 | 67.3 | 0.0 | 1 | 0.0 | 0.0 | 17.0 | 15.8 |
| short-30-3labels | both | 0.0 | 1 | 25.0 | 128.7 | 66.6 | 0.0 | 1 | 0.0 | 0.0 | 17.0 | 7.9 |
| w112-48 | today | 40.3 | 7 | 35.1 | 22.3 | 145.2 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 46.3 |
| w112-48 | proposal 1 | 37.6 | 6 | 35.3 | 17.6 | 93.6 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 6.1 |
| w112-48 | planner | 0.0 | 1 | 34.3 | 40.1 | 118.2 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 23.9 |
| w112-48 | both | 0.0 | 1 | 34.2 | 42.3 | 111.0 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 8.1 |
| w12-32 | today | 19.6 | 5 | 25.4 | 25.7 | 66.7 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 24.1 |
| w12-32 | proposal 1 | 16.8 | 4 | 25.3 | 26.5 | 48.6 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 6.2 |
| w12-32 | planner | 0.0 | 1 | 24.8 | 34.9 | 55.9 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 16.1 |
| w12-32 | both | 0.0 | 1 | 24.8 | 34.6 | 53.7 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 6.1 |
| w32-40 | today | 24.2 | 7 | 29.1 | 18.9 | 96.5 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 32.6 |
| w32-40 | proposal 1 | 23.2 | 5 | 29.3 | 13.8 | 67.9 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 5.8 |
| w32-40 | planner | 0.0 | 1 | 28.9 | 22.9 | 80.2 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 18.4 |
| w32-40 | both | 0.0 | 1 | 28.9 | 21.2 | 75.2 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 4.7 |
| w321-54 | today | 45.1 | 7 | 34.5 | 5.0 | 123.0 | 0.0 | 2 | 0.9 | 0.0 | 19.0 | 41.4 |
| w321-54 | proposal 1 | 43.8 | 6 | 34.5 | 5.2 | 55.0 | 0.0 | 1 | 0.0 | 0.0 | 19.0 | 7.9 |
| w321-54 | planner | 0.0 | 1 | 33.7 | 27.0 | 75.8 | 0.0 | 1 | 0.0 | 4.0 | 21.0 | 24.1 |
| w321-54 | both | 0.0 | 1 | 33.7 | 25.4 | 68.9 | 0.0 | 1 | 0.0 | 4.0 | 21.2 | 9.8 |
| w211-66-churn | today | 51.7 | 7 | 22.6 | 0.0 | 41.5 | 0.0 | 1 | 0.0 | 3.0 | 13.2 | 11.3 |
| w211-66-churn | proposal 1 | 50.8 | 6 | 22.6 | 0.0 | 6.6 | 0.0 | 1 | 0.0 | 3.0 | 13.4 | 1.3 |
| w211-66-churn | planner | 1.1 | 1 | 22.6 | 0.6 | 16.1 | 0.0 | 2 | 0.3 | 5.2 | 14.8 | 20.3 |
| w211-66-churn | both | 1.1 | 1 | 22.6 | 0.6 | 12.5 | 0.0 | 2 | 0.3 | 5.2 | 14.3 | 13.4 |

## Rounds of several games

20 seeds (`--only=-x --seeds=20`). Time is the same queue model as above; it gives every game the same random length distribution whatever its grouping, so it doesn't show New games being longer. Every group plays the same groupings in each round in all three configurations, so longer games don't make one group's round longer than another's.

Label banks = BalancedGreedyPairing, then the director's fixed grouping order for every round (shown per event), groups sharing a machine when a grouping is short, as MPE does. planned = LabelPlannedPairing + LabelPlannedArena with the same machines: each round's groupings are chosen from the players' counts and the shares, the same for every group; "one order" plays them in the same order for every group, "varied order" lets groups play them in a different order when a grouping is short of machines (the default). Mix: games per grouping of the players present every round (all of them have the same mix in every row). Means over seeds.

| Event | Config | Mix | Label off | Distinct opp | Opp repeats | Machine repeats | Unused machines | Time | ms/round |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| g2-32-x3 (2 groupings, 3 games per round) | Label banks NEW/OLD/NEW | NEW 12, OLD 6 | 0.0 | 17.9 | 1.2 | 338.2 | 0.0 | 31.5 | 21.9 |
| g2-32-x3 (2 groupings, 3 games per round) | planned, one order | NEW 9, OLD 9 | 0.0 | 17.9 | 1.2 | 325.6 | 0.0 | 32.3 | 20.3 |
| g2-32-x3 (2 groupings, 3 games per round) | planned, varied order | NEW 9, OLD 9 | 0.0 | 17.9 | 1.2 | 323.4 | 0.0 | 33.6 | 17.8 |
| g2-40-x2-scarce (3 New machines for 10 groups) | Label banks NEW/OLD | NEW 6, OLD 6 | 0.0 | 18.0 | 0.1 | 181.6 | 0.0 | 29.6 | 11.7 |
| g2-40-x2-scarce (3 New machines for 10 groups) | planned, one order | NEW 6, OLD 6 | 0.0 | 18.0 | 0.1 | 181.6 | 0.0 | 29.6 | 12.0 |
| g2-40-x2-scarce (3 New machines for 10 groups) | planned, varied order | NEW 6, OLD 6 | 0.0 | 18.0 | 0.1 | 160.7 | 0.0 | 25.6 | 8.0 |
| g3-48-x2 (3 groupings, 2 games per round) | Label banks NEW/MID | MID 6, NEW 6 | 0.0 | 18.0 | 0.0 | 238.2 | 4.0 | 29.8 | 11.8 |
| g3-48-x2 (3 groupings, 2 games per round) | planned, one order | MID 4, NEW 4, OLD 4 | 0.0 | 18.0 | 0.0 | 150.3 | 0.0 | 29.6 | 9.2 |
| g3-48-x2 (3 groupings, 2 games per round) | planned, varied order | MID 4, NEW 4, OLD 4 | 0.0 | 18.0 | 0.0 | 146.8 | 0.0 | 26.8 | 7.3 |
| g3-48-x3 (4 machines per grouping for 12 groups, like test event 287030) | Label banks NEW/MID/OLD | MID 6, NEW 6, OLD 6 | 0.0 | 18.0 | 0.0 | 356.6 | 0.0 | 39.2 | 16.1 |
| g3-48-x3 (4 machines per grouping for 12 groups, like test event 287030) | planned, one order | MID 6, NEW 6, OLD 6 | 0.0 | 18.0 | 0.0 | 356.6 | 0.0 | 39.2 | 17.0 |
| g3-48-x3 (4 machines per grouping for 12 groups, like test event 287030) | planned, varied order | MID 6, NEW 6, OLD 6 | 0.0 | 18.0 | 0.0 | 330.9 | 0.0 | 25.3 | 9.1 |
| w12-36-x3 (shares 1:2, 3 games per round) | Label banks NEW/OLD/OLD | NEW 6, OLD 12 | 0.0 | 18.0 | 0.7 | 352.8 | 0.0 | 39.6 | 19.1 |
| w12-36-x3 (shares 1:2, 3 games per round) | planned, one order | NEW 6, OLD 12 | 0.0 | 18.0 | 0.7 | 342.9 | 0.0 | 33.3 | 19.3 |
| w12-36-x3 (shares 1:2, 3 games per round) | planned, varied order | NEW 6, OLD 12 | 0.0 | 18.0 | 0.7 | 331.6 | 0.0 | 24.9 | 18.3 |
| w32-40-x2 (shares 3:2, 2 games per round) | Label banks NEW/OLD | NEW 10, OLD 10 | 0.0 | 29.2 | 16.6 | 429.8 | 0.0 | 42.9 | 36.9 |
| w32-40-x2 (shares 3:2, 2 games per round) | planned, one order | NEW 12, OLD 8 | 0.0 | 29.2 | 16.6 | 426.6 | 0.0 | 43.1 | 32.8 |
| w32-40-x2 (shares 3:2, 2 games per round) | planned, varied order | NEW 12, OLD 8 | 0.0 | 29.2 | 16.6 | 412.7 | 0.0 | 41.4 | 30.8 |
| g2-50-x3-churn (3 late, 2 leave) | Label banks NEW/OLD/NEW | NEW 12, OLD 6 | 0.0 | 17.2 | 0.0 | 486.6 | 0.0 | 42.9 | 21.7 |
| g2-50-x3-churn (3 late, 2 leave) | planned, one order | NEW 9, OLD 9 | 0.0 | 17.2 | 0.0 | 451.1 | 0.0 | 42.1 | 18.0 |
| g2-50-x3-churn (3 late, 2 leave) | planned, varied order | NEW 9, OLD 9 | 0.0 | 17.2 | 0.0 | 440.9 | 0.0 | 42.9 | 16.3 |
| s3-47-x3 (5/4/3 machines for 12 groups) | Label banks NEW/MID/OLD | MID 6, NEW 6, OLD 6 | 0.0 | 17.6 | 0.0 | 359.8 | 0.0 | 41.5 | 17.5 |
| s3-47-x3 (5/4/3 machines for 12 groups) | planned, one order | MID 6, NEW 6, OLD 6 | 0.0 | 17.6 | 0.0 | 359.0 | 0.0 | 41.9 | 16.4 |
| s3-47-x3 (5/4/3 machines for 12 groups) | planned, varied order | MID 6, NEW 6, OLD 6 | 0.0 | 17.6 | 0.0 | 333.2 | 0.0 | 36.7 | 10.5 |
| s3-64-x3 (5 machines per grouping for 16 groups) | Label banks NEW/MID/OLD | MID 5, NEW 5, OLD 5 | 0.0 | 15.0 | 0.0 | 268.0 | 0.0 | 35.6 | 20.0 |
| s3-64-x3 (5 machines per grouping for 16 groups) | planned, one order | MID 5, NEW 5, OLD 5 | 0.0 | 15.0 | 0.0 | 268.0 | 0.0 | 35.6 | 20.4 |
| s3-64-x3 (5 machines per grouping for 16 groups) | planned, varied order | MID 5, NEW 5, OLD 5 | 0.0 | 15.0 | 0.0 | 205.8 | 0.0 | 24.8 | 12.5 |
| s2-32-x2 (4 machines per grouping for 8 groups) | Label banks MODERN/CLASSIC | CLASSIC 6, MODERN 6 | 0.0 | 17.9 | 1.2 | 153.8 | 0.0 | 22.8 | 14.0 |
| s2-32-x2 (4 machines per grouping for 8 groups) | planned, one order | CLASSIC 6, MODERN 6 | 0.0 | 17.9 | 1.2 | 153.8 | 0.0 | 22.8 | 12.6 |
| s2-32-x2 (4 machines per grouping for 8 groups) | planned, varied order | CLASSIC 6, MODERN 6 | 0.0 | 17.9 | 1.2 | 149.0 | 0.0 | 16.0 | 12.4 |


## Repeat meetings per player (single-game rounds)

Same events and seeds as the first table. For each player present every round, repeat meetings = games against an opponent they had already played. Fewest, typical (median) and most are means over 10 seeds; "most, any seed" is the highest in any seed. Most vs one opponent: the most times any player met the same opponent (mean over seeds). Most 3-player groups: the most any one player had (worst seed). "planner, before the 3-player changes" turns off `LabelPlanner::$cycle_cost` and `LabelPlannedPairing::$balance_three_player_groups`.

| Event | Rounds | Config | Fewest | Typical | Most | Most, any seed | Most vs one opponent | Most 3-player groups |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| mpe-236037 | 24 | today | 8.0 | 11.1 | 14.8 | 16 | 3.3 | 3 |
| mpe-236037 | 24 | proposal 1 | 8.6 | 11.5 | 15.2 | 16 | 2.5 | 1 |
| mpe-236037 | 24 | planner, before the 3-player changes | 9.2 | 13.0 | 16.3 | 18 | 3.0 | 3 |
| mpe-236037 | 24 | planner | 9.8 | 13.1 | 16.8 | 18 | 3.1 | 1 |
| mpe-236037 | 24 | both | 9.9 | 13.6 | 17.5 | 19 | 2.9 | 1 |
| mpe-275183 | 10 | today | 0.0 | 0.0 | 1.6 | 2 | 2.0 | 3 |
| mpe-275183 | 10 | proposal 1 | 0.0 | 0.0 | 1.6 | 2 | 1.9 | 2 |
| mpe-275183 | 10 | planner, before the 3-player changes | 0.0 | 0.0 | 1.6 | 3 | 2.0 | 3 |
| mpe-275183 | 10 | planner | 0.0 | 0.1 | 2.6 | 4 | 2.1 | 2 |
| mpe-275183 | 10 | both | 0.0 | 0.1 | 2.3 | 3 | 2.0 | 2 |
| mpe-286840 | 8 | today | 0.0 | 0.0 | 0.0 | 0 | 1.0 | 1 |
| mpe-286840 | 8 | proposal 1 | 0.0 | 0.0 | 0.0 | 0 | 1.0 | 1 |
| mpe-286840 | 8 | planner, before the 3-player changes | 0.0 | 0.0 | 0.0 | 0 | 1.0 | 2 |
| mpe-286840 | 8 | planner | 0.0 | 0.0 | 0.2 | 1 | 1.2 | 2 |
| mpe-286840 | 8 | both | 0.0 | 0.0 | 0.2 | 1 | 1.2 | 2 |
| labels-even-banks | 18 | today | 7.0 | 9.0 | 12.4 | 14 | 3.0 | 0 |
| labels-even-banks | 18 | proposal 1 | 7.0 | 9.0 | 12.4 | 13 | 2.2 | 0 |
| labels-even-banks | 18 | planner, before the 3-player changes | 7.7 | 10.3 | 13.3 | 15 | 3.1 | 0 |
| labels-even-banks | 18 | planner | 7.7 | 10.3 | 13.3 | 15 | 3.1 | 0 |
| labels-even-banks | 18 | both | 7.9 | 10.7 | 13.8 | 15 | 2.7 | 0 |
| labels-scarce-banks | 18 | today | 15.0 | 15.0 | 17.0 | 18 | 3.3 | 0 |
| labels-scarce-banks | 18 | proposal 1 | 15.0 | 15.0 | 17.1 | 18 | 2.6 | 0 |
| labels-scarce-banks | 18 | planner, before the 3-player changes | 15.0 | 16.2 | 18.9 | 20 | 3.0 | 0 |
| labels-scarce-banks | 18 | planner | 15.0 | 16.3 | 18.6 | 20 | 3.2 | 0 |
| labels-scarce-banks | 18 | both | 15.0 | 16.6 | 19.5 | 21 | 3.0 | 0 |
| scarce-48-4x3 | 18 | today | 7.0 | 9.0 | 12.4 | 14 | 3.0 | 0 |
| scarce-48-4x3 | 18 | proposal 1 | 7.0 | 9.0 | 12.4 | 13 | 2.2 | 0 |
| scarce-48-4x3 | 18 | planner, before the 3-player changes | 7.7 | 10.3 | 13.3 | 15 | 3.1 | 0 |
| scarce-48-4x3 | 18 | planner | 7.7 | 10.3 | 13.3 | 15 | 3.1 | 0 |
| scarce-48-4x3 | 18 | both | 7.9 | 10.7 | 13.8 | 15 | 2.7 | 0 |
| scarce-47-543 | 18 | today | 6.6 | 8.6 | 11.4 | 13 | 3.1 | 4 |
| scarce-47-543 | 18 | proposal 1 | 6.2 | 9.0 | 12.5 | 14 | 2.2 | 2 |
| scarce-47-543 | 18 | planner, before the 3-player changes | 5.7 | 9.1 | 12.7 | 15 | 3.0 | 5 |
| scarce-47-543 | 18 | planner | 7.9 | 10.7 | 13.8 | 15 | 3.1 | 2 |
| scarce-47-543 | 18 | both | 8.0 | 11.0 | 14.3 | 16 | 3.0 | 2 |
| scarce-64-5x3 | 15 | today | 0.0 | 0.1 | 3.9 | 6 | 2.0 | 0 |
| scarce-64-5x3 | 15 | proposal 1 | 0.0 | 0.0 | 3.1 | 5 | 2.0 | 0 |
| scarce-64-5x3 | 15 | planner, before the 3-player changes | 0.0 | 0.9 | 4.0 | 5 | 2.0 | 0 |
| scarce-64-5x3 | 15 | planner | 0.0 | 0.9 | 4.0 | 5 | 2.0 | 0 |
| scarce-64-5x3 | 15 | both | 0.0 | 0.9 | 4.1 | 5 | 2.0 | 0 |
| scarce-32-2labels | 12 | today | 5.0 | 6.4 | 8.9 | 10 | 3.0 | 0 |
| scarce-32-2labels | 12 | proposal 1 | 5.0 | 6.9 | 9.2 | 11 | 2.2 | 0 |
| scarce-32-2labels | 12 | planner, before the 3-player changes | 5.2 | 7.4 | 9.6 | 10 | 3.0 | 0 |
| scarce-32-2labels | 12 | planner | 5.2 | 7.4 | 9.6 | 10 | 3.0 | 0 |
| scarce-32-2labels | 12 | both | 5.3 | 7.6 | 10.0 | 11 | 2.5 | 0 |
| scarce-30-4labels | 16 | today | 15.0 | 16.0 | 17.1 | 18 | 3.6 | 4 |
| scarce-30-4labels | 16 | proposal 1 | 15.0 | 16.0 | 16.5 | 17 | 3.0 | 4 |
| scarce-30-4labels | 16 | planner, before the 3-player changes | 15.2 | 17.0 | 19.6 | 21 | 3.3 | 4 |
| scarce-30-4labels | 16 | planner | 15.5 | 17.8 | 20.5 | 22 | 3.7 | 4 |
| scarce-30-4labels | 16 | both | 15.8 | 17.9 | 20.4 | 21 | 3.6 | 4 |
| scarce-churn | 18 | today | 4.4 | 7.1 | 10.8 | 12 | 3.2 | 3 |
| scarce-churn | 18 | proposal 1 | 4.8 | 7.6 | 11.0 | 13 | 2.3 | 2 |
| scarce-churn | 18 | planner, before the 3-player changes | 5.7 | 8.4 | 12.3 | 14 | 2.9 | 3 |
| scarce-churn | 18 | planner | 5.4 | 9.3 | 12.4 | 14 | 3.1 | 2 |
| scarce-churn | 18 | both | 6.4 | 9.5 | 13.0 | 14 | 2.9 | 2 |
| short-30-3labels | 12 | today | 4.0 | 5.9 | 7.7 | 8 | 3.0 | 4 |
| short-30-3labels | 12 | proposal 1 | 4.2 | 6.3 | 8.9 | 10 | 2.4 | 3 |
| short-30-3labels | 12 | planner, before the 3-player changes | 4.2 | 6.3 | 9.1 | 10 | 2.9 | 5 |
| short-30-3labels | 12 | planner | 5.8 | 8.6 | 11.2 | 12 | 3.0 | 3 |
| short-30-3labels | 12 | both | 5.7 | 8.6 | 11.5 | 12 | 3.0 | 3 |
| w112-48 | 12 | today | 0.0 | 1.0 | 3.5 | 4 | 2.1 | 0 |
| w112-48 | 12 | proposal 1 | 0.0 | 0.4 | 3.6 | 5 | 2.0 | 0 |
| w112-48 | 12 | planner, before the 3-player changes | 0.0 | 1.7 | 4.6 | 5 | 2.2 | 0 |
| w112-48 | 12 | planner | 0.0 | 1.7 | 5.0 | 7 | 2.2 | 0 |
| w112-48 | 12 | both | 0.0 | 1.7 | 4.7 | 6 | 2.0 | 0 |
| w12-32 | 9 | today | 0.0 | 1.6 | 4.4 | 5 | 2.1 | 0 |
| w12-32 | 9 | proposal 1 | 0.0 | 1.7 | 4.3 | 5 | 2.0 | 0 |
| w12-32 | 9 | planner, before the 3-player changes | 0.1 | 2.1 | 4.3 | 5 | 2.4 | 0 |
| w12-32 | 9 | planner | 0.1 | 2.2 | 4.6 | 6 | 2.3 | 0 |
| w12-32 | 9 | both | 0.1 | 2.1 | 5.0 | 7 | 2.0 | 0 |
| w32-40 | 10 | today | 0.0 | 1.0 | 3.4 | 4 | 2.1 | 0 |
| w32-40 | 10 | proposal 1 | 0.0 | 0.6 | 3.0 | 4 | 2.0 | 0 |
| w32-40 | 10 | planner, before the 3-player changes | 0.0 | 1.0 | 3.6 | 4 | 2.0 | 0 |
| w32-40 | 10 | planner | 0.0 | 1.0 | 3.8 | 6 | 2.0 | 0 |
| w32-40 | 10 | both | 0.0 | 1.0 | 3.3 | 5 | 2.1 | 0 |
| w321-54 | 12 | today | 0.0 | 0.0 | 1.7 | 3 | 2.0 | 3 |
| w321-54 | 12 | proposal 1 | 0.0 | 0.0 | 2.1 | 4 | 2.0 | 2 |
| w321-54 | 12 | planner, before the 3-player changes | 0.0 | 0.1 | 3.0 | 4 | 2.1 | 3 |
| w321-54 | 12 | planner | 0.0 | 1.0 | 3.4 | 4 | 2.0 | 2 |
| w321-54 | 12 | both | 0.0 | 0.9 | 3.3 | 4 | 2.0 | 2 |
| w211-66-churn | 8 | today | 0.0 | 0.0 | 0.0 | 0 | 1.0 | 1 |
| w211-66-churn | 8 | proposal 1 | 0.0 | 0.0 | 0.0 | 0 | 1.0 | 1 |
| w211-66-churn | 8 | planner, before the 3-player changes | 0.0 | 0.0 | 0.2 | 2 | 1.1 | 2 |
| w211-66-churn | 8 | planner | 0.0 | 0.0 | 0.5 | 2 | 1.3 | 2 |
| w211-66-churn | 8 | both | 0.0 | 0.0 | 0.5 | 2 | 1.3 | 2 |
