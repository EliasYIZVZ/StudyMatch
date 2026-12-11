<?php

grupo('Publicaciones, perfil y salas');

function datosOferta(array $extra = [])
{
    return array_merge([
        'id_materia' => Datos::materia(),
        'modalidad' => 'Virtual',
        'disponibilidad' => 'Martes y jueves 18hs',
        'descripcion' => 'Repaso de parciales',
        'precio' => '2500',
        'medios_pago' => ['efectivo', 'transferencia'],
    ], $extra);
}

prueba('el tutor publica una oferta válida y aparece en su lista', function () {
    $t = Datos::usuario();
    $c = sesionDe($t);
    $r = $c->post('guardar-oferta', datosOferta());
    esperarIgual(303, $r->estado, 'Guardar');
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM oferta_tutoria WHERE id_tutor = ?', [$t['id']]), 'No se creó la oferta');
    esperarContiene('Repaso de parciales', $c->get('mis-publicaciones')->cuerpo, 'La oferta no aparece en Mis publicaciones');
});

prueba('la oferta se valida: modalidad, precio, medios de pago, textos y materia', function () {
    $t = Datos::usuario();
    $c = sesionDe($t);
    $malos = [
        'modalidad inválida' => ['modalidad' => 'En la luna'],
        'precio negativo' => ['precio' => '-5'],
        'precio con letras' => ['precio' => 'mucho'],
        'con precio y sin medio de pago' => ['precio' => '1000', 'medios_pago' => []],
        'descripción vacía' => ['descripcion' => ''],
        'disponibilidad vacía' => ['disponibilidad' => ''],
        'disponibilidad enorme' => ['disponibilidad' => str_repeat('a', 300)],
        'materia inexistente' => ['id_materia' => 99999999],
        'materia inválida' => ['id_materia' => 'x'],
    ];
    foreach ($malos as $nombre => $cambio) {
        $c->post('guardar-oferta', datosOferta($cambio));
        esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM oferta_tutoria WHERE id_tutor = ?', [$t['id']]), "Aceptó: $nombre");
    }
    $c->post('guardar-oferta', datosOferta(['precio' => '0', 'medios_pago' => []]));
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM oferta_tutoria WHERE id_tutor = ? AND precio = 0', [$t['id']]), 'Una tutoría gratuita sin medios de pago debía aceptarse');
});

prueba('el precio acepta el formato argentino (2.500,50)', function () {
    $t = Datos::usuario();
    sesionDe($t)->post('guardar-oferta', datosOferta(['precio' => '2.500,50']));
    esperarIgual('2500.50', Datos::valor('SELECT precio FROM oferta_tutoria WHERE id_tutor = ?', [$t['id']]), 'No interpretó el precio');
});

prueba('no se puede editar, pausar ni eliminar la oferta de otro tutor', function () {
    $dueno = Datos::usuario();
    $oferta = Datos::oferta($dueno['id']);
    $intruso = sesionDe(Datos::usuario());

    $intruso->post('guardar-oferta', datosOferta(['id_oferta' => $oferta, 'descripcion' => 'HACKEADA']));
    $intruso->post('estado-oferta', ['id_oferta' => $oferta, 'accion' => 'pausar']);
    $intruso->post('estado-oferta', ['id_oferta' => $oferta, 'accion' => 'eliminar']);
    esperarIgual('Oferta de prueba', Datos::valor('SELECT descripcion FROM oferta_tutoria WHERE id_tutoria = ?', [$oferta]), 'Un intruso editó la oferta');
    esperarIgual('activa', Datos::valor('SELECT estado FROM oferta_tutoria WHERE id_tutoria = ?', [$oferta]), 'Un intruso pausó la oferta');
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM oferta_tutoria WHERE id_tutoria = ?', [$oferta]), 'Un intruso eliminó la oferta');
});

prueba('el dueño pausa y reactiva; una oferta con solicitudes no se elimina, una sin ellas sí', function () {
    $e = Datos::tutoria('pendiente');
    $t = sesionDe($e['tutor']);
    $t->post('estado-oferta', ['id_oferta' => $e['oferta'], 'accion' => 'pausar']);
    esperarIgual('pausada', Datos::valor('SELECT estado FROM oferta_tutoria WHERE id_tutoria = ?', [$e['oferta']]), 'No pausó');
    $t->post('estado-oferta', ['id_oferta' => $e['oferta'], 'accion' => 'activar']);
    esperarIgual('activa', Datos::valor('SELECT estado FROM oferta_tutoria WHERE id_tutoria = ?', [$e['oferta']]), 'No reactivó');
    $t->post('estado-oferta', ['id_oferta' => $e['oferta'], 'accion' => 'eliminar']);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM oferta_tutoria WHERE id_tutoria = ?', [$e['oferta']]), 'Eliminó una oferta con solicitudes (se pierde el historial)');

    $libre = Datos::oferta($e['tutor']['id']);
    $t->post('estado-oferta', ['id_oferta' => $libre, 'accion' => 'eliminar']);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM oferta_tutoria WHERE id_tutoria = ?', [$libre]), 'No eliminó una oferta sin solicitudes');
});

prueba('una oferta pausada no aparece en el buscador', function () {
    $t = Datos::usuario('Tutor Oculto Zeta');
    Datos::oferta($t['id'], 'pausada');
    esperarNoContiene('Tutor Oculto Zeta', sesionDe(Datos::usuario())->get('buscar-tutor')->cuerpo, 'El buscador muestra una oferta pausada');
});

