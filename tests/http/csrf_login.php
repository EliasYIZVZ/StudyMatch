<?php

grupo('CSRF, inicio de sesión y registro');

prueba('un POST sin token no hace nada, ni siquiera con sesión válida', function () {
    $e = Datos::tutoria('pendiente');
    $tutor = sesionDe($e['tutor']);
    $r = $tutor->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'aceptar'], false);
    esperarIgual(303, $r->estado, 'Debía redirigir con un aviso');
    esperarIgual('pendiente', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'La solicitud cambió sin token CSRF');
});

prueba('un token de otra sesión tampoco sirve', function () {
    $e = Datos::tutoria('pendiente');
    $tutor = sesionDe($e['tutor']);
    $ajeno = sesionDe(Datos::usuario())->token();
    $r = $tutor->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'aceptar', 'csrf_token' => $ajeno], false);
    esperarIgual('pendiente', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Un token ajeno fue aceptado');
});

prueba('las peticiones fetch sin token reciben 403 en JSON', function () {
    $u = sesionDe(Datos::usuario());
    $r = $u->postFetch('notificaciones-borrar', ['alcance' => 'todas'], false);
    esperarIgual(403, $r->estado, 'Debía ser 403');
    esperarIgual(false, $r->json()['ok'], 'El JSON no indica el rechazo');
});

prueba('con el token correcto el POST funciona', function () {
    $e = Datos::tutoria('pendiente');
    $tutor = sesionDe($e['tutor']);
    $r = $tutor->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'aceptar']);
    esperarIgual(303, $r->estado, 'Debía redirigir');
    esperarIgual('aceptada', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'No aceptó con el token correcto');
});

prueba('un POST desde otro origen se rechaza aunque lleve el token', function () {
    $e = Datos::tutoria('pendiente');
    $tutor = sesionDe($e['tutor']);
    $r = $tutor->post('responder-solicitud', ['id_solicitud' => $e['solicitud'], 'accion' => 'aceptar'], true, ['Origin: http://sitio-malo.example']);
    esperarIgual('pendiente', Datos::valor('SELECT estado FROM solicitud_tutoria WHERE id_solicitud = ?', [$e['solicitud']]), 'Se aceptó un POST con Origin ajeno');
});

prueba('el formulario de contacto (página estática) no exige token pero sí el origen', function () {
    $c = clienteAnonimo();
    $r = $c->post('contacto', ['nombre' => 'Ana', 'email' => 'ana@example.com', 'mensaje' => 'Hola'], false);
    esperar($r->estado !== 403, 'El contacto público fue rechazado por falta de token (estado ' . $r->estado . ')');
    $r = $c->post('contacto', ['nombre' => 'Ana', 'email' => 'ana@example.com', 'mensaje' => 'Hola'], false, ['Origin: http://sitio-malo.example']);
    esperar($r->estado === 303 || $r->estado === 403, 'El contacto desde otro origen no fue rechazado');
});

prueba('login correcto lleva al dashboard; el admin va a su panel', function () {
    $u = Datos::usuario();
    Datos::limpiarIntentosLogin();
    $c = clienteAnonimo();
    $r = $c->iniciarSesion($u['correo'], Datos::CLAVE);
    esperarIgual(303, $r->estado, 'Login');
    esperarIgual('index.php?r=dashboard', $r->destino(), 'Destino del usuario');

    $a = Datos::admin();
    $c2 = clienteAnonimo();
    $r = $c2->iniciarSesion($a['correo'], Datos::CLAVE);
    esperarIgual('index.php?r=admin', $r->destino(), 'Destino del admin');
});

prueba('el token CSRF cambia al iniciar sesión (no se arrastra el de antes)', function () {
    $u = Datos::usuario();
    Datos::limpiarIntentosLogin();
    $c = clienteAnonimo();
    $antes = $c->token('');
    $c->iniciarSesion($u['correo'], Datos::CLAVE);
    $despues = $c->token('dashboard');
    esperar($antes !== $despues, 'El token no se renovó al iniciar sesión');
});

prueba('credenciales incorrectas: mismo mensaje exista o no el correo, y no se inicia sesión', function () {
    $u = Datos::usuario();
    Datos::limpiarIntentosLogin();

    $c1 = clienteAnonimo();
    $r1 = $c1->iniciarSesion($u['correo'], 'clave-equivocada');
    $inicio1 = $c1->get('');
    $c2 = clienteAnonimo();
    $c2->iniciarSesion('noexiste@alumnos.frh.utn.edu.ar', 'clave-equivocada');
    $inicio2 = $c2->get('');

    esperarIgual(303, $r1->estado, 'Redirección tras fallar');
    esperarContiene('credenciales ingresadas son incorrectas', $inicio1->cuerpo, 'Mensaje con correo existente');
    esperarContiene('credenciales ingresadas son incorrectas', $inicio2->cuerpo, 'Mensaje con correo inexistente');
    esperarIgual(303, $c1->get('dashboard')->estado, 'Entró con una clave equivocada');
});

