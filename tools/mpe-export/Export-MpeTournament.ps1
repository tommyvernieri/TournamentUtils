<#
.SYNOPSIS
  Export Match Play Events tournaments as anonymized JSON fixtures.

.DESCRIPTION
  Run this on your own computer with your own Match Play API token. It reads
  the token from $env:MATCHPLAY_API_TOKEN, or asks for it (hidden input) when
  that is not set. The token is never written to disk.

  For each tournament id it fetches the tournament (with players, arenas and
  banks), its rounds, games and standings, then replaces every player id with
  a synthetic id (P001, P002, ...) and removes names, IFPA numbers, user ids
  and other personal fields before writing <OutDir>/tournament-<id>.json.

  Arena ids and machine names are kept: they are not personal data and are
  needed to measure machine variety.

  Anything that still looks like a real player id after anonymizing is
  replaced with "?P" and listed under export.warnings, so it can be checked.

  With -Ratings it also adds each player's Match Play rating from before the
  event (rating, ratingRd), read from Match Play's published ratings files
  (the CDN CSVs its API documentation points to, not the API). The RD is
  advanced to the event's day. Both are rounded so a value can't be looked up
  in those files: ratings to 10, RD to 5.

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File Export-MpeTournament.ps1 210709 202988

.EXAMPLE
  powershell -ExecutionPolicy Bypass -File Export-MpeTournament.ps1 -Ratings 277725 279085 280385
#>
# No param block on purpose: every argument is a tournament id.
$OutDir = Join-Path $PSScriptRoot 'out'
$BaseUrl = 'https://api.matchplay.events'

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version 2