prueba('el perfil se actualiza con datos válidos y se rechazan los inválidos', function () {
    $u = Datos::usuario();
    $c = sesionDe($u);

    $r = $c->postFetch('actualizar-perfil', ['nombre' => 'Nuevo Nombre', 'carrera' => '', 'nivel' => '3ro', 'discord' => 'usuario_1', 'bio' => 'Hola', 'linkedin' => 'linkedin.com/in/yo', 'github' => 'https://github.com/yo']);
    esperarIgual(200, $r->estado, 'Actualizar: ' . $r->cuerpo);
    esperarIgual('Nuevo Nombre', Datos::valor('SELECT nombre_usuario FROM usuarios WHERE id_usuario = ?', [$u['id']]), 'No cambió el nombre');
    esperarIgual('https://linkedin.com/in/yo', Datos::valor("SELECT url FROM enlace_usuario WHERE id_usuario = ? AND tipo = 'linkedin'", [$u['id']]), 'No guardó el enlace normalizado');

    esperarIgual(422, $c->postFetch('actualizar-perfil', ['nombre' => 'A'])->estado, 'Aceptó un nombre de una letra');
    esperarIgual(422, $c->postFetch('actualizar-perfil', ['nombre' => 'Nombre Ok', 'nivel' => '9no'])->estado, 'Aceptó un año inválido');
    esperarIgual(422, $c->postFetch('actualizar-perfil', ['nombre' => 'Nombre Ok', 'github' => 'javascript:alert(1)'])->estado, 'Aceptó un enlace javascript:');
    esperarIgual(422, $c->postFetch('actualizar-perfil', ['nombre' => 'Nombre Ok', 'linkedin' => 'https://malo.example/in/yo'])->estado, 'Aceptó un enlace de otro dominio');
    esperarIgual(422, $c->postFetch('actualizar-perfil', ['nombre' => 'Nombre Ok', 'bio' => str_repeat('a', 600)])->estado, 'Aceptó una bio enorme');
    esperarIgual('Nuevo Nombre', Datos::valor('SELECT nombre_usuario FROM usuarios WHERE id_usuario = ?', [$u['id']]), 'Una actualización inválida cambió datos');
});

prueba('actualizar el perfil no permite cambiar correo, rol ni estado', function () {
    $u = Datos::usuario();
    $c = sesionDe($u);
    $c->postFetch('actualizar-perfil', ['nombre' => 'Nombre Ok', 'correo_usuario' => 'otro@alumnos.frh.utn.edu.ar', 'rol_usuario' => 'admin', 'estado_usuario' => 'inactivo']);
    esperarIgual($u['correo'], Datos::valor('SELECT correo_usuario FROM usuarios WHERE id_usuario = ?', [$u['id']]), 'Cambió el correo');
    esperarIgual('usuario', Datos::valor('SELECT rol_usuario FROM usuarios WHERE id_usuario = ?', [$u['id']]), 'Se escaló el rol');
    esperarIgual('activo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$u['id']]), 'Cambió el estado');
});

prueba('"usuario-actual" devuelve datos propios sin el hash de la contraseña', function () {
    $u = Datos::usuario();
    $r = sesionDe($u)->get('usuario-actual');
    esperarIgual(200, $r->estado, 'usuario-actual');
    esperarNoContiene('password', $r->cuerpo, 'La API expone la contraseña');
    esperarNoContiene('$2y$', $r->cuerpo, 'La API expone un hash');
});

prueba('salas de Discord: solo enlaces de invitación https, sin duplicados, y solo el dueño elimina', function () {
    $dueno = Datos::usuario();
    $c = sesionDe($dueno);
    $enlace = 'https://discord.gg/sala' . random_int(1000, 9999);

    foreach (['http://discord.gg/abc123', 'https://evil.example/discord.gg/abc123', 'javascript:alert(1)', 'https://discord.gg/'] as $malo) {
        $c->post('guardar-sala', ['titulo' => 'Mala', 'enlace_discord' => $malo, 'descripcion' => '']);
    }
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM salas_publicas WHERE id_creador = ?', [$dueno['id']]), 'Aceptó un enlace que no es una invitación de Discord');

    $c->post('guardar-sala', ['titulo' => 'Sala buena', 'enlace_discord' => $enlace, 'descripcion' => 'ok']);
    $c->post('guardar-sala', ['titulo' => 'Sala repetida', 'enlace_discord' => $enlace, 'descripcion' => 'ok']);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM salas_publicas WHERE enlace_discord = ?', [$enlace]), 'Aceptó un enlace duplicado');

    $idSala = (int) Datos::valor('SELECT id_sala FROM salas_publicas WHERE enlace_discord = ?', [$enlace]);
    sesionDe(Datos::usuario())->post('eliminar-sala', ['id_sala' => $idSala]);
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM salas_publicas WHERE id_sala = ?', [$idSala]), 'Otro usuario eliminó la sala');
    $c->post('eliminar-sala', ['id_sala' => $idSala]);
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM salas_publicas WHERE id_sala = ?', [$idSala]), 'El dueño no pudo eliminar su sala');
});

prueba('hay un máximo de salas por usuario', function () {
    $u = Datos::usuario();
    $c = sesionDe($u);
    for ($i = 0; $i < SalaController::MAX_SALAS_POR_USUARIO + 2; $i++) {
        $c->post('guardar-sala', ['titulo' => "Sala $i", 'enlace_discord' => 'https://discord.gg/tope' . random_int(10000, 99999) . $i, 'descripcion' => '']);
    }
    esperarIgual(SalaController::MAX_SALAS_POR_USUARIO, Datos::contar('SELECT COUNT(*) FROM salas_publicas WHERE id_creador = ?', [$u['id']]), 'No respetó el máximo de salas');
});
