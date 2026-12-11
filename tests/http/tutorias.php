<?php

grupo('Tutorías: solicitud, aceptación, chat y cierre');

prueba('el alumno solicita una oferta activa y el tutor recibe un aviso', function () {
    $tutor = Datos::usuario('Tutor Aviso');
    $alumno = Datos::usuario('Alumna Aviso');
    $oferta = Datos::oferta($tutor['id']);
    $c = sesionDe($alumno);

    $r = $c->post('solicitar-tutoria', ['id_oferta' => $oferta, 'mensaje' => 'Necesito ayuda con integrales']);
    esperarIgual(303, $r->estado, 'Solicitar');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM solicitud_tutoria WHERE id_oferta = ? AND id_alumno = ? AND estado = 'pendiente'", [$oferta, $alumno['id']]), 'No se creó la solicitud pendiente');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND tipo = 'solicitud_nueva'", [$tutor['id']]), 'El tutor no recibió el aviso');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM notificacion WHERE id_usuario = ?', [$alumno['id']]), 'El alumno recibió un aviso de su propia solicitud');
});

prueba('no se puede solicitar dos veces la misma oferta, ni la propia, ni una pausada ni inexistente', function () {
    $tutor = Datos::usuario();
    $alumno = Datos::usuario();
    $oferta = Datos::oferta($tutor['id']);
    $pausada = Datos::oferta($tutor['id'], 'pausada');
    $c = sesionDe($alumno);

    $c->post('solicitar-tutoria', ['id_oferta' => $oferta]);
    $c->post('solicitar-tutoria', ['id_oferta' => $oferta]);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM solicitud_tutoria WHERE id_oferta = ? AND id_alumno = ?', [$oferta, $alumno['id']]), 'Permitió una solicitud duplicada');

    $c->post('solicitar-tutoria', ['id_oferta' => $pausada]);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM solicitud_tutoria WHERE id_oferta = ?', [$pausada]), 'Permitió solicitar una oferta pausada');

    $c->post('solicitar-tutoria', ['id_oferta' => 99999999]);
    $c->post('solicitar-tutoria', ['id_oferta' => 'abc']);

    $t = sesionDe($tutor);
    $t->post('solicitar-tutoria', ['id_oferta' => $oferta]);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM solicitud_tutoria WHERE id_alumno = ?', [$tutor['id']]), 'El tutor solicitó su propia oferta');
});

prueba('no se puede solicitar la oferta de un tutor suspendido', function () {
    $tutor = Datos::usuario(null, 'usuario', 'inactivo');
    $oferta = Datos::oferta($tutor['id']);
    $alumno = Datos::usuario();
    sesionDe($alumno)->post('solicitar-tutoria', ['id_oferta' => $oferta]);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM solicitud_tutoria WHERE id_oferta = ?', [$oferta]), 'Permitió solicitar a un tutor suspendido');
});

prueba('el mensaje de la solicitud tiene un máximo', function () {
    $tutor = Datos::usuario();
    $alumno = Datos::usuario();
    $oferta = Datos::oferta($tutor['id']);
    sesionDe($alumno)->post('solicitar-tutoria', ['id_oferta' => $oferta, 'mensaje' => str_repeat('a', 5000)]);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM solicitud_tutoria WHERE id_oferta = ?', [$oferta]), 'Aceptó un mensaje de 5000 caracteres');
});

prueba('solo el tutor de la oferta puede aceptar o rechazar; otro usuario y el propio alumno no', function () {
    $e = Datos::tutoria('pendiente');
    $intruso = sesionDe(Datos::usuario());
    $alumno = sesionDe($e['alumno']);

    $intruso->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'aceptar']);
    $alumno->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'aceptar']);
    esperarIgual('pendiente', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Alguien que no es el tutor cambió la solicitud');

    sesionDe($e['tutor'])->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'rechazar']);
    esperarIgual('rechazada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'El tutor no pudo rechazar');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND tipo = 'solicitud_rechazada'", [$e['alumno']['id']]), 'El alumno no recibió el aviso de rechazo');
});

prueba('al aceptar, el alumno recibe un aviso y se abre el chat; una acción inválida no hace nada', function () {
    $e = Datos::tutoria('pendiente');
    $t = sesionDe($e['tutor']);
    $t->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'borrar-todo']);
    esperarIgual('pendiente', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Una acción inventada cambió el estado');

    $r = $t->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'aceptar']);
    esperarIgual('index.php?r=tutoria&id=' . $e['solicitud'], $r->destino(), 'Al aceptar debe abrir el chat');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND tipo = 'solicitud_aceptada'", [$e['alumno']['id']]), 'Falta el aviso de aceptación');
});

prueba('el alumno no puede cancelar una tutoría aceptada, pero sí retirar una pendiente', function () {
    $acept = Datos::tutoria('aceptada');
    $a = sesionDe($acept['alumno']);
    $r = $a->post('cancelar-solicitud', ['id_solicitud' => $acept['solicitud']]);
    esperarIgual('aceptada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$acept['solicitud']]), 'El alumno canceló una tutoría aceptada');
    $pagina = $a->get($r->destino() ?: 'dashboard');
    esperarContiene('finaliza el tutor', $pagina->cuerpo, 'No se explicó por qué no puede cancelar');

    $pend = Datos::tutoria('pendiente');
    sesionDe($pend['alumno'])->post('cancelar-solicitud', ['id_solicitud' => $pend['solicitud']]);
    esperarIgual('cancelada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$pend['solicitud']]), 'No pudo retirar su solicitud pendiente');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM notificacion WHERE id_usuario = ? AND tipo = 'solicitud_cancelada'", [$pend['tutor']['id']]), 'El tutor no se enteró de la cancelación');
});

prueba('el alumno no puede finalizar la tutoría (solo el tutor), ni nadie ajeno', function () {
    $e = Datos::tutoria('aceptada');
    sesionDe($e['alumno'])->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'finalizar']);
    sesionDe(Datos::usuario())->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'finalizar']);
    esperarIgual('aceptada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Alguien que no es el tutor finalizó la tutoría');

    sesionDe($e['tutor'])->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'finalizar']);
    esperarIgual('finalizada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'El tutor no pudo finalizar');
});

