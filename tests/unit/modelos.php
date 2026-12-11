<?php

grupo('Modelos y reglas de negocio (base temporal)');

prueba('el esquema de una base nueva trae las tablas y materias de ejemplo', function () {
    foreach (['usuarios', 'oferta_tutoria', 'solicitud_tutoria', 'mensaje_tutoria', 'valoracion_tutor', 'notificacion', 'reportes', 'intento_login', 'enlace_usuario', 'migracion', 'salas_publicas'] as $tabla) {
        esperar(Datos::contar('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :t', ['t' => $tabla]) === 1, "Falta la tabla $tabla");
    }
    esperar(Datos::materia() > 0, 'No hay materias');
});

prueba('un tutor solo puede responder solicitudes de sus propias ofertas y en el orden correcto', function () {
    $e = Datos::tutoria('pendiente');
    $otro = Datos::usuario();
    $m = new SolicitudTutoria(Database::getConnection());

    esperar(!$m->responderComoTutor($e['solicitud'], $otro['id'], 'aceptar'), 'Otro usuario pudo aceptar la solicitud');
    esperar(!$m->responderComoTutor($e['solicitud'], $e['tutor']['id'], 'finalizar'), 'Se finalizó una solicitud que aún no fue aceptada');
    esperar($m->responderComoTutor($e['solicitud'], $e['tutor']['id'], 'aceptar'), 'El tutor no pudo aceptar');
    esperar(!$m->responderComoTutor($e['solicitud'], $e['tutor']['id'], 'rechazar'), 'Se rechazó una solicitud ya aceptada');
    esperar($m->responderComoTutor($e['solicitud'], $e['tutor']['id'], 'finalizar'), 'El tutor no pudo finalizar');
    esperarIgual('finalizada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Estado final incorrecto');
});

