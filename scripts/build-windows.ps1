param([string]$OutDir = "$PSScriptRoot/../dist")
$ErrorActionPreference = 'Stop'
$root = (Resolve-Path "$PSScriptRoot/..").Path
python "$root/scripts/assemble.py" "$OutDir"
if ($LASTEXITCODE) { throw 'No se pudieron ensamblar los recursos' }
$app = Join-Path (Resolve-Path $OutDir).Path 'Atreyu'
$phpDir = Split-Path (Get-Command php.exe).Source
$motor = Join-Path $app 'motor'
New-Item $motor -ItemType Directory -Force | Out-Null
# Copy runtime dependencies only (including cURL and TLS libraries).
Get-ChildItem $phpDir -File | Where-Object Extension -in '.dll','.exe','.txt' | Copy-Item -Destination $motor
Copy-Item "$phpDir/ext" $motor -Recurse -Force
@'
extension_dir = "ext"
extension=php_mbstring.dll
extension=php_zip.dll
extension=php_curl.dll
extension=php_gd.dll
display_errors=Off
log_errors=On
expose_php=Off
allow_url_fopen=Off
allow_url_include=Off
session.use_strict_mode=1
session.cookie_httponly=1
upload_max_filesize=1024M
post_max_size=1050M
memory_limit=1024M
max_execution_time=600
max_input_time=600
curl.cainfo="cacert.pem"
'@ | Set-Content "$motor/php.ini" -Encoding ASCII
Invoke-WebRequest -Uri 'https://curl.se/ca/cacert.pem' -OutFile "$motor/cacert.pem"
Push-Location $motor
try {
 & "./php.exe" -c "./php.ini" -r 'exit(extension_loaded("curl") && extension_loaded("mbstring") && extension_loaded("zip") && extension_loaded("dom") ? 0 : 1);'
 if ($LASTEXITCODE) {throw 'Motor PHP incompleto'}
} finally {Pop-Location}
$nuget = "$OutDir/nuget"
nuget install Microsoft.Web.WebView2 -Version 1.0.2903.40 -OutputDirectory $nuget -NonInteractive
if ($LASTEXITCODE) {throw 'WebView2 no disponible'}
$wv = Join-Path $nuget 'Microsoft.Web.WebView2.1.0.2903.40'
Copy-Item "$wv/lib/net462/Microsoft.Web.WebView2.Core.dll" $app
Copy-Item "$wv/lib/net462/Microsoft.Web.WebView2.WinForms.dll" $app
Copy-Item "$wv/runtimes/win-x64/native/WebView2Loader.dll" $app
Push-Location $app
try {
 $csc="$env:WINDIR/Microsoft.NET/Framework64/v4.0.30319/csc.exe"
 & $csc /nologo /target:winexe /platform:x64 /optimize+ "/win32icon:$app\estudio\assets\favicon.ico" /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:Microsoft.Web.WebView2.WinForms.dll /reference:Microsoft.Web.WebView2.Core.dll /out:Atreyu.exe "$app\fuentes\Studio.cs" "$app\fuentes\LibraryLocation.cs" "$app\fuentes\Updater.cs" "$app\fuentes\JsonReader.cs"
 if ($LASTEXITCODE) {throw 'Compilación de aplicación falló'}
 $files = Get-ChildItem -File -Recurse | Where-Object Name -ne SHA256.txt | Sort-Object FullName
 $manifest=$files | ForEach-Object { (Get-FileHash -Algorithm SHA256 $_.FullName).Hash.ToLower()+'  '+$_.FullName.Substring($app.Length+1).Replace('\','/') }
 $manifest | Set-Content SHA256.txt -Encoding UTF8
} finally {Pop-Location}
Add-Type -AssemblyName System.IO.Compression.FileSystem
$payload=Join-Path $OutDir 'Atreyu_EPUB_Studio_3.0.0_RC5_Windows_x64.zip'
if(Test-Path $payload){Remove-Item $payload}
python -c 'import pathlib,zipfile,sys; p=pathlib.Path(sys.argv[1]); z=zipfile.ZipFile(sys.argv[2],"w",zipfile.ZIP_DEFLATED); [z.write(f,"Atreyu/"+f.relative_to(p).as_posix()) for f in p.rglob("*") if f.is_file()]; z.close()' $app $payload
if ($LASTEXITCODE) {throw 'No se pudo crear ZIP'}
$setup=Join-Path $OutDir 'Atreyu_EPUB_Studio_Setup_3.0.0_RC5_Windows_x64.exe'
& "$env:WINDIR/Microsoft.NET/Framework64/v4.0.30319/csc.exe" /nologo /target:winexe /platform:x64 /optimize+ "/win32icon:$app\estudio\assets\favicon.ico" /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:System.IO.Compression.dll /reference:System.IO.Compression.FileSystem.dll "/resource:$payload,Atreyu.payload.zip" "/out:$setup" "$app\fuentes\Installer.cs" "$app\fuentes\LibraryLocation.cs"
if ($LASTEXITCODE) {throw 'Compilación de instalador falló'}
$verify=Join-Path $OutDir 'verification-extract'
if(Test-Path $verify){Remove-Item $verify -Recurse -Force}
$proc=Start-Process $setup -ArgumentList @('--extraer',('"{0}"' -f $verify)) -Wait -PassThru
if($proc.ExitCode -ne 0 -or !(Test-Path "$verify/Atreyu.exe")){throw 'Fallo en extracción y verificación del instalador'}
Get-FileHash $setup,$payload -Algorithm SHA256 | Format-Table
# Build and test the legacy-compatible update bridge.
$bridge=Join-Path $OutDir 'Atreyu_EPUB_Studio_Setup_2.2.3_Windows_x64.exe'
$prober=Join-Path $OutDir 'Atreyu_UpdaterTests.exe'
& "$env:WINDIR/Microsoft.NET/Framework64/v4.0.30319/csc.exe" /nologo /target:winexe /platform:x64 /optimize+ "/win32icon:$app\estudio\assets\favicon.ico" /reference:System.Drawing.dll /reference:System.Windows.Forms.dll "/out:$bridge" "$app\fuentes\UpdateBridge.cs" "$app\fuentes\Updater.cs" "$app\fuentes\JsonReader.cs" "$app\fuentes\LibraryLocation.cs"
if ($LASTEXITCODE) {throw 'Compilación del puente de actualización falló'}
& "$env:WINDIR/Microsoft.NET/Framework64/v4.0.30319/csc.exe" /nologo /target:exe /platform:x64 /reference:System.Drawing.dll /reference:System.Windows.Forms.dll "/out:$prober" "$root\tests\UpdaterTests.cs" "$root\tests\LegacyUpdater22.cs" "$app\fuentes\Updater.cs" "$app\fuentes\JsonReader.cs" "$app\fuentes\LibraryLocation.cs"
if ($LASTEXITCODE) {throw 'Compilación de las pruebas de actualización falló'}
& $prober
if ($LASTEXITCODE) {throw 'Pruebas del actualizador fallaron'}
# Exercise the exact installer with its real embedded payload and real Windows locks.
$installerTests=Join-Path $OutDir 'Atreyu_InstallerTests.exe'
& "$env:WINDIR/Microsoft.NET/Framework64/v4.0.30319/csc.exe" /nologo /target:exe /platform:x64 /main:InstallerTests /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:System.IO.Compression.dll /reference:System.IO.Compression.FileSystem.dll "/resource:$payload,Atreyu.payload.zip" "/out:$installerTests" "$root\tests\InstallerTests.cs" "$app\fuentes\Installer.cs" "$app\fuentes\LibraryLocation.cs"
if ($LASTEXITCODE) {throw 'Compilación de las pruebas de instalación falló'}
& $installerTests
if ($LASTEXITCODE) {throw 'Pruebas de bloqueo y actualización fallaron'}
