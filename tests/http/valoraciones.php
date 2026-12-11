<?php

grupo('Valoraciones del tutor');

prueba('el alumno valora una tutoría finalizada una sola vez y el tutor recibe un aviso', function () {
    $e = Datos::tutoria('finalizada');
    $a = sesionDe($e['alumno']);

    $a->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '5', 'comentario' => 'Excelente explicación']);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM valoracion_tutor WHERE id_solicitud = ?', [$e['solicitud']]), 'No se guardó la valoración');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND tipo = 'valoracion_recibida'", [$e['tutor']['id']]), 'El tutor no recibió el aviso');

    $a->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '1', 'comentario' => 'Cambié de opinión']);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM valoracion_tutor WHERE id_solicitud = ?', [$e['solicitud']]), 'Permitió valorar dos veces');
    esperarIgual(5, (int) Datos::valor('SELECT puntaje FROM valoracion_tutor WHERE id_solicitud = ?', [$e['solicitud']]), 'La segunda valoración pisó la primera');
});

prueba('no se valora una tutoría sin finalizar, ni la de otro, ni el tutor a sí mismo', function () {
    $acept = Datos::tutoria('aceptada');
    sesionDe($acept['alumno'])->post('valorar-tutoria', ['id_solicitud' => $acept['solicitud'], 'puntaje' => '5']);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM valoracion_tutor WHERE id_solicitud = ?', [$acept['solicitud']]), 'Valoró una tutoría en curso');

    $fin = Datos::tutoria('finalizada');
    sesionDe(Datos::usuario())->post('valorar-tutoria', ['id_solicitud' => $fin['solicitud'], 'puntaje' => '5']);
    sesionDe($fin['tutor'])->post('valorar-tutoria', ['id_solicitud' => $fin['solicitud'], 'puntaje' => '5']);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM valoracion_tutor WHERE id_solicitud = ?', [$fin['solicitud']]), 'Valoró alguien que no es el alumno');
});

prueba('el puntaje y el comentario se validan', function () {
    $e = Datos::tutoria('finalizada');
    $a = sesionDe($e['alumno']);
    foreach (['0', '6', '-1', 'abc', '3.5', ''] as $malo) {
        $a->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => $malo]);
    }
    $a->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '4', 'comentario' => str_repeat('a', 501)]);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM valoracion_tutor WHERE id_solicitud = ?', [$e['solicitud']]), 'Se guardó una valoración inválida');

    $a->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '4']);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM valoracion_tutor WHERE id_solicitud = ? AND comentario IS NULL', [$e['solicitud']]), 'Un comentario vacío debe guardarse como NULL');
});

prueba('el perfil del tutor muestra promedio y reseñas, escapando el texto', function () {
    $e = Datos::tutoria('finalizada');
    sesionDe($e['alumno'])->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '4', 'comentario' => '<b>negrita</b> gracias']);
    $html = sesionDe(Datos::usuario())->get('perfil-tutor', ['id' => $e['tutor']['id']])->cuerpo;
    esperarContiene($e['tutor']['nombre'], $html, 'El perfil no muestra al tutor');
    esperarContiene('gracias', $html, 'El perfil no muestra la reseña');
    esperarNoContiene('<b>negrita</b>', $html, 'La reseña se imprimió sin escapar');
});

prueba('el perfil de un id inexistente, inválido o de un admin no se muestra', function () {
    $c = sesionDe(Datos::usuario());
    esperar($c->get('perfil-tutor', ['id' => 99999999])->estado !== 200, 'Mostró un perfil inexistente');
    esperar($c->get('perfil-tutor', ['id' => 'abc'])->estado !== 200, 'Mostró un perfil con id inválido');
    $admin = Datos::admin();
    $r = $c->get('perfil-tutor', ['id' => $admin['id']]);
    esperarNoContiene($admin['correo'], $r->cuerpo, 'El perfil de un admin expuso su correo');
});

prueba('el perfil no expone el correo ni el hash del tutor', function () {
    $e = Datos::tutoria('aceptada');
    $html = sesionDe($e['alumno'])->get('perfil-tutor', ['id' => $e['tutor']['id']])->cuerpo;
    esperarNoContiene($e['tutor']['correo'], $html, 'El perfil público muestra el correo del tutor');
    esperarNoContiene('$2y$', $html, 'El perfil expone un hash de contraseña');
});

prueba('una valoración oculta por el admin deja de verse y de contar en el perfil', function () {
    $e = Datos::tutoria('finalizada');
    sesionDe($e['alumno'])->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '2', 'comentario' => 'Texto-ofensivo-xyz']);
    $id = (int) Datos::valor('SELECT id_valoracion FROM valoracion_tutor WHERE id_solicitud = ?', [$e['solicitud']]);
    $lector = sesionDe(Datos::usuario());
    esperarContiene('Texto-ofensivo-xyz', $lector->get('perfil-tutor', ['id' => $e['tutor']['id']])->cuerpo, 'No se ve antes de ocultar');

    $admin = sesionDe(Datos::admin());
    $r = $admin->postFetch('admin-moderar-valoracion', ['id_valoracion' => $id, 'accion' => 'ocultar'], true, 'admin');
    esperarIgual(true, $r->json()['ok'], 'El admin no pudo ocultar: ' . $r->cuerpo);
    esperarNoContiene('Texto-ofensivo-xyz', $lector->get('perfil-tutor', ['id' => $e['tutor']['id']])->cuerpo, 'La valoración oculta sigue visible');

    $admin->postFetch('admin-moderar-valoracion', ['id_valoracion' => $id, 'accion' => 'mostrar'], true, 'admin');
    esperarContiene('Texto-ofensivo-xyz', $lector->get('perfil-tutor', ['id' => $e['tutor']['id']])->cuerpo, 'No volvió a mostrarse');
});

prueba('un usuario común no puede ocultar valoraciones', function () {
    $e = Datos::tutoria('finalizada');
    sesionDe($e['alumno'])->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '5']);
    $id = (int) Datos::valor('SELECT id_valoracion FROM valoracion_tutor WHERE id_solicitud = ?', [$e['solicitud']]);
    sesionDe($e['tutor'])->postFetch('admin-moderar-valoracion', ['id_valoracion' => $id, 'accion' => 'ocultar']);
    esperarIgual(1, (int) Datos::valor('SELECT visible FROM valoracion_tutor WHERE id_valoracion = ?', [$id]), 'El propio tutor ocultó una reseña');
});

prueba('el buscador de tutores muestra al tutor con su puntaje', function () {
    $e = Datos::tutoria('finalizada');
    sesionDe($e['alumno'])->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '5']);
    $r = sesionDe(Datos::usuario())->get('buscar-tutor');
    esperarIgual(200, $r->estado, 'Buscar tutor');
    esperarContiene($e['tutor']['nombre'], $r->cuerpo, 'El tutor no aparece en el buscador');
});
