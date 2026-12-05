# Runs the full BRealState census, then puts `public/hot` back - on success, on failure, on a crash.
#
# The hot file was parked next to this script as `hot.bak` so Laravel's @vite would fall back to
# `public/build/manifest.json` and the survey would measure the production asset pipeline instead of a
# Vite dev server. Leaving it parked would break the owner's own `npm run dev` workflow, so the restore
# lives in `finally` rather than at the end of the script.

$ErrorActionPreference = 'Continue'

$hot = 'D:\2024\BRealState\public\hot'
$parked = Join-Path $PSScriptRoot 'hot.bak'

Set-Location 'd:\2024\BStore\frontend'
$env:SURVEY_CONFIG = 'survey.config.brealstate.mjs'

try {
    node scripts/survey.mjs --all
    Write-Output "survey exit: $LASTEXITCODE"
} finally {
    if (Test-Path -LiteralPath $parked) {
        Move-Item -LiteralPath $parked -Destination $hot
        Write-Output "restored $hot"
    } elseif (Test-Path -LiteralPath $hot) {
        Write-Output "$hot is already in place"
    } else {
        Write-Output "NEITHER $parked NOR $hot exists - the hot file needs to be recreated by hand"
    }
}
