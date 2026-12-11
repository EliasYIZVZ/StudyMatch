<?php

/**
 * Pruebas automáticas de Study Match. Se ejecutan con tests\run.bat.
 *
 * Qué hace:
 *   1. Crea una base de datos TEMPORAL (zz_test_studymatch) con studymatch_db.sql.
 *      Nunca toca StudyMatch_DB: se niega a trabajar con cualquier base que no empiece con "zz_test_".
 *   2. Levanta el servidor web integrado de PHP apuntando a esa base.
 *   3. Corre tests/unit/*.php (sin servidor) y tests/http/*.php (navegando como lo haría un usuario).
 *   4. Revisa que el servidor no haya registrado errores de PHP.
 *   5. Apaga el servidor y borra la base temporal.
 *
 * Código de salida: 0 si todo pasó, 1 si algo falló, 2 si no se pudo preparar el entorno.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo desde la línea de comandos.');
}

const RAIZ = __DIR__ . '/..';
const BD_PRUEBAS = 'zz_test_studymatch';
const BD_MIGRACIONES = 'zz_test_migraciones';

require __DIR__ . '/lib.php';
require RAIZ . '/sql/dividir_sentencias.php';

mb_internal_encoding('UTF-8');

$opciones = getopt('', ['unit', 'http', 'filtro:', 'conservar', 'ayuda']);
if (isset($opciones['ayuda'])) {
    echo "Uso: tests\\run.bat [--unit | --http] [--filtro texto] [--conservar]\n";
    exit(0);
}
Resultados::$filtro = isset($opciones['filtro']) ? (string) $opciones['filtro'] : '';

$servidor = null;
$puerto = null;
$logServidor = tempnam(sys_get_temp_dir(), 'smlog');

function abortar($mensaje)
{
    fwrite(STDERR, "\nNo se pudo preparar el entorno de pruebas: $mensaje\n");
    limpiar();
    exit(2);
}

/** Conexión al servidor MySQL sin elegir base (para crear y borrar las temporales). */
function conexionServidor()
{
    $host = getenv('DB_HOST') ?: 'localhost';

    return new PDO(
        "mysql:host={$host};charset=utf8mb4",
        getenv('DB_USER') ?: 'root',
        getenv('DB_PASSWORD') ?: 'root',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
}

/** Crea una base temporal con el esquema completo. Solo acepta nombres zz_test_*. */
function crearBaseTemporal($nombre)
{
    if (strpos($nombre, 'zz_test_') !== 0) {
        throw new RuntimeException("Por seguridad solo se crean bases que empiecen con zz_test_ (pedida: $nombre).");
    }

    $pdo = conexionServidor();
    $pdo->exec("DROP DATABASE IF EXISTS `$nombre`");

    $sql = file_get_contents(RAIZ . '/sql/studymatch_db.sql');
    $sql = str_replace('StudyMatch_DB', $nombre, $sql);

    foreach (dividirSentencias($sql) as $sentencia) {
        $pdo->exec($sentencia);
    }

    return $pdo;
}

function borrarBaseTemporal($nombre)
{
    if (strpos($nombre, 'zz_test_') !== 0) {
        return;
    }
    try {
        conexionServidor()->exec("DROP DATABASE IF EXISTS `$nombre`");
    } catch (Throwable $e) {
        fwrite(STDERR, "No se pudo borrar la base temporal $nombre: " . $e->getMessage() . "\n");
    }
}

function limpiar()
{
    global $servidor, $logServidor, $opciones;

    if (is_resource($servidor)) {
        proc_terminate($servidor);
        proc_close($servidor);
        $servidor = null;
    }

    if (!isset($opciones['conservar'])) {
        borrarBaseTemporal(BD_PRUEBAS);
        borrarBaseTemporal(BD_MIGRACIONES);
    }

    if (is_string($logServidor) && is_file($logServidor)) {
        @unlink($logServidor);
        @unlink($logServidor . ".out");
    }
}

register_shutdown_function('limpiar');

foreach (['pdo_mysql', 'curl', 'mbstring'] as $extension) {
    if (!extension_loaded($extension)) {
        abortar("falta la extensión $extension de PHP (usá tests\\run.bat, que carga la configuración de MAMP).");
    }
}

// La aplicación (modelos, Csrf...) se usa directamente desde las pruebas unitarias
putenv('DB_NAME=' . BD_PRUEBAS);
$_ENV['DB_NAME'] = BD_PRUEBAS;
define('APP_PATH', RAIZ . '/app');
require_once APP_PATH . '/config/Database.php';
spl_autoload_register(function ($clase) {
    foreach (['core', 'controllers', 'models'] as $carpeta) {
        $archivo = APP_PATH . '/' . $carpeta . '/' . $clase . '.php';
        if (is_file($archivo)) {
            require_once $archivo;
            return;
        }
    }
});

echo "Preparando la base temporal " . BD_PRUEBAS . "...\n";
try {
    crearBaseTemporal(BD_PRUEBAS);
} catch (Throwable $e) {
    abortar('no se pudo crear la base de datos (' . $e->getMessage() . ')');
}

$correrHttp = !isset($opciones['unit']);
$correrUnit = !isset($opciones['http']);
$BASE_URL = '';

if ($correrHttp) {
    for ($p = 8090; $p < 8110; $p++) {
        $socket = @fsockopen('127.0.0.1', $p, $errno, $errstr, 0.3);
        if ($socket === false) {
            $puerto = $p;
            break;
        }
        fclose($socket);
    }
    if ($puerto === null) {
        abortar('no hay un puerto libre entre 8090 y 8109.');
    }

    $comando = [PHP_BINARY];
    $ini = php_ini_loaded_file();
    if ($ini) {
        array_push($comando, '-c', $ini);
    }
    array_push(
        $comando,
        '-d', 'display_errors=0', '-d', 'log_errors=1', '-d', 'error_log=' . $logServidor,
        '-d', 'error_reporting=E_ALL',
        '-S', "127.0.0.1:$puerto", '-t', realpath(RAIZ)
    );

    $entorno = getenv();
    $entorno['DB_NAME'] = BD_PRUEBAS;
    $servidor = proc_open($comando, [0 => ['pipe', 'r'], 1 => ['file', $logServidor . '.out', 'w'], 2 => ['file', $logServidor . '.out', 'w']], $pipes, realpath(RAIZ), $entorno);
    if (!is_resource($servidor)) {
        abortar('no se pudo iniciar el servidor web integrado de PHP.');
    }

    $listo = false;
    for ($i = 0; $i < 50 && !$listo; $i++) {
        usleep(200000);
        $socket = @fsockopen('127.0.0.1', $puerto, $errno, $errstr, 0.3);
        if ($socket !== false) {
            fclose($socket);
            $listo = true;
        }
    }
    if (!$listo) {
        abortar("el servidor no respondió en el puerto $puerto.");
    }

    $BASE_URL = "http://127.0.0.1:$puerto";
    echo "Servidor de pruebas en $BASE_URL\n";
}

$archivos = [];
if ($correrUnit) {
    $archivos = array_merge($archivos, glob(__DIR__ . '/unit/*.php') ?: []);
}
if ($correrHttp) {
    $archivos = array_merge($archivos, glob(__DIR__ . '/http/*.php') ?: []);
}

$inicio = microtime(true);
foreach ($archivos as $archivo) {
    require $archivo;
}

// El servidor no debe haber registrado ningún error de PHP durante las pruebas
if ($correrHttp) {
    Resultados::$grupo = 'Servidor';
    echo "\nServidor\n";
    prueba('no registró errores ni avisos de PHP', function () use ($logServidor) {
        // Los avisos de arranque de la configuración de MAMP (extensiones que no existen) no son de la aplicación
        $lineas = is_file($logServidor) ? file($logServidor, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
        $log = trim(implode("\n", array_filter($lineas, function ($l) { return strpos($l, 'PHP Startup') === false; })));
        esperar($log === '', "El log del servidor no está vacío:\n" . mb_substr($log, 0, 1500));
    });
}

$segundos = round(microtime(true) - $inicio, 1);
$fallos = count(Resultados::$fallos);
echo "\n" . str_repeat('-', 60) . "\n";
echo Resultados::$ok . ' correctas, ' . $fallos . " con fallas ({$segundos} s)\n";

if ($fallos > 0) {
    echo "\nFALLAS:\n";
    foreach (Resultados::$fallos as $i => $texto) {
        echo "\n" . ($i + 1) . ') ' . $texto . "\n";
    }
    exit(1);
}

echo "Todo en orden.\n";
exit(0);
