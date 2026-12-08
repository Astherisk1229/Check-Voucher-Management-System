@echo off
setlocal enabledelayedexpansion
rem ============================================================
rem  DK Trading - Check Voucher Management System
rem
rem  Starts the bundled PHP server on a free loopback port, waits
rem  until it answers, then opens the app window. Nothing here
rem  touches the system: no install, no service, no registry.
rem ============================================================

cd /d "%~dp0"
set "APPROOT=%~dp0"

rem ---- Where vouchers are stored -----------------------------
rem  Deliberately NOT inside the install folder. Program Files is
rem  read-only for standard users, and an upgrade would overwrite
rem  it - taking every voucher with it.
if "%CVMS_DATA_DIR%"=="" (
    set "CVMS_DATA_DIR=%LOCALAPPDATA%\DK Trading\Check Voucher"
)
if not exist "%CVMS_DATA_DIR%" mkdir "%CVMS_DATA_DIR%" 2>nul

rem ---- Locate PHP --------------------------------------------
set "PHPEXE=%APPROOT%php\php.exe"
if not exist "%PHPEXE%" (
    rem Fall back to a PHP already on PATH (developer machines).
    where php >nul 2>nul && set "PHPEXE=php"
)
if not exist "%PHPEXE%" if not "%PHPEXE%"=="php" (
    echo Could not find the bundled PHP runtime.
    echo Expected it at: %APPROOT%php\php.exe
    pause
    exit /b 1
)

rem ---- Prepare the database ----------------------------------
rem  Creates it on first launch, backs it up on every later one.
"%PHPEXE%" "%APPROOT%bin\startup.php"
if errorlevel 1 (
    echo The voucher database could not be prepared.
    pause
    exit /b 1
)

rem ---- Find a free port --------------------------------------
rem  Fixed ports collide with whatever else the PC runs. Probe
rem  upward from 8750 until one is not listening.
set "PORT="
for /l %%p in (8750,1,8800) do (
    if not defined PORT (
        netstat -ano -p tcp | findstr /r /c:"127.0.0.1:%%p .*LISTENING" >nul
        if errorlevel 1 set "PORT=%%p"
    )
)
if not defined PORT (
    echo No free port between 8750 and 8800.
    pause
    exit /b 1
)

set "URL=http://127.0.0.1:%PORT%/"

rem ---- Start the server --------------------------------------
rem  Bound to 127.0.0.1 so it is unreachable from the network.
start "" /b "%PHPEXE%" -S 127.0.0.1:%PORT% -t "%APPROOT%public" "%APPROOT%router.php"

rem ---- Wait until it actually answers -------------------------
rem  Opening the window before the server is up shows a connection
rem  error, which a non-technical user reads as "it is broken".
set "READY="
for /l %%i in (1,1,40) do (
    if not defined READY (
        powershell -NoProfile -Command ^
          "try{$r=Invoke-WebRequest -UseBasicParsing -Uri '%URL%health.php' -TimeoutSec 2; if($r.StatusCode -eq 200){exit 0}else{exit 1}}catch{exit 1}" >nul 2>nul
        if not errorlevel 1 set "READY=1"
        if not defined READY ping -n 1 -w 250 127.0.0.1 >nul
    )
)

if not defined READY (
    echo The voucher system did not start. Please contact support.
    pause
    exit /b 1
)

rem ---- Open the window ----------------------------------------
rem  App mode gives a clean window with no address bar or tabs.
rem  If neither browser is present, fall back to the default one.
set "CHROME="
if exist "%ProgramFiles%\Google\Chrome\Application\chrome.exe"      set "CHROME=%ProgramFiles%\Google\Chrome\Application\chrome.exe"
if exist "%ProgramFiles(x86)%\Google\Chrome\Application\chrome.exe" set "CHROME=%ProgramFiles(x86)%\Google\Chrome\Application\chrome.exe"
if exist "%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe" if "%CHROME%"=="" set "CHROME=%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe"
if exist "%ProgramFiles%\Microsoft\Edge\Application\msedge.exe"      if "%CHROME%"=="" set "CHROME=%ProgramFiles%\Microsoft\Edge\Application\msedge.exe"

if not "%CHROME%"=="" (
    "%CHROME%" --app=%URL% --window-size=1280,900 --user-data-dir="%CVMS_DATA_DIR%\browser"
) else (
    start "" "%URL%"
    rem  Without a window to wait on, hold the server open until the
    rem  user closes it from the tray or signs out.
    timeout /t -1 >nul
)

rem ---- Shut the server down when the window closes ------------
for /f "tokens=5" %%a in ('netstat -ano -p tcp ^| findstr /r /c:"127.0.0.1:%PORT% .*LISTENING"') do (
    taskkill /pid %%a /f >nul 2>nul
)
endlocal
