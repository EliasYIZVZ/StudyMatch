<?php

/**
 * Divide el contenido de un archivo SQL en sentencias. Lo usan sql/migrar.php y las pruebas automáticas.
 */

/**
 * Separa el contenido de un archivo en sentencias SQL (sin comentarios).
 * Respeta textos entre comillas, `identificadores` y comentarios (-- ..., # ..., /* ... *\/).
 */
function dividirSentencias($sql)
{
    $sentencias = [];
    $actual = '';
    $longitud = strlen($sql);

    for ($i = 0; $i < $longitud; $i++) {
        $c = $sql[$i];
        $siguiente = $i + 1 < $longitud ? $sql[$i + 1] : '';

        // Comentario de línea: "-- " (o "--" al final de línea) y "#"
        if ($c === '#' || ($c === '-' && $siguiente === '-' && ($i + 2 >= $longitud || in_array($sql[$i + 2], [' ', "\t", "\r", "\n"], true)))) {
            $fin = strpos($sql, "\n", $i);
            $i = $fin === false ? $longitud : $fin;
            $actual .= "\n";
            continue;
        }

        // Comentario de bloque
        if ($c === '/' && $siguiente === '*') {
            $fin = strpos($sql, '*/', $i + 2);
            $i = $fin === false ? $longitud : $fin + 1;
            $actual .= ' ';
            continue;
        }

        // Texto entre comillas o `identificador`: se copia tal cual hasta el cierre
        if ($c === "'" || $c === '"' || $c === '`') {
            $actual .= $c;
            for ($i++; $i < $longitud; $i++) {
                $actual .= $sql[$i];
                if ($sql[$i] === '\\' && $c !== '`' && $i + 1 < $longitud) {
                    $actual .= $sql[++$i];
                } elseif ($sql[$i] === $c) {
                    break;
                }
            }
            continue;
        }

        if ($c === ';') {
            if (trim($actual) !== '') {
                $sentencias[] = trim($actual);
            }
            $actual = '';
            continue;
        }

        $actual .= $c;
    }

    if (trim($actual) !== '') {
        $sentencias[] = trim($actual);
    }

    return $sentencias;
}
