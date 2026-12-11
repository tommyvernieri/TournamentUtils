# MPE tournament export

`Export-MpeTournament.ps1` pulls a tournament's settings, players, arenas,
rounds, games and standings from the Match Play API and writes an
anonymized JSON file that `bench/replay.php` can read.

Rules (see [docs/background/mpe-access-rules.md](../../docs/background/mpe-access-rules.md)): only the
owner runs it, on their own computer, with their own API token.

```powershell
powershell -ExecutionPolicy Bypass -File .\Export-MpeTournament.ps1 210709 202988
```

- `-Ratings` adds each player's Match Play rating from before the event
  (`rating`, `ratingRd` on the anonymized player), for calibrating rating-based
  models. It reads Match Play's published ratings files (the CDN CSVs the API
  documentation points to; not the API), cached one copy a day in the temp
  folder, never in the repository, since they hold names. The rating is the
  player's last change dated before the event's day, else their latest rating
  when its last rating period is before that day too (else none). A change
  dated before the event can't include it, whether the date is the rating
  period or the day Match Play processed it (about a week after the event).
  The RD is advanced to the event's day the way Match Play does (it grows each
  day without play: c = 2, max 75), since the files only update it when the
  rating changes. Ratings are rounded (to 10, RD to 5) so a value can't be
  looked up in those files. If the files' columns aren't the
  ones it expects, it stops and shows only their header row.

  ```powershell
  powershell -ExecutionPolicy Bypass -File .\Export-MpeTournament.ps1 -Ratings 277725 279085 280385
  ```
- Pingolf (and best game) results are single player games, one per player per
  hole. For those formats, or any tournament without multi-player games, the
  export adds them as `singlePlayerGames` (from
  `/api/tournaments/{id}/single-player-games`, 500 a page).
- The token comes from `$env:MATCHPLAY_API_TOKEN`, or a hidden prompt. It is
  never written to disk.
- Player ids become `P001`, `P002`, ... (numbered by seed). Names, IFPA
  numbers, user ids, locations and similar fields are removed. Arena ids and
  machine names are kept.
- Any leftover number equal to a real player id is replaced with `"?P"` and
  its path is listed in `export.warnings`. Check that list, and skim the file,
  before committing it.
- `export.rawKeys` lists the field names of each object type, so field names
  can be confirmed without keeping raw data.
- Throttled to at most one request every 2 seconds (30 per minute, a quarter
  of the API's general limit), at most 20 tournaments and 50 pages per list
  per run. A 429 or 5xx waits (honoring `Retry-After`) and retries up to 3
  times. One tournament is about 5 requests (6 for pingolf).
