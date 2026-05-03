@echo off
setlocal

set "APP_DIR=%~dp0"
if "%APP_DIR:~-1%"=="\" set "APP_DIR=%APP_DIR:~0,-1%"
set "APP_URL=http://127.0.0.1:8000"
set "APP_HOST=127.0.0.1"
set "APP_PORT=8000"
set "PHP_EXE=C:\wamp64\bin\php\php8.2.26\php.exe"
set "APP_ENV=dev"
set "APP_DEBUG=1"
set "APP_SECRET=bf9d9bde53301d9cfb1d161c191043a8"
set "DATABASE_URL=mysql://root:@127.0.0.1:3306/mindsphere?serverVersion=8.0.32^&charset=utf8mb4"

cd /d "%APP_DIR%"

if not exist "%PHP_EXE%" (
    echo PHP introuvable: %PHP_EXE%
    echo Verifie le chemin de PHP dans start-app.bat.
    pause
    exit /b 1
)

netstat -ano | findstr ":%APP_PORT% " | findstr "LISTENING" >nul
if %errorlevel%==0 (
    echo MindSphere is already running on %APP_URL%
    start "" "%APP_URL%"
    pause
    exit /b 0
)

echo Starting MindSphere...
echo URL: %APP_URL%
echo.
echo Keep this window open while using the application.
echo Close it to stop the local server.
echo.

start "MindSphere Server" cmd /k "set ""APP_ENV=%APP_ENV%"" && set ""APP_DEBUG=%APP_DEBUG%"" && set ""APP_SECRET=%APP_SECRET%"" && set ""DATABASE_URL=mysql://root:@127.0.0.1:3306/mindsphere?serverVersion=8.0.32&charset=utf8mb4"" && ""%PHP_EXE%"" -S %APP_HOST%:%APP_PORT% -t public public/index.php"
timeout /t 2 /nobreak >nul
start "" "%APP_URL%"

pause