# Windows PowerShell 5.1 defaults to old TLS versions the API refuses.
[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12

# Tournament ids: every argument (spaces or commas), else ask. -Ratings is the one switch.
$WithRatings = $false
$idArgs = @()
foreach ($a in $args) {
  if ([string]$a -match '^-{1,2}ratings$') { $WithRatings = $true } else { $idArgs += [string]$a }
}
$idText = $idArgs -join ' '
if (-not $idText.Trim()) { $idText = Read-Host 'Tournament ids (separated by spaces)' }
$TournamentId = @()
foreach ($part in ($idText -split '[,\s]+')) {
  if ($part -match '^\d+$') { $TournamentId += [int]$part }
}
if ($TournamentId.Count -eq 0) { throw 'No tournament ids given.' }
Write-Host "Tournaments: $($TournamentId -join ', ')"

$token = $env:MATCHPLAY_API_TOKEN
if (-not $token) {
  $secure = Read-Host -AsSecureString 'Match Play API token (input hidden)'
  $token = [Runtime.InteropServices.Marshal]::PtrToStringAuto(
    [Runtime.InteropServices.Marshal]::SecureStringToBSTR($secure))
}
if (-not $token) { throw 'No API token given.' }
$headers = @{ Authorization = "Bearer $token"; Accept = 'application/json' }

# ---------- HTTP ----------

# Throttling: at most one request every 2 seconds (30 per minute, a quarter
# of the API's general 120 per minute limit). On 429 or 5xx, wait (honoring
# Retry-After) and retry up to 3 times, then stop.
$script:MinGapMs = 2000
$script:LastRequest = [DateTime]::MinValue
$script:RequestCount = 0

function Invoke-Api([string]$path) {
  $uri = "$BaseUrl$path"
  for ($attempt = 1; $attempt -le 4; $attempt++) {
    $elapsed = ([DateTime]::UtcNow - $script:LastRequest).TotalMilliseconds
    if ($elapsed -lt $script:MinGapMs) { Start-Sleep -Milliseconds ([int]($script:MinGapMs - $elapsed)) }
    $script:LastRequest = [DateTime]::UtcNow
    $script:RequestCount++
    Write-Host "  GET $path"
    try {
      return Invoke-RestMethod -Uri $uri -Headers $headers -Method Get
    } catch {
      $code = Get-StatusCode $_
      if (($code -ne 429 -and $code -lt 500) -or $attempt -eq 4) { throw }
      $wait = 30 * $attempt
      try {
        $ra = $_.Exception.Response.Headers['Retry-After']
        if ($ra) { $wait = [Math]::Max($wait, [int]$ra) }
      } catch { }
      Write-Host "  HTTP $code, waiting $wait s before retrying"
      Start-Sleep -Seconds $wait
    }
  }
}

function Get-StatusCode($err) {
  try { return [int]$err.Exception.Response.StatusCode } catch { return 0 }
}

function Get-Items($resp) {
  if ($null -ne $resp -and $resp.PSObject.Properties['data']) { return @($resp.data) }
  return @($resp)
}

# Fetch every page of a list endpoint. Handles a Laravel style meta block,
# and endpoints that page without saying so.
function Get-AllPages([string]$path) {
  $sep = '?'; if ($path.Contains('?')) { $sep = '&' }
  $all = New-Object System.Collections.ArrayList
  $pagesInfo = @()
  $prevFirst = $null
  for ($page = 1; $page -le 50; $page++) {
    $resp = Invoke-Api "$path${sep}page=$page"
    $items = Get-Items $resp
    if ($items.Count -eq 0) { break }
    $first = ($items[0] | ConvertTo-Json -Depth 3 -Compress)
    if ($first -eq $prevFirst) { break }   # page parameter ignored
    $prevFirst = $first
    foreach ($i in $items) { [void]$all.Add($i) }
    $meta = $null
    if ($resp.PSObject.Properties['meta']) { $meta = $resp.meta }
    $pagesInfo += , @{ page = $page; count = $items.Count; meta = $meta }
    if ($null -ne $meta -and $meta.PSObject.Properties['last_page']) {
      if ($page -ge [int]$meta.last_page) { break }
      continue
    }
    if ($items.Count -lt 25) { break }       # short page: last one
  }
  return @{ items = $all.ToArray(); pages = $pagesInfo }
}

# ---------- Ratings (-Ratings) ----------

# Match Play publishes its ratings as two CSV files on its CDN (docs.matchplay.events, Data exports), and asks
# that they be fetched from there, not the API: the latest ratings, and a year of rating changes. They hold
# names, so they're cached outside the repository, in the temp folder, one copy a day.
$RatingFiles = @{
  latest    = 'https://mp-ratings.sfo3.cdn.digitaloceanspaces.com/latest-ratings.csv'
  revisions = 'https://mp-ratings.sfo3.cdn.digitaloceanspaces.com/latest-rating-revisions.csv'
}
$RatingCache = Join-Path ([IO.Path]::GetTempPath()) 'mpe-ratings-cache'
# Match Play's Glicko settings (docs.matchplay.events, Match Play Ratings): one-day rating periods, c = 2, max RD 75.
$RatingC = 2
$RatingMaxRd = 75

function Get-RatingCsv([string]$which) {
  New-Item -ItemType Directory -Force -Path $RatingCache | Out-Null
  $file = Join-Path $RatingCache ("$which-" + (Get-Date).ToUniversalTime().ToString('yyyy-MM-dd') + '.csv')
  if (-not (Test-Path $file)) {
    Write-Host "  downloading $which ratings (once a day, to $RatingCache)"
    Invoke-WebRequest -Uri $RatingFiles[$which] -OutFile $file -UseBasicParsing
  }
  return $file
}

# The column of a CSV header for one of several likely names, else null. Case, punctuation and any
# parenthesized part are ignored, so "Last Rating Period (Data from: 2026-12-05)" is "lastratingperiod".
function Find-Column([string[]]$header, [string[]]$names) {
  foreach ($want in $names) {
    foreach ($h in $header) {
      if ((($h -replace '\([^)]*\)', '') -replace '[^a-zA-Z]', '').ToLower() -eq ($want -replace '[^a-zA-Z]', '').ToLower()) { return $h }
    }
  }
  return $null
}

# Reads a ratings CSV into rows of { user, ifpa, rating, rd, date }. In the latest-ratings file the date is the
# player's last rating period, when their rating last changed. Stops, showing only the header (never a
# data row), when it can't tell which columns hold the player and the rating.
function Read-RatingCsv([string]$file, [bool]$needDate) {
  $rows = Import-Csv -Path $file
  if ($rows.Count -eq 0) { throw "No rows in $file" }
  $header = @($rows[0].PSObject.Properties | ForEach-Object { $_.Name })
  $col = @{
    user   = Find-Column $header @('userId', 'user_id', 'user', 'matchplayUserId', 'mpUserId')
    ifpa   = Find-Column $header @('ifpaId', 'ifpa_id', 'ifpa', 'ifpaNumber')
    rating = Find-Column $header @('rating', 'value', 'newRating', 'ratingValue')
    rd     = Find-Column $header @('rd', 'ratingDeviation', 'deviation', 'newRd')
    date   = Find-Column $header @('date', 'lastRatingPeriod', 'ratingPeriod', 'period', 'periodDate', 'createdAt', 'created_at', 'processedAt', 'updatedAt')
  }
  if ((-not $col.user -and -not $col.ifpa) -or -not $col.rating -or ($needDate -and -not $col.date)) {
    throw ("Can't tell the columns of $(Split-Path $file -Leaf). Its header is: " + ($header -join ', ') +
      ". Add the right names to Read-RatingCsv's lists.")
  }
  Write-Host ("  $(Split-Path $file -Leaf): " + (($col.GetEnumerator() | Where-Object { $_.Value } | ForEach-Object { "$($_.Key)=$($_.Value)" }) -join ', '))
  foreach ($r in $rows) {
    [pscustomobject]@{
      user   = if ($col.user) { [string]$r.($col.user) } else { '' }
      ifpa   = if ($col.ifpa) { [string]$r.($col.ifpa) } else { '' }
      rating = [double]$r.($col.rating)
      rd     = if ($col.rd -and $r.($col.rd) -ne '') { [double]$r.($col.rd) } else { $null }
      date   = if ($col.date -and $r.($col.date) -ne '') { [DateTime]::Parse([string]$r.($col.date), [Globalization.CultureInfo]::InvariantCulture, [Globalization.DateTimeStyles]::AdjustToUniversal -bor [Globalization.DateTimeStyles]::AssumeUniversal) } else { $null }
    }
  }
}

$script:RatingData = $null
function Get-RatingData {
  if ($null -eq $script:RatingData) {
    $revisions = Read-RatingCsv (Get-RatingCsv 'revisions') $true
    $latest = Read-RatingCsv (Get-RatingCsv 'latest') $true
    $byKey = @{}
    foreach ($r in $revisions) {
      foreach ($k in @("u:$($r.user)", "i:$($r.ifpa)")) {
        if ($k.Length -le 2) { continue }
        if (-not $byKey.ContainsKey($k)) { $byKey[$k] = New-Object System.Collections.ArrayList }
        [void]$byKey[$k].Add($r)
      }
    }
    $now = @{}
    foreach ($r in $latest) {
      if ($r.user) { $now["u:$($r.user)"] = $r }
      if ($r.ifpa) { $now["i:$($r.ifpa)"] = $r }
    }
    $script:RatingData = @{ revisions = $byKey; latest = $now }
  }
  return $script:RatingData
}

# A player's rating from before `start`: their last change dated before the event's day (UTC) — a change dated
# before the event can't include it, whether the date is the rating period's or the day Match Play processed it,
# about a week later — else their latest rating, if its last rating period is before that day too. Null otherwise: their rating changed after the event and the year of changes doesn't
# show what it was before.
function Get-RatingBefore([string]$userId, [string]$ifpaId, [DateTime]$start) {
  $data = Get-RatingData
  $day = $start.ToUniversalTime().Date
  $keys = @()
  if ($userId) { $keys += "u:$userId" }
  if ($ifpaId -and $ifpaId -ne '0') { $keys += "i:$ifpaId" }
  foreach ($k in $keys) {
    $changes = $data.revisions[$k]
    if ($changes) {
      $before = @($changes | Where-Object { $null -ne $_.date -and $_.date -lt $day } | Sort-Object date)
      if ($before.Count -gt 0) { return $before[-1] }
    }
    $now = $data.latest[$k]
    if ($now -and $null -ne $now.date -and $now.date -lt $day) { return $now }
  }
  return $null
}

# RD on the event's day. The files hold a player's RD as of their last rating change, and RD grows each rating
# period (day) without play: RD = min(sqrt(RD^2 + c^2), max), as advanceRD in src/GlickoCalculator.php does.
function Get-RdOn([double]$rd, $asOf, [DateTime]$start) {
  if ($null -eq $asOf) { return $rd }
  $days = ($start.ToUniversalTime().Date - ([DateTime]$asOf).Date).Days
  if ($days -le 0) { return $rd }
  return [Math]::Min([Math]::Sqrt($rd * $rd + $RatingC * $RatingC * $days), $RatingMaxRd)
}

# ---------- Anonymizing ----------

# Keys removed wherever they appear.
$dropKeys = @(
  'name', 'firstName', 'lastName', 'fullName', 'displayName', 'initials',
  'ifpaId', 'claimedBy', 'userId', 'email', 'avatar', 'avatarUrl', 'pronouns',
  'location', 'locationId', 'country', 'countryCode', 'city', 'state',
  'ownerId', 'organizerId', 'createdBy', 'updatedBy', 'scorekeepers', 'user',
  'owner', 'organizer', 'twitchUsername', 'phone', 'address', 'url', 'link',
  'description', 'notes', 'shortcut', 'event', 'series', 'linkedTournaments',
  'userIds', 'scorekeeperId', 'managers', 'scorbitLog', 'scorbitData',
  'scorbitVenuemachineId', 'scorbitVenuemachineUuid', 'motdText'
)
# Keys whose name is kept on these objects (machines and the event itself).
$keepNameOn = @('arena', 'tournament', 'bank', 'round')
# Keys whose values are player ids (single, list, or nested lists).
$playerKeys = @('playerId', 'playerIds', 'resultPositions', 'players',
  'opponentId', 'opponentIds', 'winnerId', 'loserId', 'player1Id', 'player2Id')

function Map-Value($v, [hashtable]$map) {
  if ($null -eq $v) { return $null }
  if ($v -is [int] -or $v -is [long] -or $v -is [decimal] -or $v -is [double]) {
    $k = [string][long]$v
    if ($map.ContainsKey($k)) { return $map[$k] }
    return $v
  }
  return $v
}

function Map-PlayerList($v, [hashtable]$map) {
  if ($v -is [System.Array]) {
    $out = New-Object System.Collections.ArrayList
    foreach ($x in $v) {
      if ($x -is [System.Array]) { [void]$out.Add((Map-PlayerList $x $map)) }
      elseif ($x -is [psobject] -and -not ($x -is [ValueType]) -and -not ($x -is [string])) { [void]$out.Add($x) }
      else { [void]$out.Add((Map-Value $x $map)) }
    }
    return , $out.ToArray()
  }
  return Map-Value $v $map
}

# Walk an object in place: drop personal keys, map player ids.
function Protect-Object($obj, [hashtable]$map, [string]$kind) {
  if ($null -eq $obj) { return }
  if ($obj -is [System.Array]) {
    foreach ($x in $obj) { Protect-Object $x $map $kind }
    return
  }
  if (-not ($obj -is [System.Management.Automation.PSCustomObject])) { return }
  foreach ($p in @($obj.PSObject.Properties)) {
    $n = $p.Name
    if ($n -eq 'suggestions' -and -not ($p.Value -is [string])) {
      $obj.PSObject.Properties.Remove($n)
      continue
    }
    if ($dropKeys -contains $n) {
      if ($n -eq 'name' -and ($keepNameOn -contains $kind)) { continue }
      $obj.PSObject.Properties.Remove($n)
      continue
    }
    if ($playerKeys -contains $n) {
      $val = $p.Value
      if ($val -is [System.Management.Automation.PSCustomObject]) {
        Protect-Object $val $map 'player'
      } elseif ($val -is [System.Array] -and $val.Count -gt 0 -and $val[0] -is [System.Management.Automation.PSCustomObject]) {
        Protect-Object $val $map 'player'
      } else {
        $obj.$n = Map-PlayerList $val $map
      }
      continue
    }
    $childKind = $kind
    if ($n -match 'arena') { $childKind = 'arena' }
    elseif ($n -match 'bank') { $childKind = 'bank' }
    elseif ($n -match 'round') { $childKind = 'round' }
    elseif ($n -match 'player') { $childKind = 'player' }
    elseif ($n -match 'game') { $childKind = 'game' }
    Protect-Object $p.Value $map $childKind
  }
}

# Safety net: find any remaining number equal to a real player id.
function Find-Leftovers($obj, [hashtable]$realIds, [string]$path, $warnings) {
  if ($null -eq $obj) { return }
  if ($obj -is [System.Array]) {
    for ($i = 0; $i -lt $obj.Count; $i++) {
      $x = $obj[$i]
      if ($x -is [int] -or $x -is [long]) {
        if ($realIds.ContainsKey([string][long]$x)) {
          [void]$warnings.Add("$path[$i]"); $obj[$i] = '?P'
        }
      } else { Find-Leftovers $x $realIds "$path[$i]" $warnings }
    }
    return
  }
  if (-not ($obj -is [System.Management.Automation.PSCustomObject])) { return }
  foreach ($p in @($obj.PSObject.Properties)) {
    $v = $p.Value
    if (($v -is [int] -or $v -is [long]) -and $p.Name -notmatch 'arena|round|game|tournament|bank|index|count|seed|points|position|rating|score|strokes') {
      if ($realIds.ContainsKey([string][long]$v)) {
        [void]$warnings.Add("$path.$($p.Name)"); $obj.($p.Name) = '?P'
      }
    } else { Find-Leftovers $v $realIds "$path.$($p.Name)" $warnings }
  }
}

function Get-KeyList($obj) {
  if ($null -eq $obj) { return @() }
  if ($obj -is [System.Array]) { if ($obj.Count -gt 0) { return Get-KeyList $obj[0] } else { return @() } }
  if ($obj -is [System.Management.Automation.PSCustomObject]) { return @($obj.PSObject.Properties | ForEach-Object { $_.Name }) }
  return @()
}

# ---------- Export ----------

New-Item -ItemType Directory -Force -Path $OutDir | Out-Null

if ($TournamentId.Count -gt 20) { throw 'At most 20 tournaments per run, to keep the load on the API small.' }

foreach ($tid in $TournamentId) {
  Write-Host "Tournament $tid"

  $tResp = Invoke-Api "/api/tournaments/${tid}?includePlayers=true&includeArenas=true&includeBanks=true"
  $tournament = $tResp
  if ($tResp.PSObject.Properties['data']) { $tournament = $tResp.data }

  $rounds = Get-Items (Invoke-Api "/api/tournaments/$tid/rounds")

  $gamesSource = "/api/tournaments/$tid/games"
  try {
    $g = Get-AllPages $gamesSource
  } catch {
    $code = Get-StatusCode $_
    if ($code -ne 404 -and $code -ne 405) { throw }
    $gamesSource = "/api/games?tournaments=$tid"
    $g = Get-AllPages $gamesSource
  }
  $games = $g.items

  # Pingolf and best game results are single player games (one per player per hole/arena), not games.
  # Fetched for those formats, or whenever the tournament has no multi-player games.
  $singleGames = @()
  $sg = $null
  $singleSource = $null
  if (([string]$tournament.type -match 'golf|best|card') -or $games.Count -eq 0) {
    $singleSource = "/api/tournaments/$tid/single-player-games?limit=500&sortBy=createdAt"
    try { $sg = Get-AllPages $singleSource; $singleGames = $sg.items }
    catch { Write-Host "  single player games unavailable ($(Get-StatusCode $_))"; $singleSource = $null }
  }

  $standings = $null
  try { $standings = Get-Items (Invoke-Api "/api/tournaments/$tid/standings") }
  catch { Write-Host "  standings unavailable ($(Get-StatusCode $_))" }

  # Raw key lists, so field names can be confirmed without keeping raw data.
  $players = @()
  if ($tournament.PSObject.Properties['players']) { $players = @($tournament.players) }
  $arenas = @()
  if ($tournament.PSObject.Properties['arenas']) { $arenas = @($tournament.arenas) }
  $keys = [ordered]@{
    tournament = Get-KeyList $tournament
    player     = Get-KeyList $players
    playerPivot = @()
    arena      = Get-KeyList $arenas
    arenaPivot = @()
    round      = Get-KeyList $rounds
    game       = Get-KeyList $games
    standing   = Get-KeyList $standings
    singlePlayerGame = Get-KeyList $singleGames
  }
  if ($players.Count -gt 0 -and $players[0].PSObject.Properties['tournamentPlayer']) { $keys.playerPivot = Get-KeyList $players[0].tournamentPlayer }
  if ($arenas.Count -gt 0 -and $arenas[0].PSObject.Properties['tournamentArena']) { $keys.arenaPivot = Get-KeyList $arenas[0].tournamentArena }

  # Synthetic ids, numbered by seed then by id (no names involved).
  $sorted = $players | Sort-Object -Property @{ Expression = {
      if ($_.PSObject.Properties['tournamentPlayer'] -and $_.tournamentPlayer.PSObject.Properties['seed'] -and $null -ne $_.tournamentPlayer.seed) { [int]$_.tournamentPlayer.seed } else { 999999 } } },
    @{ Expression = { [long]$_.playerId } }
  $map = @{}
  $realIds = @{}
  $n = 0
  foreach ($p in $sorted) {
    $n++
    $map[[string][long]$p.playerId] = ('P{0:D3}' -f $n)
    $realIds[[string][long]$p.playerId] = $true
  }
  # Players that appear in games but not in the player list.
  foreach ($gm in @($games) + @($singleGames)) {
    if ($null -eq $gm) { continue }
    $gids = @()
    if ($gm.PSObject.Properties['playerIds']) { $gids += @($gm.playerIds) }
    if ($gm.PSObject.Properties['playerId'] -and $null -ne $gm.playerId) { $gids += $gm.playerId }
    if ($gids.Count -gt 0) {
      foreach ($gpid in $gids) {
        $k = [string][long]$gpid
        if (-not $map.ContainsKey($k)) { $n++; $map[$k] = ('P{0:D3}' -f $n); $realIds[$k] = $true }
      }
    }
  }

  # Ratings from before the event, by Match Play user and IFPA number, read before those are removed.
  $ratingNote = $null
  if ($WithRatings) {
    $startText = $null
    foreach ($k in @('startUtc', 'start', 'startDate')) { if ($tournament.PSObject.Properties[$k] -and $tournament.$k) { $startText = [string]$tournament.$k; break } }
    if (-not $startText) { throw "Tournament $tid has no start time to take ratings from before." }
    $start = [DateTime]::Parse($startText, [Globalization.CultureInfo]::InvariantCulture, [Globalization.DateTimeStyles]::AdjustToUniversal -bor [Globalization.DateTimeStyles]::AssumeUniversal)
    $rated = 0
    foreach ($p in $players) {
      $user = ''; $ifpa = ''
      if ($p.PSObject.Properties['claimedBy'] -and $p.claimedBy) { $user = [string]$p.claimedBy }
      if ($p.PSObject.Properties['ifpaId'] -and $p.ifpaId) { $ifpa = [string]$p.ifpaId }
      $r = Get-RatingBefore $user $ifpa $start
      $rating = $null; $rd = $null
      if ($r) {
        $rating = [int]([Math]::Round($r.rating / 10) * 10)
        if ($null -ne $r.rd) { $rd = [int]([Math]::Round((Get-RdOn $r.rd $r.date $start) / 5) * 5) }
        $rated++
      }
      $p | Add-Member -NotePropertyName rating -NotePropertyValue $rating -Force
      $p | Add-Member -NotePropertyName ratingRd -NotePropertyValue $rd -Force
    }
    $ratingNote = [ordered]@{ asOf = $start.Date.ToString('yyyy-MM-dd'); rated = $rated; rounding = 'rating to 10, rd to 5'; rd = 'advanced to the event day' }
    Write-Host "  ratings from before $($start.Date.ToString('yyyy-MM-dd')): $rated of $($players.Count) players"
  }

  Protect-Object $tournament $map 'tournament'
  Protect-Object $rounds $map 'round'
  Protect-Object $games $map 'game'
  Protect-Object $standings $map 'standing'
  Protect-Object $singleGames $map 'game'

  $warnings = New-Object System.Collections.ArrayList
  Find-Leftovers $tournament $realIds 'tournament' $warnings
  Find-Leftovers $rounds $realIds 'rounds' $warnings
  Find-Leftovers $games $realIds 'games' $warnings
  Find-Leftovers $standings $realIds 'standings' $warnings
  Find-Leftovers $singleGames $realIds 'singlePlayerGames' $warnings

  $out = [ordered]@{
    export = [ordered]@{
      tournamentId = $tid
      exportedAt   = (Get-Date).ToUniversalTime().ToString('o')
      gamesSource  = ($gamesSource -replace '\d{4,}', '{id}')
      gamesPages   = $g.pages
      singlePlayerGamesSource = if ($singleSource) { $singleSource -replace '\d{4,}', '{id}' } else { $null }
      singlePlayerGamesPages  = if ($sg) { $sg.pages } else { @() }
      playerCount  = $map.Count
      rawKeys      = $keys
      warnings     = $warnings.ToArray()
      ratings      = $ratingNote
    }
    tournament = $tournament
    rounds     = $rounds
    games      = $games
    standings  = $standings
    singlePlayerGames = $singleGames
  }

  $file = Join-Path $OutDir "tournament-$tid.json"
  $json = $out | ConvertTo-Json -Depth 30
  [IO.File]::WriteAllText($file, $json, (New-Object Text.UTF8Encoding($false)))
  Write-Host "  wrote $file ($($games.Count) games, $($singleGames.Count) single player games, $($map.Count) players, $($warnings.Count) warnings)"
}

Write-Host "Done: $script:RequestCount API requests."
