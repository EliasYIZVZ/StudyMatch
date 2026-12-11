<?php

/**
 * Valoración de un tutor por parte del alumno, una vez finalizada la tutoría.
 * Es un POST que termina en una redirección con un mensaje flash (Post/Redirect/Get).
 */
final class ValoracionController extends Controller
{
    public function crear()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=mis-tutorias&rol=alumno');
        }

        $idSolicitud = isset($_POST['id_solicitud']) && is_string($_POST['id_solicitud'])
            ? filter_var($_POST['id_solicitud'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        if ($idSolicitud === false) {
            $this->flash('error', 'La tutoría indicada no es válida.');
            $this->redirect('index.php?r=mis-tutorias&rol=alumno', 303);
        }

        $volver = 'index.php?r=tutoria&id=' . $idSolicitud . '#valoracion';

        $puntaje = isset($_POST['puntaje']) && is_string($_POST['puntaje'])
            ? filter_var($_POST['puntaje'], FILTER_VALIDATE_INT, ['options' => ['min_range' => Valoracion::PUNTAJE_MIN, 'max_range' => Valoracion::PUNTAJE_MAX]])
            : false;
        if ($puntaje === false) {
            $this->flash('error', 'Elegí un puntaje de ' . Valoracion::PUNTAJE_MIN . ' a ' . Valoracion::PUNTAJE_MAX . ' estrellas.');
            $this->redirect($volver, 303);
        }

        $comentario = isset($_POST['comentario']) && is_string($_POST['comentario']) ? trim($_POST['comentario']) : '';
        $comentario = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $comentario);
        if (mb_strlen($comentario, 'UTF-8') > Valoracion::MAX_COMENTARIO) {
            $this->flash('error', 'El comentario puede tener hasta ' . Valoracion::MAX_COMENTARIO . ' caracteres.');
            $this->redirect($volver, 303);
        }
        $comentario = $comentario === '' ? null : $comentario;

        $idAlumno = Session::userId();

        try {
            $database = Database::getConnection();
            $tutoria = (new SolicitudTutoria($database))->buscarParaParticipante($idSolicitud, $idAlumno);

            // Solo el alumno que tomó la tutoría la valora (el tutor no se puede valorar a sí mismo)
            if ($tutoria === false || (int) $tutoria['id_alumno'] !== $idAlumno) {
                $this->flash('error', 'No podés valorar esta tutoría.');
                $this->redirect('index.php?r=mis-tutorias&rol=alumno', 303);
            }

            if ($tutoria['estado'] !== 'finalizada') {
                $this->flash('error', 'Solo podés valorar una tutoría cuando el tutor la finalizó.');
                $this->redirect($volver, 303);
            }

            // El INSERT vuelve a verificar todo y el índice único frena un doble envío
            if (!(new Valoracion($database))->crear($idSolicitud, $idAlumno, $puntaje, $comentario)) {
                $this->flash('error', 'Ya valoraste esta tutoría.');
                $this->redirect($volver, 303);
            }
        } catch (PDOException $exception) {
            error_log('Error al guardar la valoración: ' . $exception->getMessage());
            $this->flash('error', 'No se pudo guardar tu valoración. Intentá nuevamente más tarde.');
            $this->redirect($volver, 303);
        }

        (new Notificacion($database))->crear(
            $tutoria['id_tutor'],
            'valoracion_recibida',
            $tutoria['alumno'] . ' te valoró con ' . $puntaje . ' ' . ($puntaje === 1 ? 'estrella' : 'estrellas') . ' por la tutoría de ' . $tutoria['materia'] . '.',
            'index.php?r=perfil-tutor&id=' . (int) $tutoria['id_tutor'] . '#valoraciones'
        );

        $this->flash('exito', '¡Gracias por valorar a ' . $tutoria['tutor'] . '! Tu opinión ayuda a otros alumnos.');
        $this->redirect($volver, 303);
    }
}
