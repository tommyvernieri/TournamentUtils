# MPE tournament export

`Export-MpeTournament.ps1` pulls a tournament's settings, players, arenas,
rounds, games and standings from the Match Play API and writes an
anonymized JSON file that `bench/replay.php` can read.

Rules (see [docs/background/mpe-access-rules.md](../../docs/background/mpe-access-rules.md)): only the
owner runs it, on their own computer, with their own API token.

```powershell
powershell -ExecutionPolicy Bypass -File .\Export-MpeTournament.ps1 210709 202988
```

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
  times. One tournament is about 5 requests.
