$ErrorActionPreference = 'Stop'
# Install from PowerShell under the Windows account that runs PHP and has database access.
# The task inherits that account's configured environment, not this script's temporary variables.
$projectDirectory = Split-Path -Parent $PSScriptRoot
$phpExecutable = (Get-Command php -ErrorAction Stop).Source
$maintenanceScript = Join-Path $PSScriptRoot 'maintenance.php'
$action = New-ScheduledTaskAction -Execute $phpExecutable -Argument ('"' + $maintenanceScript + '"') -WorkingDirectory $projectDirectory
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -ExecutionTimeLimit (New-TimeSpan -Minutes 5)
Register-ScheduledTask -TaskName 'SavoriaReservationMaintenance' -Action $action -Trigger $trigger -Settings $settings -Description 'Expires pending booking holds and retries reservation notifications every minute.'
Write-Output 'Verify task LastRunTime and LastTaskResult using Get-ScheduledTaskInfo SavoriaReservationMaintenance.'

