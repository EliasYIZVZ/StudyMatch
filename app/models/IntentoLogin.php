<?php

/**
 * Intentos fallidos de inicio de sesión (tabla `intento_login`), para frenar la
 * adivinación de contraseñas.
 *
 * Se bloquea el inicio de sesión durante VENTANA_MINUTOS cuando, dentro de esa ventana:
 *  - el mismo correo falló MAX_POR_CUENTA_Y_IP veces desde la misma IP (el caso normal:
 *    alguien probando contraseñas; un tercero que se equivoca con tu correo desde otra
 *    IP no te bloquea), o
 *  - esa IP falló MAX_POR_IP veces con cualquier correo (barrido de cuentas), o
 *  - ese correo falló MAX_POR_CUENTA veces desde cualquier IP (ataque repartido).
 * Un inicio de sesión correcto borra los fallos de ese correo desde esa IP.
 */
final class IntentoLogin
{
    public const VENTANA_MINUTOS = 15;
    public const MAX_POR_CUENTA_Y_IP = 5;
    public const MAX_POR_IP = 20;
    public const MAX_POR_CUENTA = 15;

    private $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    /** ¿Hay que rechazar el intento sin ni siquiera mirar la contraseña? */
    public function bloqueado($correo, $ip)
    {
        $correo = $this->normalizar($correo);

        $statement = $this->database->prepare(
            'SELECT COALESCE(SUM(correo = :correo_a AND ip = :ip_a), 0) AS cuenta_ip,
                    COALESCE(SUM(ip = :ip_b), 0) AS por_ip,
                    COALESCE(SUM(correo = :correo_b), 0) AS por_cuenta
             FROM intento_login
             WHERE fecha > (NOW() - INTERVAL ' . (int) self::VENTANA_MINUTOS . ' MINUTE)
               AND (ip = :ip_c OR correo = :correo_c)'
        );
        $statement->execute([
            'correo_a' => $correo, 'ip_a' => $ip,
            'ip_b' => $ip, 'correo_b' => $correo,
            'ip_c' => $ip, 'correo_c' => $correo,
        ]);
        $fila = $statement->fetch();

        return (int) $fila['cuenta_ip'] >= self::MAX_POR_CUENTA_Y_IP
            || (int) $fila['por_ip'] >= self::MAX_POR_IP
            || (int) $fila['por_cuenta'] >= self::MAX_POR_CUENTA;
    }

    public function registrarFallo($correo, $ip)
    {
        $statement = $this->database->prepare('INSERT INTO intento_login (correo, ip) VALUES (:correo, :ip)');
        $statement->execute(['correo' => $this->normalizar($correo), 'ip' => $ip]);

        // De vez en cuando se borran los registros viejos para que la tabla no crezca
        if (random_int(1, 50) === 1) {
            $this->database->exec('DELETE FROM intento_login WHERE fecha < (NOW() - INTERVAL 1 DAY)');
        }
    }

    /** Inicio de sesión correcto: se olvidan los fallos de ese correo desde esa IP. */
    public function limpiar($correo, $ip)
    {
        $statement = $this->database->prepare('DELETE FROM intento_login WHERE correo = :correo AND ip = :ip');
        $statement->execute(['correo' => $this->normalizar($correo), 'ip' => $ip]);
    }

    /** Mismo correo escrito distinto (mayúsculas, espacios) cuenta como el mismo; máximo 100 como en usuarios. */
    private function normalizar($correo)
    {
        return mb_substr(mb_strtolower(trim((string) $correo), 'UTF-8'), 0, 100, 'UTF-8');
    }
}
