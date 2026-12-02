# Proposal for the MPE author (not sent)

This is the one place to start. It pulls together the earlier upstream
previews into a single proposal that a busy, careful maintainer can say yes
to. Nothing here has been sent: per [mpe-access-rules.md](mpe-access-rules.md),
nothing goes upstream until the project owner has reviewed it.

## The recommendation in plain words

1. **Lead with a bug he can see, not with a new algorithm.** The "Combined
   algorithm (experimental)" checkbox is broken on live MPE today: test event
   287112 left 3 of 9 players, then 2 of 5, without a game, and in 287116
   every group played one machine for all 3 games. That is concrete,
   reproducible and already hurting anyone who ticks the box.
2. **Offer one small PR that fixes it by replacing what the checkbox runs.**
   The new class, `BalancedGreedyPlayerArenaPairing`, has the same
   constructor and output as `BalancedPlayerArenaPairing`, so the change on
   MPE's side is one class name. Inside, it just calls his own
   `BalancedGreedyPairing` and `BalancedGreedyArena` back to back, code he
   wrote and already trusts. No existing setting changes and no default
   changes, and switching back is the same one line.
3. **Keep everything else for later, one decision at a time.** Fairer
   3-player groups (PR 2) and Label banks in lanes (PR 3) come only after
   PR 1 lands and has been used. Skill mix and the label planner are not
   proposed at all for now.
4. **Make the case checkable without trusting us.** Every claim in the PR
   comes with a command he can run in a few minutes on a clean checkout:
   the unit tests, a random-input check, and a benchmark against both the
   current checkbox and the current default.

So the first ask is small: "Your experimental checkbox drops players. Here
is a ~120-line class built from your two greedy classes that fixes it, plus
a speed patch to `BalancedGreedyArena`. Want to try it behind the checkbox?"

## Why this shape

**Opt-in behind an existing experimental switch.** The checkbox is already
labelled experimental, is chosen per round by the director, and is rarely
used, so it is the lowest-risk place to try new code on live events. If TDs
like it, he can later point the default "Balanced" settings at the same
classes (two one-line changes in MPE, no further PR) or never do so.

**Compose, don't chain subclasses.** The earlier previews built a chain
(`BalancedGreedyPairing` → `Fair` → `Mix`) plus a separate arena patch,
which asks him to understand several classes before trying anything. The
new class is a thin wrapper with two properties, `$pairing_class` and
`$arena_class`, that name the steps it runs. PR 1 uses his own classes;
PR 2 adds one subclass and changes one line to use it. The deepest chain
anyone has to read is one level, and `Mix` stays in this fork.

**One PR per decision, with commits he can review on their own.** Seven
small PRs would cost him seven context switches, and several of them only
matter together (the arena speed patch changes nothing users see unless
something calls `BalancedGreedyArena`). One big PR would mix the safe part
with the part that has a trade-off (`BalancedGreedyPairingFair` costs a few
extra repeat meetings in small, crowded leagues). So:

| PR | What he decides | Size | When |
| --- | --- | --- | --- |
| **1. Fix the combined checkbox** | Point the checkbox at the new class | 2 src files (1 new, ~120 lines; 1 patched, about 70 lines changed), 1 test file. Two commits: the new class, then the arena patch. | Now |
| 2. Fair 3-player groups | Use them in the checkbox class (and later, if he likes, in "Balanced pairing") | 1 new src file (~470 lines) + tests, 1-line change to the PR 1 class | After PR 1 has been used |
| 3. Label banks in lanes | Call `LabelBanksArena` from Label banks | 1 new src file (~190 lines) + tests | Separately, any time after PR 1 |

**Not proposed for now:**

- The fix to `BalancedPlayerArenaPairing` itself
  ([upstream-preview-combined-fix.md](upstream-preview-combined-fix.md)).
  PR 1 makes it unnecessary for MPE. It stays ready if he'd rather keep the
  old class and patch it.
- The fix to two existing comparison tests (they pass seat numbers instead
  of player ids). Mention it, don't send it.
- Skill mix ([skill-mix.md](skill-mix.md)): needs MPE to pass standings, a
  new input.
- The label planner ([label-arena-results.md](label-arena-results.md)):
  needs a new planning step in MPE's round generation.

## The case for PR 1

The three questions a careful maintainer will ask, and how he can check
each answer himself.

### Is the code reliable?

- **It is his code.** With its default classes the new class returns
  exactly what calling `BalancedGreedyPairing` and then
  `BalancedGreedyArena` by hand returns for the same random state (2,000
  random cases, 0 differences: `php bench/check-checkbox.php`).
