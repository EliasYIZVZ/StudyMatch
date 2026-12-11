<?php

/**
 * Funciones de ayuda para las vistas.
 */
final class Vista
{
    /** Escapa un valor para mostrarlo en HTML. */
    public static function e($valor)
    {
        return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Texto de un mensaje listo para HTML: escapado, con los links http(s)
     * convertidos en enlaces y los saltos de línea respetados.
     */
    public static function enlazar($texto)
    {
        $partes = preg_split('~(https?://[^\s<>"]+)~iu', (string) $texto, -1, PREG_SPLIT_DELIM_CAPTURE);
        $html = '';

        foreach ($partes as $indice => $parte) {
            if ($indice % 2 === 0) {
                $html .= self::e($parte);
                continue;
            }

            // Puntuación final que no forma parte del link (ej. "mirá https://x.com.")
            $resto = '';
            if (preg_match('~[.,;:!?)\]]+$~u', $parte, $coincidencia)) {
                $resto = $coincidencia[0];
                $parte = substr($parte, 0, -strlen($resto));
            }

            $html .= '<a href="' . self::e($parte) . '" target="_blank" rel="noopener noreferrer nofollow">'
                . self::e($parte) . '</a>' . self::e($resto);
        }

        return nl2br($html, false);
    }

    /** Iniciales de un nombre (máx. 2 letras). */
    public static function iniciales($nombre)
    {
        $partes = preg_split('/\s+/u', trim((string) $nombre), -1, PREG_SPLIT_NO_EMPTY);
        $letras = '';
        foreach (array_slice($partes, 0, 2) as $parte) {
            $letras .= mb_substr($parte, 0, 1, 'UTF-8');
        }

        return mb_strtoupper($letras !== '' ? $letras : '?', 'UTF-8');
    }

    /** Fecha de la base de datos con formato local. */
    public static function fecha($valor, $formato = 'd/m/Y H:i')
    {
        $timestamp = strtotime((string) $valor);

        return $timestamp === false ? '' : date($formato, $timestamp);
    }

    /** Año de cursada (valor del ENUM de usuarios) en texto legible: '2do' -> '2° año'. */
    public static function anioCursada($anio)
    {
        $anios = [
            '1ro' => '1° año', '2do' => '2° año', '3ro' => '3° año',
            '4to' => '4° año', '5to' => '5° año', 'graduado' => 'Graduado/a',
        ];

        return isset($anios[$anio]) ? $anios[$anio] : '';
    }

    /** Mes y año en español: '2026-11-06 10:00:00' -> 'noviembre de 2026'. */
    public static function mesAnio($valor)
    {
        $timestamp = strtotime((string) $valor);
        if ($timestamp === false) {
            return '';
        }

        $meses = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio',
                  'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

        return $meses[(int) date('n', $timestamp) - 1] . ' de ' . date('Y', $timestamp);
    }

    /** Puntaje promedio con coma decimal: 4.7 -> '4,7'. */
    public static function puntaje($valor)
    {
        return number_format((float) $valor, 1, ',', '.');
    }

    /**
     * Cinco estrellas (llenas, medias o vacías) para un puntaje de 0 a 5, redondeado
     * a la media estrella más cercana. Es una sola imagen para los lectores de pantalla.
     */
    public static function estrellas($puntaje, $clases = 'text-warning')
    {
        $exacto = max(0.0, min(5.0, (float) $puntaje));
        $puntaje = round($exacto * 2) / 2;   // las estrellas se dibujan de a media; la etiqueta dice el valor exacto

        $html = '';
        for ($i = 1; $i <= 5; $i++) {
            $icono = $puntaje >= $i ? 'bi-star-fill' : ($puntaje >= $i - 0.5 ? 'bi-star-half' : 'bi-star');
            $html .= '<i class="bi ' . $icono . '" aria-hidden="true"></i>';
        }

        return '<span class="' . self::e($clases) . ' text-nowrap" role="img" aria-label="'
            . self::e(self::puntaje($exacto) . ' de 5 estrellas') . '">' . $html . '</span>';
    }

    /** Nombre y inicial del apellido: 'Tomás Aguirre' -> 'Tomás A.' (para reseñas públicas). */
    public static function nombreCorto($nombre)
    {
        $partes = preg_split('/\s+/u', trim((string) $nombre), -1, PREG_SPLIT_NO_EMPTY);
        if (count($partes) < 2) {
            return isset($partes[0]) ? $partes[0] : '';
        }

        return $partes[0] . ' ' . mb_strtoupper(mb_substr($partes[count($partes) - 1], 0, 1, 'UTF-8'), 'UTF-8') . '.';
    }

    /** Etiqueta y estilo de cada estado de una solicitud. */
    public static function estadoSolicitud($estado)
    {
        $estados = [
            'pendiente'  => ['Pendiente', 'bg-warning-subtle text-warning-emphasis border border-warning-subtle'],
            'aceptada'   => ['Aceptada', 'bg-success-subtle text-success border border-success-subtle'],
            'rechazada'  => ['Rechazada', 'bg-danger-subtle text-danger border border-danger-subtle'],
            'cancelada'  => ['Cancelada', 'bg-secondary-subtle text-secondary border'],
            'finalizada' => ['Finalizada', 'bg-primary-subtle text-primary border border-primary-subtle'],
        ];

        return isset($estados[$estado]) ? $estados[$estado] : [ucfirst((string) $estado), 'bg-secondary-subtle text-secondary border'];
    }

    /** Nombre visible de una modalidad de tutoría. */
    public static function modalidad($modalidad)
    {
        $nombres = ['Virtual' => 'Virtual', 'Presencial en UTN' => 'Presencial en UTN', 'Hibrido' => 'Híbrido'];

        return isset($nombres[$modalidad]) ? $nombres[$modalidad] : (string) $modalidad;
    }

    /** Ícono de Bootstrap Icons para una modalidad. */
    public static function iconoModalidad($modalidad)
    {
        $iconos = ['Virtual' => 'bi-laptop', 'Presencial en UTN' => 'bi-building', 'Hibrido' => 'bi-arrow-left-right'];

        return isset($iconos[$modalidad]) ? $iconos[$modalidad] : 'bi-geo-alt';
    }

    /** Medios de pago guardados como SET ("efectivo,transferencia") -> nombres visibles. */
    public static function mediosPago($valor)
    {
        $nombres = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'mercado_pago' => 'Mercado Pago'];
        $medios = [];
        foreach (explode(',', (string) $valor) as $medio) {
            if (isset($nombres[$medio])) {
                $medios[] = $nombres[$medio];
            }
        }

        return $medios;
    }

