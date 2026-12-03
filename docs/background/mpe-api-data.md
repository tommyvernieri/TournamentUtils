# Data available from the Match Play API

This summarizes what the benchmark exporter can get from the Match Play API.
Sources: the public API docs at <https://docs.matchplay.events/> and the
models in the project owner's
[TournamentCompanionForMatchPlay](https://github.com/tommyvernieri/TournamentCompanionForMatchPlay)
client (`src/MatchPlayEvents.Client/Models`). Many of its fields were checked
against real responses. The public docs list endpoints and query parameters
but do not publish response field names, so field names here come from the
companion client. Confirm any field marked *unconfirmed* against a real
response before relying on it.

Access follows [mpe-access-rules.md](mpe-access-rules.md): only the owner's
own code calls the API, using the owner's key.

## Basics

- Base URL `https://api.matchplay.events/`, sent with
  `Authorization: Bearer <token>`. The API is read-only.
- Limits: generally 120 requests per minute and 22,000 per day, with lower
  limits on some endpoints. Resolve endpoints take at most 25 ids, and the
  games list takes at most 50 ids.

## What the grouping and arena work needs

| Need | Where it comes from | Fields |
| --- | --- | --- |
| Format and settings | `GET /api/tournaments/{id}` | `type` (for example `group_bracket`, `bracket`), `gamesPerRound`, `arenaAssignment` (seen: `balanced`, `manual`), `playerOrderOpen`, `pointsMap` |
| Players | `GET /api/tournaments/{id}?includePlayers=true` | `playerId`, `ifpaId`, `claimedBy` (the MPE user id used for ratings), `tournamentPlayer.seed`, `tournamentPlayer.status` (`active` or `inactive`), `tournamentPlayer.labels` (a list) |
| Arenas | `GET /api/tournaments/{id}?includeArenas=true` | `arenaId`, `name`, `tournamentArena.status` (`active` or `inactive`). Arena labels: the docs say the tournament arena resolve endpoint includes "arena labels"; the field name is *unconfirmed* |
| Rounds | `GET /api/tournaments/{id}/rounds` | `roundId`, `index`, `status`, `createdAt`, `completedAt` |
| Games (the actual pairings and machines) | `GET /api/tournaments/{id}/games` | `gameId`, `roundId`, `arenaId`, `index`, `set`, `playerIds`, `resultPositions`, `resultPoints`, `status`. The documented `GET /api/games?tournaments=…` list leaves out `playerIds` and results, so use the tournament-scoped endpoint |
| Ratings | `GET /api/ratings?userIds=…` (keyed by `claimedBy`) or the published ratings CSV | `rating`, `rd`, `lowerBound`, `ratingClass`, `ifpaId` |
| IFPA rank | IFPA's own API (the companion repo has a client) | rank, by `ifpaId` |
| Completed-event summaries | `/api/tournaments/{id}/summary/arenas`, `/summary/player-arenas`, `/summary/matches` | per-arena and per-player arena play counts (completed events only) |

## What this tells us about the current algorithms

- **Labels and in-tournament results exist on MPE's side.** Player labels and
  arena labels are tournament-level features in MPE, and standings so far are
  computed every round. So the new optional inputs proposed in
  [algorithm-improvement-plan.md](algorithm-improvement-plan.md)
  (`player_standings`, `arena_labels`) map to data MPE already holds. Player
  ratings are also available through the API and the ratings CSV, but they
  come from other tournaments, so pairing must not use them (only the TD's
  round 1 seeding may).
- **Settings are exposed, class names are not.** The tournament object has
  `pairing`, `seeding`, `firstRoundPairing`, `playerOrder` and
  `arenaAssignment` (confirmed on real responses, see
  [mpe-replay-findings.md](mpe-replay-findings.md)), but not which class
  implements each. The mapping from MPE formats to `TournamentUtils` classes has to
  come from the MPE author or be inferred by replaying real events through
  each class and comparing the results.
- **Real events can be replayed.** `games` with `playerIds` and `arenaId` per
  round give the full opponent, 3-player, and machine history that the
  balanced classes take as input. So the benchmark can compare "what MPE
  produced" with "what each algorithm would produce" round by round.