- **Invariants on random inputs.** Over 2,000 random events per
  configuration (1 to 60 players, 0 to 30 machines, 1 to 3 games per round,
  random and even inconsistent histories): every player is placed exactly
  once, a group never gets a machine twice, no machine goes to two groups in
  the same game, and a group goes without a machine only when none is free.
  Same command.
- **The arena patch is two independent steps.** The speed part alone makes
  exactly the same choices as today's class (`php bench/check-fast-arena.php`,
  and [upstream-preview-greedy-arena-speed.diff](upstream-preview-greedy-arena-speed.diff)
  shows it on its own). The tie-breaker only reorders machines that already
  cost the same.
- **Unit tests.** Upstream `cfa66a9` plus PR 1 passes the full suite
  (92 tests, 15 runs in a row, no failures), with no existing test changed.
  The new test file covers every field size from 1 to 21 plus 50, the 5, 9
  and 13 player cases the old class gets wrong, the output shape against
  `BalancedPlayerArenaPairing`, machines with 3 games per round, too few
  machines, and history.
- **Writing the checks found two edge cases.** `BalancedGreedyPairingFair`
  warned with 1 or 2 players; that is fixed and tested (PR 2). The existing
  greedy arena classes treat arena id `0` as "no machine"; that is
  unchanged and harmless for MPE, whose arena ids start at 1.

### Is it fast?

From [upstream/checkbox-benchmark.md](upstream/checkbox-benchmark.md)
(`php bench/checkbox.php`), PR 1 against what the checkbox runs today:

| Event | Median ms per round, today → PR 1 | Worst round, today → PR 1 |
| --- | --- | --- |
| 18-player league night | 72 → 7 | 149 → 10 |
| 16 players, 3 games per round | 481 → 1.5 | 653 → 11 |
| 32 players, 3 games per round | 64 → 5 | 4,221 → 25 |
| 128 players, 3 games per round | 35 → 1.1 | 8,755 → 20 |

It is also at least as fast as MPE's default "Balanced" path in every row
but one (13 players: worst round 6.2 ms against 5.8 ms), and the arena patch
is what makes that true: without it, 128 players with 3 games per round
has a 314 ms worst round against the default's 131 ms. Earlier benchmarks
of the patch alone ([benchmark-results.md](benchmark-results.md)): 200
back-to-back league nights, arena CPU 6.7 s → 0.5 s.

### Will it make users angry?

- **Nothing changes until he changes the class name**, and then only for
  rounds where a director ticks the experimental checkbox. Switching back is
  the same one line.
- **The users who tick it today are the ones getting hurt.** Players left
  without a game and groups playing one machine all round are the two most
  visible failures a pairing can have; PR 1 removes both (players left out:
  3 and 4 per round → 0; "group got the same machine twice": up to 92 per
  event → 0).
- **Quality is the same or better on everything else.** Repeat opponents
  are about the same as today's checkbox and the default (it uses the
  default's own pairing class). Repeat machine plays drop sharply with
  several games per round (128 players, 3 games: 432 today → 62).
- **Output is the same shape**, so MPE's round view, printouts and
  scorekeeping need no change. 3-player groups come last, as with
  "Balanced pairing".
- **Rollout he can watch.** The project owner can run the same kind of test
  events on MPE (as 287112 and 287116 were) and a few real league nights with
  the checkbox, and report back before anyone suggests touching defaults.

## What MPE's own code would change

One line: where the "Combined algorithm (experimental)" checkbox constructs
`BalancedPlayerArenaPairing`, construct `BalancedGreedyPlayerArenaPairing`
with the same arguments.

What we assume about that call, which he can confirm or correct (full list
with evidence: [upstream-mpe-assumptions.md](upstream-mpe-assumptions.md)):

1. The checkbox runs `BalancedPlayerArenaPairing` as it is upstream, with
   groups of 4 and `amount` = matches per round. (Confirmed by test events
   287112 and 287116.)
2. It is never used with groups of 2. (With 2 and an odd field, the new
   class gives one player a bye, as "Balanced pairing" does, where the old
   class made a 3-player group.)
3. MPE reads `players` and `arenas` from each returned group. The new class
   also fills `size` and `cost` like the old one, but its `cost` is the sum
   of the pairing and arena costs, so the numbers differ.

## Draft message to the MPE author

