@echo off
REM STUDY MATCH - Ejecutor de migraciones (ver sql\migrar.php para el detalle).
REM   sql\migrar.bat            aplica las migraciones pendientes
REM   sql\migrar.bat --estado   muestra cuales estan aplicadas, sin cambiar nada
REM
REM Usa el PHP de MAMP con su php.ini (que activa pdo_mysql). Si tu MAMP usa otra version de PHP,
REM definila antes:  set MAMP_PHP=8.2.14
REM Para otra base o usuario:  set DB_NAME=...  /  set DB_USER=...  /  set DB_PASSWORD=...

setlocal
if "%MAMP_PHP%"=="" set MAMP_PHP=8.3.1
set PHP_EXE=C:\MAMP\bin\php\php%MAMP_PHP%\php.exe
set PHP_INI=C:\MAMP\conf\php%MAMP_PHP%\php.ini

if not exist "%PHP_EXE%" (
  echo No se encontro "%PHP_EXE%". Ajusta la version con:  set MAMP_PHP=8.2.14
  exit /b 1
)

"%PHP_EXE%" -c "%PHP_INI%" "%~dp0migrar.php" %*
exit /b %ERRORLEVEL%
