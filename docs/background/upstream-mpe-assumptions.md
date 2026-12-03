# How live MPE uses this library: what we know and what we assume

Match Play Events (MPE) runs on private code that calls the classes in this
library. We can't see that code. Everything below comes from three sources:

- **Replay:** real events exported through the MPE API (by the owner, with
  their own key) and replayed against each class in this repo
  ([mpe-replay-findings.md](mpe-replay-findings.md)).
- **Test event:** small events the owner ran on MPE on purpose to answer one
  question (fixtures in `fixtures/mpe-tests/`).
- **UI text:** what the tournament director settings and the "Start next
  round" dialog say, from the owner's screenshots, plus the upstream git
  history.

The upstream previews
([greedy arena](../archive/upstream-preview-greedy-arena.md),
[combined-algorithm fix](../archive/upstream-preview-combined-fix.md),
[fair pairing](../archive/upstream-preview-fair-pairing.md),
[Label banks in lanes](../archive/upstream-preview-label-banks.md)) depend on the
rows below. The point of this page is that the MPE author can read down the
**Assumed** list and say "no, that's not how it works" before any change is
reviewed on its merits.

## Status labels

| Label | Meaning |
| --- | --- |
| Confirmed | Several real events or a purpose-built test event fit this and rule out the alternative we checked. Still "consistent with", not proof of which file runs: MPE could run a private copy that differs. |
| Owner | The project owner saw it in MPE's UI or was told it by the MPE author. Not checked against data. |
| Inferred | Our best reading, with no direct evidence. |
| Unknown | We have no evidence either way. |

## Which file runs for each setting