    /** Precio por clase en formato local; 0 = "Gratuita". */
    public static function precio($valor)
    {
        return (float) $valor > 0
            ? '$ ' . number_format((float) $valor, 2, ',', '.') . ' por clase'
            : 'Gratuita';
    }

    /**
     * Ruta de una foto de perfil lista para usar en HTML, solo si apunta a una
     * ubicación conocida (avatares precargados o fotos subidas); null en otro caso.
     */
    public static function urlFoto($ruta)
    {
        if (!is_string($ruta)
            || !preg_match('~^public/(img/avatares|uploads/perfiles|uploads/usuarios/\d+)/[A-Za-z0-9_-]+\.(jpe?g|png|webp)$~', $ruta)) {
            return null;
        }

        return $ruta;
    }

    /**
     * Círculo de avatar: la foto si existe, si no las iniciales del nombre.
     * $clases: clases CSS del círculo (ej. 'avatar-circle bg-primary-subtle text-primary').
     */
    public static function avatar($nombre, $foto, $clases = 'avatar-circle bg-primary-subtle text-primary')
    {
        $url = self::urlFoto($foto);

        if ($url === null) {
            return '<div class="' . self::e($clases) . ' flex-shrink-0">' . self::e(self::iniciales($nombre)) . '</div>';
        }

        return '<div class="' . self::e($clases) . ' avatar-con-foto flex-shrink-0" role="img" aria-label="'
            . self::e('Foto de ' . $nombre) . '" style="background-image: url(\'' . self::e($url) . '\');"></div>';
    }
}
