<?php

grupo('Migraciones (sql/migrar.php)');

/** Ejecuta migrar.php contra la base temporal de migraciones. Devuelve [código, salida]. */
function correrMigrar(array $args = [], $dirMigraciones = null)
{
    $comando = [PHP_BINARY];
    if (php_ini_loaded_file()) {
        array_push($comando, '-c', php_ini_loaded_file());
    }
    $comando[] = RAIZ . '/sql/migrar.php';
    foreach ($args as $a) {
        $comando[] = $a;
    }

    $entorno = getenv();
    $entorno['DB_NAME'] = BD_MIGRACIONES;
    if ($dirMigraciones !== null) {
        $entorno['MIGRACIONES_DIR'] = $dirMigraciones;
    }

    $p = proc_open($comando, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $entorno);
    $salida = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);

    return [proc_close($p), $salida];
}

function conexionMigraciones()
{
    $host = getenv('DB_HOST') ?: 'localhost';

    return new PDO("mysql:host={$host};dbname=" . BD_MIGRACIONES . ';charset=utf8mb4', getenv('DB_USER') ?: 'root', getenv('DB_PASSWORD') ?: 'root', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
}

function carpetaTemporalMigraciones()
{
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'smmig' . bin2hex(random_bytes(4));
    mkdir($dir);

    return $dir;
}

function borrarCarpeta($dir)
{
    foreach (glob($dir . '/*') ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($dir);
}

prueba('una base nueva ya figura al día y no tiene pendientes', function () {
    crearBaseTemporal(BD_MIGRACIONES);
    list($codigo, $salida) = correrMigrar(['--estado']);
    esperarIgual(0, $codigo, "--estado falló:\n$salida");
    esperarNoContiene('PENDIENTE', $salida, 'Una base nueva muestra migraciones pendientes');
    esperarContiene('001_perfil_tutor', $salida, 'No lista las migraciones');
});

prueba('una base antigua (sin los cambios) recibe todas las migraciones, en orden y una sola vez', function () {
    $pdo = conexionMigraciones();
    // Se simula una base de antes de las migraciones
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['migracion', 'notificacion', 'intento_login', 'valoracion_tutor', 'enlace_usuario'] as $t) {
        $pdo->exec("DROP TABLE IF EXISTS `$t`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $pdo->exec("ALTER TABLE reportes MODIFY tipo_entidad ENUM('sala','tutoria','mensaje','tutor','alumno') NOT NULL");
    $pdo->exec('ALTER TABLE consultausuarios DROP INDEX idx_consulta_leida_fecha, DROP COLUMN leida');

    list($codigo, $salida) = correrMigrar(['--estado']);
    esperarContiene('PENDIENTE', $salida, '--estado no detectó pendientes');
    esperarIgual(0, (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'migracion'")->fetchColumn(), '--estado creó la tabla migracion (debe ser de solo lectura)');

    list($codigo, $salida) = correrMigrar();
    esperarIgual(0, $codigo, "La migración falló:\n$salida");
    esperarIgual(count(glob(RAIZ . '/sql/migraciones/*.sql')), (int) $pdo->query('SELECT COUNT(*) FROM migracion')->fetchColumn(), 'No quedaron registradas todas las migraciones');
    esperarIgual(1, (int) $pdo->query("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'consultausuarios' AND column_name = 'leida'")->fetchColumn(), 'La migración 005 no agregó la columna leida');
    esperarIgual(1, (int) $pdo->query("SELECT COUNT(DISTINCT index_name) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'consultausuarios' AND index_name = 'idx_consulta_leida_fecha'")->fetchColumn(), 'La migración 005 no agregó el índice');
    $enum = $pdo->query("SELECT COLUMN_TYPE FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'reportes' AND column_name = 'tipo_entidad'")->fetchColumn();
    esperarContiene("'valoracion'", $enum, 'La migración 002 no agregó el tipo valoracion');
    foreach (['notificacion', 'intento_login', 'valoracion_tutor', 'enlace_usuario'] as $t) {
        esperarIgual(1, (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = '$t'")->fetchColumn(), "No se recreó $t");
    }

    list($codigo, $salida) = correrMigrar();
    esperarIgual(0, $codigo, 'La segunda corrida falló');
    esperarContiene('No hay migraciones pendientes', $salida, 'Volvió a aplicar migraciones');
});

prueba('si una migración falla se detiene, no la registra y devuelve error; corregida, se aplica', function () {
    $dir = carpetaTemporalMigraciones();
    try {
        file_put_contents($dir . '/001_ok.sql', "CREATE TABLE IF NOT EXISTS zz_prueba (a INT);\n");
        file_put_contents($dir . '/002_rota.sql', "CREATE TABLE IF NOT EXISTS zz_prueba2 (a INT);\nINSERT INTO tabla_que_no_existe VALUES (1);\n");
        file_put_contents($dir . '/003_despues.sql', "CREATE TABLE IF NOT EXISTS zz_prueba3 (a INT);\n");

        list($codigo, $salida) = correrMigrar([], $dir);
        esperar($codigo !== 0, 'Debía terminar con error');
        esperarContiene('002_rota', $salida, 'No nombra la migración que falló');

        $pdo = conexionMigraciones();
        $registradas = $pdo->query('SELECT nombre FROM migracion ORDER BY nombre')->fetchAll(PDO::FETCH_COLUMN);
        esperar(in_array('001_ok', $registradas, true), 'No registró la migración correcta');
        esperar(!in_array('002_rota', $registradas, true), 'Registró la migración que falló');
        esperar(!in_array('003_despues', $registradas, true), 'Siguió con las migraciones posteriores a la que falló');

        file_put_contents($dir . '/002_rota.sql', "CREATE TABLE IF NOT EXISTS zz_prueba2 (a INT);\n");
        list($codigo, $salida) = correrMigrar([], $dir);
        esperarIgual(0, $codigo, "Corregida, debía aplicarse:\n$salida");
        esperarIgual(3, (int) $pdo->query("SELECT COUNT(*) FROM migracion WHERE nombre IN ('001_ok','002_rota','003_despues')")->fetchColumn(), 'No quedaron las 3 registradas');
    } finally {
        borrarCarpeta($dir);
        $pdo = conexionMigraciones();
        $pdo->exec("DELETE FROM migracion WHERE nombre IN ('001_ok','002_rota','003_despues')");
        $pdo->exec('DROP TABLE IF EXISTS zz_prueba, zz_prueba2, zz_prueba3');
    }
});

prueba('avisa si una migración ya aplicada fue editada, pero no por cambiar solo los saltos de línea', function () {
    $dir = carpetaTemporalMigraciones();
    $pdo = conexionMigraciones();
    try {
        file_put_contents($dir . '/001_x.sql', "CREATE TABLE IF NOT EXISTS zz_x (a INT);\nINSERT INTO zz_x (a) VALUES (1);\n");
        list($c0, $s0) = correrMigrar([], $dir);
        esperarIgual(0, $c0, "No se pudo aplicar la migración base:\n$s0");

        file_put_contents($dir . '/001_x.sql', "CREATE TABLE IF NOT EXISTS zz_x (a INT);\r\nINSERT INTO zz_x (a) VALUES (1);\r\n");
        list(, $salida) = correrMigrar(['--estado'], $dir);
        esperarNoContiene('cambió', $salida, 'Avisó por un simple cambio de saltos de línea');

        file_put_contents($dir . '/001_x.sql', "CREATE TABLE IF NOT EXISTS zz_x (a INT, b INT);\n");
        list(, $salida) = correrMigrar(['--estado'], $dir);
        esperarContiene('cambió', $salida, 'No avisó que la migración aplicada fue editada');
    } finally {
        borrarCarpeta($dir);
        $pdo->exec("DELETE FROM migracion WHERE nombre = '001_x'");
        $pdo->exec('DROP TABLE IF EXISTS zz_x');
    }
});

prueba('rechaza nombres de archivo inválidos y números repetidos', function () {
    $dir = carpetaTemporalMigraciones();
    try {
        file_put_contents($dir . '/1_corto.sql', 'SELECT 1;');
        list($codigo, ) = correrMigrar(['--estado'], $dir);
        esperar($codigo !== 0, 'Aceptó un nombre sin tres dígitos');
        @unlink($dir . '/1_corto.sql');

        file_put_contents($dir . '/005_a.sql', 'SELECT 1;');
        file_put_contents($dir . '/005_b.sql', 'SELECT 1;');
        list($codigo, ) = correrMigrar(['--estado'], $dir);
        esperar($codigo !== 0, 'Aceptó dos migraciones con el mismo número');
    } finally {
        borrarCarpeta($dir);
    }
});

prueba('migrar.php no se puede ejecutar por web', function () {
    $fuente = file_get_contents(RAIZ . '/sql/migrar.php');
    esperarContiene("PHP_SAPI !== 'cli'", $fuente, 'Perdió la comprobación de línea de comandos');
});
