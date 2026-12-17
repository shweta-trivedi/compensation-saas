# Start / stop / check the local portable PostgreSQL 17 used for development.
# Usage:  .\scripts\postgres.ps1 start | stop | status
param([ValidateSet('start', 'stop', 'status')][string]$Action = 'start')

$pg = Join-Path $env:USERPROFILE 'pgsql17'
$ctl = Join-Path $pg 'bin\pg_ctl.exe'
$data = Join-Path $pg 'data'

switch ($Action) {
    'start'  { & $ctl -D $data -l (Join-Path $pg 'postgres.log') -o '-p 5432 -c listen_addresses=localhost' start -w }
    'stop'   { & $ctl -D $data stop -m fast }
    'status' { & $ctl -D $data status }
}
