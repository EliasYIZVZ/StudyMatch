<?php

/**
 * Modelo de la tabla `notificacion`: avisos de actividad que se muestran en la
 * campana de la barra superior.
 *
 * Los avisos no vencen: se conservan (leídos o no) hasta que el usuario los borra.
 * El único límite automático es MAX_POR_USUARIO, para que la tabla no crezca sin control.
 *
 * Los avisos son un complemento: si la tabla no existe (migración sin aplicar) o la
 * base falla, crear() devuelve false y registra el error, sin cortar la acción
 * principal (aceptar una solicitud, valorar, etc.).
 */
final class Notificacion
{
    /** Tipos válidos (el icono de cada uno se define en public/js/notificaciones.js). */
    public const TIPOS = [
        'solicitud_nueva',
        'solicitud_aceptada',
        'solicitud_rechazada',
        'solicitud_cancelada',
        'valoracion_recibida',
    ];

    private const MAX_MENSAJE = 255;
    /** Tope de avisos guardados por usuario: al pasarlo se descartan los más viejos. */
    private const MAX_POR_USUARIO = 200;

    private $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    /**
     * Guarda un aviso para un usuario. $url es siempre una ruta interna armada
     * por la aplicación (index.php?r=...), nunca un dato del usuario.
     */
    public function crear($idUsuario, $tipo, $mensaje, $url)
    {
        if (!in_array($tipo, self::TIPOS, true)) {
            return false;
        }

        try {
            $statement = $this->database->prepare(
                'INSERT INTO notificacion (id_usuario, tipo, mensaje, url)
                 VALUES (:id_usuario, :tipo, :mensaje, :url)'
            );
            $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
            $statement->bindValue(':tipo', $tipo);
            $statement->bindValue(':mensaje', mb_substr((string) $mensaje, 0, self::MAX_MENSAJE, 'UTF-8'));
            $statement->bindValue(':url', $url);
            $statement->execute();

            // De vez en cuando se recorta el historial del usuario al tope
            if (mt_rand(1, 20) === 1) {
                $this->recortar($idUsuario);
            }

            return true;
        } catch (PDOException $exception) {
            error_log('No se pudo guardar el aviso: ' . $exception->getMessage());
            return false;
        }
    }

    /**
     * Los últimos avisos del usuario (los más nuevos primero).
     */
    public function listar($idUsuario, $limite = 30)
    {
        $statement = $this->database->prepare(
            'SELECT id_notificacion, tipo, mensaje, url, leida, fecha
             FROM notificacion
             WHERE id_usuario = :id_usuario
             ORDER BY id_notificacion DESC
             LIMIT :limite'
        );
        $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
        $statement->bindValue(':limite', (int) $limite, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function contarNoLeidas($idUsuario)
    {
        $statement = $this->database->prepare(
            'SELECT COUNT(*) FROM notificacion WHERE id_usuario = :id_usuario AND leida = 0'
        );
        $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
        $statement->execute();

        return (int) $statement->fetchColumn();
    }

    /**
     * Marca como leído un aviso del usuario (o todos si $idNotificacion es null).
     */
    public function marcarLeidas($idUsuario, $idNotificacion = null)
    {
        $sql = 'UPDATE notificacion SET leida = 1 WHERE id_usuario = :id_usuario AND leida = 0';
        if ($idNotificacion !== null) {
            $sql .= ' AND id_notificacion = :id_notificacion';
        }

        $statement = $this->database->prepare($sql);
        $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
        if ($idNotificacion !== null) {
            $statement->bindValue(':id_notificacion', (int) $idNotificacion, PDO::PARAM_INT);
        }
        $statement->execute();
    }

    /**
     * Borra avisos del usuario: uno (id), solo los leídos, o todos.
     * Siempre acotado al usuario de la sesión. Devuelve cuántos borró.
     */
    public function borrar($idUsuario, $idNotificacion = null, $soloLeidas = false)
    {
        $sql = 'DELETE FROM notificacion WHERE id_usuario = :id_usuario';
        if ($idNotificacion !== null) {
            $sql .= ' AND id_notificacion = :id_notificacion';
        } elseif ($soloLeidas) {
            $sql .= ' AND leida = 1';
        }

        $statement = $this->database->prepare($sql);
        $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
        if ($idNotificacion !== null) {
            $statement->bindValue(':id_notificacion', (int) $idNotificacion, PDO::PARAM_INT);
        }
        $statement->execute();

        return $statement->rowCount();
    }

    /**
     * Deja solo los MAX_POR_USUARIO avisos más nuevos del usuario.
     */
    private function recortar($idUsuario)
    {
        $statement = $this->database->prepare(
            'DELETE FROM notificacion
             WHERE id_usuario = :id_usuario
               AND id_notificacion < (
                   SELECT corte FROM (
                       SELECT id_notificacion AS corte
                       FROM notificacion
                       WHERE id_usuario = :id_usuario_corte
                       ORDER BY id_notificacion DESC
                       LIMIT 1 OFFSET ' . (self::MAX_POR_USUARIO - 1) . '
                   ) AS t
               )'
        );
        $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
        $statement->bindValue(':id_usuario_corte', (int) $idUsuario, PDO::PARAM_INT);
        $statement->execute();
    }
}