| MPE setting or situation | Library file we think runs | Status | Evidence |
| --- | --- | --- | --- |
| Player pairing: **Balanced pairing** | `BalancedGreedyPairing` | Confirmed | Replay of 4 events (233031, 282604, 272804, 255774): repeat opponent pairs fall inside the greedy class's range in 40 of 40 rounds, and inside `BalancedPairing`'s range in 9 of 40. 233031: 1 actual repeat, greedy median 0, `BalancedPairing` median 552. |
| Arena assignment: **Balanced** | `BalancedArena` (random restarts), **not** `BalancedGreedyArena` | Confirmed | Replay of 6 events: repeat machine plays fall inside `BalancedArena`'s range in 58 of 69 rounds, inside `BalancedGreedyArena`'s in 18 of 69. 233031: 330 actual, `BalancedArena` median 302, greedy median 0. Test event 287023: actual 92, `BalancedArena` median 92. |
| A group never gets the same machine twice in one round | Both arena classes already guarantee this | Confirmed | Test events 287023 and 287025: 0 of 40 group-rounds had a repeat. Picking each game's machine on its own would show none only 0.04% and 0.5% of the time. |
| All games of a round start together | One call for the whole round | Confirmed | 202988: all 35 games of a round have the same start time. |
| Director starts a round while some machines are still busy | Arenas given only from free machines; the rest of the groups get no machine and wait | Confirmed | Test event 287025, round 6: 2 of 5 machines free, two groups got both of them, the other two groups got none. |
| A waiting game gets a machine later | Not automatic: the director clicks the game's **Arena** button and picks "Automatically pick arena", "Any <label> arena" or a specific machine. The automatic picks fit `ArenaSelector` (one game, a random machine nobody in the group has played, else the least-played), with free machines filtered by label for "Any <label>" | Owner + Test event | Owner's screenshot of the Select arena dialog. Test event 287112: an automatic pick with all 6 machines free chose one of the 3 machines neither player had played. Test event 287186 (Event C): three waiting groups assigned one at a time with 4 machines free; all three picks fit `ArenaSelector`, and the first rules out `BalancedArena`'s cost. Which class runs is still inferred from behavior. |
| Opponent history passed to pairing | Every game created in this tournament, finished or not | Confirmed | Test event 287025, round 7: "completed games only" is ruled out (actual cost 371 against a simulated range of 282 to 301). Can't separate "games with a machine" from "all games". |
| Arena history passed to arena assignment | Same as opponent history (every game created) | Inferred | Only pairing was tested. |
| `amount` passed to arena classes | The "Matches each round" setting (`gamesPerRound`) | Inferred | Matches the games per group seen in every export. |
| `available_arenas` | Active machines not currently in use | Inferred | Inactive machines never show up in new games; busy ones don't either (287025). Machines turned off part way through can't be seen in exports. |
| Arena assignment: **Label banks** (API `category_banks`) | Private code, not in this repo | Owner + Replay | The director picks a label per game slot; every group plays that slot on a machine with that label (236037: game 1 `NEW`, game 2 `OLD`, game 3 `MID` in every round). Two groups sometimes share a machine in the same slot (236037: 2 times, 275183: 1 time), which neither arena class here ever does. Test event 287030 (12 groups, 4 machines per label): every group used the same label order and each machine went to 3 groups in every slot, with no staggering and no alignment of shared machines across slots ([upstream-preview-label-banks.md](../archive/upstream-preview-label-banks.md)). |
| Arena assignment: **Arena banks (balanced)** | Probably a balanced arena class choosing among bank ids | Inferred | No export uses it. |
| **Balanced pairing / arenas across series** | The same balanced classes, with history from every event in the series | Inferred | Setting text only. No export uses it. |
| Start next round: **Limit arenas to a category** | Filters `available_arenas` to one label, then the normal arena class | Inferred | Setting text only. |
| Start next round: **Combined algorithm (experimental)** | `BalancedPlayerArenaPairing`, unpatched, output used as returned | Confirmed | Test event 287112: with the checkbox on, 9 players came back as 3 + 3 (3 players with no game) and 5 players as a single group of 3, exactly what the upstream class returns. No error, no fallback. Test event 287116 (3 matches per round): every group got the same machine in all 3 games, as the upstream class does. Also the checkbox text, and upstream history (the author merged it in PR #12 and then renamed its arguments). |
| Head-to-head play with an odd number of players | A pairing class that gives one player a bye (a 1-player group), as the pairing classes here do. Not the combined class, whose groups-of-2 option would make a 3-player group | Owner | The owner has seen MPE give the odd player a bye and can export an example. |
| Pace match play | Pairing like `BalancedGreedyPairing`, arenas like `BalancedArena` | Confirmed (one event) | 272804: pairing inside the greedy range 10 of 10 rounds, arenas inside `BalancedArena`'s range 8 of 10. |
| Player pairing: **Swiss** | `AdjacentPairing` on current standings | Owner | |
| Player pairing: **Tiered swiss** | `GroupTieredSwissPairing`, extended or replaced in private code | Replay | 202988 ran 20 tiered rounds, beyond the 3 to 6 round maps in this repo. A reminder that MPE's code is not always the same as this repo. |

## Assumptions the previews rely on

Each item says which preview depends on it and what changes if it's wrong.
These are the questions for the MPE author.

1. **MPE calls the library classes as they are in this repo** (upstream
   `cfa66a9`), not private copies with different logic. Both previews.
   If MPE has its own copy of `BalancedArena` or `BalancedPlayerArenaPairing`,
   the patch would have to go there instead.
2. **The "Balanced" arena setting constructs `BalancedArena` in one place**,
   so switching to `BalancedGreedyArena` is a one-line change. Greedy arena
   preview. If several code paths construct it (late assignment, series,
   arena banks), each one would switch, or we should list which should.
3. **Label banks doesn't call `BalancedArena`.** Greedy arena preview. The
   machine sharing within a slot says it isn't using either arena class as
   written. If it does call `BalancedArena` somewhere (for example per
   group), the swap would change Label banks too.
4. **"Automatically pick arena" for one game uses `ArenaSelector`, not
   `BalancedArena`.** Greedy arena preview. Checked by behavior: the owner
   confirmed that a waiting game only gets a machine when the director
   clicks its Assign arena button, so this is a separate, one-game path,
   and in test event 287186 its picks fit `ArenaSelector` and not
   `BalancedArena`'s cost (see
   [mpe-replay-findings.md](mpe-replay-findings.md#test-event-287186-how-a-waiting-group-gets-its-machine)).
   Only the author can confirm the code path. If it did use `BalancedArena`
   with one group, the swap would change that path too;
   `BalancedGreedyArena` accepts the same input, so it would still work.
5. **MPE leaves `BalancedArena`'s iteration count at the default (1000)
   and sets `skip_list` the same way for both classes.** Greedy arena
   preview. The speed comparison assumes the defaults.
6. **Arena history counts every created game.** Greedy arena preview. The
   tie-breaker toward the least-played machine sums `$arena_plays`, so it
   counts whatever MPE passes. Nothing breaks either way.
7. **The "Combined algorithm (experimental)" checkbox calls
   `BalancedPlayerArenaPairing` with `group_size` 4 and `amount` =
   `gamesPerRound`, and uses its groups and arenas as returned.**
   Combined-fix preview. **Confirmed** by test events 287112 (MPE left 3 of
   9 players and 2 of 5 players without a game, with no error or fallback)
   and 287116 (with 3 matches per round, 8 of 8 groups got the same machine
   for all 3 games, and the machines chosen follow arena history).
8. **When the checkbox is on, the round's pairing and arena settings are
   not used.** Combined-fix preview. Doesn't change the fix, only how much
   it matters.
9. **Run time on MPE's servers scales like it does here** (PHP 8.3 CLI on a
   shared cloud machine). Greedy arena preview. The claim is relative
   (greedy-with-patch versus `BalancedArena`, same machine), so this matters
   only if MPE's PHP setup favors one style of code a lot.

10. **"Balanced pairing" constructs `BalancedGreedyPairing` in one place,
    with the default 100 iterations.** Fair-pairing preview. If several
    paths construct it (series, late rounds), each would switch, or we
    should list which should.
11. **`$previously_matched` has one entry per game played together, and
    `$three_player_group_counts` counts rounds (not games) in a 3-player or
    2-player group.** Fair-pairing preview. The class works out each
    player's rounds played from these two, to space out late arrivals'
    3-player groups. If either is counted differently, the worked-out rounds
    are off: late arrivals would be ranked a little wrong, but the
    3-player rule among players who played every round is unaffected.
12. **For "across series", the history and the 3-player counts cover the
    same events.** Fair-pairing preview. If the history covers the series
    but the counts cover one event, set `$infer_rounds = false` for that
    setting.

13. **Label banks is the only setting that keeps the IFPA grouping rule
    today.** Label planner proposal. With single-game rounds and the
    "Balanced" settings, replays and the API show no grouping logic. If MPE
    has another way to keep the rule, the proposal's problem statement
    needs revising.
14. **Each machine's labels are available when a round is generated**, as a
    list or a string the code can split. Label planner proposal. Label
    banks and "Limit arenas to a category" use labels, so MPE has them
    somewhere; we don't know their form.
15. **`$arena_plays` counts every game a player has played in this event,
    on every machine, including machines later deactivated or removed.**
    Label planner proposal. The planner counts games per grouping from it,
    and in single-game rounds also uses its total as games played. A
    missing game would let a player's grouping counts drift.
16. **"Automatically pick arena" for a waiting game can call
    `LabelPlannedArena` with the grouping labels.** Label planner proposal.
    Nothing new is stored on the game: the class works out the game's
    grouping from its players' counts, which haven't changed since the
    round was planned. Whether that code path can pass the arena labels
    and grouping labels is unknown.
17. **MPE accepts the same machine for two groups in one game of a
    multi-game round from a library call.** Label planner proposal, rounds
    of several games. Label banks does this in MPE's own code when a label
    has fewer machines than groups (test event 287030); whether MPE handles
    it when an arena class returns it is unknown.

## How the owner could check some of these without the author

Exact setups are in [mpe-test-events.md](mpe-test-events.md).

- Assumption 7: done (287112, 287116). Both bugs are live.
- Assumption 11: in a test event with 3 games per round, export it and
  count opponent entries per game (the export has one record per game).
  Checking what MPE passes in `$three_player_group_counts` needs the author.
- Assumption 4: done by behavior (287112, 287186). The picks fit
  `ArenaSelector`; only the author can confirm the code path.
