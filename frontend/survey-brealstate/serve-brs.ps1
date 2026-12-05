# Starts BRealState for the survey, without editing a single file inside D:\2024\BRealState.
#
# A1: no usable MySQL/MariaDB grant exists (the server on 3306 answers error 1130 "Host 'localhost' is
# is not allowed to connect"), but `database/database.sqlite` is migrated and seeded, and
# `php artisan db:show` confirms a process-level override works:
#   DB_CONNECTION=sqlite -> Connection: sqlite, 19 tables.
# `.env` is never written.
#
# `--no-reload` is REQUIRED, not a convenience. ServeCommand::startProcess() rebuilds the child's
# environment from $_ENV and, for every key absent from ServeCommand::$passthroughVariables, passes
# `[$key => false]` - Symfony Process treats that as "delete this variable in the child". DB_CONNECTION
# is not on that allow-list (APP_ENV, PATH, LARAVEL_SAIL, XDEBUG_* are), so a plain `artisan serve`
# silently strips the override and the app falls back to .env's mysql. With --no-reload the same
# callback passes the value through unchanged.
#
# A production-like asset pipeline is assumed: `public/hot` has been moved aside by the caller so
# Laravel's @vite falls back to `public/build/manifest.json`.

$ErrorActionPreference = 'Stop'

$repo = 'D:\2024\BRealState'
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $repo 'database\database.sqlite'

Set-Location $repo
Write-Host "serving $repo on http://localhost:8000 with DB_CONNECTION=$env:DB_CONNECTION"
php artisan serve --host=localhost --port=8000 --no-reload
