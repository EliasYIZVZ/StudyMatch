<?php

/**
 * Modelo de la tabla `oferta_tutoria` (tutorías publicadas por los tutores).
 */
final class OfertaTutoria
{
    /**
     * Columnas y joins de una oferta tal como la ve un alumno (con los datos del
     * tutor y sus tutorías dadas). Le falta el WHERE: lo agrega cada listado.
     */
    private const SELECT_PARA_ALUMNO = "SELECT t.id_tutoria,
                    t.id_tutor,
                    t.disponibilidad,
                    t.modalidad,
                    t.descripcion,
                    t.precio,
                    t.medios_pago,
                    t.fecha_publicacion,
                    m.id_materia,
                    m.nombre AS materia,
                    u.nombre_usuario AS tutor,
                    u.foto_usuario AS tutor_foto,
                    u.carrera_usuario AS tutor_carrera,
                    u.anio_cursada_usuario AS tutor_anio,
                    (SELECT COUNT(*)
                     FROM oferta_tutoria ot
                     JOIN solicitud_tutoria sf ON sf.id_oferta = ot.id_tutoria
                     WHERE ot.id_tutor = t.id_tutor
                       AND sf.estado = 'finalizada') AS tutorias_dadas
             FROM oferta_tutoria t
             JOIN materia m  ON m.id_materia = t.id_materia
             JOIN usuarios u ON u.id_usuario = t.id_tutor";

    private $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    /**
     * Ofertas visibles para un alumno: activas, de tutores activos y que no sean propias.
     * Las publicadas más recientemente primero.
     *
     * Un usuario es tutor si tiene al menos una oferta activa: la consulta parte
     * de `oferta_tutoria` (índice idx_oferta_estado_fecha) y une `usuarios` por
     * clave primaria, así cada fila ya es de un tutor sin consultas extra por usuario.
     * `tutorias_dadas` cuenta las solicitudes finalizadas de todas sus ofertas
     * (índices fk_tutorias_tutor e idx_solicitud_oferta_estado).
     *
     * @param int  $idUsuario          Usuario logueado (sus propias ofertas se excluyen).
     * @param int  $limite             Cantidad máxima de filas a devolver.
     * @param bool $excluirSolicitadas Si es true, también se excluyen las ofertas sobre las que
     *                                 el alumno ya tiene una solicitud vigente (pendiente o
     *                                 aceptada): esas se gestionan solo en Mis tutorías.
     *                                 La búsqueda de tutores las conserva para no ocultar perfiles.
     */
    public function listarParaAlumno($idUsuario, $limite, $excluirSolicitadas = false)
    {
        $filtroSolicitadas = $excluirSolicitadas
            ? "AND NOT EXISTS (
                     SELECT 1
                     FROM solicitud_tutoria sv
                     WHERE sv.id_oferta = t.id_tutoria
                       AND sv.id_alumno = :id_alumno
                       AND sv.estado IN ('pendiente', 'aceptada')
                   )"
            : '';

