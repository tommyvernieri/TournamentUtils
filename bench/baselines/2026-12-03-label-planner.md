# Benchmark results

PHP 8.3.6, Intel(R) Xeon(R) Processor @ 2.10GHz, 10 seeds per scenario, run 2026-12-03 05:20 UTC.

## Upstream proposals alone and together (single-game rounds)

today = BalancedGreedyPairing + BalancedArena, labels ignored. proposal 1 = BalancedGreedyPairingFair + BalancedGreedyArenaFair, labels ignored. planner = label planner with opponent mixing and 3-player balance, then BalancedGreedyPairing + BalancedArena per label. both = label planner with opponent mixing and 3-player balance, then BalancedGreedyPairingFair + BalancedGreedyArenaFair per label. Means over seeds, except 3p spread (worst seed). 3p spread: most minus fewest 3-player groups among players present every round. Behind 2+: players with 2 or more 3-player groups more than the fewest. ms/round: pairing (with planning) plus arena time per round.

| Event | Config | Label off | Worst gap | Distinct opp | Opp repeats | Machine repeats | Unused machines | 3p spread | Behind 2+ | Waits | Time | ms/round |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| mpe-236037 | today | 58.2 | 12 | 59.3 | 333.5 | 93.2 | 1.6 | 3 | 2.9 | 0.0 | 39.4 | 164.2 |
| mpe-236037 | proposal 1 | 57.2 | 11 | 59.1 | 340.2 | 0.0 | 0.7 | 1 | 0.0 | 0.0 | 39.4 | 21.8 |
| mpe-236037 | planner | 0.0 | 1 | 57.7 | 384.5 | 14.5 | 0.8 | 3 | 3.3 | 0.0 | 39.4 | 55.8 |
| mpe-236037 | both | 0.0 | 1 | 57.5 | 392.5 | 0.6 | 0.6 | 1 | 0.0 | 0.0 | 39.4 | 9.3 |
| mpe-275183 | today | 30.8 | 6 | 28.6 | 3.0 | 4.0 | 2.8 | 2 | 0.6 | 0.0 | 15.1 | 22.5 |
| mpe-275183 | proposal 1 | 32.3 | 8 | 28.6 | 2.9 | 0.0 | 0.1 | 1 | 0.0 | 0.0 | 15.1 | 5.3 |
| mpe-275183 | planner | 0.0 | 1 | 28.5 | 4.6 | 0.0 | 2.3 | 3 | 1.6 | 0.0 | 14.9 | 12.3 |
| mpe-275183 | both | 0.0 | 1 | 28.4 | 6.8 | 0.0 | 0.3 | 1 | 0.0 | 0.0 | 14.9 | 4.5 |
| mpe-286840 | today | 38.7 | 7 | 23.2 | 0.0 | 0.0 | 27.5 | 1 | 0.0 | 0.0 | 12.2 | 2.2 |
| mpe-286840 | proposal 1 | 40.7 | 8 | 23.2 | 0.0 | 0.0 | 0.0 | 1 | 0.0 | 0.0 | 12.2 | 0.8 |
| mpe-286840 | planner | 0.0 | 1 | 23.2 | 0.0 | 0.0 | 28.1 | 2 | 1.1 | 0.0 | 12.0 | 2.9 |
| mpe-286840 | both | 0.0 | 1 | 23.2 | 0.1 | 0.0 | 0.0 | 2 | 1.0 | 0.0 | 12.0 | 1.5 |
| labels-even-banks | today | 42.6 | 10 | 44.9 | 218.1 | 70.7 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 83.2 |
| labels-even-banks | proposal 1 | 42.6 | 9 | 44.8 | 220.2 | 0.3 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 13.3 |
| labels-even-banks | planner | 0.0 | 1 | 43.6 | 249.4 | 16.1 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 28.1 |
| labels-even-banks | both | 0.0 | 1 | 43.3 | 257.0 | 9.9 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 6.5 |
| labels-scarce-banks | today | 34.9 | 10 | 38.6 | 307.2 | 154.9 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 63.0 |
| labels-scarce-banks | proposal 1 | 32.8 | 7 | 38.6 | 308.9 | 74.7 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 11.6 |
| labels-scarce-banks | planner | 0.0 | 1 | 37.7 | 326.9 | 139.4 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 24.6 |
| labels-scarce-banks | both | 0.0 | 1 | 37.5 | 329.1 | 134.6 | 0.0 | 0 | 0.0 | 0.0 | 27.7 | 5.2 |
| scarce-48-4x3 | today | 41.7 | 8 | 44.9 | 218.1 | 351.9 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 83.7 |
| scarce-48-4x3 | proposal 1 | 39.8 | 7 | 44.8 | 220.2 | 292.5 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 13.3 |
| scarce-48-4x3 | planner | 0.0 | 1 | 43.6 | 249.4 | 329.1 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 35.3 |
| scarce-48-4x3 | both | 0.0 | 1 | 43.3 | 257.0 | 311.1 | 0.0 | 0 | 0.0 | 0.0 | 28.0 | 6.9 |
| scarce-47-543 | today | 40.3 | 9 | 44.2 | 203.9 | 342.0 | 0.0 | 4 | 6.7 | 0.0 | 28.0 | 76.6 |
| scarce-47-543 | proposal 1 | 39.4 | 6 | 43.8 | 213.5 | 286.9 | 0.0 | 1 | 0.0 | 0.0 | 28.0 | 12.0 |
| scarce-47-543 | planner | 0.0 | 1 | 42.4 | 209.5 | 264.8 | 0.0 | 4 | 27.0 | 18.0 | 32.9 | 35.8 |
| scarce-47-543 | both | 0.0 | 1 | 41.9 | 222.2 | 255.4 | 0.0 | 3 | 2.7 | 18.0 | 33.6 | 8.5 |
| scarce-64-5x3 | today | 52.4 | 8 | 44.3 | 21.9 | 223.5 | 0.0 | 0 | 0.0 | 15.0 | 31.1 | 57.5 |
| scarce-64-5x3 | proposal 1 | 50.4 | 6 | 44.6 | 13.4 | 122.6 | 0.0 | 0 | 0.0 | 15.0 | 30.1 | 7.9 |
| scarce-64-5x3 | planner | 0.0 | 1 | 44.0 | 31.7 | 163.3 | 0.0 | 0 | 0.0 | 15.0 | 31.1 | 27.6 |
| scarce-64-5x3 | both | 0.0 | 1 | 44.1 | 29.8 | 154.3 | 0.0 | 0 | 0.0 | 15.0 | 32.1 | 4.4 |
| scarce-32-2labels | today | 20.9 | 7 | 29.4 | 105.2 | 149.7 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 26.4 |
| scarce-32-2labels | proposal 1 | 19.4 | 5 | 29.3 | 107.9 | 132.8 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 7.3 |
| scarce-32-2labels | planner | 0.0 | 1 | 28.6 | 119.0 | 144.6 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 20.9 |
| scarce-32-2labels | both | 0.0 | 1 | 28.5 | 120.0 | 137.0 | 0.0 | 0 | 0.0 | 0.0 | 17.9 | 5.5 |
| scarce-30-4labels | today | 26.5 | 6 | 28.9 | 237.9 | 199.4 | 0.0 | 2 | 8.5 | 0.0 | 23.3 | 43.7 |
| scarce-30-4labels | proposal 1 | 26.0 | 5 | 28.9 | 237.9 | 180.5 | 0.0 | 1 | 0.0 | 0.0 | 23.3 | 9.5 |
| scarce-30-4labels | planner | 0.0 | 1 | 27.6 | 257.5 | 196.2 | 0.0 | 2 | 7.7 | 0.0 | 22.0 | 19.8 |
| scarce-30-4labels | both | 0.0 | 1 | 27.4 | 260.7 | 192.9 | 0.0 | 2 | 5.0 | 0.0 | 22.0 | 6.6 |
| scarce-churn | today | 37.4 | 7 | 44.0 | 168.9 | 321.9 | 0.0 | 2 | 2.4 | 6.0 | 30.6 | 72.1 |
| scarce-churn | proposal 1 | 36.7 | 7 | 43.8 | 173.5 | 262.9 | 0.0 | 1 | 0.0 | 6.0 | 31.3 | 12.1 |
| scarce-churn | planner | 0.0 | 1 | 42.8 | 199.6 | 301.0 | 0.0 | 3 | 10.5 | 6.0 | 31.2 | 52.6 |
| scarce-churn | both | 0.0 | 1 | 42.0 | 218.6 | 286.4 | 0.0 | 1 | 0.0 | 6.0 | 30.6 | 9.7 |
| short-30-3labels | today | 24.6 | 6 | 27.8 | 86.7 | 80.0 | 0.0 | 3 | 12.7 | 0.0 | 17.3 | 47.9 |
| short-30-3labels | proposal 1 | 22.8 | 6 | 27.3 | 94.5 | 53.9 | 0.0 | 1 | 0.0 | 0.0 | 17.3 | 7.4 |
| short-30-3labels | planner | 0.0 | 1 | 25.6 | 96.4 | 67.2 | 0.0 | 2 | 4.8 | 0.0 | 16.9 | 15.9 |
| short-30-3labels | both | 0.0 | 1 | 25.2 | 101.9 | 62.2 | 0.0 | 2 | 3.3 | 0.0 | 16.9 | 6.8 |


