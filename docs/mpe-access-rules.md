# Rules for accessing Match Play Events

This repository contains code that was lifted from (and is maintained for)
[Match Play Events](https://matchplay.events/) (MPE). That does **not** grant
permission to use the MPE website. Anyone working on this project, human or AI
assistant, must follow these rules.

## The rules

1. **Never access the MPE website directly.** No browsing, page fetching,
   scraping, crawling, headless-browser automation, or screenshotting of
   `matchplay.events` or its subdomains.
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
  file, and anonymizes it (player names replaced with stable opaque ids)
  before anything is shared or committed. Only anonymized fixtures may be
  committed.
- **Be a good API citizen.** Cache responses locally, throttle requests, and
  only fetch what the benchmark needs.
- **When in doubt, don't fetch.** Ask the project owner, or work from data
  they provide.
