<?php

grupo('Consultas de contacto (bandeja del administrador)');

function enviarContacto(array $extra = [])
{
    $datos = array_merge([
        'nombre' => 'Visitante Sin Cuenta',
        'email' => 'visitante@example.com',
        'motivo' => 'Consulta general',
        'asunto' => 'Asunto de prueba',
        'mensaje' => 'Hola, tengo una duda sobre la plataforma.',
    ], $extra);

    return clienteAnonimo()->post('contacto', $datos, false);
}

function idConsultaPorAsunto($asunto)
{
    return (int) Datos::valor('SELECT MAX(id_consulta) FROM consultausuarios WHERE asunto = ?', [$asunto]);
}

prueba('una persona sin cuenta envía una consulta y queda sin leer', function () {
    $asunto = 'Sin cuenta ' . bin2hex(random_bytes(3));
    $r = enviarContacto(['asunto' => $asunto]);
    esperarIgual(303, $r->estado, 'El envío debía redirigir');
    $id = idConsultaPorAsunto($asunto);
    esperar($id > 0, 'La consulta no se guardó');
    esperarIgual(0, (int) Datos::valor('SELECT leida FROM consultausuarios WHERE id_consulta = ?', [$id]), 'Debía quedar sin leer');
});

prueba('el formulario rechaza datos inválidos y no guarda nada', function () {
    $antes = Datos::contar('SELECT COUNT(*) FROM consultausuarios');
    esperarIgual(400, enviarContacto(['mensaje' => ''])->estado, 'Aceptó un mensaje vacío');
    esperarIgual(400, enviarContacto(['email' => 'no-es-un-correo'])->estado, 'Aceptó un correo inválido');
    esperarIgual(400, enviarContacto(['mensaje' => str_repeat('a', 601)])->estado, 'Aceptó un mensaje de más de 600 caracteres');
    esperarIgual(400, enviarContacto(['nombre' => str_repeat('a', 101)])->estado, 'Aceptó un nombre demasiado largo');
    esperarIgual($antes, Datos::contar('SELECT COUNT(*) FROM consultausuarios'), 'Se guardó una consulta inválida');
});

prueba('solo el administrador entra a la bandeja', function () {
    esperarIgual(303, clienteAnonimo()->get('admin-consultas')->estado, 'Entró alguien sin sesión');
    $r = sesionDe(Datos::usuario())->get('admin-consultas');
    esperarIgual(303, $r->estado, 'Entró un usuario común');
    esperarIgual('index.php?r=dashboard', $r->destino(), 'Destino del usuario común');
    esperarIgual(200, sesionDe(Datos::admin())->get('admin-consultas')->estado, 'El admin no pudo entrar');
});

prueba('el administrador lee la consulta completa, con el HTML escapado', function () {
    $asunto = 'Lectura ' . bin2hex(random_bytes(3));
    enviarContacto(['asunto' => $asunto, 'nombre' => 'Ana <b>Negrita</b>', 'mensaje' => "Línea uno\n<script>alert(1)</script>"]);
    $html = sesionDe(Datos::admin())->get('admin-consultas')->cuerpo;
    esperarContiene($asunto, $html, 'La consulta no aparece');
    esperarContiene('visitante@example.com', $html, 'No se ve el correo de quien consultó');
    esperarNoContiene('<script>alert(1)</script>', $html, 'El mensaje se imprimió sin escapar');
    esperarNoContiene('<b>Negrita</b>', $html, 'El nombre se imprimió sin escapar');
});

prueba('el menú muestra cuántas consultas hay sin leer', function () {
    enviarContacto(['asunto' => 'Contador ' . bin2hex(random_bytes(3))]);
    $esperadas = Datos::contar('SELECT COUNT(*) FROM consultausuarios WHERE leida = 0');
    esperar($esperadas > 0, 'No hay consultas sin leer para comprobar');
    $html = sesionDe(Datos::admin())->get('admin')->cuerpo;
    esperar(preg_match('/id="badgeSidebarConsultas">(\d+)</', $html, $m) === 1, 'Falta el contador en el menú lateral');
    esperarIgual($esperadas, (int) $m[1], 'El contador del menú no coincide');
});

prueba('marcar como leída y como no leída', function () {
    $asunto = 'Estado ' . bin2hex(random_bytes(3));
    enviarContacto(['asunto' => $asunto]);
    $id = idConsultaPorAsunto($asunto);
    $admin = sesionDe(Datos::admin());

    $j = $admin->postFetch('admin-consulta-estado', ['id_consulta' => $id, 'accion' => 'leida'], true, 'admin')->json();
    esperarIgual(true, $j['ok'], 'No pudo marcarla leída: ' . json_encode($j));
    esperarIgual(1, (int) Datos::valor('SELECT leida FROM consultausuarios WHERE id_consulta = ?', [$id]), 'No quedó leída');
    esperarIgual(Datos::contar('SELECT COUNT(*) FROM consultausuarios WHERE leida = 0'), $j['sin_leer'], 'El contador devuelto no coincide');

    $j = $admin->postFetch('admin-consulta-estado', ['id_consulta' => $id, 'accion' => 'no_leida'], true, 'admin')->json();
    esperarIgual(true, $j['ok'], 'No pudo marcarla no leída');
    esperarIgual(0, (int) Datos::valor('SELECT leida FROM consultausuarios WHERE id_consulta = ?', [$id]), 'No volvió a no leída');
});

