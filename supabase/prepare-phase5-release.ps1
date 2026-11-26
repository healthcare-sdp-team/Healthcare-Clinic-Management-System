[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
$versions = [ordered]@{
    '20261126000000' = '20261125113021'
    '20261126000001' = '20261125113027'
    '20261126000002' = '20261125113034'
    '20261126000003' = '20261125113040'
    '20261126000004' = '20261125113045'
    '20261126000005' = '20261125113050'
    '20261126000006' = '20261125113058'
}
$auth = @('20261124000000_create_authentication_foundation.sql', '20261124000001_enable_staff_first_login_password_change.sql')
$approved = '20261127000000_prepare_doctor_media_worker.sql'
$expectedHash = 'C0F3B5332FD1130B1E0B2586B90B3C9A6D6D77E79A36126031BD5B89579E00DE'
$source = Join-Path $PSScriptRoot 'migrations'
$approvedPath = Join-Path $source $approved
$utf8 = [Text.UTF8Encoding]::new($false, $true)
$approvedBytes = [IO.File]::ReadAllBytes($approvedPath)
# A Windows checkout can translate line endings. Emit exactly the reviewed LF bytes.
$approvedBytes = $utf8.GetBytes($utf8.GetString($approvedBytes).Replace("`r`n", "`n"))
$hasher = [Security.Cryptography.SHA256]::Create()
try {
    $approvedHash = [BitConverter]::ToString($hasher.ComputeHash($approvedBytes)).Replace('-', '')
} finally {
    $hasher.Dispose()
}
if ($approvedHash -ne $expectedHash) {
    throw 'The approved migration bytes have changed. Obtain a new review before preparing a release.'
}

$files = Get-ChildItem -LiteralPath $source -Filter '*.sql' -File
$copies = [ordered]@{}
foreach ($name in @($auth + $approved)) {
    $matches = @($files | Where-Object Name -eq $name)
    if ($matches.Count -ne 1) { throw "Missing expected migration $name" }
    $copies[$name] = $matches[0].FullName
}
foreach ($version in $versions.Keys) {
    $matches = @($files | Where-Object Name -like "${version}_*.sql")
    if ($matches.Count -ne 1) { throw "Expected exactly one repository migration for version $version" }
    $copies[($versions[$version] + $matches[0].Name.Substring(14))] = $matches[0].FullName
}
if ($files.Count -ne $copies.Count) {
    throw 'Additional repository migrations found. Resolve the release scope with the team first.'
}

$release = Join-Path ([IO.Path]::GetTempPath()) ('clinic-phase5-release-' + [guid]::NewGuid())
$target = Join-Path $release 'supabase/migrations'
New-Item -ItemType Directory -Path $target | Out-Null
foreach ($name in $copies.Keys) {
    $destination = Join-Path $target $name
    if ($name -eq $approved) {
        [IO.File]::WriteAllBytes($destination, $approvedBytes)
    } else {
        Copy-Item -LiteralPath $copies[$name] -Destination $destination
    }
}
if ((Get-FileHash -LiteralPath (Join-Path $target $approved)).Hash -ne $expectedHash) {
    throw 'Release copy does not match the approved migration.'
}
Write-Output $release
