<?php

/**
 * Protección contra CSRF (que otro sitio envíe formularios en nombre de un usuario con sesión).
 *
 * Cada sesión tiene un token aleatorio. Todo POST debe devolverlo, ya sea en el campo
 * oculto "csrf_token" (formularios: <?= Csrf::campo() ?>) o en la cabecera X-CSRF-Token
 * (peticiones fetch: public/js/csrf.js la agrega sola leyendo la etiqueta
 * <meta name="csrf-token">; ver partials/csrf-head.php).
 * El Router lo verifica para todas las rutas, así una ruta nueva no puede quedar sin proteger.
 */
final class Csrf
{
    public const CAMPO = 'csrf_token';

    public static function token()
    {
        if (empty($_SESSION[self::CAMPO]) || !is_string($_SESSION[self::CAMPO])) {
            $_SESSION[self::CAMPO] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::CAMPO];
    }

    /** Campo oculto para los formularios POST. */
    public static function campo()
    {
        return '<input type="hidden" name="' . self::CAMPO . '" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    /** Etiqueta <meta> de la que public/js/csrf.js toma el token para las peticiones fetch. */
    public static function meta()
    {
        return '<meta name="csrf-token" content="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    /** Token nuevo (al iniciar sesión, para no arrastrar el de la sesión anterior). */
    public static function renovar()
    {
        unset($_SESSION[self::CAMPO]);
    }

    /** ¿El POST actual trae el token de esta sesión? */
    public static function esValido()
    {
        $esperado = isset($_SESSION[self::CAMPO]) && is_string($_SESSION[self::CAMPO]) ? $_SESSION[self::CAMPO] : '';
        if ($esperado === '') {
            return false;
        }

        $enviado = '';
        if (isset($_POST[self::CAMPO]) && is_string($_POST[self::CAMPO])) {
            $enviado = $_POST[self::CAMPO];
        } elseif (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN'])) {
            $enviado = $_SERVER['HTTP_X_CSRF_TOKEN'];
        }

        return $enviado !== '' && hash_equals($esperado, $enviado);
    }

    /**
     * Si el navegador informa el origen de la petición (cabecera Origin, que envía en
     * todo POST), debe ser este mismo sitio. Sin la cabecera no se descarta nada.
     */
    public static function origenValido()
    {
        if (!isset($_SERVER['HTTP_ORIGIN'])) {
            return true;
        }

        $origen = parse_url((string) $_SERVER['HTTP_ORIGIN']);
        if (!is_array($origen) || empty($origen['host'])) {
            return false;
        }

        $anfitrion = $origen['host'] . (isset($origen['port']) ? ':' . $origen['port'] : '');
        $propio = isset($_SERVER['HTTP_HOST']) ? (string) $_SERVER['HTTP_HOST'] : '';

        return $propio !== '' && strcasecmp($anfitrion, $propio) === 0;
    }
}
