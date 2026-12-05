# Captures BRealState's page list for the survey. Writes into THIS repo only.
#
# BRealState serves both /sitemap.xml and /robots.txt from routes (SitemapController@index and
# ::robots), so there is no file on disk for helpers/sitemap.ts to read - it parses a path, because
# Playwright collects tests synchronously and cannot await a fetch. This script is the bridge: start
# BRealState, run this, and the census reads the site's own inventory rather than a hand-written one.
#
# Nothing here writes to D:\2024\BRealState. That is deliberate - the brief is to measure that site,
# not to change it.

$ErrorActionPreference = 'Stop'

$origin = if ($env:BRS_ORIGIN) { $env:BRS_ORIGIN.TrimEnd('/') } else { 'http://localhost:8000' }
$outDir = Join-Path $PSScriptRoot ''

if (-not (Test-Path $outDir)) { New-Item -ItemType Directory -Path $outDir | Out-Null }

foreach ($pair in @(
        @{ url = "$origin/sitemap.xml"; file = 'sitemap.xml' },
        @{ url = "$origin/robots.txt";  file = 'robots.txt' }
    )) {
    try {
        # -UseBasicParsing: Windows PowerShell 5.1 without the desktop IE engine throws on the default.
        # -OutFile rather than writing $response.Content: PS 5.1 hands the body back as a decoded
        # String, and the XML declares UTF-8 with apostrophes in the property titles - re-encoding it
        # through the shell's default would mangle them. -OutFile writes the bytes as received.
        $target = Join-Path $outDir $pair.file
        Invoke-WebRequest -Uri $pair.url -UseBasicParsing -TimeoutSec 30 -OutFile $target
        Write-Host ("captured {0} -> {1} ({2} bytes)" -f $pair.url, $pair.file, (Get-Item $target).Length)
    }
    catch {
        Write-Error "could not fetch $($pair.url) - is BRealState serving $origin ?`n$($_.Exception.Message)"
    }
}

# The census the brief asked for, printed at capture time so it is in the transcript and not only in
# the dashboard. Counted the same way helpers/sitemap.ts will count them.
$xml = Get-Content (Join-Path $outDir 'sitemap.xml') -Raw
$locs = [regex]::Matches($xml, '<loc>\s*([^<\s]+)\s*<\/loc>') | ForEach-Object { $_.Groups[1].Value }

$pathnames = $locs | ForEach-Object {
    $u = [uri]$_
    $p = $u.AbsolutePath
    if ($p.Length -gt 1) { $p.TrimEnd('/') } else { '/' }
}

$withQuery = @($locs | Where-Object { $_ -match '\?' })
$groups = $pathnames | Group-Object | Where-Object { $_.Count -gt 1 }

Write-Host ''
Write-Host ("sitemap <loc> entries      : {0}" -f $locs.Count)
Write-Host ("  (image:loc is NOT counted - the regex matches <loc> only)")
Write-Host ("entries with a query string: {0}" -f $withQuery.Count)
Write-Host ("distinct pathnames         : {0}" -f ($pathnames | Select-Object -Unique).Count)
Write-Host ("duplicated pathnames       : {0}" -f $groups.Count)
foreach ($g in $groups) { Write-Host ("  {0} x{1}" -f $g.Name, $g.Count) }

$disallow = @(Get-Content (Join-Path $outDir 'robots.txt') |
    Where-Object { $_ -match '^\s*disallow:' } |
    ForEach-Object { ($_ -split ':', 2)[1].Trim() } |
    Where-Object { $_.Length -gt 1 })
Write-Host ("robots.txt Disallow        : {0}" -f ($disallow -join ', '))
