<#
.SYNOPSIS
    Menyiapkan berkas rilis KasBOS untuk diunggah ke GitHub Releases.

.DESCRIPTION
    Membaca versi dari desktop\package.json, memeriksa installer
    dist\KasBOS-Setup-<versi>.exe, lalu membuat:
      - dist\kasbos-update.json  (manifest schema 1 yang dibaca updater KasBOS)
      - dist\KASBOS-SHA256SUMS.txt

    Setelah skrip ini selesai, unggah kedua berkas tersebut beserta installer
    ke GitHub Releases repo Mukhamadirfan1997/KasBOS dengan tag v<versi>.

.EXAMPLE
    powershell -NoProfile -ExecutionPolicy Bypass -File scripts\rilis.ps1
#>
param(
    [string]$Version = ''
)

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot

if (-not $Version) {
    $pkg = Get-Content (Join-Path $root 'desktop\package.json') -Raw | ConvertFrom-Json
    $Version = [string]$pkg.version
}
$Version = $Version.TrimStart('v')

$exeName = "KasBOS-Setup-$Version.exe"
$exePath = Join-Path $root "dist\$exeName"
if (-not (Test-Path $exePath)) {
    throw "Installer tidak ditemukan: $exePath. Jalankan scripts\build.ps1 terlebih dahulu."
}

$size = (Get-Item $exePath).Length
$hash = (Get-FileHash -Path $exePath -Algorithm SHA256).Hash.ToLowerInvariant()

$manifest = [ordered]@{
    schema = 1
    tag    = "v$Version"
    core   = $Version
    assets = [ordered]@{
        core = [ordered]@{
            name   = $exeName
            size   = $size
            sha256 = $hash
        }
    }
}

$dist = Join-Path $root 'dist'
$manifestPath = Join-Path $dist 'kasbos-update.json'
$manifest | ConvertTo-Json -Depth 6 | Set-Content -Path $manifestPath -Encoding UTF8

$sumsPath = Join-Path $dist 'KASBOS-SHA256SUMS.txt'
"$hash  $exeName" | Set-Content -Path $sumsPath -Encoding ASCII

Write-Host "Versi       : $Version"
Write-Host "Installer   : $exePath ($([math]::Round($size / 1MB, 1)) MB)"
Write-Host "SHA-256     : $hash"
Write-Host "Manifest    : $manifestPath"
Write-Host "Checksum    : $sumsPath"
Write-Host ""
Write-Host "Langkah unggah ke GitHub Releases (repo Mukhamadirfan1997/KasBOS):"
Write-Host "  gh release create v$Version `"$exePath`" `"$manifestPath`" `"$sumsPath`" --title `"KasBOS v$Version`" --notes `"Rilis KasBOS v$Version`""
Write-Host "atau unggah manual ketiga berkas tersebut ke halaman Releases repo."
