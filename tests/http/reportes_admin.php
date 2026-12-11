<?php

grupo('Reportes y moderación');

function reportar($cliente, array $datos)
{
    return $cliente->postFetch('crear-reporte', $datos)->json();
}

prueba('el alumno reporta al tutor con el motivo "La tutoría no me resultó útil" y queda pendiente', function () {
    $e = Datos::tutoria('aceptada');
    $j = reportar(sesionDe($e['alumno']), ['tipo_entidad' => 'tutor', 'id_referencia' => $e['tutor']['id'], 'motivo' => 'La tutoría no me resultó útil', 'descripcion' => 'No fue lo que esperaba']);
    esperarIgual(true, $j['ok'], 'No se registró: ' . json_encode($j));
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM reportes WHERE id_denunciante = ? AND id_usuario_reportado = ? AND estado = 'pendiente'", [$e['alumno']['id'], $e['tutor']['id']]), 'Reporte no guardado como pendiente');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM auditoria WHERE id_usuario = ? AND descripcion LIKE 'Reporte #%'", [$e['alumno']['id']]), 'Falta la constancia en la auditoría');
});

prueba('reportar nunca genera avisos para el tutor ni para el alumno (solo moderación)', function () {
    $e = Datos::tutoria('aceptada');
    $antes = Datos::contar('SELECT COUNT(*) FROM notificacion');
    reportar(sesionDe($e['alumno']), ['tipo_entidad' => 'tutor', 'id_referencia' => $e['tutor']['id'], 'motivo' => 'Otro motivo', 'descripcion' => 'Prueba de avisos']);
    esperarIgual($antes, Datos::contar('SELECT COUNT(*) FROM notificacion'), 'Un reporte creó avisos');
    esperarIgual(0, count(sesionDe($e['tutor'])->get('notificaciones')->json()['items']), 'El tutor ve algo en su campana tras ser reportado');
});

prueba('el reporte rechaza motivos fuera de lista, duplicados, autorreportes y datos inválidos', function () {
    $e = Datos::tutoria('aceptada');
    $c = sesionDe($e['alumno']);
    $base = ['tipo_entidad' => 'tutor', 'id_referencia' => $e['tutor']['id'], 'motivo' => 'Otro motivo', 'descripcion' => 'x'];

    esperarIgual(false, reportar($c, array_merge($base, ['motivo' => 'Inventado']))['ok'], 'Aceptó un motivo inventado');
    esperarIgual(false, reportar($c, array_merge($base, ['tipo_entidad' => 'cualquiera']))['ok'], 'Aceptó un tipo inventado');
    esperarIgual(false, reportar($c, array_merge($base, ['descripcion' => '']))['ok'], 'Aceptó descripción vacía');
    esperarIgual(false, reportar($c, array_merge($base, ['id_referencia' => $e['alumno']['id']]))['ok'], 'Se reportó a sí mismo');
    esperarIgual(true, reportar($c, $base)['ok'], 'No aceptó un reporte válido');
    esperarIgual(false, reportar($c, $base)['ok'], 'Aceptó un duplicado pendiente');
});

prueba('se puede reportar una valoración y el admin al finalizar la oculta (sin inactivar a su autor)', function () {
    $e = Datos::tutoria('finalizada');
    sesionDe($e['alumno'])->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '1', 'comentario' => 'Insulto']);
    $idVal = (int) Datos::valor('SELECT id_valoracion FROM valoracion_tutor WHERE id_solicitud = ?', [$e['solicitud']]);

    $j = reportar(sesionDe($e['tutor']), ['tipo_entidad' => 'valoracion', 'id_referencia' => $idVal, 'motivo' => 'Lenguaje ofensivo o acoso', 'descripcion' => 'Me insultó']);
    esperarIgual(true, $j['ok'], 'No se pudo reportar la valoración: ' . json_encode($j));
    $idRep = (int) Datos::valor('SELECT id_reporte FROM reportes WHERE tipo_entidad = ? AND id_referencia = ?', ['valoracion', $idVal]);

    $admin = sesionDe(Datos::admin());
    $r = $admin->postFetch('admin-resolver-reporte', ['id_reporte' => $idRep, 'accion' => 'finalizar'], true, 'admin');
    esperarIgual(true, $r->json()['ok'], 'El admin no pudo finalizar: ' . $r->cuerpo);
    esperarIgual(0, (int) Datos::valor('SELECT visible FROM valoracion_tutor WHERE id_valoracion = ?', [$idVal]), 'La valoración reportada no se ocultó');
    esperarIgual('activo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$e['alumno']['id']]), 'Se inactivó al autor de la reseña');
    esperarIgual('finalizado', Datos::valor('SELECT estado FROM reportes WHERE id_reporte = ?', [$idRep]), 'El reporte no quedó finalizado');
});

