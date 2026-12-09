param([string]$PhpExe = 'D:\php\php\php.exe', [string]$TaskName = 'INFO4190 IT Support Automation',
      [ValidatePattern('^[A-Za-z0-9_]+$')][string]$DatabaseName = 'it_support_system')
$ErrorActionPreference = 'Stop'
$php = (Get-Item -LiteralPath $PhpExe).FullName
$worker = (Get-Item -LiteralPath (Join-Path $PSScriptRoot 'automation_worker.php')).FullName
if (Get-ScheduledTask -TaskName $TaskName -ErrorAction SilentlyContinue) { throw 'Task already exists; inspect it in Task Scheduler. Nothing changed.' }
$action = New-ScheduledTaskAction -Execute $php -Argument ('"{0}" --database={1}' -f $worker,$DatabaseName)
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date).AddMinutes(1) -RepetitionInterval (New-TimeSpan -Minutes 1)
$settings = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries
$owner = [System.Security.Principal.WindowsIdentity]::GetCurrent().Name
$principal = New-ScheduledTaskPrincipal -UserId $owner -LogonType Interactive -RunLevel Limited
Register-ScheduledTask -TaskName $taskName -Action $action -Trigger $trigger -Settings $settings -Principal $principal -Description 'Check helpdesk SLA deadlines and retry pending in-app notifications.'
Start-ScheduledTask -TaskName $taskName
