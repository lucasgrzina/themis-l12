<#
.SYNOPSIS
  Sube a PRODUCCION por SSH las vistas de correo corregidas (resources/views/vendor/mail)
  y limpia la cache de vistas compiladas (php artisan view:clear).

.DESCRIPTION
  Los layouts de mail se habian publicado desde una version vieja de Laravel y usaban la
  sintaxis obsoleta "{{ $var or 'default' }}", que en PHP 8 / Laravel 12 dispara
  "Undefined variable $subcopy" y tumba el envio de correos en prod. Ya se corrigieron a
  "{{ $var ?? 'default' }}". Este script:
    - Copia los archivos corregidos a /tmp del servidor (pscp).
    - Los instala en su lugar como www-data (umask 002: 664), conservando el propietario.
    - Corre "php artisan view:clear" para descartar el Blade compilado del layout viejo.
  Solo toca los archivos listados en $Files: no borra ni modifica nada mas.

.EXAMPLE
  .\database\scripts\subir_vistas_mail_a_prod.ps1 -DryRun   # muestra que haria, no envia nada

.EXAMPLE
  .\database\scripts\subir_vistas_mail_a_prod.ps1           # sube y limpia la cache
#>
param(
    [string]$Target = 'ubuntu@168.205.94.185',
    [string]$RemotePath = '/var/www/html/themis',
    [string]$Key = 'C:\AmazonKeys\baehost.ppk',
    [string]$Source = (Join-Path $PSScriptRoot '..\..'),
    # Rutas (relativas a la raiz del proyecto) de las vistas a subir.
    [string[]]$Files = @(
        'resources/views/vendor/mail/html/layout.blade.php',
        'resources/views/vendor/mail/html/button.blade.php'
    ),
    [switch]$DryRun,
    # No correr "php artisan view:clear" tras subir (por defecto si se corre).
    [switch]$SkipViewClear
)

$ErrorActionPreference = 'Stop'
try { [Console]::OutputEncoding = [Text.Encoding]::UTF8 } catch { }

$usePutty = [bool]($Key -and $Key -like '*.ppk')
$sshTool = if ($usePutty) { 'plink' } else { 'ssh' }
$cpTool = if ($usePutty) { 'pscp' } else { 'scp' }
foreach ($t in @($sshTool, $cpTool)) {
    if (-not (Get-Command $t -ErrorAction SilentlyContinue)) { throw "No se encontro '$t' en el PATH." }
}
if ($Key -and -not (Test-Path $Key)) { throw "No existe la clave: $Key" }
$Source = (Resolve-Path $Source).Path.TrimEnd('\')

# Los comandos remotos usan solo comillas simples (compatible con Windows PowerShell 5.1).
function Invoke-Remote([string]$cmd) {
    if ($usePutty) { & plink -batch -i $Key $Target $cmd }
    else {
        $o = @('-o', 'ConnectTimeout=15'); if ($Key) { $o += @('-i', $Key) }
        & ssh @o $Target $cmd
    }
}
function Copy-ToRemote([string]$localFile, [string]$remoteFile) {
    if ($usePutty) { & pscp -batch -q -i $Key $localFile "${Target}:$remoteFile" }
    else { $o = @(); if ($Key) { $o = @('-i', $Key) }; & scp @o $localFile "${Target}:$remoteFile" }
    if ($LASTEXITCODE -ne 0) { throw "Fallo la copia de $localFile (codigo $LASTEXITCODE)." }
}

# ---- 1. Validar archivos locales ----
$items = @()
foreach ($rel in $Files) {
    $relN = $rel -replace '\\', '/'
    $local = Join-Path $Source ($relN -replace '/', '\')
    if (-not (Test-Path -LiteralPath $local -PathType Leaf)) { throw "No existe el archivo local: $local" }
    $items += [pscustomobject]@{ Rel = $relN; Local = (Resolve-Path -LiteralPath $local).Path }
}

Write-Host "Origen : $Source"
Write-Host "Destino: $Target`:$RemotePath"
Write-Host ("Archivos a subir ({0}):" -f $items.Count)
foreach ($it in $items) { Write-Host ("  {0}  ({1:N0} bytes)" -f $it.Rel, (Get-Item -LiteralPath $it.Local).Length) }

if ($DryRun) {
    Write-Host ''
    Write-Host 'DryRun: no se envio nada ni se limpio la cache.' -ForegroundColor Yellow
    if (-not $SkipViewClear) { Write-Host 'Se correria: php artisan view:clear' }
    return
}

# ---- 2. Subir a /tmp y luego instalar en su lugar como www-data ----
$id = [guid]::NewGuid().ToString('N')
$remoteTmp = "/tmp/themis_vistas_$id"
Invoke-Remote "mkdir -p '$remoteTmp'" | Out-Null

$installLines = @("set -e", "umask 002")
foreach ($it in $items) {
    $base = ($it.Rel -split '/')[-1]
    $tmpFile = "$remoteTmp/$base"
    Write-Host ("Subiendo {0} ..." -f $it.Rel)
    Copy-ToRemote $it.Local $tmpFile
    $dest = "$RemotePath/$($it.Rel)"
    # instala conservando propietario/grupo del archivo que ya esta en el servidor
    $installLines += "mkdir -p '$(Split-Path -Parent $dest -ErrorAction SilentlyContinue)'".Replace('\', '/')
    $installLines += "cp -f '$tmpFile' '$dest'"
}
$installScript = ($installLines -join "`n")

Write-Host 'Instalando en el servidor como www-data...'
# escribimos el script de instalacion en el servidor y lo corremos con sudo -u www-data
$b64 = [Convert]::ToBase64String([Text.Encoding]::UTF8.GetBytes($installScript))
Invoke-Remote "echo '$b64' | base64 -d > '$remoteTmp/install.sh'" | Out-Null
Invoke-Remote "sudo -n -u www-data bash '$remoteTmp/install.sh'" | Out-Null

# ---- 3. Limpiar cache de vistas compiladas ----
if (-not $SkipViewClear) {
    Write-Host 'Limpiando cache de vistas (php artisan view:clear)...'
    Invoke-Remote "cd '$RemotePath' && sudo -n -u www-data php artisan view:clear"
}

# ---- 4. Limpieza y verificacion ----
Invoke-Remote "rm -rf '$remoteTmp'" | Out-Null

Write-Host ''
Write-Host 'Verificando en el servidor...'
foreach ($it in $items) {
    $out = Invoke-Remote "test -f '$RemotePath/$($it.Rel)' && stat -c '%s %U:%G %a' '$RemotePath/$($it.Rel)' || echo 'FALTA'"
    Write-Host ("  {0}  ->  {1}" -f $it.Rel, ($out -join ' '))
}

Write-Host ''
Write-Host 'Listo.' -ForegroundColor Green
