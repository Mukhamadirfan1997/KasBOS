<#
.SYNOPSIS
    Membuat ikon aplikasi KasBOS dari warna & proporsi logo di folder icons.

.DESCRIPTION
    Membaca logo "KasBOS ... app@1x.png", mengambil warna biru lambang dan
    proporsi huruf K, lalu menggambar ulang secara vektor (tajam di semua
    ukuran) untuk menghasilkan:
      - icons\icon.png                     (1024x1024, transparan)
      - icons\icon.ico                     (16..256 px, multi ukuran)
      - backend\public\img\kasbos-mark.png (256x256, untuk tampilan aplikasi)
#>
param(
    [string]$Source = ''
)

$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Drawing

$root = Split-Path -Parent $PSScriptRoot
if (-not $Source) {
    $found = Get-ChildItem -LiteralPath (Join-Path $root 'icons') -Filter '*app@1x.png' -ErrorAction SilentlyContinue |
        Select-Object -First 1
    if ($found) { $Source = $found.FullName }
}
if (-not $Source -or -not (Test-Path -LiteralPath $Source)) {
    throw "Logo sumber tidak ditemukan di folder icons (cari *app@1x.png)."
}

$src = [System.Drawing.Bitmap]::new((Resolve-Path -LiteralPath $Source).Path)

# Deteksi area lambang biru (di atas teks "KasBOS") untuk mengambil warna asli.
$minX = $src.Width; $minY = $src.Height; $maxX = 0; $maxY = 0
for ($y = 0; $y -lt [Math]::Min(270, $src.Height); $y++) {
    for ($x = 0; $x -lt $src.Width; $x++) {
        $c = $src.GetPixel($x, $y)
        if ($c.A -gt 10 -and ($c.B - $c.R) -gt 40 -and $c.B -gt 120) {
            if ($x -lt $minX) { $minX = $x }
            if ($x -gt $maxX) { $maxX = $x }
            if ($y -lt $minY) { $minY = $y }
            if ($y -gt $maxY) { $maxY = $y }
        }
    }
}
if (($maxX - $minX) -lt 32) { throw "Lambang tidak terdeteksi pada logo sumber." }

# Warna biru diambil dari bagian dalam lambang (di luar huruf K).
$sample = $src.GetPixel($minX + 14, $minY + 14)
$brand = [System.Drawing.Color]::FromArgb(255, $sample.R, $sample.G, $sample.B)
$src.Dispose()

$families = [System.Drawing.FontFamily]::Families | ForEach-Object { $_.Name }
$familyName = 'Segoe UI'
$style = [System.Drawing.FontStyle]::Bold
if ($families -contains 'Segoe UI Black') {
    $familyName = 'Segoe UI Black'
    $style = [System.Drawing.FontStyle]::Regular
} elseif ($families -contains 'Arial Black') {
    $familyName = 'Arial Black'
}
$family = [System.Drawing.FontFamily]::new($familyName)

