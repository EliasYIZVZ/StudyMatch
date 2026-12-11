<?php

/**
 * Modelo de la tabla `consultausuarios`: mensajes del formulario público de contacto
 * (los envía cualquiera, con o sin cuenta). El administrador los lee desde su panel
 * (index.php?r=admin-consultas) y los marca como leídos o los elimina.
 */
final class Consulta
{
    /** Máximo de consultas que se listan en el panel (las más recientes). */
    public const MAX_LISTADO = 300;

    private $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    public function create($nombre, $email, $motivo, $asunto, $mensaje)
    {
        $statement = $this->database->prepare(
            'INSERT INTO consultausuarios
                (nombre_usuario, correo_usuario, motivo, asunto, mensaje)
             VALUES
                (:nombre, :email, :motivo, :asunto, :mensaje)'
        );
        $statement->execute([
            'nombre' => $nombre,
            'email' => $email,
            'motivo' => $motivo,
            'asunto' => $asunto,
            'mensaje' => $mensaje,
        ]);
    }

    /** Las consultas más recientes primero. */
    public function listarParaAdmin()
    {
        $statement = $this->database->prepare(
            'SELECT id_consulta, nombre_usuario, correo_usuario, motivo, asunto, mensaje, leida, fecha_consulta
             FROM consultausuarios
             ORDER BY id_consulta DESC
             LIMIT :limite'
        );
        $statement->bindValue(':limite', self::MAX_LISTADO, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function contarSinLeer()
    {
        return (int) $this->database->query('SELECT COUNT(*) FROM consultausuarios WHERE leida = 0')->fetchColumn();
    }

    /** Marca una consulta como leída o no leída. Devuelve false si no existe. */
    public function marcar($idConsulta, $leida)
    {
        $statement = $this->database->prepare('SELECT 1 FROM consultausuarios WHERE id_consulta = :id');
        $statement->execute(['id' => (int) $idConsulta]);
        if ($statement->fetchColumn() === false) {
            return false;
        }

        $statement = $this->database->prepare('UPDATE consultausuarios SET leida = :leida WHERE id_consulta = :id');
        $statement->bindValue(':leida', $leida ? 1 : 0, PDO::PARAM_INT);
        $statement->bindValue(':id', (int) $idConsulta, PDO::PARAM_INT);
        $statement->execute();

        return true;
    }

    /** Marca todas como leídas. Devuelve cuántas cambiaron. */
    public function marcarTodasLeidas()
    {
        return $this->database->exec('UPDATE consultausuarios SET leida = 1 WHERE leida = 0');
    }

    public function eliminar($idConsulta)
    {
        $statement = $this->database->prepare('DELETE FROM consultausuarios WHERE id_consulta = :id');
        $statement->execute(['id' => (int) $idConsulta]);

        return $statement->rowCount() > 0;
    }
}