## Unequal shares (director's ratio per grouping)

Added 2026-12-03, same machine, 10 seeds, same columns as the table above. Synthetic single-game events where the director gives each grouping a share (`$grouping_weights`), with machines roughly in proportion to the shares. w112-48: 48 players, 12 rounds, NEW:MID:OLD = 1:1:2 on 3/3/6 machines. w12-32: 32 players, 9 rounds, NEW:OLD = 1:2 on 3/6 machines. w32-40: 40 players, 10 rounds, NEW:OLD = 3:2 on 6/4 machines. w321-54: 54 players, 12 rounds, NEW:MID:OLD = 3:2:1 on 7/5/3 machines. w211-66-churn: 66 players, 8 rounds, NEW:MID:OLD = 2:1:1 on 8/4/4 machines, 4 players join in round 3 and 3 leave in round 6 (their game counts aren't a multiple of 4, so they are within 1 of their share, which shows as Label off). "Label off" counts players whose mix differs from the most common mix among players with the same number of games; with shares, the planner's target mix is the ratio. With equal shares the planner's choices are unchanged (identical plans in 1,377 random rounds).

| Event | Config | Label off | Worst gap | Distinct opp | Opp repeats | Machine repeats | Unused machines | 3p spread | Behind 2+ | Waits | Time | ms/round |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| w112-48 | today | 40.3 | 7 | 35.1 | 22.3 | 145.2 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 39.9 |
| w112-48 | proposal 1 | 37.6 | 6 | 35.3 | 17.6 | 93.6 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 8.1 |
| w112-48 | planner | 0.0 | 1 | 34.3 | 41.4 | 114.8 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 25.5 |
| w112-48 | both | 0.0 | 1 | 34.3 | 40.0 | 109.7 | 0.0 | 0 | 0.0 | 0.0 | 19.0 | 5.8 |
| w12-32 | today | 19.6 | 5 | 25.4 | 25.7 | 66.7 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 26.7 |
| w12-32 | proposal 1 | 16.8 | 4 | 25.3 | 26.5 | 48.6 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 4.9 |
| w12-32 | planner | 0.0 | 1 | 24.9 | 34.1 | 56.3 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 15.8 |
| w12-32 | both | 0.0 | 1 | 24.8 | 34.9 | 54.2 | 0.0 | 0 | 0.0 | 0.0 | 12.4 | 4.3 |
| w32-40 | today | 24.2 | 7 | 29.1 | 18.9 | 96.5 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 29.8 |
| w32-40 | proposal 1 | 23.2 | 5 | 29.3 | 13.8 | 67.9 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 5.9 |
| w32-40 | planner | 0.0 | 1 | 28.9 | 22.8 | 79.6 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 18.0 |
| w32-40 | both | 0.0 | 1 | 28.9 | 23.0 | 76.7 | 0.0 | 0 | 0.0 | 0.0 | 15.1 | 3.9 |
| w321-54 | today | 45.1 | 7 | 34.5 | 5.0 | 123.0 | 0.0 | 2 | 0.9 | 0.0 | 19.0 | 40.4 |
| w321-54 | proposal 1 | 43.8 | 6 | 34.5 | 5.2 | 55.0 | 0.0 | 1 | 0.0 | 0.0 | 19.0 | 8.6 |
| w321-54 | planner | 0.0 | 1 | 34.0 | 17.4 | 75.3 | 0.0 | 3 | 11.4 | 4.0 | 21.7 | 28.1 |
| w321-54 | both | 0.0 | 1 | 34.0 | 17.7 | 70.5 | 0.0 | 1 | 0.0 | 4.0 | 22.2 | 7.4 |
| w211-66-churn | today | 51.7 | 7 | 22.6 | 0.0 | 41.5 | 0.0 | 1 | 0.0 | 3.0 | 13.2 | 11.7 |
| w211-66-churn | proposal 1 | 50.8 | 6 | 22.6 | 0.0 | 6.6 | 0.0 | 1 | 0.0 | 3.0 | 13.4 | 1.1 |
| w211-66-churn | planner | 2.3 | 1 | 22.5 | 0.2 | 15.4 | 0.0 | 2 | 2.1 | 6.0 | 14.8 | 8.4 |
| w211-66-churn | both | 2.4 | 1 | 22.5 | 1.8 | 11.1 | 0.0 | 2 | 0.6 | 5.9 | 14.8 | 3.4 |

## Through LabelPlannedPairing and LabelPlannedArena

Added 2026-12-03. The planner and both configurations now run through the
two wrapper classes, one pairing call and one arena call per round, as MPE
would call them. Rerun of every event above with 10 seeds: every value
except ms/round is identical to the tables above, which ran the planner,
then the pairing class and the arena class once per grouping.

## Rounds of several games

Added 2026-12-03, same machine, 20 seeds, `php bench/run.php --suite=planner --only=-x`. Single-game results above are unchanged (w32-40 rerun with 10 seeds: identical apart from ms/round). Time is the same queue model as above; it gives every game the same random length distribution whatever its grouping, so it doesn't show New games being longer. Every group plays the same groupings in each round in all three configurations, so longer games don't make one group's round longer than another's.

Label banks = BalancedGreedyPairing, then the director's fixed grouping order for every round (shown per event), groups sharing a machine when a grouping is short, as MPE does. planned = LabelPlannedPairing + LabelPlannedArena with the same machines: each round's groupings are chosen from the players' counts and the shares, the same for every group; "one order" plays them in the same order for every group, "varied order" lets groups play them in a different order when a grouping is short of machines (the default). Mix: games per grouping of the players present every round (all of them have the same mix in every row). Means over seeds.

| Event | Config | Mix | Label off | Distinct opp | Opp repeats | Machine repeats | Unused machines | Time | ms/round |
| --- | --- | --- | --- | --- | --- | --- | --- | --- | --- |
| g2-32-x3 (2 groupings, 3 games per round) | Label banks NEW/OLD/NEW | NEW 12, OLD 6 | 0.0 | 17.9 | 1.2 | 338.2 | 0.0 | 31.5 | 18.1 |
| g2-32-x3 (2 groupings, 3 games per round) | planned, one order | NEW 9, OLD 9 | 0.0 | 17.9 | 1.2 | 325.6 | 0.0 | 32.3 | 18.5 |
| g2-32-x3 (2 groupings, 3 games per round) | planned, varied order | NEW 9, OLD 9 | 0.0 | 17.9 | 1.2 | 323.8 | 0.0 | 33.6 | 21.4 |
| g2-40-x2-scarce (3 New machines for 10 groups) | Label banks NEW/OLD | NEW 6, OLD 6 | 0.0 | 18.0 | 0.1 | 181.6 | 0.0 | 29.6 | 11.5 |
| g2-40-x2-scarce (3 New machines for 10 groups) | planned, one order | NEW 6, OLD 6 | 0.0 | 18.0 | 0.1 | 181.6 | 0.0 | 29.6 | 12.2 |
| g2-40-x2-scarce (3 New machines for 10 groups) | planned, varied order | NEW 6, OLD 6 | 0.0 | 18.0 | 0.1 | 158.9 | 0.0 | 25.6 | 17.4 |
| g3-48-x2 (3 groupings, 2 games per round) | Label banks NEW/MID | MID 6, NEW 6 | 0.0 | 18.0 | 0.0 | 238.2 | 4.0 | 29.8 | 13.8 |
| g3-48-x2 (3 groupings, 2 games per round) | planned, one order | MID 4, NEW 4, OLD 4 | 0.0 | 18.0 | 0.0 | 150.3 | 0.0 | 29.6 | 11.5 |
| g3-48-x2 (3 groupings, 2 games per round) | planned, varied order | MID 4, NEW 4, OLD 4 | 0.0 | 18.0 | 0.0 | 145.3 | 0.0 | 26.8 | 12.8 |
| g3-48-x3 (4 machines per grouping for 12 groups, like test event 287030) | Label banks NEW/MID/OLD | MID 6, NEW 6, OLD 6 | 0.0 | 18.0 | 0.0 | 356.6 | 0.0 | 39.2 | 16.3 |
| g3-48-x3 (4 machines per grouping for 12 groups, like test event 287030) | planned, one order | MID 6, NEW 6, OLD 6 | 0.0 | 18.0 | 0.0 | 356.6 | 0.0 | 39.2 | 17.7 |
| g3-48-x3 (4 machines per grouping for 12 groups, like test event 287030) | planned, varied order | MID 6, NEW 6, OLD 6 | 0.0 | 18.0 | 0.0 | 331.0 | 0.0 | 25.3 | 31.4 |
| w12-36-x3 (shares 1:2, 3 games per round) | Label banks NEW/OLD/OLD | NEW 6, OLD 12 | 0.0 | 18.0 | 0.7 | 352.8 | 0.0 | 39.6 | 18.6 |
| w12-36-x3 (shares 1:2, 3 games per round) | planned, one order | NEW 6, OLD 12 | 0.0 | 18.0 | 0.7 | 342.9 | 0.0 | 33.3 | 19.9 |
| w12-36-x3 (shares 1:2, 3 games per round) | planned, varied order | NEW 6, OLD 12 | 0.0 | 18.0 | 0.7 | 331.3 | 0.0 | 24.9 | 21.1 |
| w32-40-x2 (shares 3:2, 2 games per round) | Label banks NEW/OLD | NEW 10, OLD 10 | 0.0 | 29.2 | 16.6 | 429.8 | 0.0 | 42.9 | 33.0 |
| w32-40-x2 (shares 3:2, 2 games per round) | planned, one order | NEW 12, OLD 8 | 0.0 | 29.2 | 16.6 | 426.6 | 0.0 | 43.1 | 32.2 |
| w32-40-x2 (shares 3:2, 2 games per round) | planned, varied order | NEW 12, OLD 8 | 0.0 | 29.2 | 16.6 | 412.1 | 0.0 | 41.2 | 34.1 |
| g2-50-x3-churn (3 late, 2 leave) | Label banks NEW/OLD/NEW | NEW 12, OLD 6 | 0.0 | 17.2 | 0.0 | 486.6 | 0.0 | 42.9 | 18.2 |
| g2-50-x3-churn (3 late, 2 leave) | planned, one order | NEW 9, OLD 9 | 0.0 | 17.2 | 0.0 | 451.1 | 0.0 | 42.1 | 18.6 |
| g2-50-x3-churn (3 late, 2 leave) | planned, varied order | NEW 9, OLD 9 | 0.0 | 17.2 | 0.0 | 440.5 | 0.0 | 43.2 | 24.1 |
| s3-47-x3 (5/4/3 machines for 12 groups) | Label banks NEW/MID/OLD | MID 6, NEW 6, OLD 6 | 0.0 | 17.6 | 0.0 | 359.8 | 0.0 | 41.5 | 15.3 |
| s3-47-x3 (5/4/3 machines for 12 groups) | planned, one order | MID 6, NEW 6, OLD 6 | 0.0 | 17.6 | 0.0 | 359.0 | 0.0 | 41.9 | 15.6 |
| s3-47-x3 (5/4/3 machines for 12 groups) | planned, varied order | MID 6, NEW 6, OLD 6 | 0.0 | 17.6 | 0.0 | 333.1 | 0.0 | 36.5 | 28.7 |
| s3-64-x3 (5 machines per grouping for 16 groups) | Label banks NEW/MID/OLD | MID 5, NEW 5, OLD 5 | 0.0 | 15.0 | 0.0 | 268.0 | 0.0 | 35.6 | 16.2 |
| s3-64-x3 (5 machines per grouping for 16 groups) | planned, one order | MID 5, NEW 5, OLD 5 | 0.0 | 15.0 | 0.0 | 268.0 | 0.0 | 35.6 | 19.4 |
| s3-64-x3 (5 machines per grouping for 16 groups) | planned, varied order | MID 5, NEW 5, OLD 5 | 0.0 | 15.0 | 0.0 | 201.4 | 0.0 | 24.8 | 32.2 |
| s2-32-x2 (4 machines per grouping for 8 groups) | Label banks MODERN/CLASSIC | CLASSIC 6, MODERN 6 | 0.0 | 17.9 | 1.2 | 153.8 | 0.0 | 22.8 | 14.6 |
| s2-32-x2 (4 machines per grouping for 8 groups) | planned, one order | CLASSIC 6, MODERN 6 | 0.0 | 17.9 | 1.2 | 153.8 | 0.0 | 22.8 | 12.4 |
| s2-32-x2 (4 machines per grouping for 8 groups) | planned, varied order | CLASSIC 6, MODERN 6 | 0.0 | 17.9 | 1.2 | 149.3 | 0.0 | 16.0 | 17.8 |

