<?php

grupo('Divisor de sentencias SQL (sql/dividir_sentencias.php)');

prueba('separa sentencias por punto y coma', function () {
    esperarIgual(['SELECT 1', 'SELECT 2'], dividirSentencias("SELECT 1;\nSELECT 2;"), 'No separó bien');
});

prueba('un punto y coma dentro de un texto entre comillas no corta', function () {
    $r = dividirSentencias("INSERT INTO t VALUES ('a; b', \"c; d\");\nSELECT 1;");
    esperarIgual(2, count($r), 'Cortó dentro de las comillas');
    esperarContiene("'a; b'", $r[0], 'Perdió el texto');
});

prueba('las comillas escapadas no cierran el texto', function () {
    $r = dividirSentencias("INSERT INTO t VALUES ('it\\'s; ok');\nSELECT 1;");
    esperarIgual(2, count($r), 'Se confundió con la comilla escapada');
});

prueba('ignora comentarios, incluso los que contienen punto y coma', function () {
    $r = dividirSentencias("-- nota; con punto y coma\nSELECT 1; # otra; nota\n/* bloque; con ; */ SELECT 2;");
    esperarIgual(2, count($r), 'Contó un comentario como sentencia');
});

prueba('una última sentencia sin punto y coma se conserva', function () {
    esperarIgual(['SELECT 1'], dividirSentencias('SELECT 1'), 'Perdió la última sentencia');
});

prueba('un archivo vacío o solo con comentarios no produce sentencias', function () {
    esperarIgual([], dividirSentencias("-- nada\n/* nada */\n"), 'Devolvió sentencias de la nada');
});
