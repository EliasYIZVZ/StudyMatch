@echo off
rem Pruebas automáticas de Study Match (usa el PHP de MAMP; MAMP_PHP cambia la versión).
rem   tests\run.bat                 corre todo
rem   tests\run.bat --unit          solo pruebas sin servidor
rem   tests\run.bat --http          solo pruebas contra el servidor temporal
rem   tests\run.bat --filtro texto  solo las pruebas cuyo nombre contiene el texto
rem   tests\run.bat --conservar     no borra la base temporal al terminar
setlocal
if "%MAMP_PHP%"=="" set MAMP_PHP=8.3.1
set PHP_EXE=C:\MAMP\bin\php\php%MAMP_PHP%\php.exe
set PHP_INI=C:\MAMP\conf\php%MAMP_PHP%\php.ini
if not exist "%PHP_EXE%" (
    echo No se encontro %PHP_EXE%. Defini MAMP_PHP con la version de PHP de tu MAMP, por ejemplo: set MAMP_PHP=8.2.14
    exit /b 2
)
"%PHP_EXE%" -c "%PHP_INI%" "%~dp0run.php" %*
exit /b %ERRORLEVEL%
