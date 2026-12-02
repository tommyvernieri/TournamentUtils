# Rules for accessing Match Play Events

This repository contains code that was lifted from (and is maintained for)
[Match Play Events](https://matchplay.events/) (MPE). That does **not** grant
permission to use the MPE website. Anyone working on this project, human or AI
assistant, must follow these rules.

## The rules

1. **Never access the MPE website directly.** No browsing, page fetching,
   scraping, crawling, headless-browser automation, or screenshotting of
   `matchplay.events` or its subdomains. **One exception:** the public API
   documentation at <https://docs.matchplay.events/> may be read.
2. **The MPE API is the only allowed way to get MPE data.**
3. **Only call the API from code that runs under the project owner's control:**
   - code running locally on the project owner's own machine, or
   - code the project owner builds and deploys themselves,

   configured with **the project owner's own Match Play API key**.
4. **AI assistants (for example Claude in a cloud session) must not call the
   MPE API themselves.** They may write the code that calls it; the project
   owner runs it.
5. **API keys never enter the repository.** Read the key from an environment
   variable (suggested name: `MATCHPLAY_API_TOKEN`) or an untracked local
   config file listed in `.gitignore`. Never paste a key into an issue, PR,
   chat, log, or fixture.

## What this means in practice

- **Benchmarks and tests use synthetic data by default.** The benchmark
  harness (see [benchmark-plan.md](benchmark-plan.md)) generates its own
  tournaments.
- **Real tournament data comes from an exporter the owner runs.** A small
  local script calls the API with the owner's key, writes a JSON scenario
  file, and anonymizes it (player names and every player identifier replaced with synthetic stable ids)
  before anything is shared or committed. Only anonymized fixtures may be
  committed.
- **No real player names or identifiers in the repo.** Anything a script
  captures (fixtures, scenarios, logs, benchmark output) must replace player
  names **and** MPE player ids, user ids (`claimedBy`), IFPA numbers, and
  any other identifier with synthetic stable ids before it is committed. The
  same goes for tournament names and ids that could identify a private event.
  Ratings may be kept only when detached from any identifier. Do not commit
  screenshots of MPE either.
- **Ratings data counts as MPE data.** Match Play ratings come from the API
  (`GET /api/ratings?userIds=…`) or from MPE's published ratings CSV. Either
  one is fetched only by the owner's tooling, never by an assistant.
- **Be a good API citizen.** The documented limits are generally 120
  requests per minute and 22,000 per day, with lower limits on some endpoints. Cache responses locally, throttle requests, and
  only fetch what the benchmark needs. The project owner's
  [TournamentCompanionForMatchPlay](https://github.com/tommyvernieri/TournamentCompanionForMatchPlay)
  repo already has a throttled MPE client with a live-request safety switch
  and a sample-data name scrubber. An exporter should reuse those.
- **Nothing goes upstream without review.** Changes leave this fork for the
  upstream `haugstrup/tournamentutils` repo only after the project owner has
  reviewed a preview of the exact PR (see
  [algorithm-improvement-plan.md](algorithm-improvement-plan.md#phase-4-deliver-upstream-only-after-owner-review)).
- **When in doubt, don't fetch.** Ask the project owner, or work from data
  they provide.
