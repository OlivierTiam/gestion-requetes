# Construit livrable/gestion-requetes.zip : fichiers suivis par git (git archive HEAD) + dossier vendor/ local.
# Ne contient donc jamais storage/installed.lock, config/config.local.php, storage/imports/*.json, .superpowers/ ni .git/.
# Usage : powershell -ExecutionPolicy Bypass -File outils\creer-livrable.ps1
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem

$racine = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$sortie = Join-Path $racine 'livrable'
$zipFinal = Join-Path $sortie 'gestion-requetes.zip'
$temp = Join-Path ([System.IO.Path]::GetTempPath()) ('livrable_' + [guid]::NewGuid().ToString('N'))

if (-not (Test-Path (Join-Path $racine 'vendor\autoload.php'))) {
    throw "vendor/autoload.php introuvable : lancez d'abord 'composer install'."
}
New-Item -ItemType Directory -Force $sortie | Out-Null
New-Item -ItemType Directory -Force $temp | Out-Null
try {
    # 1. Fichiers suivis par git uniquement
    $archive = Join-Path $temp 'git.zip'
    Push-Location $racine
    try { & git archive --format=zip --output="$archive" HEAD } finally { Pop-Location }
    if ($LASTEXITCODE -ne 0) { throw 'git archive a échoué.' }
    $contenu = Join-Path $temp 'contenu'
    [System.IO.Compression.ZipFile]::ExtractToDirectory($archive, $contenu)

    # 2. Documentation interne exclue, puis vendor/ local ajouté
    $docs = Join-Path $contenu 'docs'
    if (Test-Path $docs) { Remove-Item -Recurse -Force $docs }
    Copy-Item -Recurse -Force (Join-Path $racine 'vendor') (Join-Path $contenu 'vendor')

    # 3. Zip final (séparateurs « / » dans les noms d'entrées), dossier racine « gestion-requetes/ »
    if (Test-Path $zipFinal) { Remove-Item -Force $zipFinal }
    $zip = [System.IO.Compression.ZipFile]::Open($zipFinal, [System.IO.Compression.ZipArchiveMode]::Create)
    try {
        $base = (Resolve-Path $contenu).Path.TrimEnd('\')
        foreach ($f in Get-ChildItem -Recurse -File -Force $contenu) {
            $rel = $f.FullName.Substring($base.Length + 1).Replace('\', '/')
            [void][System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile($zip, $f.FullName, 'gestion-requetes/' + $rel, [System.IO.Compression.CompressionLevel]::Optimal)
        }
    } finally { $zip.Dispose() }
} finally {
    if (Test-Path $temp) { Remove-Item -Recurse -Force $temp }
}
$taille = [math]::Round((Get-Item $zipFinal).Length / 1MB, 2)
Write-Host "Livrable créé : $zipFinal ($taille Mo)"