prueba('un reporte resuelto no se puede resolver de nuevo; rechazar no sanciona a nadie', function () {
    $e = Datos::tutoria('aceptada');
    reportar(sesionDe($e['alumno']), ['tipo_entidad' => 'tutor', 'id_referencia' => $e['tutor']['id'], 'motivo' => 'Otro motivo', 'descripcion' => 'x']);
    $id = (int) Datos::valor('SELECT id_reporte FROM reportes WHERE id_denunciante = ?', [$e['alumno']['id']]);
    $admin = sesionDe(Datos::admin());

    $r = $admin->postFetch('admin-resolver-reporte', ['id_reporte' => $id, 'accion' => 'rechazar'], true, 'admin');
    esperarIgual(true, $r->json()['ok'], 'No se pudo rechazar');
    esperarIgual('activo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$e['tutor']['id']]), 'Rechazar un reporte sancionó al tutor');
    $r = $admin->postFetch('admin-resolver-reporte', ['id_reporte' => $id, 'accion' => 'finalizar'], true, 'admin');
    esperarIgual(false, $r->json()['ok'], 'Se resolvió dos veces');
    esperarIgual('activo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$e['tutor']['id']]), 'Se sancionó con un reporte ya rechazado');
});

prueba('finalizar un reporte contra un tutor lo suspende y deja de poder iniciar sesión', function () {
    $e = Datos::tutoria('aceptada');
    reportar(sesionDe($e['alumno']), ['tipo_entidad' => 'tutor', 'id_referencia' => $e['tutor']['id'], 'motivo' => 'Trato irrespetuoso o conducta inapropiada', 'descripcion' => 'x']);
    $id = (int) Datos::valor('SELECT id_reporte FROM reportes WHERE id_denunciante = ?', [$e['alumno']['id']]);
    sesionDe(Datos::admin())->postFetch('admin-resolver-reporte', ['id_reporte' => $id, 'accion' => 'finalizar'], true, 'admin');

    esperarIgual('inactivo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$e['tutor']['id']]), 'El tutor no fue suspendido');
    Datos::limpiarIntentosLogin();
    $c = clienteAnonimo();
    $c->iniciarSesion($e['tutor']['correo'], Datos::CLAVE);
    esperarIgual(303, $c->get('dashboard-tutor')->estado, 'El tutor suspendido pudo iniciar sesión');
});

prueba('parámetros inválidos en la resolución de reportes se rechazan', function () {
    $admin = sesionDe(Datos::admin());
    esperarIgual(false, $admin->postFetch('admin-resolver-reporte', ['id_reporte' => 'x', 'accion' => 'finalizar'], true, 'admin')->json()['ok'], 'Aceptó un id inválido');
    esperarIgual(false, $admin->postFetch('admin-resolver-reporte', ['id_reporte' => 1, 'accion' => 'borrar'], true, 'admin')->json()['ok'], 'Aceptó una acción inválida');
    esperarIgual(false, $admin->postFetch('admin-resolver-reporte', ['id_reporte' => 99999999, 'accion' => 'finalizar'], true, 'admin')->json()['ok'], 'Resolvió un reporte inexistente');
});

prueba('el admin suspende y reactiva usuarios, pero no a otros admins ni a sí mismo', function () {
    $victima = Datos::usuario();
    $admin = sesionDe($adminU = Datos::admin());
    $otroAdmin = Datos::admin();

    esperarIgual(true, $admin->postFetch('admin-moderar-usuario', ['id_usuario' => $victima['id'], 'accion' => 'suspender', 'motivo' => 'prueba'], true, 'admin')->json()['ok'], 'No suspendió');
    esperarIgual('inactivo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$victima['id']]), 'El estado no cambió');
    esperarIgual(true, $admin->postFetch('admin-moderar-usuario', ['id_usuario' => $victima['id'], 'accion' => 'reactivar'], true, 'admin')->json()['ok'], 'No reactivó');
    esperarIgual('activo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$victima['id']]), 'No volvió a activo');

    esperarIgual(false, $admin->postFetch('admin-moderar-usuario', ['id_usuario' => $otroAdmin['id'], 'accion' => 'suspender'], true, 'admin')->json()['ok'], 'Suspendió a otro admin');
    esperarIgual(false, $admin->postFetch('admin-moderar-usuario', ['id_usuario' => $adminU['id'], 'accion' => 'suspender'], true, 'admin')->json()['ok'], 'El admin se suspendió a sí mismo');
    esperarIgual('activo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$otroAdmin['id']]), 'Un admin quedó suspendido');
    esperar(Datos::contar("SELECT COUNT(*) FROM auditoria WHERE descripcion LIKE ?", ['%' . $victima['nombre'] . '%']) >= 2, 'Faltan las constancias de auditoría');
});

prueba('las pantallas del panel de administración cargan', function () {
    $admin = sesionDe(Datos::admin());
    foreach (['admin', 'admin-usuarios', 'admin-materias', 'admin-salas', 'admin-reportes', 'admin-valoraciones'] as $ruta) {
        esperarIgual(200, $admin->get($ruta)->estado, "No carga $ruta");
    }
});

prueba('el admin crea una materia y valida los datos', function () {
    $admin = sesionDe(Datos::admin());
    $carrera = (int) Datos::valor('SELECT id_carrera FROM carreras WHERE activa = 1 LIMIT 1');
    $nombre = 'Materia de prueba ' . bin2hex(random_bytes(3));
    $j = $admin->postFetch('admin-materia-guardar', ['id_materia' => '', 'id_carrera' => $carrera, 'nombre' => $nombre, 'anio_carrera' => 2], true, 'admin')->json();
    esperarIgual(true, $j['ok'], 'No creó la materia: ' . json_encode($j));
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM materia WHERE nombre = ?', [$nombre]), 'La materia no quedó guardada');
    $j = $admin->postFetch('admin-materia-guardar', ['id_materia' => '', 'id_carrera' => $carrera, 'nombre' => '', 'anio_carrera' => 2], true, 'admin')->json();
    esperarIgual(false, $j['ok'], 'Aceptó una materia sin nombre');
    $j = $admin->postFetch('admin-materia-guardar', ['id_materia' => '', 'id_carrera' => $carrera, 'nombre' => $nombre, 'anio_carrera' => 2], true, 'admin')->json();
    esperarIgual(false, $j['ok'], 'Aceptó una materia duplicada');
});

prueba('el admin suspende una sala pública y deja de listarse para la comunidad', function () {
    $dueno = Datos::usuario();
    $c = sesionDe($dueno);
    $c->post('guardar-sala', ['titulo' => 'Sala moderable xyz', 'enlace_discord' => 'https://discord.gg/abcdef' . random_int(100, 999), 'descripcion' => 'Prueba']);
    $idSala = (int) Datos::valor('SELECT id_sala FROM salas_publicas WHERE id_creador = ?', [$dueno['id']]);
    esperar($idSala > 0, 'No se creó la sala');

    $otro = sesionDe(Datos::usuario());
    esperarContiene('Sala moderable xyz', $otro->get('salas-publicas')->cuerpo, 'La sala no aparece para la comunidad');

    $r = sesionDe(Datos::admin())->postFetch('admin-moderar-sala', ['id_sala' => $idSala, 'accion' => 'suspender', 'motivo' => 'prueba'], true, 'admin');
    esperarIgual(true, $r->json()['ok'], 'No suspendió la sala');
    esperarNoContiene('Sala moderable xyz', $otro->get('salas-publicas')->cuerpo, 'La sala suspendida sigue visible para otros');
});
