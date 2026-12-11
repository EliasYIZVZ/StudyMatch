<?php

/**
 * STUDY MATCH • Ejecutor de migraciones
 *
 * Aplica, en orden, las migraciones de sql/migraciones/ que todavía no se corrieron en la base
 * y las anota en la tabla `migracion`, así cada una se ejecuta una sola vez.
 *
 * Uso (desde la carpeta del proyecto):
 *   sql\migrar.bat             aplica las migraciones pendientes
 *   sql\migrar.bat --estado    muestra cuáles están aplicadas y cuáles pendientes, sin cambiar nada
 *
 * Se conecta con la misma configuración que la aplicación (app/config/Database.php: variables de
 * entorno DB_HOST, DB_NAME, DB_USER y DB_PASSWORD; por defecto localhost / StudyMatch_DB / root).
 *
 * Reglas para escribir una migración (sql/migraciones/NNN_descripcion.sql):
 *  - Nombre con tres dígitos, guion bajo y minúsculas: 005_agregar_algo.sql. Se aplican por número.
 *  - Tiene que ser REPETIBLE: CREATE TABLE IF NOT EXISTS, MODIFY con el mismo valor, etc. Así se puede
 *    volver a correr si se corta a la mitad (MySQL no deshace los cambios de estructura) y también
 *    es segura sobre una base que ya tenía el cambio hecho a mano.
 *  - Sin USE ni DELIMITER: la base la elige este programa. Una sentencia por ";".
 *  - Una migración ya aplicada no se edita: se agrega una nueva. (Si se edita, este programa avisa.)
 *  - Cada migración nueva también se refleja en studymatch_db.sql y se registra en su sección
 *    "Migraciones aplicadas", para que una base nueva nazca al día.
 *
 * Solo funciona por línea de comandos; sql/ está además bloqueada para la web por su .htaccess.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo se puede ejecutar desde la línea de comandos.');
}

require __DIR__ . '/../app/config/Database.php';

require __DIR__ . '/dividir_sentencias.php';

/**
 * Carpeta de las migraciones. La variable MIGRACIONES_DIR solo la usan las pruebas automáticas
 * (tests/) para probar migraciones que fallan sin tocar las reales.
 */
function directorioMigraciones()
{
    $directorio = getenv('MIGRACIONES_DIR');

    return is_string($directorio) && $directorio !== '' ? rtrim($directorio, '/\\') : __DIR__ . '/migraciones';
}

/**
 * Archivos de migración válidos, ordenados: [nombre sin extensión => ruta].
 */
function listarMigraciones()
{
    $archivos = glob(directorioMigraciones() . '/*.sql') ?: [];
    sort($archivos, SORT_STRING);

    $migraciones = [];
    $numeros = [];
    foreach ($archivos as $ruta) {
        $archivo = basename($ruta);

        if (!preg_match('/^(\d{3})_[a-z0-9_]+\.sql$/', $archivo, $coincidencia)) {
            salirConError("El nombre «{$archivo}» no es válido. Tiene que ser como 005_agregar_algo.sql (tres dígitos, guion bajo, minúsculas).");
        }
        if (isset($numeros[$coincidencia[1]])) {
            salirConError("Hay dos migraciones con el número {$coincidencia[1]}: {$numeros[$coincidencia[1]]} y {$archivo}.");
        }

        $numeros[$coincidencia[1]] = $archivo;
        $migraciones[substr($archivo, 0, -4)] = $ruta;
    }

    return $migraciones;
}

/**
 * Huella del contenido (sin diferencias de saltos de línea), para detectar migraciones editadas.
 */
function huella($ruta)
{
    $contenido = str_replace("\r\n", "\n", (string) file_get_contents($ruta));

    return sha1(trim($contenido));
}

function salirConError($mensaje, $codigo = 1)
{
    fwrite(STDERR, "\nERROR: {$mensaje}\n");
    exit($codigo);
}

function conectar()
{
    try {
        return Database::getConnection();
    } catch (PDOException $excepcion) {
        $base = getenv('DB_NAME') ?: 'StudyMatch_DB';

        if ((int) $excepcion->getCode() === 1049) {
            salirConError("La base «{$base}» no existe. Crearla primero ejecutando sql/studymatch_db.sql.");
        }
        if (strpos($excepcion->getMessage(), 'could not find driver') !== false) {
            salirConError("PHP no tiene activada la extensión pdo_mysql. Usá sql\\migrar.bat, que la activa.");
        }
        salirConError('No se pudo conectar a MySQL: ' . $excepcion->getMessage()
            . "\n       ¿Está iniciado MySQL en MAMP? Se usa la base «{$base}» (cambiala con la variable DB_NAME).");
    }
}

/**
 * Migraciones registradas en la base: [nombre => huella]. Con $crear = false no modifica nada
 * (si la tabla de registro todavía no existe, devuelve la lista vacía).
 */
