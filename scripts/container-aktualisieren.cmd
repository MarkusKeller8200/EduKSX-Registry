@echo off
rem EduKSX-Registry im eigenen Docker aktualisieren (#501). Startet container-aktualisieren.sh mit Git Bash.
setlocal EnableDelayedExpansion
set "GITBASH=%ProgramFiles%\Git\bin\bash.exe"
if not exist "%GITBASH%" set "GITBASH=%LocalAppData%\Programs\Git\bin\bash.exe"
if not exist "%GITBASH%" echo Git fuer Windows fehlt: https://git-scm.com/download/win & pause & exit /b 1
rem Eine Zeile: Das Skript aktualisiert beim Holen auch diese Datei
"%GITBASH%" "%~dp0container-aktualisieren.sh" %* & set "ENDE=!errorlevel!" & pause & exit /b !ENDE!
