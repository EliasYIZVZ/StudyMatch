<?php

/**
 * Avisos de actividad de la campana de la barra superior (API JSON).
 *
 * Cada aviso tiene:
 *   - clave: identificador estable (para recordar cuál se mostró),
 *   - tipo, mensaje, url (siempre interna), fecha,
 *   - leida: false hasta que se abre (los avisos guardados) o hasta que se resuelve
 *     lo pendiente (mensajes sin leer y tutorías por valorar, que se calculan en vivo).
 *   - id: solo en los guardados, para marcarlos como leídos.
 */
final class NotificacionController extends Controller
{
    /** GET: contador y lista de avisos del usuario de la sesión. */
    public function resumen()
    {
        $idUsuario = Session::userId();
        $items = [];
        $sinLeer = 0;
        $guardadosDisponibles = true;

        try {
            $database = Database::getConnection();

            // 1. Pendientes calculados en vivo: mensajes sin leer
            foreach ((new MensajeTutoria($database))->noLeidosPorTutoria($idUsuario) as $fila) {
                $cantidad = (int) $fila['cantidad'];
                $items[] = [
                    'tipo' => 'mensaje',
                    'mensaje' => $fila['emisor'] . ' te escribió en ' . $fila['materia']
                        . ($cantidad > 1 ? ' (' . $cantidad . ' mensajes nuevos)' : ''),
                    'url' => 'index.php?r=tutoria&id=' . (int) $fila['id_solicitud'] . '#chat',
                    'fecha' => null,
                    'leida' => false,
                ];
                $sinLeer++;
            }

            // 2. Pendientes calculados en vivo: tutorías por valorar
            foreach ((new Valoracion($database))->pendientesDeAlumno($idUsuario) as $fila) {
                $items[] = [
                    'tipo' => 'por_valorar',
                    'mensaje' => 'Contanos cómo te fue: valorá a ' . $fila['tutor'] . ' por la tutoría de ' . $fila['materia'],
                    'url' => 'index.php?r=tutoria&id=' . (int) $fila['id_solicitud'] . '#valoracion',
                    'fecha' => null,
                    'leida' => false,
                ];
                $sinLeer++;
            }

            // 3. Avisos guardados (si la migración todavía no se aplicó, se omiten)
            try {
                $notificaciones = new Notificacion($database);
                foreach ($notificaciones->listar($idUsuario) as $fila) {
                    $items[] = [
                        'id' => (int) $fila['id_notificacion'],
                        'tipo' => $fila['tipo'],
                        'mensaje' => $fila['mensaje'],
                        'url' => $fila['url'],
                        'fecha' => Vista::fecha($fila['fecha'], 'd/m H:i'),
                        'leida' => (int) $fila['leida'] === 1,
                    ];
                }
                $sinLeer += $notificaciones->contarNoLeidas($idUsuario);
            } catch (PDOException $exception) {
                $guardadosDisponibles = false;
                error_log('No se pudieron cargar los avisos guardados: ' . $exception->getMessage());
            }
        } catch (PDOException $exception) {
            error_log('Error al cargar los avisos: ' . $exception->getMessage());
            $this->json(['error' => 'No se pudieron cargar los avisos.'], 500);
        }

        $this->json([
            'sin_leer' => $sinLeer,
            'items' => $items,
            'guardados' => $guardadosDisponibles,
        ]);
    }

    /**
     * POST: marca como leído un aviso guardado (id) o todos (sin id).
     */
    public function leer()
    {
        if (!$this->isPost()) {
            $this->json(['error' => 'Método no permitido.'], 405);
        }

        $id = null;
        if (isset($_POST['id'])) {
            $id = is_string($_POST['id'])
                ? filter_var($_POST['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($id === false) {
                $this->json(['error' => 'El aviso indicado no es válido.'], 400);
            }
        }

        try {
            (new Notificacion(Database::getConnection()))->marcarLeidas(Session::userId(), $id);
        } catch (PDOException $exception) {
            error_log('Error al marcar avisos como leídos: ' . $exception->getMessage());
            $this->json(['error' => 'No se pudo actualizar el aviso.'], 500);
        }

        $this->json(['ok' => true]);
    }

    /**
     * POST: borra un aviso guardado (id), los leídos (alcance=leidas) o todos (alcance=todas).
     * Los avisos calculados en vivo (mensajes, por valorar) no se pueden borrar: se van al resolverlos.
     */
    public function borrar()
    {
        if (!$this->isPost()) {
            $this->json(['error' => 'Método no permitido.'], 405);
        }

        $id = null;
        $soloLeidas = false;

        if (isset($_POST['id'])) {
            $id = is_string($_POST['id'])
                ? filter_var($_POST['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($id === false) {
                $this->json(['error' => 'El aviso indicado no es válido.'], 400);
            }
        } else {
            $alcance = isset($_POST['alcance']) && is_string($_POST['alcance']) ? $_POST['alcance'] : '';
            if ($alcance !== 'leidas' && $alcance !== 'todas') {
                $this->json(['error' => 'Indicá qué avisos borrar.'], 400);
            }
            $soloLeidas = $alcance === 'leidas';
        }

        try {
            $borrados = (new Notificacion(Database::getConnection()))->borrar(Session::userId(), $id, $soloLeidas);
        } catch (PDOException $exception) {
            error_log('Error al borrar avisos: ' . $exception->getMessage());
            $this->json(['error' => 'No se pudo borrar el aviso.'], 500);
        }

        $this->json(['ok' => true, 'borrados' => $borrados]);
    }
}
