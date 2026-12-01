@echo off
rem Attasa Book - demarrage du serveur local. Laissez cette fenetre OUVERTE.
setlocal
cd /d "%~dp0"
where php >nul 2>nul || set "PATH=C:\xampp\php;%PATH%"
if not exist "vendor\autoload.php" (
    echo [ERREUR] Lancez d'abord install-windows.bat
    pause
    exit /b 1
)
php scripts\windows-check-db.php || (pause & exit /b 1)
echo.
echo  Site : http://127.0.0.1:8000
echo  NE FERMEZ PAS cette fenetre : fermer = arreter le site.
echo.
start "" cmd /c "timeout /t 3 >nul & start http://127.0.0.1:8000"
php artisan serve --host=127.0.0.1 --port=8000
pause
