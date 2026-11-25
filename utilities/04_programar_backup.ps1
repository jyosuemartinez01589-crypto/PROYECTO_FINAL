# utilities/04_programar_backup.ps1
# Registra una tarea de Windows que crea un respaldo completo cada día.
#
# Uso (PowerShell):
#   powershell -ExecutionPolicy Bypass -File utilities\04_programar_backup.ps1
#   powershell -ExecutionPolicy Bypass -File utilities\04_programar_backup.ps1 -Hora "03:30"
#   powershell -ExecutionPolicy Bypass -File utilities\04_programar_backup.ps1 -PhpExe "C:\ruta\php.exe"
#
# Para quitarla:  Unregister-ScheduledTask -TaskName "Taqueria-Backup-Diario" -Confirm:$false

param(
    [string]$Hora = "02:00",
    [string]$PhpExe = ""
)

$ErrorActionPreference = "Stop"

$proyecto = Split-Path -Parent $PSScriptRoot
$script   = Join-Path $proyecto "utilities\03_backup_cli.php"

if (-not $PhpExe) {
    $php = Get-ChildItem "C:\laragon\bin\php" -Recurse -Filter php.exe -ErrorAction SilentlyContinue |
           Sort-Object FullName -Descending | Select-Object -First 1
    if (-not $php) {
        throw "No se encontró php.exe en Laragon. Pásalo con -PhpExe 'C:\ruta\php.exe'."
    }
    $PhpExe = $php.FullName
}

if (-not (Test-Path (Join-Path $proyecto "config\mysql-backup.cnf"))) {
    Write-Warning "Falta config\mysql-backup.cnf (copia mysql-backup.cnf.example). La tarea fallará hasta crearlo."
}

$accion      = New-ScheduledTaskAction -Execute $PhpExe -Argument "`"$script`" full" -WorkingDirectory $proyecto
$disparador  = New-ScheduledTaskTrigger -Daily -At $Hora
$ajustes     = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries

Register-ScheduledTask -TaskName "Taqueria-Backup-Diario" `
    -Action $accion -Trigger $disparador -Settings $ajustes `
    -Description "Respaldo diario de la base de datos taqueria" -Force | Out-Null

Write-Host "Tarea 'Taqueria-Backup-Diario' creada: todos los días a las $Hora."
Write-Host "PHP: $PhpExe"
Write-Host "Prueba manual: & `"$PhpExe`" `"$script`" full"
