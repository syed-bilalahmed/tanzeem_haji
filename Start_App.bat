@echo off
title Tanzeem Software Launcher
echo ===================================================
echo     Tanzeem Software Launcher
echo ===================================================
echo.

:: Check if Apache is running
tasklist /nh /fi "imagename eq httpd.exe" | find /i "httpd.exe" >nul
if %errorlevel% neq 0 (
    echo Starting Apache Web Server...
    if exist "C:\xampp\apache\bin\httpd.exe" (
        start "" /d "C:\xampp" "C:\xampp\apache\bin\httpd.exe"
    ) else if exist "C:\xampp\xampp_start.exe" (
        start "" /d "C:\xampp" "C:\xampp\xampp_start.exe"
    )
) else (
    echo Apache Web Server is already running.
)

:: Check if MySQL is running
tasklist /nh /fi "imagename eq mysqld.exe" | find /i "mysqld.exe" >nul
if %errorlevel% neq 0 (
    echo Starting MySQL Database Server...
    if exist "C:\xampp\mysql\bin\mysqld.exe" (
        start "" /d "C:\xampp" "C:\xampp\mysql\bin\mysqld.exe" --defaults-file=mysql\bin\my.ini --standalone
    )
) else (
    echo MySQL Database Server is already running.
)

echo.
echo Waiting for servers to initialize...
timeout /t 3 /nobreak >nul

echo.
echo Launching Tanzeem Software in your browser...
:: Try to open in Chrome App Mode
start chrome --app=http://localhost/Tanzeem/login.php
if %errorlevel% neq 0 (
    :: If Chrome fails, try Edge
    start msedge --app=http://localhost/Tanzeem/login.php
    if %errorlevel% neq 0 (
        :: Default browser fallback
        start http://localhost/Tanzeem/login.php
    )
)

echo.
echo Launch complete! This window will close shortly.
timeout /t 2 >nul
exit