prueba('marcar todas como leídas', function () {
    enviarContacto(['asunto' => 'Todas ' . bin2hex(random_bytes(3))]);
    $admin = sesionDe(Datos::admin());
    $j = $admin->postFetch('admin-consulta-estado', ['accion' => 'todas_leidas'], true, 'admin')->json();
    esperarIgual(true, $j['ok'], 'Falló');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM consultausuarios WHERE leida = 0'), 'Quedaron consultas sin leer');
});

prueba('los parámetros inválidos se rechazan', function () {
    $admin = sesionDe(Datos::admin());
    esperarIgual(false, $admin->postFetch('admin-consulta-estado', ['id_consulta' => 'x', 'accion' => 'leida'], true, 'admin')->json()['ok'], 'Aceptó un id inválido');
    esperarIgual(false, $admin->postFetch('admin-consulta-estado', ['id_consulta' => 1, 'accion' => 'borrar'], true, 'admin')->json()['ok'], 'Aceptó una acción inválida');
    esperarIgual(false, $admin->postFetch('admin-consulta-estado', ['id_consulta' => 99999999, 'accion' => 'leida'], true, 'admin')->json()['ok'], 'Marcó una consulta inexistente');
    esperarIgual(false, $admin->postFetch('admin-consulta-eliminar', ['id_consulta' => 'x'], true, 'admin')->json()['ok'], 'Eliminó con un id inválido');
    esperarIgual(false, $admin->postFetch('admin-consulta-eliminar', ['id_consulta' => 99999999], true, 'admin')->json()['ok'], 'Eliminó una inexistente');
});

prueba('eliminar una consulta la borra y deja constancia en la auditoría', function () {
    $asunto = 'Borrar ' . bin2hex(random_bytes(3));
    enviarContacto(['asunto' => $asunto]);
    $id = idConsultaPorAsunto($asunto);
    $admin = sesionDe($adminU = Datos::admin());

    $j = $admin->postFetch('admin-consulta-eliminar', ['id_consulta' => $id], true, 'admin')->json();
    esperarIgual(true, $j['ok'], 'No eliminó: ' . json_encode($j));
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM consultausuarios WHERE id_consulta = ?', [$id]), 'La consulta sigue en la base');
    esperarIgual(1, Datos::contar("SELECT COUNT(*) FROM auditoria WHERE accion = 'eliminar' AND descripcion LIKE ?", ["%consulta de contacto #{$id} %"]), 'Falta la constancia en la auditoría');
    esperarNoContiene($asunto, $admin->get('admin-consultas')->cuerpo, 'La consulta eliminada sigue en la bandeja');
});

prueba('un usuario común o sin sesión no puede leer, marcar ni eliminar consultas', function () {
    $asunto = 'Ajena ' . bin2hex(random_bytes(3));
    enviarContacto(['asunto' => $asunto]);
    $id = idConsultaPorAsunto($asunto);

    $u = sesionDe(Datos::usuario());
    $u->postFetch('admin-consulta-estado', ['id_consulta' => $id, 'accion' => 'leida']);
    $u->postFetch('admin-consulta-eliminar', ['id_consulta' => $id]);
    clienteAnonimo()->post('admin-consulta-eliminar', ['id_consulta' => $id], false);

    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM consultausuarios WHERE id_consulta = ?', [$id]), 'Alguien sin permiso eliminó la consulta');
    esperarIgual(0, (int) Datos::valor('SELECT leida FROM consultausuarios WHERE id_consulta = ?', [$id]), 'Alguien sin permiso la marcó como leída');
    esperarNoContiene($asunto, $u->get('admin-consultas')->cuerpo, 'Un usuario común ve las consultas');
});

prueba('las acciones de la bandeja exigen el token CSRF', function () {
    $asunto = 'Csrf ' . bin2hex(random_bytes(3));
    enviarContacto(['asunto' => $asunto]);
    $id = idConsultaPorAsunto($asunto);
    $admin = sesionDe(Datos::admin());

    esperarIgual(403, $admin->postFetch('admin-consulta-eliminar', ['id_consulta' => $id], false)->estado, 'Eliminó sin token (debía dar 403)');
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM consultausuarios WHERE id_consulta = ?', [$id]), 'La consulta se eliminó sin token');
});

prueba('el resumen del panel avisa cuántas consultas hay sin leer y desaparece al leerlas todas', function () {
    $admin = sesionDe(Datos::admin());
    $admin->postFetch('admin-consulta-estado', ['accion' => 'todas_leidas'], true, 'admin');
    esperarNoContiene('id="avisoConsultas"', $admin->get('admin')->cuerpo, 'El aviso aparece sin consultas pendientes');

    enviarContacto(['asunto' => 'Aviso uno ' . bin2hex(random_bytes(3))]);
    $html = $admin->get('admin')->cuerpo;
    esperarContiene('id="avisoConsultas"', $html, 'Falta el aviso en el resumen');
    esperarContiene('Tenés 1 consulta sin leer', $html, 'El aviso no indica la cantidad');
    esperarContiene('index.php?r=admin-consultas', $html, 'El aviso no lleva a la bandeja');

    enviarContacto(['asunto' => 'Aviso dos ' . bin2hex(random_bytes(3))]);
    esperarContiene('Tenés 2 consultas sin leer', $admin->get('admin')->cuerpo, 'No suma la segunda consulta');

    $admin->postFetch('admin-consulta-estado', ['accion' => 'todas_leidas'], true, 'admin');
    esperarNoContiene('id="avisoConsultas"', $admin->get('admin')->cuerpo, 'El aviso sigue tras leerlas todas');
});
