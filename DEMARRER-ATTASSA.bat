@echo off
title Attasa Book
cd /d "%~dp0"

rem Cherche PHP : d'abord dans le PATH, sinon dans les emplacements XAMPP habituels.
set "PHPEXE="
for /f "delims=" %%p in ('where php 2^>nul') do if not defined PHPEXE set "PHPEXE=%%p"
if not defined PHPEXE if exist "C:\xampp\php\php.exe" set "PHPEXE=C:\xampp\php\php.exe"
if not defined PHPEXE if exist "D:\xampp\php\php.exe" set "PHPEXE=D:\xampp\php\php.exe"
if not defined PHPEXE if exist "E:\xampp\php\php.exe" set "PHPEXE=E:\xampp\php\php.exe"
if not defined PHPEXE if exist "%ProgramFiles%\xampp\php\php.exe" set "PHPEXE=%ProgramFiles%\xampp\php\php.exe"

if not defined PHPEXE (
    echo.
    echo   /!\ PHP introuvable.
    echo.
    echo   Installez XAMPP ^(PHP 8.2 ou plus^) :
    echo   https://www.apachefriends.org/fr/download.html
    echo.
    echo   Si XAMPP est installe ailleurs que C:\xampp, ouvrez ce fichier
    echo   avec le Bloc-notes et ajoutez le chemin de php.exe ci-dessus.
    echo.
    pause
    exit /b 1
)

"%PHPEXE%" "%~dp0scripts\demarrer.php" %*

echo.
echo   Le serveur est arrete.
pause