        $statement = $this->database->prepare(
            self::SELECT_PARA_ALUMNO . "
             WHERE t.id_tutor <> :id_usuario
               AND t.estado = 'activa'
               AND u.estado_usuario = 'activo'
               {$filtroSolicitadas}
             ORDER BY t.fecha_publicacion DESC, t.id_tutoria DESC
             LIMIT :limite"
        );
        $statement->bindValue(':id_usuario', (int) $idUsuario, PDO::PARAM_INT);
        if ($excluirSolicitadas) {
            $statement->bindValue(':id_alumno', (int) $idUsuario, PDO::PARAM_INT);
        }
        $statement->bindValue(':limite', (int) $limite, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /**
     * Ofertas activas de un tutor, para su perfil público (las más recientes primero).
     * Mismas columnas que listarParaAlumno(), así se pueden mostrar con la misma card.
     * No filtra por tutor activo: el perfil ya comprobó que lo es.
     */
    public function listarActivasDeTutor($idTutor)
    {
        $statement = $this->database->prepare(
            self::SELECT_PARA_ALUMNO . "
             WHERE t.id_tutor = :id_tutor
               AND t.estado = 'activa'
             ORDER BY t.fecha_publicacion DESC, t.id_tutoria DESC"
        );
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /**
     * Datos mínimos para validar una nueva solicitud sobre la oferta.
     * Devuelve false si la oferta no existe.
     */
    public function buscarParaSolicitud($idOferta)
    {
        $statement = $this->database->prepare(
            "SELECT t.id_tutoria,
                    t.id_tutor,
                    t.estado,
                    u.estado_usuario AS estado_tutor,
                    u.nombre_usuario AS tutor,
                    m.nombre AS materia
             FROM oferta_tutoria t
             JOIN usuarios u ON u.id_usuario = t.id_tutor
             JOIN materia m  ON m.id_materia = t.id_materia
             WHERE t.id_tutoria = :id
             LIMIT 1"
        );
        $statement->bindValue(':id', (int) $idOferta, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetch();
    }

    // ------------------------------------------------------------------
    // Gestión de las ofertas propias (vista "Mis publicaciones")
    // ------------------------------------------------------------------

    /**
     * Ofertas publicadas por un tutor (activas primero), con la cantidad de
     * solicitudes pendientes y totales de cada una.
     */
    public function listarDeTutor($idTutor)
    {
        $statement = $this->database->prepare(
            "SELECT t.id_tutoria,
                    t.id_materia,
                    t.disponibilidad,
                    t.modalidad,
                    t.descripcion,
                    t.precio,
                    t.medios_pago,
                    t.estado,
                    t.fecha_publicacion,
                    m.nombre AS materia,
                    (SELECT COUNT(*) FROM solicitud_tutoria s
                     WHERE s.id_oferta = t.id_tutoria AND s.estado = 'pendiente') AS pendientes,
                    (SELECT COUNT(*) FROM solicitud_tutoria s
                     WHERE s.id_oferta = t.id_tutoria) AS total_solicitudes
             FROM oferta_tutoria t
             JOIN materia m ON m.id_materia = t.id_materia
             WHERE t.id_tutor = :id_tutor
             ORDER BY CASE t.estado WHEN 'activa' THEN 0 ELSE 1 END,
                      t.fecha_publicacion DESC, t.id_tutoria DESC"
        );
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /**
     * Una oferta solo si pertenece al tutor indicado; false en otro caso.
     */
    public function buscarDeTutor($idOferta, $idTutor)
    {
        $statement = $this->database->prepare(
            'SELECT id_tutoria, estado
             FROM oferta_tutoria
             WHERE id_tutoria = :id AND id_tutor = :id_tutor
             LIMIT 1'
        );
        $statement->bindValue(':id', (int) $idOferta, PDO::PARAM_INT);
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetch();
    }

    /**
     * Publica una oferta nueva (queda activa).
     * $datos: id_materia, modalidad, disponibilidad, descripcion, precio, medios_pago (string o null).
     */
    public function crear($idTutor, array $datos)
    {
        $statement = $this->database->prepare(
            'INSERT INTO oferta_tutoria
                (id_tutor, id_materia, disponibilidad, modalidad, descripcion, precio, medios_pago)
             VALUES
                (:id_tutor, :id_materia, :disponibilidad, :modalidad, :descripcion, :precio, :medios_pago)'
        );
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $this->vincularDatos($statement, $datos);
        $statement->execute();
    }

    /**
     * Actualiza una oferta del tutor. La pertenencia se valida antes con buscarDeTutor().
     */
    public function actualizar($idOferta, $idTutor, array $datos)
    {
        $statement = $this->database->prepare(
            'UPDATE oferta_tutoria
             SET id_materia = :id_materia,
                 disponibilidad = :disponibilidad,
                 modalidad = :modalidad,
                 descripcion = :descripcion,
                 precio = :precio,
                 medios_pago = :medios_pago
             WHERE id_tutoria = :id AND id_tutor = :id_tutor'
        );
        $statement->bindValue(':id', (int) $idOferta, PDO::PARAM_INT);
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $this->vincularDatos($statement, $datos);
        $statement->execute();
    }

    /**
     * Cambia el estado ('activa' | 'pausada') de una oferta del tutor.
     */
    public function cambiarEstado($idOferta, $idTutor, $estado)
    {
        $statement = $this->database->prepare(
            'UPDATE oferta_tutoria
             SET estado = :estado
             WHERE id_tutoria = :id AND id_tutor = :id_tutor'
        );
        $statement->bindValue(':estado', $estado === 'activa' ? 'activa' : 'pausada');
        $statement->bindValue(':id', (int) $idOferta, PDO::PARAM_INT);
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->execute();
    }

    /**
     * Elimina la oferta solo si nunca recibió solicitudes (así se conserva el
     * historial y los chats). Devuelve true si se eliminó.
     */
    public function eliminarSinSolicitudes($idOferta, $idTutor)
    {
        $statement = $this->database->prepare(
            'DELETE FROM oferta_tutoria
             WHERE id_tutoria = :id
               AND id_tutor = :id_tutor
               AND NOT EXISTS (SELECT 1 FROM solicitud_tutoria s WHERE s.id_oferta = :id_oferta)'
        );
        $statement->bindValue(':id', (int) $idOferta, PDO::PARAM_INT);
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->bindValue(':id_oferta', (int) $idOferta, PDO::PARAM_INT);
        $statement->execute();

        return $statement->rowCount() > 0;
    }

    private function vincularDatos(PDOStatement $statement, array $datos)
    {
        $statement->bindValue(':id_materia', (int) $datos['id_materia'], PDO::PARAM_INT);
        $statement->bindValue(':disponibilidad', $datos['disponibilidad']);
        $statement->bindValue(':modalidad', $datos['modalidad']);
        $statement->bindValue(':descripcion', $datos['descripcion']);
        $statement->bindValue(':precio', $datos['precio']);
        $statement->bindValue(
            ':medios_pago',
            $datos['medios_pago'],
            $datos['medios_pago'] === null ? PDO::PARAM_NULL : PDO::PARAM_STR
        );
    }

    /**
     * Resumen para el Panel Tutor: ofertas activas y totales.
     */
    public function resumenDeTutor($idTutor)
    {
        $statement = $this->database->prepare(
            "SELECT COUNT(*) AS total,
                    COALESCE(SUM(CASE WHEN estado = 'activa' THEN 1 ELSE 0 END), 0) AS activas
             FROM oferta_tutoria
             WHERE id_tutor = :id_tutor"
        );
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->execute();

        return array_map('intval', $statement->fetch());
    }
}
