<?php

/**
 * Panel de administración (solo usuarios con rol_usuario = 'admin').
 * El Router ya verificó el rol antes de llegar aquí.
 *
 * Todas las vistas (resumen, usuarios, materias, salas y reportes) leen y escriben
 * en la base de datos. El menú lateral es único (partials/sidebar-admin.php) y sus
 * contadores los agrega renderAdmin().
 */
final class AdminController extends Controller
{
    public function dashboard()
    {
        $this->renderAdmin('admin/dashboard', $this->datosDashboard());
    }

    /**
     * Gestión de alumnos y tutores. Es tutor quien publicó al menos una tutoría.
     */
    public function usuarios()
    {
        $usuarios = [];
        $errorUsuarios = false;
        $anios = ['1ro' => '1er año', '2do' => '2do año', '3ro' => '3er año', '4to' => '4to año', '5to' => '5to año', 'graduado' => 'Graduado/a'];

        try {
            foreach ((new User(Database::getConnection()))->listarParaAdmin() as $fila) {
                $esTutor = (int) $fila['publicadas'] > 0;
                $estado = $fila['estado_usuario'] === 'activo' ? 'activo' : 'suspendido';

                $usuarios[] = [
                    'id_usuario'     => (int) $fila['id_usuario'],
                    'nombre'         => $fila['nombre_usuario'],
                    'correo'         => $fila['correo_usuario'],
                    'carrera'        => $fila['carrera_usuario'] ?: 'Sin carrera cargada',
                    'anio'           => isset($anios[$fila['anio_cursada_usuario']]) ? $anios[$fila['anio_cursada_usuario']] : 'Sin año cargado',
                    'es_tutor'       => $esTutor,
                    'publicadas'     => (int) $fila['publicadas'],
                    'estado'         => $estado,
                    'fecha_registro' => Vista::fecha($fila['fecha_registro']),
                    'foto'           => Vista::urlFoto($fila['foto_usuario']),
                    'avatar_bg'      => $estado === 'suspendido'
                        ? 'bg-danger-subtle text-danger'
                        : ($esTutor ? 'bg-success-subtle text-success' : 'bg-primary-subtle text-primary'),
                ];
            }
        } catch (PDOException $e) {
            error_log('Error al cargar los usuarios: ' . $e->getMessage());
            $errorUsuarios = true;
        }

        // Solo dos tipos: tutor (publicó al menos una tutoría) o usuario (el resto).
        $cantTutores = count(array_filter($usuarios, function ($u) { return $u['es_tutor']; }));

        $this->renderAdmin('admin/gestion-usuarios', [
            'usuarios'      => $usuarios,
            'errorUsuarios' => $errorUsuarios,
            'cantTotal'     => count($usuarios),
            'cantTutores'   => $cantTutores,
            'cantUsuarios'  => count($usuarios) - $cantTutores,
        ]);
    }