prueba('en la pantalla de una tutoría aceptada el alumno no ve el botón de cancelar', function () {
    $e = Datos::tutoria('aceptada');
    $html = sesionDe($e['alumno'])->get('tutoria', ['id' => $e['solicitud']])->cuerpo;
    esperarNoContiene('cancelar-solicitud', $html, 'El alumno ve la acción de cancelar una tutoría aceptada');
    esperarContiene('Reportar', $html, 'Falta la opción de reportar');
});

prueba('el detalle de una tutoría es solo para sus dos participantes', function () {
    $e = Datos::tutoria('aceptada');
    esperarIgual(200, sesionDe($e['alumno'])->get('tutoria', ['id' => $e['solicitud']])->estado, 'El alumno no puede ver su tutoría');
    esperarIgual(200, sesionDe($e['tutor'])->get('tutoria', ['id' => $e['solicitud']])->estado, 'El tutor no puede ver su tutoría');
    $intruso = sesionDe(Datos::usuario());
    $r = $intruso->get('tutoria', ['id' => $e['solicitud']]);
    esperar($r->estado !== 200 || strpos($r->cuerpo, $e['alumno']['nombre']) === false, 'Un tercero ve los datos de la tutoría');
});

prueba('el chat: ambos escriben mientras la tutoría está aceptada y un tercero no puede leer ni escribir', function () {
    $e = Datos::tutoria('aceptada');
    $a = sesionDe($e['alumno']);
    $t = sesionDe($e['tutor']);
    $x = sesionDe(Datos::usuario());

    esperarIgual(201, $a->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => 'Hola profe'])->estado, 'El alumno no pudo escribir');
    esperarIgual(201, $t->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => 'Hola, ¿cuándo podés?'])->estado, 'El tutor no pudo escribir');
    esperarIgual(404, $x->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => 'intruso'])->estado, 'Un tercero pudo escribir');
    esperarIgual(2, Datos::contar('SELECT COUNT(*) FROM mensaje_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Cantidad de mensajes');

    $propios = $a->get('mensajes-tutoria', ['id' => $e['solicitud'], 'desde' => 0]);
    esperarIgual(200, $propios->estado, 'El alumno no pudo leer el chat');
    esperarContiene('Hola, ¿cuándo podés?', $propios->cuerpo === '' ? '' : json_encode(json_decode($propios->cuerpo, true), JSON_UNESCAPED_UNICODE), 'No llegó el mensaje del tutor');
    $ajeno = $x->get('mensajes-tutoria', ['id' => $e['solicitud'], 'desde' => 0]);
    esperarNoContiene('Hola profe', $ajeno->cuerpo, 'Un tercero leyó el chat');
});

prueba('el chat valida el mensaje y se bloquea al finalizar la tutoría', function () {
    $e = Datos::tutoria('aceptada');
    $a = sesionDe($e['alumno']);
    esperarIgual(422, $a->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => '   '])->estado, 'Aceptó un mensaje vacío');
    esperarIgual(422, $a->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => str_repeat('a', 1001)])->estado, 'Aceptó un mensaje demasiado largo');
    esperarIgual(400, $a->postFetch('enviar-mensaje', ['id_solicitud' => 'x', 'contenido' => 'hola'])->estado, 'Aceptó una tutoría inválida');

    Datos::bd()->prepare("UPDATE solicitud_tutoria SET estado = 'finalizada' WHERE id_solicitud = ?")->execute([$e['solicitud']]);
    esperarIgual(409, $a->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => 'ya terminó'])->estado, 'Se pudo escribir en una tutoría finalizada');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM mensaje_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Quedó un mensaje en una tutoría cerrada');
});

prueba('el HTML de los mensajes y nombres está escapado (sin XSS)', function () {
    $e = Datos::tutoria('aceptada');
    $a = sesionDe($e['alumno']);
    $a->postFetch('enviar-mensaje', ['id_solicitud' => $e['solicitud'], 'contenido' => '<script>alert(1)</script>']);
    $html = $a->get('tutoria', ['id' => $e['solicitud']])->cuerpo;
    esperarNoContiene('<script>alert(1)</script>', $html, 'El mensaje se imprimió sin escapar');
});

prueba('"Mis tutorías" lista solo las tutorías propias', function () {
    $e = Datos::tutoria('aceptada');
    $otra = Datos::tutoria('aceptada');
    $html = sesionDe($e['alumno'])->get('mis-tutorias', ['rol' => 'alumno'])->cuerpo;
    esperarContiene($e['tutor']['nombre'], $html, 'No aparece su tutoría');
    esperarNoContiene($otra['tutor']['nombre'], $html, 'Aparece la tutoría de otro');
});
