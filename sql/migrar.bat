@echo off
REM STUDY MATCH - Ejecutor de migraciones (ver sql\migrar.php para el detalle).
REM   sql\migrar.bat            aplica las migraciones pendientes
REM   sql\migrar.bat --estado   muestra cuales estan aplicadas, sin cambiar nada
REM
REM Usa el PHP de MAMP con su php.ini (que activa pdo_mysql). Detecta solo la version de PHP
REM instalada en MAMP (la mas nueva). Si hace falta forzar algo, definilo antes de ejecutar:
REM   set MAMP_DIR=D:\MAMP         (si MAMP no esta en C:\MAMP)
REM   set MAMP_PHP=8.2.14          (version de PHP concreta)
REM Para otra base o usuario:  set DB_NAME=...  /  set DB_USER=...  /  set DB_PASSWORD=...

setlocal
if "%MAMP_DIR%"=="" set MAMP_DIR=C:\MAMP

if not exist "%MAMP_DIR%\bin\php" (
  echo No se encontro la carpeta "%MAMP_DIR%\bin\php". Si MAMP esta en otra ubicacion, defini:  set MAMP_DIR=D:\MAMP
  exit /b 1
)

REM MAMP solo genera conf\phpX\php.ini para las versiones que se iniciaron alguna vez: se elige
REM la mas nueva que tenga php.exe Y php.ini.
if "%MAMP_PHP%"=="" (
  for /f "delims=" %%v in ('dir /b /ad /o-n "%MAMP_DIR%\bin\php\php*" 2^>nul') do (
    if not defined MAMP_PHP if exist "%MAMP_DIR%\bin\php\%%v\php.exe" if exist "%MAMP_DIR%\conf\%%v\php.ini" set "MAMP_PHP=%%v"
  )
  if not defined MAMP_PHP (
    echo No se encontro ninguna version de PHP de MAMP con su php.ini en "%MAMP_DIR%\conf".
    echo Abri MAMP, elegi una version de PHP en Preferences y pulsa Start Servers una vez; luego repeti.
    exit /b 1
  )
  call set MAMP_PHP=%%MAMP_PHP:php=%%
)

set PHP_EXE=%MAMP_DIR%\bin\php\php%MAMP_PHP%\php.exe
set PHP_INI=%MAMP_DIR%\conf\php%MAMP_PHP%\php.ini

if not exist "%PHP_EXE%" (
  echo No se encontro "%PHP_EXE%". Ajusta la version con:  set MAMP_PHP=8.2.14
  exit /b 1
)
if not exist "%PHP_INI%" (
  echo No se encontro "%PHP_INI%". Abri MAMP al menos una vez para que genere su configuracion, o ajusta la version con:  set MAMP_PHP=8.2.14
  exit /b 1
)

echo PHP %MAMP_PHP% ^(%MAMP_DIR%^)
"%PHP_EXE%" -c "%PHP_INI%" "%~dp0migrar.php" %*
exit /b %ERRORLEVEL%
