param(
    [ValidateRange(1024, 65535)][int]$Port = 8141,
    [ValidatePattern('^[a-zA-Z0-9_-]+$')][string]$DatabaseName = 'xuong-gon'
)

$ErrorActionPreference = 'Stop'
Set-Location $PSScriptRoot/..
if (Test-Path bootstrap/cache/config.php) { throw 'Cần dùng cấu hình chưa cache.' }
$demoDir = 'D:/Codex-tmp/gra_o_to'
New-Item -ItemType Directory -Force $demoDir | Out-Null
$env:DB_CONNECTION = 'sqlite'
$env:DB_DATABASE = Join-Path $demoDir "$DatabaseName.sqlite"
$env:DB_URL = ''
$env:APP_URL = "http://127.0.0.1:$Port"
$env:GARAGE_PREVIEW = 'true'
$env:GARAGE_BANK_SIMULATION = 'false'
$env:GARAGE_MESSAGING_DRIVER = 'log'
$env:GARAGE_EINVOICE_DRIVER = 'log'
$env:TELEGRAM_BOOKING_BOT_TOKEN = ''
$env:TELEGRAM_BOOKING_CHAT_ID = ''
$env:SESSION_COOKIE = "xuong_gon_$Port"
$env:SESSION_DRIVER = 'file'
$env:CACHE_STORE = 'array'
$env:BROADCAST_CONNECTION = 'log'
$env:QUEUE_CONNECTION = 'database'
$env:APP_NAME = 'Xưởng Gọn'
$env:GARAGE_PRODUCT_NAME = 'Xưởng Gọn'
$env:GARAGE_NAME = 'Gara Demo'
$env:GARAGE_ACCOUNT_NAME = 'GARA DEMO'
$env:GARAGE_ACCOUNT_NO = '0000000000'
$env:TEMP = $demoDir
$env:TMP = $demoDir
if (!(Test-Path $env:DB_DATABASE)) {
    New-Item -ItemType File $env:DB_DATABASE -ErrorAction Stop | Out-Null
    php artisan migrate --seed --quiet
    if ($LASTEXITCODE) { throw 'Không tạo được dữ liệu quay.' }
}
php artisan serve --host=127.0.0.1 --port=$Port --tries=1 --no-reload
