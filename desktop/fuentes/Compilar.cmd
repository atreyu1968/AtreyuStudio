@echo off
setlocal
cd /d "%~dp0.."
"%WINDIR%\Microsoft.NET\Framework64\v4.0.30319\csc.exe" /nologo /target:winexe /platform:x64 /optimize+ /win32icon:estudio\assets\favicon.ico /reference:System.Drawing.dll /reference:System.Windows.Forms.dll /reference:Microsoft.Web.WebView2.WinForms.dll /reference:Microsoft.Web.WebView2.Core.dll /out:Atreyu.exe fuentes\Studio.cs fuentes\LibraryLocation.cs fuentes\Updater.cs fuentes\JsonReader.cs
exit /b %errorlevel%