prueba('el alumno solo puede cancelar su solicitud mientras está pendiente', function () {
    $m = new SolicitudTutoria(Database::getConnection());

    $aceptada = Datos::tutoria('aceptada');
    esperar(!$m->cancelarComoAlumno($aceptada['solicitud'], $aceptada['alumno']['id']), 'El alumno canceló una tutoría aceptada');
    esperarIgual('aceptada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$aceptada['solicitud']]), 'La tutoría aceptada cambió de estado');

    $pendiente = Datos::tutoria('pendiente');
    esperar(!$m->cancelarComoAlumno($pendiente['solicitud'], Datos::usuario()['id']), 'Otro alumno canceló una solicitud ajena');
    esperar($m->cancelarComoAlumno($pendiente['solicitud'], $pendiente['alumno']['id']), 'El alumno no pudo retirar su solicitud pendiente');
    esperar(!$m->cancelarComoAlumno($pendiente['solicitud'], $pendiente['alumno']['id']), 'Se canceló dos veces');
});

prueba('una valoración solo se registra para una tutoría finalizada, del alumno, y una sola vez', function () {
    $v = new Valoracion(Database::getConnection());

    $aceptada = Datos::tutoria('aceptada');
    esperar(!$v->crear($aceptada['solicitud'], $aceptada['alumno']['id'], 5, null), 'Valoró una tutoría que no terminó');

    $fin = Datos::tutoria('finalizada');
    esperar(!$v->crear($fin['solicitud'], Datos::usuario()['id'], 5, null), 'Valoró otro alumno');
    esperar(!$v->crear($fin['solicitud'], $fin['tutor']['id'], 5, null), 'El tutor se valoró a sí mismo');
    esperar($v->crear($fin['solicitud'], $fin['alumno']['id'], 4, 'Muy buena'), 'No se guardó una valoración válida');
    esperar(!$v->crear($fin['solicitud'], $fin['alumno']['id'], 1, 'Otra'), 'Se valoró dos veces');
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM valoracion_tutor WHERE id_solicitud = ?', [$fin['solicitud']]), 'Quedó más de una valoración');
});

prueba('el resumen de un tutor promedia solo las valoraciones visibles', function () {
    $tutor = Datos::usuario('Tutor Promedio');
    $oferta = Datos::oferta($tutor['id']);
    $v = new Valoracion(Database::getConnection());
    $ids = [];
    foreach ([5, 3, 1] as $puntaje) {
        $alumno = Datos::usuario();
        $s = Datos::solicitud($oferta, $alumno['id'], 'finalizada');
        $v->crear($s, $alumno['id'], $puntaje, null);
        $ids[] = (int) Datos::valor('SELECT id_valoracion FROM valoracion_tutor WHERE id_solicitud = ?', [$s]);
    }

    $resumen = $v->resumenDeTutor($tutor['id']);
    esperarIgual(3, (int) $resumen['total'], 'Cantidad de valoraciones');
    esperarIgual(3.0, (float) $resumen['promedio'], 'Promedio con las tres');

    $v->cambiarVisibilidad($ids[2], false);   // se oculta la de 1 estrella
    $resumen = $v->resumenDeTutor($tutor['id']);
    esperarIgual(2, (int) $resumen['total'], 'La oculta sigue contando');
    esperarIgual(4.0, (float) $resumen['promedio'], 'El promedio no excluyó la oculta');
});

prueba('los avisos se guardan por usuario, ignoran tipos desconocidos y recortan el mensaje', function () {
    $a = Datos::usuario();
    $b = Datos::usuario();
    $n = new Notificacion(Database::getConnection());

    esperar($n->crear($a['id'], 'solicitud_nueva', str_repeat('x', 400), 'index.php?r=dashboard'), 'No guardó el aviso');
    esperar(!$n->crear($a['id'], 'tipo_inventado', 'hola', 'index.php'), 'Aceptó un tipo desconocido');
    esperarIgual(1, count($n->listar($a['id'])), 'Cantidad de avisos de A');
    esperarIgual(0, count($n->listar($b['id'])), 'B ve avisos de A');
    esperar(mb_strlen($n->listar($a['id'])[0]['mensaje'], 'UTF-8') <= 255, 'No recortó el mensaje');
    esperarIgual(1, $n->contarNoLeidas($a['id']), 'No leídas');

    $n->marcarLeidas($b['id']);
    esperarIgual(1, $n->contarNoLeidas($a['id']), 'Marcar leídas de B afectó a A');
    $n->marcarLeidas($a['id']);
    esperarIgual(0, $n->contarNoLeidas($a['id']), 'No marcó como leída');
    esperarIgual(1, count($n->listar($a['id'])), 'El aviso leído desapareció (debe quedar hasta que el usuario lo borre)');
});

prueba('borrar avisos: uno, los leídos o todos, siempre solo los del propio usuario', function () {
    $a = Datos::usuario();
    $b = Datos::usuario();
    $n = new Notificacion(Database::getConnection());
    for ($i = 0; $i < 3; $i++) {
        $n->crear($a['id'], 'solicitud_nueva', "aviso $i", 'index.php?r=dashboard');
    }
    $n->crear($b['id'], 'solicitud_nueva', 'de B', 'index.php?r=dashboard');

    $ids = array_column($n->listar($a['id']), 'id_notificacion');
    $n->borrar($b['id'], (int) $ids[0]);
    esperarIgual(3, count($n->listar($a['id'])), 'B borró un aviso de A');

    $n->marcarLeidas($a['id'], (int) $ids[0]);
    $n->borrar($a['id'], null, true);
    esperarIgual(2, count($n->listar($a['id'])), 'Borrar leídos debía quitar solo uno');

    $n->borrar($a['id']);
    esperarIgual(0, count($n->listar($a['id'])), 'Borrar todos no vació la lista');
    esperarIgual(1, count($n->listar($b['id'])), 'Borrar todos de A tocó a B');
});

prueba('los reportes validan tipo, motivo, descripción, autorreporte y duplicados', function () {
    $r = new Reporte(Database::getConnection());
    $e = Datos::tutoria('aceptada');
    $alumno = $e['alumno']['id'];

    esperar(!$r->crear($alumno, 'inventado', 1, 'Otro motivo', 'x')['ok'], 'Aceptó un tipo inválido');
    esperar(!$r->crear($alumno, 'tutor', $e['tutor']['id'], 'Motivo que no existe', 'x')['ok'], 'Aceptó un motivo fuera de la lista');
    esperar(!$r->crear($alumno, 'tutor', $e['tutor']['id'], 'Otro motivo', '   ')['ok'], 'Aceptó una descripción vacía');
    esperar(!$r->crear($alumno, 'tutor', $alumno, 'Otro motivo', 'yo mismo')['ok'], 'Se reportó a sí mismo');
    esperar(!$r->crear($alumno, 'tutor', 999999, 'Otro motivo', 'no existe')['ok'], 'Reportó algo inexistente');

    $ok = $r->crear($alumno, 'tutor', $e['tutor']['id'], 'La tutoría no me resultó útil', 'No me sirvió');
    esperar($ok['ok'], 'No registró un reporte válido: ' . json_encode($ok));
    esperar(!$r->crear($alumno, 'tutor', $e['tutor']['id'], 'Otro motivo', 'otra vez')['ok'], 'Aceptó un duplicado pendiente');
});

prueba('un reporte jamás genera avisos (la moderación es aparte)', function () {
    $antes = Datos::contar('SELECT COUNT(*) FROM notificacion');
    $r = new Reporte(Database::getConnection());
    $e = Datos::tutoria('aceptada');
    $r->crear($e['alumno']['id'], 'tutor', $e['tutor']['id'], 'Otro motivo', 'prueba');
    esperarIgual($antes, Datos::contar('SELECT COUNT(*) FROM notificacion'), 'Se creó un aviso por un reporte');
});

prueba('el límite de intentos de login bloquea por cuenta+IP y se limpia al acertar', function () {
    $l = new IntentoLogin(Database::getConnection());
    Datos::limpiarIntentosLogin();
    $correo = 'limite@alumnos.frh.utn.edu.ar';
    for ($i = 0; $i < IntentoLogin::MAX_POR_CUENTA_Y_IP - 1; $i++) {
        $l->registrarFallo($correo, '10.0.0.1');
    }
    esperar(!$l->bloqueado($correo, '10.0.0.1'), 'Bloqueó antes de llegar al máximo');
    $l->registrarFallo($correo, '10.0.0.1');
    esperar($l->bloqueado($correo, '10.0.0.1'), 'No bloqueó al llegar al máximo');
    esperar($l->bloqueado(strtoupper($correo), '10.0.0.1'), 'Se evita el bloqueo cambiando mayúsculas');
    esperar(!$l->bloqueado('otra@alumnos.frh.utn.edu.ar', '10.0.0.2'), 'Bloqueó a una cuenta y una IP distintas');
    $l->limpiar($correo, '10.0.0.1');
    esperar(!$l->bloqueado($correo, '10.0.0.1'), 'limpiar() no levantó el bloqueo');
    Datos::limpiarIntentosLogin();
});

prueba('las consultas de contacto se guardan sin leer y se pueden marcar, contar y eliminar', function () {
    $m = new Consulta(Database::getConnection());
    $antes = $m->contarSinLeer();
    $m->create('Ana', 'ana@example.com', 'Otro', 'Hola modelo', 'Mensaje');
    esperarIgual($antes + 1, $m->contarSinLeer(), 'La consulta nueva debía quedar sin leer');

    $id = (int) Datos::valor("SELECT MAX(id_consulta) FROM consultausuarios WHERE asunto = 'Hola modelo'");
    esperarIgual($id, (int) $m->listarParaAdmin()[0]['id_consulta'], 'La más reciente debía estar primera');
    esperar($m->marcar($id, true), 'No marcó como leída');
    esperarIgual($antes, $m->contarSinLeer(), 'El contador no bajó');
    esperar(!$m->marcar(99999999, true), 'Marcó una consulta inexistente');
    esperar($m->marcar($id, false), 'No volvió a no leída');
    esperar($m->eliminar($id), 'No eliminó');
    esperar(!$m->eliminar($id), 'Eliminó dos veces');
});
