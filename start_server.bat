@echo off
chcp 65001 >nul
title Система электронного доступа - Локальный сервер

set "PHP_CMD="
set "PHP_ARGS="

if exist "%~dp0php.8.3\php.exe" (
    set "PHP_CMD=%~dp0php.8.3\php.exe"
    set "PHP_ARGS=-c "%~dp0php.8.3\php.ini" -d extension_dir="%~dp0php.8.3\ext""
) else (
    where php >nul 2>nul
    if %errorlevel% equ 0 (
        set "PHP_CMD=php"
    )
)

if "%PHP_CMD%"=="" (
    echo [ОШИБКА] PHP не найден. Установите PHP 8+ или положите папку php.8.3 рядом с проектом.
    pause
    exit /b 1
)

echo ========================================================
echo   Система электронного доступа (PHP + SQLite)
echo   Адрес в браузере: http://localhost:8000
echo   Для остановки нажмите Ctrl+C
echo ========================================================
echo.

if not exist "%~dp0database\access_system.sqlite" (
    echo Первичная инициализация базы данных SQLite...
    "%PHP_CMD%" %PHP_ARGS% "%~dp0database\init_db.php"
    echo.
)

start "" http://localhost:8000
"%PHP_CMD%" %PHP_ARGS% -S localhost:8000 -t "%~dp0."