> Hi, I've been testing the pairing and arena classes against real events
> exported through the API. I found that the "Combined algorithm
> (experimental)" checkbox leaves players out on live MPE: in test event
> 287112, a 9-player round came back as two groups of 3 and a 5-player
> round as one group of 3, with no error. In 287116 (3 matches per round),
> every group played one machine for all 3 games.
>
> I have a small PR that fixes it without touching any existing setting: a
> new class, `BalancedGreedyPlayerArenaPairing`, with the same constructor
> and output as `BalancedPlayerArenaPairing`, that just runs your
> `BalancedGreedyPairing` and `BalancedGreedyArena` back to back. Switching
> the checkbox to it is a class-name change. A second commit makes
> `BalancedGreedyArena` faster with several games per round (it picks the
> same machines) and prefers the least-played machine on ties. Tests,
> random-input checks and a benchmark are in the PR, each one command to
> run. Would you like me to open it?

## Draft pull request description (PR 1)

> **Fix the combined checkbox: add BalancedGreedyPlayerArenaPairing**
>
> `BalancedPlayerArenaPairing` leaves players out at 5, 9 and 13 players
> and can give a group the same machine for every game of a round. Both
> happen on live Match Play Events (test events 287112 and 287116).
>
> This PR adds a replacement with the **same constructor and output**, so
> the "Combined algorithm (experimental)" checkbox can switch to it by
> changing the class name. Nothing else changes until you do.
>
> 1. **Add `BalancedGreedyPlayerArenaPairing`** (new file, ~120 lines): runs
>    `BalancedGreedyPairing`, then `BalancedGreedyArena` on its groups, both
>    unchanged, and returns the old class's shape. Every player is placed,
>    and a group never gets a machine twice.
> 2. **Patch `BalancedGreedyArena`**: costs and play totals are computed once
>    per `build()` instead of in every iteration (same choices as before),
>    and among machines with the same cost the least-played one wins (ties
>    stay random). Same constructor and output. Without this, the new class
>    is slower than the default path for large events with several games
>    per round; with it, it is faster in every case I measured.
>
> **Check it yourself** (from the repo root, PHP 8):
>
> - `vendor/bin/phpunit`: 92 tests, no existing test changed.
> - [`bench/check-checkbox.php`](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/check-checkbox.php)
>   from my fork: the new class equals the two greedy classes called by
>   hand, and holds its invariants on 2,000 random events.
> - [`bench/checkbox.php`](https://github.com/tommyvernieri/TournamentUtils/blob/master/bench/checkbox.php):
>   quality and time per round against the current checkbox and the default
>   "Balanced" path ([results](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream/checkbox-benchmark.md)).
>
> **What I assumed about Match Play Events**, since I can't see that code:
> the checkbox constructs `BalancedPlayerArenaPairing` in one place, with
> groups of 4 and `amount` = matches per round, and reads `players` and
> `arenas` from each group. Please correct me if not.
>
> More detail in my fork:
> [the proposal](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-proposal.md),
> [what I know and assume about how MPE uses this library](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/upstream-mpe-assumptions.md),
> and [the test events](https://github.com/tommyvernieri/TournamentUtils/blob/master/docs/mpe-replay-findings.md).

## The patches

Each file is a `git format-patch` series against upstream `cfa66a9`, applied
in order with `git am`. The full suite passes after each one.

| File | Commits | Detail |
| --- | --- | --- |
| [upstream/pr1-checkbox.patch](upstream/pr1-checkbox.patch) | New class; `BalancedGreedyArena` patch | This doc, [upstream-preview-greedy-arena.md](upstream-preview-greedy-arena.md) for the arena patch's evidence |
| [upstream/pr2-fair-pairing.patch](upstream/pr2-fair-pairing.patch) | `BalancedGreedyPairingFair`, used by the PR 1 class | [upstream-preview-fair-pairing.md](upstream-preview-fair-pairing.md), [three-player-groups.md](three-player-groups.md) |
| [upstream/pr3-label-banks.patch](upstream/pr3-label-banks.patch) | `LabelBanksArena` | [upstream-preview-label-banks.md](upstream-preview-label-banks.md), [label-arena-results.md](label-arena-results.md) |

To review one as a branch: `git checkout cfa66a9 && git am docs/upstream/pr1-checkbox.patch`.

## Later, if PR 1 goes well

- **PR 2** changes one line in the PR 1 class to use fair 3-player groups,
  and adds that class. He can then also try it as "Balanced pairing" (one
  class name), or not.
- **Defaults.** Once TDs have used the checkbox, he may point "Balanced"
  arena assignment at `BalancedGreedyArena` (one class name; replays show it
  cuts repeat machine plays by about 95% in large events). That's his call
  and needs no PR.
- **PR 3** stands alone and can go whenever Label banks queues come up. Its
  optional `stagger` mode could be dropped from the upstream version to keep
  it smaller, since MPE's round view can't show it.
