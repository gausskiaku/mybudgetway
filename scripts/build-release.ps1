# Builds a ready-to-upload zip for shared hosting (HostPapa cPanel).
#
#   powershell -ExecutionPolicy Bypass -File scripts\build-release.ps1
#
# Result: dist\mybudgetway-<date>.zip containing the application with
#  - vendor installed with --no-dev --optimize-autoloader,
#  - public\build compiled (npm run build),
# and WITHOUT .env, tests, node_modules, context.txt, spreadsheets or any
# file that is not committed in git (personal files are never included).
$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
Set-Location $root

$stamp = Get-Date -Format 'yyyyMMdd-HHmm'
$dist = Join-Path $root 'dist'
$stage = Join-Path $dist 'mybudgetway'
$zip = Join-Path $dist "mybudgetway-$stamp.zip"

if (git status --porcelain --untracked-files=no) { Write-Warning 'Uncommitted changes are NOT included (only committed files are packaged).' }

Write-Host '1/5 Compiling the front-end (npm run build)...'
npm run build | Out-Null
if ($LASTEXITCODE -ne 0) { throw 'npm run build failed' }

Write-Host '2/5 Exporting the committed files (git archive)...'
if (Test-Path $stage) { Remove-Item -Recurse -Force $stage }
New-Item -ItemType Directory -Force $stage | Out-Null
$src = Join-Path $dist 'source.zip'
git archive --format=zip -o $src HEAD
Expand-Archive -Path $src -DestinationPath $stage -Force
Remove-Item $src

# Not needed on the server.
foreach ($p in @('tests', 'phpunit.xml', '.claude', 'docs\agents', 'docs\rapport-tests-utilisateur.md', 'package.json', 'package-lock.json', 'vite.config.js', '.editorconfig', '.gitattributes', '.gitignore', 'scripts')) {
    $full = Join-Path $stage $p
    if (Test-Path $full) { Remove-Item -Recurse -Force $full }
}
Get-ChildItem $stage -Recurse -Include *.xlsx, *.xls, *.xlsm, context.txt, .env -Force | Remove-Item -Force

Write-Host '3/5 Copying the compiled assets...'
Copy-Item -Recurse -Force (Join-Path $root 'public\build') (Join-Path $stage 'public\build')

Write-Host '4/5 Installing PHP dependencies (no dev, optimized autoloader)...'
Push-Location $stage
$env:XDEBUG_MODE = 'off'
composer install --no-dev --optimize-autoloader --no-interaction --no-progress --no-scripts
if ($LASTEXITCODE -ne 0) { Pop-Location; throw 'composer install failed' }
php artisan package:discover --ansi | Out-Null
# Empty runtime folders (kept by their .gitignore files).
foreach ($d in @('storage\app\private', 'storage\framework\cache\data', 'storage\framework\sessions', 'storage\framework\views', 'storage\logs', 'bootstrap\cache')) {
    New-Item -ItemType Directory -Force (Join-Path $stage $d) | Out-Null
}
Pop-Location

Write-Host '5/5 Creating the zip...'
if (Test-Path $zip) { Remove-Item -Force $zip }
Push-Location $dist
tar -a -c -f $zip mybudgetway
Pop-Location
Remove-Item -Recurse -Force $stage

$size = [math]::Round((Get-Item $zip).Length / 1MB, 1)
Write-Host "Done: $zip ($size MB)"
