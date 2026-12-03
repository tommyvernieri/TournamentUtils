# Test events to check two assumptions about live MPE

Two small test events the owner can run on MPE to check assumptions 4 and 7
in [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md). Use made-up
player names. Export each event with `tools/mpe-export` as usual and drop the
JSON in `fixtures/mpe-tests/`. While running them, write down what you
clicked and when (a short note per round is enough), because the export
can't show which options were ticked in the Start next round dialog.

## Assumption 7: does "Combined algorithm (experimental)" drop players?

**Done: yes, both bugs are live.** Event A (287112): 9 players became
3 + 3 and 5 players one group of 3. Event B (287116): every combined group
played one machine for all 3 games. See
[mpe-replay-findings.md](mpe-replay-findings.md).

If live MPE runs `BalancedPlayerArenaPairing` as it is upstream, a 9-player
round comes back as two groups of 3, and 3 players get no game.

**Event A (dropped players)**

| Setting | Value |
| --- | --- |
| Format | Group match play |
| Players | 9 |
| Machines | 6, no labels |
| Player pairing | Balanced pairing |
| Arena assignment | Balanced |
| Matches each round | 1 |
| Rounds | 3 |

1. Start round 1 normally, without the combined checkbox (the checkbox may
   only be offered from round 2). Enter any results.
2. Start round 2 with **Combined algorithm (experimental)** ticked.
   Note how many groups appear and whether any player has no game. If MPE
   shows an error or refuses, note the exact message.
3. If round 2 placed everyone, withdraw or disable 4 players (5 left) and
   start round 3 with the checkbox ticked. Upstream code makes one group of
   3 there and leaves 2 players out.
4. Export.

Reading it: two groups of 3 in round 2 means the bug is live. Three groups
of 3 means MPE guards against it or runs fixed code. An error means MPE
checks the result.

**Event B (same machine twice in a group)**

| Setting | Value |
| --- | --- |
| Format | Group match play |
| Players | 16 |
| Machines | 6, no labels |
| Player pairing | Balanced pairing |
| Arena assignment | Balanced |
| Matches each round | 3 |
| Rounds | 4 |

Rounds 2 to 4 with the combined checkbox ticked, entering all results before
starting the next round. Each round needs 4 different machines per game
slot out of 6, so upstream code gives some group the same machine twice in a
round fairly often; the separate classes never do (0 of 40 group-rounds in
287023 and 287025). One repeat is enough to confirm the bug is live.

## Assumption 4: how does a waiting group get its machine?

**Answered by Event C (test event 287186).** A waiting game gets a machine
only when the director clicks its **Assign arena** button and picks
"Automatically pick arena", "Any <label> arena" or a specific machine. In
287186 three waiting groups were assigned one at a time with 4 machines
free, and every pick fits `ArenaSelector`. The first pick rules out
`BalancedArena`'s cost (it would have picked a different machine). Details
in [mpe-replay-findings.md](mpe-replay-findings.md#test-event-287186-how-a-waiting-group-gets-its-machine).
The setup below is kept for reference.

In 287025 we saw that when a round starts while machines are busy, some
groups wait with no machine. We think MPE later gives each waiting game a
machine with `ArenaSelector`: a free machine none of the group has played,
picked at random, else the one the group has played least.

The catch: if only one machine is free when the waiting game gets its
machine, every method picks that one, so the test tells us nothing. We need
a moment with a waiting game and **at least two free machines**, where the
group has played one and not the other. Steps 4 to 7 below set that up.

**Event C**

| Setting | Value |
| --- | --- |
| Format | Group match play |
| Players | 16 |
| Machines | 6, no labels |
| Player pairing | Balanced pairing |
| Arena assignment | Balanced |
| Matches each round | 1 |
| Rounds | 5 |

Optional: run it only if we need to tell `ArenaSelector` apart from other
methods. With 6 machines and 2 set inactive there are 4 active machines,
and each round has 4 groups.

1. **Rounds 1 and 2.** Start round 1 and enter all 4 results. Do the same
   for round 2.
2. **Start round 3**, but don't enter any results yet.
3. **Set 2 machines inactive.** Pick 2 machines that no round-3 game is on.
   With 6 machines and 4 games there are always 2 like that. Set them to
   inactive.
4. **Finish one round-3 game.** Enter the result for exactly 1 of the 4
   round-3 games. Leave the other 3 open. This frees 1 machine.
5. **Start round 4.** Only 1 machine is free, so 1 group gets it and 3 groups
   wait with no machine. Write down which groups wait.
6. **Free several machines.** Set the 2 inactive machines back to active,
   and enter the results for 2 more round-3 games. Leave the last round-3
   game open. That gives 4 free machines while 3 groups wait. Write down
   which machines are free.
7. **Assign the waiting games one at a time.** For each waiting game, click
   its **Assign arena** button and pick "Automatically pick arena". Write down the
   machine it got, in order. Don't pick a machine by hand.
8. **Export now**, then finish the event normally and export again at the
   end. (The export script throttles itself, so two runs are fine.)

Reading it: for each waiting group we compare the machine it got with the
free machines at that moment and the group's history. If it got a machine
nobody in the group had played while one they had played was free, that
fits `ArenaSelector` (and `BalancedArena`). If it got the one they had
played, MPE isn't using history for late assignment. Telling `ArenaSelector`
apart from `BalancedArena` needs a case where they disagree, which we'll look
for in the export; your note of what triggered the assignment matters as
much as the data.
