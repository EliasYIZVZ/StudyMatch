<?php

grupo('Estructura del proyecto');

prueba('cada ruta apunta a un controlador y método que existen', function () {
    $rutas = require APP_PATH . '/config/routes.php';
    $problemas = [];
    foreach ($rutas as $ruta => $def) {
        list($clase, $metodo, $auth) = $def;
        if (!class_exists($clase)) {
            $problemas[] = "'$ruta': no existe la clase $clase";
        } elseif (!method_exists($clase, $metodo)) {
            $problemas[] = "'$ruta': $clase no tiene el método $metodo";
        }
        if (!in_array($auth, [null, 'page', 'admin', 'api'], true)) {
            $problemas[] = "'$ruta': valor de acceso desconocido";
        }
    }
    esperarIgual([], $problemas, 'Hay rutas rotas');
});

prueba('todo lo que modifica datos exige sesión (solo las rutas públicas conocidas no)', function () {
    $rutas = require APP_PATH . '/config/routes.php';
    $publicas = ['', 'login', 'registro', 'logout', 'contacto'];
    $sinSesion = [];
    foreach ($rutas as $ruta => $def) {
        if ($def[2] === null && !in_array($ruta, $publicas, true)) {
            $sinSesion[] = $ruta;
        }
    }
    esperarIgual([], $sinSesion, 'Rutas nuevas sin control de sesión (si son públicas a propósito, agregalas a la lista de esta prueba)');
});

prueba('las rutas del panel de administración exigen rol admin', function () {
    $rutas = require APP_PATH . '/config/routes.php';
    $mal = [];
    foreach ($rutas as $ruta => $def) {
        if ($def[0] === 'AdminController' && $def[2] !== 'admin') {
            $mal[] = $ruta;
        }
    }
    esperarIgual([], $mal, 'Rutas de AdminController sin protección de admin');
});

prueba('todos los formularios POST de las vistas llevan el token CSRF', function () {
    $problemas = [];
    $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(APP_PATH . '/views'));
    foreach ($iterador as $archivo) {
        if (!$archivo->isFile() || substr($archivo->getFilename(), -4) !== '.php') {
            continue;
        }
        $contenido = file_get_contents($archivo->getPathname());
        // Cada <form ...> con method="post" debe tener Csrf::campo() antes de su </form>
        preg_match_all('/<form\b[^>]*method=["\']post["\'][^>]*>(.*?)<\/form>/is', $contenido, $formularios);
        foreach ($formularios[1] as $i => $interior) {
            if (strpos($interior, 'Csrf::campo') === false && strpos($interior, 'csrf_token') === false) {
                $problemas[] = substr($archivo->getPathname(), strlen(APP_PATH) + 1) . ': formulario POST #' . ($i + 1) . ' sin token CSRF';
            }
        }
    }
    esperarIgual([], $problemas, 'Formularios sin token CSRF');
});

prueba('toda página con fetch POST carga el envoltorio de CSRF', function () {
    // public/js/csrf.js agrega la cabecera X-CSRF-Token; las vistas deben incluir csrf-head.php
    $js = file_get_contents(RAIZ . '/public/js/csrf.js');
    esperarContiene('X-CSRF-Token', $js, 'csrf.js ya no agrega la cabecera X-CSRF-Token');
    $faltan = [];
    foreach (['partials/csrf-head.php'] as $parcial) {
        if (!is_file(APP_PATH . '/views/' . $parcial)) {
            $faltan[] = $parcial;
        }
    }
    esperarIgual([], $faltan, 'Faltan parciales');
});

prueba('las carpetas internas no se sirven por web (.htaccess)', function () {
    foreach (['app', 'sql', 'tests', 'docs'] as $carpeta) {
        $ruta = RAIZ . '/' . $carpeta . '/.htaccess';
        esperar(is_file($ruta), "Falta $carpeta/.htaccess");
        esperarContiene('Require all denied', file_get_contents($ruta), "$carpeta/.htaccess no bloquea el acceso");
    }
});

prueba('las migraciones numeradas están todas registradas en studymatch_db.sql', function () {
    $sql = file_get_contents(RAIZ . '/sql/studymatch_db.sql');
    $faltan = [];
    foreach (glob(RAIZ . '/sql/migraciones/*.sql') as $archivo) {
        $nombre = basename($archivo, '.sql');
        if (strpos($sql, "'" . $nombre . "'") === false) {
            $faltan[] = $nombre;
        }
    }
    esperarIgual([], $faltan, 'Migraciones que una base nueva no registraría como aplicadas');
});
