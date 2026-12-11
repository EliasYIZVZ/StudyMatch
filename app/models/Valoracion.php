<?php

/**
 * Modelo de la tabla `valoracion_tutor`.
 *
 * Una valoración pertenece a una solicitud finalizada: solo el alumno que tomó
 * la tutoría puede valorarla y una sola vez (índice único por solicitud).
 * Las valoraciones con visible = 0 (ocultadas por el administrador) no cuentan
 * en los promedios ni se listan.
 */
final class Valoracion
{
    public const PUNTAJE_MIN = 1;
    public const PUNTAJE_MAX = 5;
    public const MAX_COMENTARIO = 500;

    private $database;

    public function __construct(PDO $database)
    {
        $this->database = $database;
    }

    /**
     * Registra la valoración de una tutoría. Devuelve true si se guardó.
     *
     * Un único INSERT ... SELECT verifica que la solicitud sea del alumno y esté
     * finalizada, y toma el tutor de la oferta (nunca de lo que envía el navegador).
     * Devuelve false si no corresponde valorar o si esa tutoría ya fue valorada.
     * El puntaje y el comentario se validan antes, en el controlador.
     */
    public function crear($idSolicitud, $idAlumno, $puntaje, $comentario)
    {
        $statement = $this->database->prepare(
            "INSERT INTO valoracion_tutor (id_solicitud, id_tutor, id_alumno, puntaje, comentario)
             SELECT s.id_solicitud, t.id_tutor, s.id_alumno, :puntaje, :comentario
             FROM solicitud_tutoria s
             JOIN oferta_tutoria t ON t.id_tutoria = s.id_oferta
             WHERE s.id_solicitud = :id_solicitud
               AND s.id_alumno = :id_alumno
               AND s.estado = 'finalizada'
               AND NOT EXISTS (SELECT 1 FROM valoracion_tutor v WHERE v.id_solicitud = s.id_solicitud)"
        );
        $statement->bindValue(':puntaje', (int) $puntaje, PDO::PARAM_INT);
        $statement->bindValue(':comentario', $comentario, $comentario === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $statement->bindValue(':id_solicitud', (int) $idSolicitud, PDO::PARAM_INT);
        $statement->bindValue(':id_alumno', (int) $idAlumno, PDO::PARAM_INT);

        try {
            $statement->execute();
        } catch (PDOException $exception) {
            // Dos envíos simultáneos: el índice único frena al segundo (1062 = entrada duplicada)
            if (isset($exception->errorInfo[1]) && (int) $exception->errorInfo[1] === 1062) {
                return false;
            }
            throw $exception;
        }

        return $statement->rowCount() > 0;
    }

    /**
     * La valoración de una solicitud, o false si todavía no fue valorada.
     * Sirve para mostrarla en el detalle de la tutoría en lugar del formulario.
     */
    public function buscarDeSolicitud($idSolicitud)
    {
        $statement = $this->database->prepare(
            'SELECT id_valoracion, puntaje, comentario, visible, fecha
             FROM valoracion_tutor
             WHERE id_solicitud = :id_solicitud
             LIMIT 1'
        );
        $statement->bindValue(':id_solicitud', (int) $idSolicitud, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetch();
    }

    /**
     * Promedio y cantidad de valoraciones visibles de un tutor, con la
     * distribución por puntaje (para las barras del perfil).
     *
     * Devuelve: total, promedio (float redondeado a 1 decimal; null sin valoraciones)
     * y distribucion [5 => n, 4 => n, ... 1 => n].
     */
    public function resumenDeTutor($idTutor)
    {
        $statement = $this->database->prepare(
            "SELECT COUNT(*) AS total,
                    AVG(puntaje) AS promedio,
                    COALESCE(SUM(puntaje = 5), 0) AS p5,
                    COALESCE(SUM(puntaje = 4), 0) AS p4,
                    COALESCE(SUM(puntaje = 3), 0) AS p3,
                    COALESCE(SUM(puntaje = 2), 0) AS p2,
                    COALESCE(SUM(puntaje = 1), 0) AS p1
             FROM valoracion_tutor
             WHERE id_tutor = :id_tutor AND visible = 1"
        );
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->execute();
        $fila = $statement->fetch();

        $total = (int) $fila['total'];

        return [
            'total' => $total,
            'promedio' => $total > 0 ? round((float) $fila['promedio'], 1) : null,
            'distribucion' => [
                5 => (int) $fila['p5'],
                4 => (int) $fila['p4'],
                3 => (int) $fila['p3'],
                2 => (int) $fila['p2'],
                1 => (int) $fila['p1'],
            ],
        ];
    }

    /**
     * Promedio y cantidad de varios tutores en una sola consulta (para las cards
     * de Buscar Tutor). Devuelve [id_tutor => ['total' => n, 'promedio' => float]];
     * los tutores sin valoraciones no aparecen en el resultado.
     */
    public function resumenDeTutores(array $idsTutores)
    {
        $ids = array_values(array_unique(array_map('intval', $idsTutores)));
        if (empty($ids)) {
            return [];
        }

        $marcadores = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->database->prepare(
            "SELECT id_tutor, COUNT(*) AS total, AVG(puntaje) AS promedio
             FROM valoracion_tutor
             WHERE visible = 1 AND id_tutor IN ({$marcadores})
             GROUP BY id_tutor"
        );
        $statement->execute($ids);

        $resumenes = [];
        foreach ($statement->fetchAll() as $fila) {
            $resumenes[(int) $fila['id_tutor']] = [
                'total' => (int) $fila['total'],
                'promedio' => round((float) $fila['promedio'], 1),
            ];
        }

        return $resumenes;
    }

    /**
     * Valoraciones visibles de un tutor, las más recientes primero, con el alumno
     * que la hizo y la materia de la tutoría.
     */
    public function listarDeTutor($idTutor, $limite = 10, $desplazamiento = 0)
    {
        $statement = $this->database->prepare(
            "SELECT v.id_valoracion,
                    v.puntaje,
                    v.comentario,
                    v.fecha,
                    v.id_alumno,
                    a.nombre_usuario AS alumno,
                    a.foto_usuario AS alumno_foto,
                    m.nombre AS materia
             FROM valoracion_tutor v
             JOIN usuarios a         ON a.id_usuario = v.id_alumno
             JOIN solicitud_tutoria s ON s.id_solicitud = v.id_solicitud
             JOIN oferta_tutoria t   ON t.id_tutoria = s.id_oferta
             JOIN materia m          ON m.id_materia = t.id_materia
             WHERE v.id_tutor = :id_tutor AND v.visible = 1
             ORDER BY v.fecha DESC, v.id_valoracion DESC
             LIMIT :limite OFFSET :desplazamiento"
        );
        $statement->bindValue(':id_tutor', (int) $idTutor, PDO::PARAM_INT);
        $statement->bindValue(':limite', max(1, (int) $limite), PDO::PARAM_INT);
        $statement->bindValue(':desplazamiento', max(0, (int) $desplazamiento), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /**
     * Todas las valoraciones (visibles y ocultas), las más recientes primero, para el
     * panel de administración. Incluye cuántos reportes pendientes tiene cada una.
     */
    public function listarParaAdmin()
    {
        $statement = $this->database->query(
            "SELECT v.id_valoracion, v.puntaje, v.comentario, v.visible, v.fecha,
                    a.nombre_usuario AS alumno,
                    t.nombre_usuario AS tutor,
                    m.nombre AS materia,
                    (SELECT COUNT(*) FROM reportes r
                      WHERE r.tipo_entidad = 'valoracion'
                        AND r.id_referencia = v.id_valoracion
                        AND r.estado = 'pendiente') AS reportes_pendientes
             FROM valoracion_tutor v
             JOIN usuarios a          ON a.id_usuario = v.id_alumno
             JOIN usuarios t          ON t.id_usuario = v.id_tutor
             JOIN solicitud_tutoria s ON s.id_solicitud = v.id_solicitud
             JOIN oferta_tutoria o    ON o.id_tutoria = s.id_oferta
             JOIN materia m           ON m.id_materia = o.id_materia
             ORDER BY v.fecha DESC, v.id_valoracion DESC"
        );

        return $statement->fetchAll();
    }

    /**
     * Oculta o vuelve a mostrar una valoración (moderación del administrador).
     * Devuelve true si la valoración existe.
     */
    public function cambiarVisibilidad($idValoracion, $visible)
    {
        $statement = $this->database->prepare(
            'UPDATE valoracion_tutor SET visible = :visible WHERE id_valoracion = :id'
        );
        $statement->bindValue(':visible', $visible ? 1 : 0, PDO::PARAM_INT);
        $statement->bindValue(':id', (int) $idValoracion, PDO::PARAM_INT);
        $statement->execute();

        // rowCount() es 0 si el valor ya era ese: se consulta si existe aparte
        if ($statement->rowCount() > 0) {
            return true;
        }

        $existe = $this->database->prepare('SELECT 1 FROM valoracion_tutor WHERE id_valoracion = :id');
        $existe->bindValue(':id', (int) $idValoracion, PDO::PARAM_INT);
        $existe->execute();

        return $existe->fetchColumn() !== false;
    }

    /** Días después de finalizada una tutoría durante los que se recuerda valorarla. */
    public const DIAS_RECORDATORIO = 30;

    /**
     * Tutorías finalizadas del alumno que todavía no valoró (las más recientes primero),
     * dentro de los últimos DIAS_RECORDATORIO días. Alimenta los recordatorios.
     */
    public function pendientesDeAlumno($idAlumno)
    {
        $statement = $this->database->prepare(
            "SELECT s.id_solicitud,
                    m.nombre AS materia,
                    tu.nombre_usuario AS tutor
             FROM solicitud_tutoria s
             JOIN oferta_tutoria o ON o.id_tutoria = s.id_oferta
             JOIN materia m        ON m.id_materia = o.id_materia
             JOIN usuarios tu      ON tu.id_usuario = o.id_tutor
             LEFT JOIN valoracion_tutor v ON v.id_solicitud = s.id_solicitud
             WHERE s.id_alumno = :id_alumno
               AND s.estado = 'finalizada'
               AND v.id_valoracion IS NULL
               AND COALESCE(s.fecha_actualizacion, s.fecha) >= (NOW() - INTERVAL " . (int) self::DIAS_RECORDATORIO . " DAY)
             ORDER BY COALESCE(s.fecha_actualizacion, s.fecha) DESC, s.id_solicitud DESC
             LIMIT 20"
        );
        $statement->bindValue(':id_alumno', (int) $idAlumno, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }
}