function New-IconBitmap([int]$size) {
    $bmp = New-Object System.Drawing.Bitmap $size, $size, ([System.Drawing.Imaging.PixelFormat]::Format32bppArgb)
    $g = [System.Drawing.Graphics]::FromImage($bmp)
    $g.SmoothingMode = [System.Drawing.Drawing2D.SmoothingMode]::AntiAlias
    $g.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
    $g.PixelOffsetMode = [System.Drawing.Drawing2D.PixelOffsetMode]::HighQuality
    $g.Clear([System.Drawing.Color]::Transparent)

    $pad = [float]($size * 0.03125)          # 32 px pada kanvas 1024
    $side = [float]($size - (2 * $pad))
    $radius = [float]($side * 0.225)
    $d = $radius * 2

    $rect = New-Object System.Drawing.Drawing2D.GraphicsPath
    $rect.AddArc($pad, $pad, $d, $d, 180, 90)
    $rect.AddArc($pad + $side - $d, $pad, $d, $d, 270, 90)
    $rect.AddArc($pad + $side - $d, $pad + $side - $d, $d, $d, 0, 90)
    $rect.AddArc($pad, $pad + $side - $d, $d, $d, 90, 90)
    $rect.CloseFigure()
    $brush = New-Object System.Drawing.SolidBrush $brand
    $g.FillPath($brush, $rect)

    # Huruf K putih, proporsi mengikuti logo sumber (tinggi ~36% lambang).
    $targetH = $side * 0.365
    $unit = New-Object System.Drawing.Drawing2D.GraphicsPath
    $fmt = [System.Drawing.StringFormat]::GenericTypographic
    $unit.AddString('K', $family, [int]$style, 1000, [System.Drawing.PointF]::new(0, 0), $fmt)
    $ub = $unit.GetBounds()
    $scale = $targetH / $ub.Height
    $matrix = New-Object System.Drawing.Drawing2D.Matrix
    $matrix.Translate((-$ub.X), (-$ub.Y))
    $unit.Transform($matrix)
    $matrix.Dispose()
    $matrix = New-Object System.Drawing.Drawing2D.Matrix
    $matrix.Scale($scale, $scale)
    $unit.Transform($matrix)
    $matrix.Dispose()
    $ub2 = $unit.GetBounds()
    $matrix = New-Object System.Drawing.Drawing2D.Matrix
    $matrix.Translate((($size - $ub2.Width) / 2 - $ub2.X), (($size - $ub2.Height) / 2 - $ub2.Y))
    $unit.Transform($matrix)
    $matrix.Dispose()
    $g.FillPath([System.Drawing.Brushes]::White, $unit)

    $unit.Dispose()
    $rect.Dispose()
    $brush.Dispose()
    $g.Dispose()
    return $bmp
}

$iconPng = Join-Path $root 'icons\icon.png'
$big = New-IconBitmap 1024
$big.Save($iconPng, [System.Drawing.Imaging.ImageFormat]::Png)

$imgDir = Join-Path $root 'backend\public\img'
New-Item -ItemType Directory -Force -Path $imgDir | Out-Null
$mark = New-IconBitmap 256
$mark.Save((Join-Path $imgDir 'kasbos-mark.png'), [System.Drawing.Imaging.ImageFormat]::Png)

# Tulis .ico multi ukuran (entri PNG, didukung Windows Vista+).
$sizes = @(16, 24, 32, 48, 64, 128, 256)
$entries = @()
foreach ($s in $sizes) {
    $b = New-IconBitmap $s
    $ms = New-Object System.IO.MemoryStream
    $b.Save($ms, [System.Drawing.Imaging.ImageFormat]::Png)
    $entries += [pscustomobject]@{ Size = $s; Bytes = $ms.ToArray() }
    $ms.Dispose()
    $b.Dispose()
}
$icoPath = Join-Path $root 'icons\icon.ico'
$fs = [System.IO.File]::Create($icoPath)
$bw = New-Object System.IO.BinaryWriter $fs
$bw.Write([uint16]0)                  # reserved
$bw.Write([uint16]1)                  # type: icon
$bw.Write([uint16]$entries.Count)     # jumlah gambar
$offset = 6 + (16 * $entries.Count)
foreach ($e in $entries) {
    $dim = if ($e.Size -ge 256) { 0 } else { $e.Size }
    $bw.Write([byte]$dim)             # lebar
    $bw.Write([byte]$dim)             # tinggi
    $bw.Write([byte]0)                # jumlah warna
    $bw.Write([byte]0)                # reserved
    $bw.Write([uint16]1)              # planes
    $bw.Write([uint16]32)             # bit per piksel
    $bw.Write([uint32]$e.Bytes.Length)
    $bw.Write([uint32]$offset)
    $offset += $e.Bytes.Length
}
foreach ($e in $entries) { $bw.Write($e.Bytes) }
$bw.Flush()
$bw.Dispose()
$fs.Dispose()

$big.Dispose()
$mark.Dispose()

Write-Host "Ikon dibuat (warna #$($sample.R.ToString('X2'))$($sample.G.ToString('X2'))$($sample.B.ToString('X2'))):"
Write-Host "  $iconPng"
Write-Host "  $icoPath"
Write-Host "  $(Join-Path $imgDir 'kasbos-mark.png')"
