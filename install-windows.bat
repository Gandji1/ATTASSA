@echo off
rem ============================================================
rem  Attasa Book - installation Windows (XAMPP)
rem  Double-cliquez sur ce fichier. Il verifie chaque prerequis
rem  et s'arrete avec un message clair si quelque chose manque.
rem ============================================================
setlocal
cd /d "%~dp0"
echo.
echo === 1/8 PHP =====================================================
where php >nul 2>nul
if errorlevel 1 (
    if exist "C:\xampp\php\php.exe" (
        set "PATH=C:\xampp\php;%PATH%"
        echo PHP trouve dans C:\xampp\php
    ) else (
        echo [ERREUR] PHP introuvable. Installez XAMPP avec PHP 8.2 ou plus :
        echo          https://www.apachefriends.org/fr/download.html
        goto :fail
    )
)
php -r "exit(version_compare(PHP_VERSION,'8.2.0','>=')?0:1);"
if errorlevel 1 (
    echo [ERREUR] Laravel 11 exige PHP 8.2 ou plus. Version actuelle :
    php -v
    echo          Installez une version recente de XAMPP ^(PHP 8.2/8.3^).
    goto :fail
)
php -v | findstr /b "PHP"

echo.
echo === 2/8 Extensions PHP ==========================================
set "MISSING="
for %%e in (pdo_mysql mbstring openssl fileinfo zip gd intl curl) do (
    php -r "exit(extension_loaded('%%e')?0:1);" || (
        echo [MANQUANT] extension %%e
        set "MISSING=1"
    )
)
if defined MISSING (
    echo.
    echo Ouvrez le fichier php.ini ^(XAMPP : bouton Config d'Apache ^> PHP ^(php.ini^)^),
    echo retirez le point-virgule devant les lignes extension=... listees ci-dessus,
    echo enregistrez, puis relancez ce script.
    php --ini | findstr /c:"Loaded Configuration"
    goto :fail
)
echo OK

echo.
echo === 3/8 Composer et Node.js =====================================
where composer >nul 2>nul
if errorlevel 1 (
    echo [ERREUR] Composer introuvable : https://getcomposer.org/Composer-Setup.exe
    goto :fail
)
where npm >nul 2>nul
if errorlevel 1 (
    echo Node.js absent : pas bloquant, l'interface compilee est fournie dans
    echo public\build. Installez-le seulement pour modifier le CSS/JS.
    set "NO_NPM=1"
)
echo OK

echo.
echo === 4/8 Fichier .env ============================================
if not exist ".env" (
    copy /y ".env.xampp" ".env" >nul
    echo .env cree a partir de .env.xampp
) else (
    echo .env deja present ^(conserve^)
)

echo.
echo === 5/8 MySQL et base de donnees ================================
php scripts\windows-check-db.php
if errorlevel 1 goto :fail

echo.
echo === 6/8 Dependances PHP ^(composer install^) =====================
call composer install --no-interaction
if errorlevel 1 goto :fail
findstr /r /c:"^APP_KEY=base64:" .env >nul || php artisan key:generate --force

echo.
echo === 7/8 Tables et donnees de demonstration ======================
php artisan config:clear
php artisan migrate --seed --force
if errorlevel 1 goto :fail
if not exist "public\storage" (
    php artisan storage:link
    if not exist "public\storage" (
        echo Lien symbolique refuse par Windows, creation d'une jonction a la place...
        mklink /J "public\storage" "storage\app\public" >nul 2>nul
    )
    if not exist "public\storage" (
        echo [ATTENTION] Les images envoyees ne s'afficheront pas.
        echo             Relancez ce script en tant qu'administrateur pour corriger.
    )
)

echo.
echo === 8/8 Interface ===============================================
if defined NO_NPM (
    echo Node.js absent : utilisation de l'interface deja compilee.
) else (
    call npm install
    if errorlevel 1 goto :fail
    call npm run build
    if errorlevel 1 goto :fail
)
if not exist "public\build\manifest.json" (
    echo [ERREUR] Interface non compilee et public\build absent.
    echo          Installez Node.js ^(https://nodejs.org^) puis relancez.
    goto :fail
)

echo.
echo ============================================================
echo  Installation terminee. Lancez maintenant start-windows.bat
echo  Admin : admin@attasabook.com / Admin@2024!
echo ============================================================
pause
exit /b 0

:fail
echo.
echo Installation interrompue. Corrigez le point ci-dessus et relancez.
pause
exit /b 1
