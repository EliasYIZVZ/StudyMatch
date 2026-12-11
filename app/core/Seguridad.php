<?php

/**
 * Cabeceras de seguridad de las respuestas de PHP (se envían antes de cualquier salida).
 * Las páginas estáticas de public/*.html las recibe del .htaccess.
 *
 * La política de contenido (CSP) restringe de dónde se cargan scripts, estilos, fuentes
 * e imágenes (solo este sitio y los CDN que ya usan las vistas), impide que otro sitio
 * incruste la aplicación en un marco y limita adónde pueden enviarse los formularios.
 * Las vistas usan scripts y estilos en línea, por eso la política los permite: la
 * protección contra XSS sigue dependiendo de escapar todo con Vista::e().
 */
final class Seguridad
{
    public static function cabeceras()
    {
        if (headers_sent()) {
            return;
        }

        header_remove('X-Powered-By');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Referrer-Policy: strict-origin-when-cross-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');
        header(
            "Content-Security-Policy: default-src 'self'; "
            . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
            . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://fonts.googleapis.com; "
            . "font-src 'self' data: https://fonts.gstatic.com https://cdn.jsdelivr.net; "
            . "img-src 'self' data: blob:; "
            . "connect-src 'self'; "
            . "frame-src 'none'; "
            . "object-src 'none'; "
            . "base-uri 'self'; "
            . "form-action 'self'; "
            . "frame-ancestors 'self'"
        );

        // Solo con HTTPS: obliga al navegador a seguir usándolo
        if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
            header('Strict-Transport-Security: max-age=31536000');
        }
    }
}
