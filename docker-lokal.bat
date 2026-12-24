@echo off
rem ---------------------------------------------------------------------------------------------
rem  EduKSX-Finance lokal in Docker (Windows, Docker Desktop)
rem
rem  Doppelklick: auschecken, Branch waehlen, mit main mergen, Image bauen,
rem  Container "eduksx-finance" starten.
rem  docker-lokal.bat BRANCH        diesen Branch nehmen
rem  docker-lokal.bat main          nur main
rem  docker-lokal.bat --ohne-pull   nichts von GitHub holen, ausgecheckten Stand bauen
rem
rem  Der Ablauf steht in docker\lokal.sh und laeuft in der Git Bash (kommt mit Git fuer Windows).
rem ---------------------------------------------------------------------------------------------
setlocal
chcp 65001 >nul
title EduKSX-Finance in Docker
cd /d "%~dp0" || goto :fehler

where git >nul 2>nul || (echo  [Fehler] Git fehlt. https://git-scm.com & goto :fehler)

rem Git Bash ueber den Ordner von Git suchen: "bash" allein waere unter Windows oft WSL.
set "GITBASH="
for /f "delims=" %%i in ('git --exec-path') do set "GITBASH=%%~fi\..\..\..\bin\bash.exe"
if not exist "%GITBASH%" echo  [Fehler] Git Bash fehlt. Bitte Git fuer Windows installieren: https://git-scm.com
if not exist "%GITBASH%" goto :fehler

rem Beim Auschecken kann sich diese Datei aendern. Darum steht der Rest auf einer Zeile.
"%GITBASH%" docker/lokal.sh %* && (pause & exit /b 0) || (pause & exit /b 1)

:fehler
pause
exit /b 1
