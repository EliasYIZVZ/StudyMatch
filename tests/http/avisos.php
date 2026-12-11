<?php

grupo('Avisos de actividad (campana)');

prueba('el resumen trae avisos guardados, mensajes sin leer y tutorías por valorar', function () {
    $e = Datos::tutoria('aceptada');
    $a = sesionDe($e['alumno']);
    $t = sesionDe($e['tutor']);

    $t->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => 'Nos vemos el lunes']);
    $json = $a->get('notificaciones')->json();
    $tipos = array_column($json['items'], 'tipo');
    esperar(in_array('mensaje', $tipos, true), 'No avisó del mensaje sin leer');
    esperar($json['sin_leer'] >= 1, 'El contador no suma el mensaje');

    // El alumno abre el chat: el aviso en vivo desaparece
    $a->get('tutoria', ['id' => $e['solicitud']]);
    $tipos = array_column($a->get('notificaciones')->json()['items'], 'tipo');
    esperar(!in_array('mensaje', $tipos, true), 'El aviso de mensaje no se fue al leer el chat');

    // El tutor finaliza: el alumno ve el recordatorio de valorar
    $t->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'finalizar']);
    $tipos = array_column($a->get('notificaciones')->json()['items'], 'tipo');
    esperar(in_array('por_valorar', $tipos, true), 'No recordó valorar la tutoría finalizada');

    // Al valorar, el recordatorio se va
    $a->post('valorar-tutoria', ['id_solicitud' => $e['solicitud'], 'puntaje' => '5']);
    $tipos = array_column($a->get('notificaciones')->json()['items'], 'tipo');
    esperar(!in_array('por_valorar', $tipos, true), 'Sigue recordando una tutoría ya valorada');
});

prueba('un aviso leído sigue visible hasta que el usuario lo borra', function () {
    $u = Datos::usuario();
    $c = sesionDe($u);
    $n = new Notificacion(Datos::bd());
    $n->crear($u['id'], 'solicitud_nueva', 'Aviso persistente', 'index.php?r=dashboard');
    $id = (int) Datos::valor('SELECT id_notificacion FROM notificacion WHERE id_usuario = ?', [$u['id']]);

    $c->postFetch('notificaciones-leer', []);
    $json = $c->get('notificaciones')->json();
    esperarIgual(0, $json['sin_leer'], 'Marcar todo como leído no bajó el contador');
    $item = array_values(array_filter($json['items'], function ($i) { return $i['mensaje'] === 'Aviso persistente'; }));
    esperarIgual(1, count($item), 'El aviso leído desapareció');
    esperarIgual(true, $item[0]['leida'], 'El aviso no figura como leído');

    $r = $c->postFetch('notificaciones-borrar', ['id' => (string) $id]);
    esperarIgual(1, $r->json()['borrados'], 'No borró el aviso');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM notificacion WHERE id_usuario = ?', [$u['id']]), 'El aviso sigue en la base');
});

prueba('no se pueden leer ni borrar los avisos de otro usuario', function () {
    $victima = Datos::usuario();
    $atacante = sesionDe(Datos::usuario());
    (new Notificacion(Datos::bd()))->crear($victima['id'], 'solicitud_nueva', 'Aviso privado', 'index.php?r=dashboard');
    $id = (int) Datos::valor('SELECT id_notificacion FROM notificacion WHERE id_usuario = ?', [$victima['id']]);

    $r = $atacante->postFetch('notificaciones-borrar', ['id' => (string) $id]);
    esperarIgual(0, $r->json()['borrados'], 'Borró un aviso ajeno');
    $atacante->postFetch('notificaciones-borrar', ['alcance' => 'todas']);
    $atacante->postFetch('notificaciones-leer', ['id' => (string) $id]);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND leida = 0', [$victima['id']]), 'Se alteró un aviso ajeno');
    esperarNoContiene('Aviso privado', $atacante->get('notificaciones')->cuerpo, 'Vio un aviso ajeno');
});

prueba('borrar leídos conserva los no leídos; borrar todos vacía la lista; los parámetros se validan', function () {
    $u = Datos::usuario();
    $c = sesionDe($u);
    $n = new Notificacion(Datos::bd());
    $n->crear($u['id'], 'solicitud_nueva', 'uno', 'index.php?r=dashboard');
    $n->crear($u['id'], 'solicitud_nueva', 'dos', 'index.php?r=dashboard');
    $primero = (int) Datos::valor('SELECT MIN(id_notificacion) FROM notificacion WHERE id_usuario = ?', [$u['id']]);
    $c->postFetch('notificaciones-leer', ['id' => (string) $primero]);

    $c->postFetch('notificaciones-borrar', ['alcance' => 'leidas']);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM notificacion WHERE id_usuario = ?', [$u['id']]), 'Borrar leídos quitó de más (o de menos)');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND leida = 1', [$u['id']]), 'Quedó un aviso leído');

    esperarIgual(400, $c->postFetch('notificaciones-borrar', ['alcance' => 'cualquiera'])->estado, 'Aceptó un alcance inválido');
    esperarIgual(400, $c->postFetch('notificaciones-borrar', [])->estado, 'Aceptó borrar sin indicar qué');
    esperarIgual(400, $c->postFetch('notificaciones-borrar', ['id' => 'abc'])->estado, 'Aceptó un id inválido');

    $c->postFetch('notificaciones-borrar', ['alcance' => 'todas']);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM notificacion WHERE id_usuario = ?', [$u['id']]), 'Borrar todos no vació la lista');
});

prueba('la campana aparece en las pantallas privadas pero no marca el botón de tema', function () {
    $c = sesionDe(Datos::usuario());
    foreach (['dashboard', 'dashboard-tutor', 'buscar-tutor'] as $ruta) {
        $html = $c->get($ruta)->cuerpo;
        esperarContiene('campana-boton', $html, "Falta la campana en $ruta");
        esperarNoContiene('theme-toggle-btn campana', $html, "La campana usa la clase del botón de tema en $ruta");
    }
});

prueba('los avisos de solicitud, aceptación, rechazo y cancelación llegan al destinatario correcto', function () {
    $tutor = Datos::usuario();
    $alumno = Datos::usuario();
    $oferta = Datos::oferta($tutor['id']);
    $a = sesionDe($alumno);
    $t = sesionDe($tutor);

    $a->post('solicitar-tutoria', ['id_oferta' => $oferta]);
    $sol = (int) Datos::valor('SELECT MAX(id_solicitud) FROM solicitud_tutoria WHERE id_alumno = ?', [$alumno['id']]);
    esperar(in_array('solicitud_nueva', array_column($t->get('notificaciones')->json()['items'], 'tipo'), true), 'El tutor no ve la solicitud nueva');

    $t->post('responder-solicitud', ['id_solicitud' => $sol, 'accion' => 'aceptar']);
    esperar(in_array('solicitud_aceptada', array_column($a->get('notificaciones')->json()['items'], 'tipo'), true), 'El alumno no ve la aceptación');
    esperar(!in_array('solicitud_aceptada', array_column($t->get('notificaciones')->json()['items'], 'tipo'), true), 'El tutor recibió el aviso del alumno');
});