prueba('una cuenta inactiva no puede iniciar sesión', function () {
    $u = Datos::usuario(null, 'usuario', 'inactivo');
    Datos::limpiarIntentosLogin();
    $c = clienteAnonimo();
    $r = $c->iniciarSesion($u['correo'], Datos::CLAVE);
    esperarIgual('index.php', $r->destino(), 'El login aceptó una cuenta suspendida (debía volver al inicio)');
    esperarIgual(303, $c->get('dashboard')->estado, 'Una cuenta suspendida inició sesión');
});

prueba('tras demasiados intentos fallidos se bloquea incluso la clave correcta', function () {
    $u = Datos::usuario();
    Datos::limpiarIntentosLogin();
    $c = clienteAnonimo();
    for ($i = 0; $i < IntentoLogin::MAX_POR_CUENTA_Y_IP; $i++) {
        $c->iniciarSesion($u['correo'], 'mala-' . $i);
    }
    $r = $c->iniciarSesion($u['correo'], Datos::CLAVE);
    esperarIgual(303, $r->estado, 'Redirección');
    esperarIgual(303, $c->get('dashboard')->estado, 'Entró estando bloqueado');
    esperarContiene('Demasiados intentos', $c->get('')->cuerpo, 'No muestra el aviso de bloqueo');
    Datos::limpiarIntentosLogin();
});

prueba('registro: solo correos institucionales, contraseña mínima y sin duplicados', function () {
    $correo = 'nuevo_' . bin2hex(random_bytes(3)) . '@alumnos.frh.utn.edu.ar';
    $datos = ['nombre_usuario' => 'Nuevo Alumno', 'correo_usuario' => $correo, 'password_usuario' => 'claveSegura1', 'confirm_password' => 'claveSegura1'];

    $c = clienteAnonimo();
    $c->post('registro', array_merge($datos, ['correo_usuario' => 'x@gmail.com']), true, [], 'registro');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM usuarios WHERE correo_usuario = ?', ['x@gmail.com']), 'Registró un correo no institucional');

    $c->post('registro', array_merge($datos, ['password_usuario' => 'corta', 'confirm_password' => 'corta']), true, [], 'registro');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM usuarios WHERE correo_usuario = ?', [$correo]), 'Registró una contraseña corta');

    $c->post('registro', array_merge($datos, ['confirm_password' => 'otraClave99']), true, [], 'registro');
    esperarIgual(0, Datos::contar('SELECT COUNT(*) FROM usuarios WHERE correo_usuario = ?', [$correo]), 'Registró con confirmación distinta');

    $c->post('registro', $datos, true, [], 'registro');
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM usuarios WHERE correo_usuario = ?', [$correo]), 'No registró un alta válida');
    $hash = Datos::valor('SELECT password_usuario FROM usuarios WHERE correo_usuario = ?', [$correo]);
    esperar($hash !== 'claveSegura1' && password_verify('claveSegura1', $hash), 'La contraseña no se guardó con hash');
    esperarIgual('usuario', Datos::valor('SELECT rol_usuario FROM usuarios WHERE correo_usuario = ?', [$correo]), 'El alta no es rol usuario');

    $c->post('registro', $datos, true, [], 'registro');
    esperarIgual(1, Datos::contar('SELECT COUNT(*) FROM usuarios WHERE correo_usuario = ?', [$correo]), 'Permitió un correo duplicado');
});

prueba('no se puede asignar rol admin desde el registro', function () {
    $correo = 'astuto_' . bin2hex(random_bytes(3)) . '@alumnos.frh.utn.edu.ar';
    $c = clienteAnonimo();
    $c->post('registro', ['nombre_usuario' => 'Astuto', 'correo_usuario' => $correo, 'password_usuario' => 'claveSegura1', 'confirm_password' => 'claveSegura1', 'rol_usuario' => 'admin'], true, [], 'registro');
    esperar(Datos::valor('SELECT rol_usuario FROM usuarios WHERE correo_usuario = ?', [$correo]) !== 'admin', 'Se pudo crear un admin desde el registro');
});