    /**
     * Inactiva ("suspender") o reactiva la cuenta de un alumno o tutor. Responde JSON.
     */
    public function moderarUsuario()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-usuarios');
            return;
        }

        $idUsuario = (int) (isset($_POST['id_usuario']) ? $_POST['id_usuario'] : 0);
        $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? trim($_POST['accion']) : '';
        $motivo = isset($_POST['motivo']) && is_string($_POST['motivo']) ? trim($_POST['motivo']) : '';

        if ($idUsuario <= 0 || !in_array($accion, ['suspender', 'reactivar'], true)) {
            $this->json(['ok' => false, 'error' => 'Parámetros inválidos.']);
            return;
        }

        try {
            $db = Database::getConnection();
            $usuario = (new User($db))->cambiarEstado($idUsuario, $accion === 'suspender' ? 'inactivo' : 'activo');

            if ($usuario === false) {
                $this->json(['ok' => false, 'error' => 'El usuario no existe o no se puede moderar.']);
                return;
            }

            $descripcion = $accion === 'suspender'
                ? "Cuenta de {$usuario['nombre_usuario']} (#{$idUsuario}) suspendida por el administrador."
                    . ($motivo !== '' ? ' Motivo: ' . mb_substr($motivo, 0, 120, 'UTF-8') : '')
                : "Cuenta de {$usuario['nombre_usuario']} (#{$idUsuario}) reactivada por el administrador.";
            $this->registrarAuditoria($db, $descripcion);

            $this->json([
                'ok' => true,
                'estado' => $accion === 'suspender' ? 'suspendido' : 'activo',
                'mensaje' => $accion === 'suspender'
                    ? 'Usuario suspendido correctamente.'
                    : 'Usuario reactivado correctamente.',
            ]);
        } catch (PDOException $e) {
            error_log('Error al moderar el usuario: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    public function materias()
    {
        $this->renderAdmin('admin/gestion-materias', $this->datosMaterias());
    }

    /**
     * Alta o edición de una materia (id_materia vacío = alta). Responde JSON.
     */
    public function guardarMateria()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-materias');
            return;
        }

        $id = (int) $this->postTexto('id_materia');
        $idCarrera = (int) $this->postTexto('id_carrera');
        $nombre = $this->postTexto('nombre');
        $anioTexto = $this->postTexto('anio_carrera');
        $descripcion = $this->postTexto('descripcion');

        if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 255) {
            $this->json(['ok' => false, 'error' => 'Ingresá el nombre de la materia (hasta 255 caracteres).']);
            return;
        }
        if ($anioTexto !== '' && !preg_match('/^[1-6]$/', $anioTexto)) {
            $this->json(['ok' => false, 'error' => 'El año debe estar entre 1 y 6.']);
            return;
        }
        $anio = $anioTexto === '' ? null : (int) $anioTexto;
        $descripcion = $descripcion === '' ? null : mb_substr($descripcion, 0, 1000, 'UTF-8');

        try {
            $db = Database::getConnection();
            $materias = new Materia($db);

            if (!$materias->existeCarrera($idCarrera)) {
                $this->json(['ok' => false, 'error' => 'Elegí una carrera válida.']);
                return;
            }

            if ($id > 0) {
                if (!$materias->actualizar($id, $idCarrera, $nombre, $anio, $descripcion)) {
                    $this->json(['ok' => false, 'error' => 'La materia no existe.']);
                    return;
                }
                $this->registrarAuditoria($db, "Materia \"{$nombre}\" (#{$id}) editada por el administrador.");
                $mensaje = 'Materia actualizada correctamente.';
            } else {
                $id = $materias->crear($idCarrera, $nombre, $anio, $descripcion);
                $this->registrarAuditoria($db, "Materia \"{$nombre}\" (#{$id}) creada por el administrador.", 'crear');
                $mensaje = 'Materia creada correctamente.';
            }

            $this->json(['ok' => true, 'mensaje' => $mensaje]);
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
                $this->json(['ok' => false, 'error' => 'Esa carrera ya tiene una materia con ese nombre.']);
                return;
            }
            error_log('Error al guardar la materia: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    /**
     * Elimina una materia sin tutorías publicadas. Responde JSON.
     */
    public function eliminarMateria()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-materias');
            return;
        }

        $id = (int) $this->postTexto('id_materia');
        if ($id <= 0) {
            $this->json(['ok' => false, 'error' => 'Parámetros inválidos.']);
            return;
        }

        try {
            $db = Database::getConnection();
            $resultado = (new Materia($db))->eliminar($id);

            if ($resultado['estado'] === 'no_existe') {
                $this->json(['ok' => false, 'error' => 'La materia ya no existe.']);
                return;
            }
            if ($resultado['estado'] === 'con_tutorias') {
                $n = $resultado['tutorias'];
                $this->json(['ok' => false, 'error' => "No se puede eliminar: tiene {$n} " . ($n === 1 ? 'tutoría publicada.' : 'tutorías publicadas.')]);
                return;
            }

            $this->registrarAuditoria($db, "Materia \"{$resultado['nombre']}\" (#{$id}) eliminada por el administrador.", 'eliminar');
            $this->json(['ok' => true, 'mensaje' => 'Materia eliminada del catálogo.']);
        } catch (PDOException $e) {
            error_log('Error al eliminar la materia: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    /**
     * Alta o edición de una carrera (id_carrera vacío = alta). Responde JSON.
     */
    public function guardarCarrera()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-materias');
            return;
        }

        $id = (int) $this->postTexto('id_carrera');
        $nombre = $this->postTexto('nombre');
        $codigo = strtoupper($this->postTexto('codigo'));
        $activa = $this->postTexto('activa') !== '0';

        if ($nombre === '' || mb_strlen($nombre, 'UTF-8') > 150) {
            $this->json(['ok' => false, 'error' => 'Ingresá el nombre de la carrera (hasta 150 caracteres).']);
            return;
        }
        if (!preg_match('/^[A-Z0-9_-]{2,20}$/', $codigo)) {
            $this->json(['ok' => false, 'error' => 'La sigla debe tener entre 2 y 20 letras o números (sin espacios).']);
            return;
        }

        try {
            $db = Database::getConnection();
            $materias = new Materia($db);

            if ($id > 0) {
                if (!$materias->actualizarCarrera($id, $nombre, $codigo, $activa)) {
                    $this->json(['ok' => false, 'error' => 'La carrera no existe.']);
                    return;
                }
                $this->registrarAuditoria($db, "Carrera \"{$nombre}\" ({$codigo}, #{$id}) editada por el administrador.");
                $mensaje = 'Carrera actualizada correctamente.';
            } else {
                $id = $materias->crearCarrera($nombre, $codigo);
                $this->registrarAuditoria($db, "Carrera \"{$nombre}\" ({$codigo}, #{$id}) creada por el administrador.", 'crear');
                $mensaje = 'Carrera creada correctamente.';
            }

            $this->json(['ok' => true, 'mensaje' => $mensaje]);
        } catch (PDOException $e) {
            if (isset($e->errorInfo[1]) && (int) $e->errorInfo[1] === 1062) {
                $this->json(['ok' => false, 'error' => 'Ya existe una carrera con ese nombre o esa sigla.']);
                return;
            }
            error_log('Error al guardar la carrera: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    /** Valor de $_POST como texto recortado ('' si falta o no es texto). */
    private function postTexto($clave)
    {
        return isset($_POST[$clave]) && is_string($_POST[$clave]) ? trim($_POST[$clave]) : '';
    }

    public function salas()
    {
        try {
            $db = Database::getConnection();
            $salasModel = new SalaPublica($db);
            $salas = $salasModel->listarParaAdmin();
        } catch (Exception $e) {
            error_log('Error al cargar salas: ' . $e->getMessage());
            $salas = [];
        }

        $this->renderAdmin('admin/salas', [
            'salas'            => $salas,
            'totalSalas'       => count($salas),
            'salasActivas'     => count(array_filter($salas, fn($s) => $s['estado'] === 'activa')),
            'salasSuspendidas' => count(array_filter($salas, fn($s) => $s['estado'] === 'suspendida')),
        ]);
    }

    public function reportes()
    {
        $data = [
            'reportes'            => [],
            'totalReportes'       => 0,
            'reportesPendientes'  => 0,
            'reportesFinalizados' => 0,
            'reportesRechazados'  => 0,
            'conteoTipos'         => array_fill_keys(Reporte::TIPOS, 0),
            'errorReportes'       => false,
        ];

        try {
            $db = Database::getConnection();
            $reporteModel = new Reporte($db);
            $metricas = $reporteModel->metricas();

            $data['reportes']            = $reporteModel->listarParaAdmin();
            $data['totalReportes']       = $metricas['total'];
            $data['reportesPendientes']  = $metricas['pendientes'];
            $data['reportesFinalizados'] = $metricas['finalizados'];
            $data['reportesRechazados']  = $metricas['rechazados'];
            $data['conteoTipos']         = $metricas['por_tipo'];
        } catch (PDOException $e) {
            error_log('Error al cargar reportes: ' . $e->getMessage());
            $data['errorReportes'] = true;
        }

        $this->renderAdmin('admin/reportes-moderacion', $data);
    }

    /**
     * Resuelve o rechaza una alerta de reporte desde el panel de administración.
     */
    /**
     * Suspende o reactiva una sala de Discord desde el panel de administración.
     */
    public function moderarSala()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-salas');
            return;
        }

        $idSala = (int) ($_POST['id_sala'] ?? 0);
        $accion = trim($_POST['accion'] ?? '');
        $motivo = trim($_POST['motivo'] ?? 'Medida de moderación');

        if ($idSala <= 0 || !in_array($accion, ['suspender', 'reactivar'], true)) {
            $this->json(['ok' => false, 'error' => 'Parámetros inválidos.']);
            return;
        }

        try {
            $db = Database::getConnection();
            $salaModel = new SalaPublica($db);

            if ($accion === 'suspender') {
                $salaModel->suspender($idSala, $motivo);
                $desc = "Sala #{$idSala} suspendida por el administrador. Motivo: {$motivo}";
            } else {
                $salaModel->reactivar($idSala);
                $desc = "Sala #{$idSala} reactivada por el administrador.";
            }

            // Registrar en auditoría
            $adminId = Session::userId() ?: 1;
            $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $stmtAud = $db->prepare(
                "INSERT INTO auditoria (id_usuario, accion, descripcion, ip) VALUES (:admin, 'modificar', :desc, :ip)"
            );
            $stmtAud->execute([
                'admin' => $adminId,
                'desc'  => $desc,
                'ip'    => $ip,
            ]);

            $this->json([
                'ok' => true,
                'mensaje' => ($accion === 'suspender') 
                    ? "Sala #{$idSala} suspendida correctamente." 
                    : "Sala #{$idSala} reactivada con éxito."
            ]);
        } catch (Exception $e) {
            error_log('Error al moderar sala: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    /**
     * Valoraciones de tutores: listado completo para ocultarlas o volver a mostrarlas.
     */
    public function valoraciones()
    {
        $valoraciones = [];
        $errorValoraciones = false;

        try {
            $valoraciones = (new Valoracion(Database::getConnection()))->listarParaAdmin();
        } catch (PDOException $e) {
            error_log('Error al cargar las valoraciones: ' . $e->getMessage());
            $errorValoraciones = true;
        }

        $ocultas = count(array_filter($valoraciones, function ($v) {
            return (int) $v['visible'] === 0;
        }));

        $this->renderAdmin('admin/valoraciones', [
            'valoraciones' => $valoraciones,
            'totalValoraciones' => count($valoraciones),
            'valoracionesVisibles' => count($valoraciones) - $ocultas,
            'valoracionesOcultas' => $ocultas,
            'errorValoraciones' => $errorValoraciones,
        ]);
    }

    /**
     * Bandeja de consultas del formulario de contacto (las envía cualquiera, con o sin cuenta).
     */
    public function consultas()
    {
        $consultas = [];
        $errorConsultas = false;

        try {
            $consultas = (new Consulta(Database::getConnection()))->listarParaAdmin();
        } catch (PDOException $e) {
            error_log('Error al cargar las consultas: ' . $e->getMessage());
            $errorConsultas = true;
        }

        $sinLeer = count(array_filter($consultas, function ($c) {
            return (int) $c['leida'] === 0;
        }));

        $this->renderAdmin('admin/consultas', [
            'consultas' => $consultas,
            'totalConsultas' => count($consultas),
            'consultasSinLeer' => $sinLeer,
            'consultasLeidas' => count($consultas) - $sinLeer,
            'errorConsultas' => $errorConsultas,
            'maxListado' => Consulta::MAX_LISTADO,
        ]);
    }

    /**
     * Marca una consulta como leída o no leída, o todas como leídas (JSON).
     * accion: leida | no_leida (con id_consulta) | todas_leidas.
     */
    public function estadoConsulta()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-consultas');
            return;
        }

        $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? trim($_POST['accion']) : '';

        try {
            $consultas = new Consulta(Database::getConnection());

            if ($accion === 'todas_leidas') {
                $cambiadas = $consultas->marcarTodasLeidas();
                $this->json(['ok' => true, 'cambiadas' => $cambiadas, 'sin_leer' => 0]);
                return;
            }

            $id = $this->idConsultaDePost();
            if ($id === false || !in_array($accion, ['leida', 'no_leida'], true)) {
                $this->json(['ok' => false, 'error' => 'Parámetros inválidos.']);
                return;
            }

            if (!$consultas->marcar($id, $accion === 'leida')) {
                $this->json(['ok' => false, 'error' => 'La consulta no existe.']);
                return;
            }

            $this->json(['ok' => true, 'leida' => $accion === 'leida', 'sin_leer' => $consultas->contarSinLeer()]);
        } catch (PDOException $e) {
            error_log('Error al actualizar la consulta: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    /**
     * Elimina una consulta (JSON). Queda constancia en la auditoría.
     */
    public function eliminarConsulta()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-consultas');
            return;
        }

        $id = $this->idConsultaDePost();
        if ($id === false) {
            $this->json(['ok' => false, 'error' => 'Parámetros inválidos.']);
            return;
        }

        try {
            $db = Database::getConnection();
            $consultas = new Consulta($db);

            if (!$consultas->eliminar($id)) {
                $this->json(['ok' => false, 'error' => 'La consulta no existe.']);
                return;
            }

            $this->registrarAuditoria($db, "Consulta de contacto #{$id} eliminada por el administrador.", 'eliminar');
            $this->json(['ok' => true, 'sin_leer' => $consultas->contarSinLeer(), 'mensaje' => 'Consulta eliminada.']);
        } catch (PDOException $e) {
            error_log('Error al eliminar la consulta: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    private function idConsultaDePost()
    {
        return isset($_POST['id_consulta']) && is_string($_POST['id_consulta'])
            ? filter_var($_POST['id_consulta'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
    }
    /**
     * Oculta o vuelve a mostrar una valoración (JSON). Una valoración oculta no se
     * lista ni cuenta en el promedio del tutor.
     */
    public function moderarValoracion()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-valoraciones');
            return;
        }

        $idValoracion = isset($_POST['id_valoracion']) && is_string($_POST['id_valoracion'])
            ? filter_var($_POST['id_valoracion'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            : false;
        $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? trim($_POST['accion']) : '';

        if ($idValoracion === false || !in_array($accion, ['ocultar', 'mostrar'], true)) {
            $this->json(['ok' => false, 'error' => 'Parámetros inválidos.']);
            return;
        }

        $db = Database::getConnection();

        try {
            $db->beginTransaction();

            if (!(new Valoracion($db))->cambiarVisibilidad($idValoracion, $accion === 'mostrar')) {
                $db->rollBack();
                $this->json(['ok' => false, 'error' => 'La valoración no existe.']);
                return;
            }

            $this->registrarAuditoria(
                $db,
                $accion === 'ocultar'
                    ? "Valoración #{$idValoracion} ocultada por el administrador."
                    : "Valoración #{$idValoracion} vuelta a mostrar por el administrador."
            );
            $db->commit();

            $this->json([
                'ok' => true,
                'visible' => $accion === 'mostrar',
                'mensaje' => $accion === 'ocultar'
                    ? 'Valoración ocultada: ya no aparece en el perfil del tutor.'
                    : 'Valoración visible otra vez en el perfil del tutor.',
            ]);
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Error al moderar la valoración: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    /**
     * Finaliza o rechaza un reporte pendiente.
     * Finalizar sanciona: inactiva al usuario reportado (alumno, tutor, dueño de la
     * tutoría o autor del mensaje), suspende la sala si se reportó una sala u
     * oculta la valoración si se reportó una valoración.
     */
    public function resolverReporte()
    {
        if (!$this->isPost()) {
            $this->redirect('index.php?r=admin-reportes');
            return;
        }

        $idReporte = (int) (isset($_POST['id_reporte']) ? $_POST['id_reporte'] : 0);
        $accion = isset($_POST['accion']) && is_string($_POST['accion']) ? trim($_POST['accion']) : '';

        if ($idReporte <= 0 || !in_array($accion, ['finalizar', 'rechazar'], true)) {
            $this->json(['ok' => false, 'error' => 'Parámetros inválidos.']);
            return;
        }

        $db = Database::getConnection();

        try {
            $reporteModel = new Reporte($db);
            $reporte = $reporteModel->obtenerPorId($idReporte);

            if (!$reporte) {
                $this->json(['ok' => false, 'error' => 'Reporte no encontrado.']);
                return;
            }

            if ($reporte['estado'] !== 'pendiente') {
                $this->json(['ok' => false, 'error' => 'Este reporte ya fue resuelto.']);
                return;
            }

            $nuevoEstado = $accion === 'finalizar' ? 'finalizado' : 'rechazado';
            $adminId = Session::userId();
            $detalle = "Reporte #{$idReporte} marcado como '{$nuevoEstado}'";

            $db->beginTransaction();
            $reporteModel->cambiarEstado($idReporte, $nuevoEstado, $adminId);

            if ($accion === 'finalizar') {
                if ($reporte['tipo_entidad'] === 'sala') {
                    (new SalaPublica($db))->suspender($reporte['id_referencia'], "Suspendida por resolución de reporte #{$idReporte}");
                    $detalle .= " y se suspendió la sala de Discord #{$reporte['id_referencia']}";
                } elseif ($reporte['tipo_entidad'] === 'valoracion') {
                    // La medida es ocultar la reseña; a su autor no se lo inactiva
                    (new Valoracion($db))->cambiarVisibilidad((int) $reporte['id_referencia'], false);
                    $detalle .= " y se ocultó la valoración #{$reporte['id_referencia']}";
                } elseif ($reporte['id_usuario_reportado'] !== null) {
                    $usuario = (new User($db))->cambiarEstado((int) $reporte['id_usuario_reportado'], 'inactivo');
                    $detalle .= $usuario !== false
                        ? " y se inactivó al usuario {$usuario['nombre_usuario']} (#{$reporte['id_usuario_reportado']})"
                        : ' (el usuario reportado no se puede sancionar)';
                }
            }

            $this->registrarAuditoria($db, $detalle);
            $db->commit();

            $this->json([
                'ok' => true,
                'nuevoEstado' => $nuevoEstado,
                'mensaje' => $accion === 'finalizar'
                    ? ($reporte['tipo_entidad'] === 'valoracion'
                        ? 'Reporte finalizado: la valoración quedó oculta.'
                        : 'Reporte finalizado y sanción aplicada con éxito.')
                    : 'Reporte rechazado y desestimado correctamente.',
            ]);
        } catch (PDOException $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            error_log('Error al resolver reporte: ' . $e->getMessage());
            $this->json(['ok' => false, 'error' => 'Error en la base de datos.']);
        }
    }

    /**
     * Deja constancia de una acción del administrador en la auditoría.
     */
    private function registrarAuditoria(PDO $db, $descripcion, $accion = 'modificar')
    {
        $db->prepare(
            'INSERT INTO auditoria (id_usuario, accion, descripcion, ip) VALUES (:admin, :accion, :descripcion, :ip)'
        )->execute([
            'admin' => Session::userId(),
            'accion' => in_array($accion, ['crear', 'modificar', 'eliminar'], true) ? $accion : 'modificar',
            'descripcion' => mb_substr($descripcion, 0, 255, 'UTF-8'),
            'ip' => isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1',
        ]);
    }

    /**
     * Agrega a la vista los datos del administrador logueado y los contadores del
     * menú lateral (partials/sidebar-admin.php). Se calculan acá, una sola vez y
     * de la misma forma para todas las vistas, así no cambian al navegar.
     */
    private function renderAdmin($view, array $data)
    {
        $data['adminNombre'] = isset($_SESSION['nombre_usuario']) ? $_SESSION['nombre_usuario'] : 'Administrador';
        $data['adminEmail'] = isset($_SESSION['correo_usuario']) ? $_SESSION['correo_usuario'] : '';
        $data['adminRol'] = 'Superadmin';

        $data['menuAdmin'] = ['usuarios' => 0, 'materias' => 0, 'salas' => 0, 'reportes' => 0, 'consultas' => 0];
        try {
            $db = Database::getConnection();
            $data['menuAdmin'] = (new MetricasAdmin($db))->contadoresMenu() + ['consultas' => 0];

            // Aparte: si la migración de consultas todavía no se aplicó, el resto del menú sigue funcionando
            try {
                $data['menuAdmin']['consultas'] = (new Consulta($db))->contarSinLeer();
            } catch (PDOException $e) {
                error_log('No se pudo contar las consultas sin leer: ' . $e->getMessage());
            }
        } catch (PDOException $e) {
            error_log('Error al cargar los contadores del menú de administración: ' . $e->getMessage());
        }

        $this->render($view, $data);
    }

    // ------------------------------------------------------------------
    // Dashboard: métricas reales (cards y gráficos de torta)
    // ------------------------------------------------------------------
    private function datosDashboard()
    {
        $metricas = [
            'alumnos'  => ['total' => 0, 'activos' => 0, 'inactivos' => 0, 'tutores' => 0, 'solo_alumnos' => 0],
            'tutores'  => ['activos' => 0, 'inactivos' => 0, 'total' => 0],
            'salas'    => ['activas' => 0, 'suspendidas' => 0, 'total' => 0],
            'materias' => ['total' => 0, 'carreras' => 0, 'codigos_carreras' => [], 'por_carrera' => []],
        ];
        $totalReportes = 0;
        $errorMetricas = false;

        try {
            $db = Database::getConnection();
            $metricas = (new MetricasAdmin($db))->resumen();
            $totalReportes = (int) (new Reporte($db))->metricas()['pendientes'];
        } catch (PDOException $e) {
            error_log('Error al cargar las métricas del panel: ' . $e->getMessage());
            $errorMetricas = true;
        }

        return compact('metricas', 'totalReportes', 'errorMetricas');
    }

    // ------------------------------------------------------------------
    // Gestión de materias y carreras: catálogo real (tablas `materia` y `carreras`)
    // ------------------------------------------------------------------
    private function datosMaterias()
    {
        $carreras = [];
        $materias = [];
        $errorMaterias = false;

        try {
            $db = Database::getConnection();
            $modelo = new Materia($db);

            foreach ($modelo->listarCarrerasParaAdmin() as $fila) {
                $carreras[] = [
                    'id_carrera' => (int) $fila['id_carrera'],
                    'codigo'     => $fila['codigo_carrera'],
                    'nombre'     => $fila['nombre_carrera'],
                    'activa'     => (int) $fila['activa'] === 1,
                    'materias'   => (int) $fila['materias'],
                ];
            }

            foreach ($modelo->listarParaAdmin() as $fila) {
                $materias[] = [
                    'id_materia'  => (int) $fila['id_materia'],
                    'nombre'      => $fila['nombre'],
                    'anio'        => $fila['anio_carrera'] === null ? null : (int) $fila['anio_carrera'],
                    'descripcion' => (string) $fila['descripcion'],
                    'id_carrera'  => (int) $fila['id_carrera'],
                    'carrera'     => $fila['codigo_carrera'],
                    'carrera_nombre' => $fila['nombre_carrera'],
                    'tutorias'    => (int) $fila['tutorias'],
                ];
            }
        } catch (PDOException $e) {
            error_log('Error al cargar materias y carreras: ' . $e->getMessage());
            $errorMaterias = true;
        }

        $cantTotal = count($materias);
        $cantCarreras = count($carreras);

        return compact('carreras', 'materias', 'cantTotal', 'cantCarreras', 'errorMaterias');
    }
}
