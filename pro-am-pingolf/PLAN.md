# Pro-Am Pingolf: handicap plan

A just-for-fun Pro-Am overlay on an IFPA pingolf tournament. Everyone plays the
normal pingolf event and the IFPA results use the gross (actual) strokes. The
overlay takes the same scorecards and adds handicaps and teams. It changes
nothing about how anyone plays.

Status: design draft. The numbers marked **TBD** are fitted from the eight
local pingolf events once they are exported (step 1 below).

## 1. Data needed (you run this)

Pingolf scores are "single player games" in Match Play (one per player per
hole), which the exporter didn't fetch before. It does now. From
`tools/mpe-export`, on your own computer:

```powershell
powershell -ExecutionPolicy Bypass -File .\Export-MpeTournament.ps1 -Ratings 132221 266941 261988 253472 235995 224737 81470 222446
```

Then check `export.warnings` in each file and commit the files from
`tools/mpe-export/out/` to `fixtures/mpe-pingolf/` (or send them to me).

- `-Ratings` attaches each player's Match Play rating from before the event.
  Pingolf results never feed Match Play ratings, so the rating is an
  independent predictor: no leakage.
- The ratings history file covers only the past year, so the older events
  (81470, 132221, maybe 222446/224737) will have few rated players. They still
  help with hole-level questions (how strokes spread, how often the stroke
  limit is hit).

## 2. The handicap

### Idea

A player's handicap is the number of strokes per hole they are expected to
lose to a scratch player, predicted from their rating before the event.
Because it is fixed from ratings before play starts, nobody can sandbag on the
day.

### Model

For player *p* on hole *h*:

    strokes(p, h) = hole difficulty(h) + skill(p) + luck

and skill is predicted from rating:

    skill(p) = f(rating(p))

`f` is fitted on the exported events: per hole, take each player's strokes
minus the hole's field average, then fit against rating. Start with a straight
line, `f = β × (R_scratch − R)`, and check the binned averages for a curve
(the stroke limit squeezes weak players' scores, so the line may flatten at
the bottom). **β is TBD**, in strokes per hole per rating point.

- **Handicap per hole**: `HPH(p) = allowance × β × (R_scratch − R_p)`, never
  below 0, capped at **TBD** (around 2 strokes a hole).
- **R_scratch**: the rating of the highest rated player in the field (or a
  fixed value such as the top pro's), so the best player gets 0.
- **Allowance**: golf uses less than 100% so the better player keeps a small
  edge and the handicap can't overshoot. Pick it from the data (section 4);
  expect something like 80–90%.
- **Event handicap**: `HPH × number of holes`, shown to one decimal. Decimals
  are fine because the overlay is a spreadsheet/script, not a paper card: no
  stroke index or hole-by-hole stroke allocation needed.
- **Net score**: `gross strokes − HPH` on each hole.

### Players without a Match Play rating

In order: their IFPA rating converted to the Match Play scale (fit the
conversion on players who have both), else a provisional handicap equal to
the cap. Ratings with a large RD (new players) are less certain, so using the
lower bound (`rating − 2·RD`, as Match Play does for divisions) for them gives
them a slightly larger handicap; decide whether that's the friendly or the
strict choice.

### Why ratings and not past pingolf scores

Pingolf history is thin (most players have a few events at most) and is
measured on different machines and targets each time. Ratings exist for
nearly everyone and are set before the event. If the data shows ratings
explain pingolf poorly, a fallback is to blend in a player's past pingolf
form, weighted by how many holes we have for them. That needs the exporter to
link a player across events, which it deliberately doesn't do today, so it is
a later step only if needed.

## 3. Pro-Am teams

Each team is one pro and one am (or one pro and two ams if the field is
lopsided). Pros play off their gross score (or a small handicap relative to
the top pro); ams get their handicap.

**Recommended scoring: net best ball.** On each hole the team scores the
better of the pro's gross and the am's net strokes. Totals summed over the
holes; lowest wins.

- The am matters on every hole: with a fair handicap their net is roughly
  even with the pro's gross, so either can carry a hole.
- A pro's blow-up hole can be rescued by the am, and the reverse: this is the
  fun of a pro-am.
- Alternative if you want it simpler: team score = pro gross + am net total.

**Pairing**: with good handicaps any pairing is fair in expectation, so a blind
draw at check-in is fine and fun. For a balanced draw, snake the pros
(strongest first) against the ams (largest handicap first).

**Individual net prize**: the same numbers also give an individual net
leaderboard for anyone, if you want a second side prize.

## 4. Checking the handicap on past events

Before using it, replay the eight events with the fitted handicap:

1. For each event, compute every player's net total.
2. Split players into rating thirds. Count each third's share of top-3 net
   finishes; with a fair handicap each third gets about a third. Repeat by
   resampling holes to see the noise.
3. Raise or lower the allowance until the shares are flat, with a slight
   edge left to the top third if you want that.
4. Replay the Pro-Am: form random teams from each event's field, score net
   best ball, and check that no pro/am rating combination wins far more than
   its share.

This also tells us how much of pingolf is skill versus luck at local events:
if ratings explain little of the strokes, the handicap should stay small.

## 5. Running it on the day

- Before: list players and ratings, mark pros and ams, compute handicaps,
  draw teams. Publish the handicap list before play so it's transparent.
- During: a small script you run reads the live pingolf scorecards with your
  API key (single player games, polled no more than about once a minute) and
  prints the net and team leaderboards (CSV/HTML for a screen). A spreadsheet
  version that takes the single-player-games CSV export works as a manual
  fallback.
- Official IFPA results stay the gross Match Play standings, untouched.

## Open questions

1. Who counts as a pro and who as an am? (For example the state championship
   qualifiers versus everyone else, a rating line, or an IFPA rank line.)
2. Team shape: one pro plus one am, or one pro plus several ams?
3. Format of the pingolf event itself: number of holes, stroke limit, and how
   targets are set. The handicap is per hole, so it scales with the hole
   count, but the stroke limit affects the cap.
4. Should pros also get a small handicap relative to the top pro, or all play
   scratch?
