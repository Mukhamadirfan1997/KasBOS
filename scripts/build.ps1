<#
.SYNOPSIS
    Membangun installer KasBOS (Windows x64, NSIS) di folder dist\.

.DESCRIPTION
    1. Menyiapkan runtime PHP NTS x64 portabel di desktop\php-runtime.
    2. Memastikan dependensi backend (vendor) dan desktop (node_modules) tersedia.
    3. Menjalankan electron-builder untuk menghasilkan dist\KasBOS-Setup-<versi>.exe.

.PARAMETER PhpVersion
    Versi PHP yang diunduh dari windows.php.net (default 8.5.14).

.PARAMETER SkipPhp
    Lewati penyiapan runtime PHP (pakai desktop\php-runtime yang sudah ada).

.PARAMETER SkipNpmInstall
    Lewati npm install bila node_modules sudah lengkap.

.EXAMPLE
    powershell -ExecutionPolicy Bypass -File scripts\build.ps1
#>
param(
    [string]$PhpVersion = '8.5.14',
    [switch]$SkipPhp,
    [switch]$SkipNpmInstall
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
$desktop = Join-Path $root 'desktop'
$backend = Join-Path $root 'backend'
$phpDir = Join-Path $desktop 'php-runtime'
$phpExe = Join-Path $phpDir 'php.exe'
$cacheDir = Join-Path $root '.cache'

function Write-Step([string]$text) {
    Write-Host ""
    Write-Host "==> $text" -ForegroundColor Cyan
}

# ---------------------------------------------------------------------------
# 1. Runtime PHP portabel
# ---------------------------------------------------------------------------
if (-not $SkipPhp -and -not (Test-Path $phpExe)) {
    Write-Step "Menyiapkan runtime PHP $PhpVersion (NTS x64)"
    $zipName = "php-$PhpVersion-nts-Win32-vs17-x64.zip"
    $zipPath = Join-Path $cacheDir $zipName

    if (-not (Test-Path $zipPath)) {
        New-Item -ItemType Directory -Force -Path $cacheDir | Out-Null
        $urls = @(
            "https://windows.php.net/downloads/releases/$zipName",
            "https://windows.php.net/downloads/releases/archives/$zipName"
        )
        $downloaded = $false
        foreach ($url in $urls) {
            Write-Host "Mengunduh $url ..."
            try {
                if (Get-Command curl.exe -ErrorAction SilentlyContinue) {
                    & curl.exe -L --fail --retry 5 --retry-all-errors --retry-delay 3 -C - -o $zipPath $url
                    if ($LASTEXITCODE -eq 0 -and (Test-Path $zipPath)) {
                        $downloaded = $true
                        break
                    }
                } else {
                    Invoke-WebRequest -Uri $url -OutFile $zipPath -UseBasicParsing -TimeoutSec 600
                    $downloaded = $true
                    break
                }
            } catch {
                Write-Warning "Gagal mengunduh dari $url : $($_.Exception.Message)"
            }
        }
        if (-not $downloaded) {
            if (Test-Path $zipPath) { Remove-Item -Force $zipPath -ErrorAction SilentlyContinue }
            throw "Tidak dapat mengunduh PHP $PhpVersion. Unduh manual '$zipName' lalu letakkan di '$zipPath'."
        }
    }

    if (Test-Path $phpDir) {
        Remove-Item -Recurse -Force $phpDir
    }
    Expand-Archive -Path $zipPath -DestinationPath $phpDir -Force

    # php.ini: aktifkan hanya ekstensi yang DLL-nya tersedia di folder ext
    $wanted = @(
        'ffi', 'openssl', 'mbstring', 'fileinfo', 'gd', 'pdo_sqlite', 'sqlite3',
        'zip', 'curl', 'intl', 'dom', 'xml', 'xmlwriter', 'xmlreader', 'simplexml',
        'tokenizer', 'ctype', 'iconv', 'sodium', 'pdo', 'pdo_mysql', 'mysqli', 'bcmath', 'exif', 'opcache'
    )
    $extDir = Join-Path $phpDir 'ext'
    $lines = @(
        '[PHP]',
        'extension_dir = "ext"',
        'ffi.enable = true',
        'memory_limit = 512M',
        'max_execution_time = 120',
        'max_input_time = 120',
        'upload_max_filesize = 4M',
        'post_max_size = 8M',
        'date.timezone = Asia/Jakarta',
        'display_errors = Off',
        'display_startup_errors = Off',
        'log_errors = On',
        'error_log = ',
        'error_reporting = E_ALL & ~E_DEPRECATED',
        'output_buffering = 4096',
        'variables_order = "GPCS"',
        'request_order = "GP"',
        'session.save_handler = files',
        'session.use_strict_mode = 1',
        ''
    )
    foreach ($ext in $wanted) {
        $dll = Join-Path $extDir "php_$ext.dll"
        if (Test-Path $dll) {
            $lines += "extension=$ext"
        }
    }
    Set-Content -Path (Join-Path $phpDir 'php.ini') -Value $lines -Encoding ASCII

    Write-Host "Runtime PHP siap di $phpDir"
} elseif (-not (Test-Path $phpExe)) {
    throw "Runtime PHP tidak ditemukan di $phpExe. Jalankan tanpa -SkipPhp terlebih dahulu."
}

# Pastikan php.ini ada (walau folder runtime sudah disiapkan manual)
if (-not (Test-Path (Join-Path $phpDir 'php.ini'))) {
    throw "php.ini tidak ditemukan di $phpDir."
}

Write-Step "Memeriksa modul PHP yang dibutuhkan"
$required = @('ffi', 'openssl', 'mbstring', 'fileinfo', 'gd', 'pdo_sqlite', 'dom', 'xml', 'zip')
$modules = & $phpExe -m 2>$null
$missing = @()
foreach ($mod in $required) {
    if (-not ($modules | Where-Object { $_.Trim().ToLower() -eq $mod })) {
        $missing += $mod
    }
}
if ($missing.Count -gt 0) {
    throw "Modul PHP berikut tidak aktif di runtime bawaan: $($missing -join ', '). Periksa $phpDir\php.ini."
}
$ffiEnabled = (& $phpExe -r "echo ini_get('ffi.enable');" 2>$null).Trim()
Write-Host "Modul PHP lengkap. ffi.enable=$ffiEnabled"

# ---------------------------------------------------------------------------
# 2. Dependensi backend & desktop
# ---------------------------------------------------------------------------
if (-not (Test-Path (Join-Path $backend 'vendor\autoload.php'))) {
    throw "Dependensi backend belum terpasang. Jalankan 'composer install --no-dev' di folder backend terlebih dahulu."
}

if (-not $SkipNpmInstall -or -not (Test-Path (Join-Path $desktop 'node_modules'))) {
    Write-Step "Memasang dependensi Node (electron, electron-builder)"
    Push-Location $desktop
    try {
        npm install --no-audit --no-fund
        if ($LASTEXITCODE -ne 0) { throw "npm install gagal (kode $LASTEXITCODE)." }
    } finally {
        Pop-Location
    }
}

# ---------------------------------------------------------------------------
# 3. Build installer
# ---------------------------------------------------------------------------
Write-Step "Membangun installer Windows (electron-builder)"
# Hentikan instance KasBOS yang mungkin masih berjalan agar berkas di dist\win-unpacked tidak terkunci.
Get-Process -Name 'KasBOS','LAPBOS' -ErrorAction SilentlyContinue | ForEach-Object {
    try { $_.Kill() } catch { }
}
Start-Sleep -Milliseconds 1200

# Bersihkan hasil unpack sebelumnya. Bila ada berkas yang masih terkunci (antivirus / handle lama),
# pindahkan folder lama ke nama lain agar electron-builder dapat menulis ulang dengan bersih.
$unpackedDir = Join-Path $root 'dist\win-unpacked'
if (Test-Path $unpackedDir) {
    $removed = $false
    for ($i = 0; $i -lt 5; $i++) {
        try {
            Remove-Item -Recurse -Force $unpackedDir -ErrorAction Stop
            $removed = $true
            break
        } catch {
            Start-Sleep -Milliseconds 900
        }
    }
    if (-not $removed -and (Test-Path $unpackedDir)) {
        $stale = Join-Path $root ("dist\win-unpacked.old-" + (Get-Date -Format 'yyyyMMddHHmmss'))
        try {
            Move-Item $unpackedDir $stale -ErrorAction Stop
            Write-Warning "Folder lama dipindahkan ke $stale (dapat dihapus manual nanti)."
        } catch {
            throw "Folder '$unpackedDir' tidak dapat dihapus atau dipindahkan. Tutup aplikasi KasBOS lalu jalankan ulang build."
        }
    }
}

Push-Location $desktop
try {
    npm run dist
    if ($LASTEXITCODE -ne 0) { throw "electron-builder gagal (kode $LASTEXITCODE)." }
} finally {
    Pop-Location
}

Write-Step "Selesai"
Get-ChildItem (Join-Path $root 'dist') -Filter 'KasBOS-Setup-*.exe' |
    Sort-Object LastWriteTime -Descending |
    Select-Object -First 3 Name, @{ n = 'UkuranMB'; e = { [math]::Round($_.Length / 1MB, 1) } }, LastWriteTime |
    Format-Table -AutoSize