function aplicadas(PDO $base, $crear)
{
    if (!$crear) {
        if ($base->query("SHOW TABLES LIKE 'migracion'")->fetchColumn() === false) {
            return [];
        }
    } else {
        $base->exec(
            'CREATE TABLE IF NOT EXISTS migracion (
                nombre VARCHAR(100) NOT NULL,
                checksum CHAR(40) NULL,
                aplicada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (nombre)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
        );
    }

    return $base->query('SELECT nombre, checksum FROM migracion')->fetchAll(PDO::FETCH_KEY_PAIR);
}

// --------------------------------------------------------------------------

$opciones = array_slice($argv, 1);
if (in_array('--ayuda', $opciones, true) || in_array('-h', $opciones, true)) {
    echo "Uso: sql\\migrar.bat [--estado]\n";
    echo "  (sin opciones)  aplica las migraciones pendientes\n";
    echo "  --estado        muestra cuáles están aplicadas y cuáles pendientes\n";
    exit(0);
}
$soloEstado = in_array('--estado', $opciones, true);

$migraciones = listarMigraciones();
$base = conectar();
$nombreBase = getenv('DB_NAME') ?: 'StudyMatch_DB';

// Hace falta la base ya creada (studymatch_db.sql): las migraciones modifican sus tablas
if ($base->query("SHOW TABLES LIKE 'usuarios'")->fetchColumn() === false) {
    salirConError("La base «{$nombreBase}» está vacía. Crearla primero ejecutando sql/studymatch_db.sql.");
}

$hechas = aplicadas($base, !$soloEstado);
$pendientes = array_diff_key($migraciones, $hechas);

echo "Base: {$nombreBase}\n\n";

foreach ($migraciones as $nombre => $ruta) {
    if (array_key_exists($nombre, $hechas)) {
        $estado = 'aplicada';
        if ($hechas[$nombre] !== null && $hechas[$nombre] !== huella($ruta)) {
            $estado = 'aplicada (¡el archivo cambió después de aplicarse!)';
        }
    } else {
        $estado = 'PENDIENTE';
    }
    echo sprintf("  %-45s %s\n", $nombre, $estado);
}
foreach (array_diff_key($hechas, $migraciones) as $nombre => $huellaGuardada) {
    echo sprintf("  %-45s %s\n", $nombre, 'aplicada (falta el archivo en sql/migraciones)');
}
echo "\n";

if ($soloEstado) {
    echo count($pendientes) === 0 ? "Todo al día.\n" : count($pendientes) . " migración(es) pendiente(s). Ejecutá sql\\migrar.bat para aplicarlas.\n";
    exit(0);
}

// Migraciones ya registradas sin huella (las deja studymatch_db.sql): se completa ahora
$completar = $base->prepare('UPDATE migracion SET checksum = :checksum WHERE nombre = :nombre AND checksum IS NULL');
foreach ($migraciones as $nombre => $ruta) {
    if (array_key_exists($nombre, $hechas) && $hechas[$nombre] === null) {
        $completar->execute(['checksum' => huella($ruta), 'nombre' => $nombre]);
    }
}

if (count($pendientes) === 0) {
    echo "No hay migraciones pendientes: la base ya está al día.\n";
    exit(0);
}

$registrar = $base->prepare('INSERT INTO migracion (nombre, checksum) VALUES (:nombre, :checksum)');

foreach ($pendientes as $nombre => $ruta) {
    echo "Aplicando {$nombre} ... ";

    $sentencias = dividirSentencias((string) file_get_contents($ruta));
    if (count($sentencias) === 0) {
        echo "\n";
        salirConError("{$nombre} no tiene ninguna sentencia SQL.");
    }

    foreach ($sentencias as $numero => $sentencia) {
        try {
            $base->exec($sentencia);
        } catch (PDOException $excepcion) {
            $resumen = preg_replace('/\s+/', ' ', $sentencia);
            echo "falló\n";
            salirConError(
                "{$nombre}, sentencia " . ($numero + 1) . " de " . count($sentencias) . ":\n       "
                . substr($resumen, 0, 110) . (strlen($resumen) > 110 ? '…' : '')
                . "\n       " . $excepcion->getMessage()
                . "\n\nNo se registró como aplicada. MySQL no deshace los cambios de estructura ya hechos:"
                . "\ncorregí la causa y volvé a ejecutar (las migraciones son repetibles)."
            );
        }
    }

    $registrar->execute(['nombre' => $nombre, 'checksum' => huella($ruta)]);
    echo "listo (" . count($sentencias) . " sentencia" . (count($sentencias) === 1 ? '' : 's') . ")\n";
}

echo "\nMigraciones aplicadas: " . count($pendientes) . ".\n";
