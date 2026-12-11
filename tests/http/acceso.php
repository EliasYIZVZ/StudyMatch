<?php

grupo('Acceso y roles');

prueba('las páginas públicas cargan y la ruta inexistente da 404', function () {
    $c = clienteAnonimo();
    esperarIgual(200, $c->get('')->estado, 'Inicio');
    esperarIgual(200, $c->get('registro')->estado, 'Registro');
    esperarIgual(404, $c->get('ruta-que-no-existe')->estado, 'Ruta inexistente');
});

prueba('las páginas privadas sin sesión redirigen al inicio', function () {
    $c = clienteAnonimo();
    foreach (['dashboard', 'dashboard-tutor', 'buscar-tutor', 'mis-tutorias', 'mis-publicaciones', 'salas-publicas', 'admin', 'admin-usuarios', 'admin-reportes', 'perfil-tutor'] as $ruta) {
        $r = $c->get($ruta);
        esperarIgual(303, $r->estado, "$ruta debía redirigir");
        esperarIgual('index.php', $r->destino(), "$ruta debía llevar al inicio");
    }
});

prueba('las APIs sin sesión responden 401 en JSON (también por POST)', function () {
    $c = clienteAnonimo();
    foreach (['notificaciones', 'usuario-actual', 'mensajes-tutoria'] as $ruta) {
        $r = $c->get($ruta);
        esperarIgual(401, $r->estado, "$ruta sin sesión");
        esperar(isset($r->json()['error']), "$ruta no devolvió un error en JSON");
    }
    esperarIgual(401, $c->post('notificaciones-borrar', ['alcance' => 'todas'], false)->estado, 'POST a notificaciones-borrar sin sesión');
    esperarIgual(401, $c->post('crear-reporte', [], false)->estado, 'POST a crear-reporte sin sesión');
});

prueba('un usuario común no entra al panel de administración, y el admin no usa los dashboards', function () {
    $u = sesionDe(Datos::usuario());
    foreach (['admin', 'admin-usuarios', 'admin-reportes', 'admin-valoraciones', 'admin-materias', 'admin-salas'] as $ruta) {
        $r = $u->get($ruta);
        esperarIgual(303, $r->estado, "$ruta con usuario común");
        esperarIgual('index.php?r=dashboard', $r->destino(), "$ruta debía llevar al dashboard");
    }
    $a = sesionDe(Datos::admin());
    esperarIgual(200, $a->get('admin')->estado, 'El admin no puede ver su panel');
    $r = $a->get('dashboard');
    esperarIgual(303, $r->estado, 'El admin no fue redirigido del dashboard');
    esperarIgual('index.php?r=admin', $r->destino(), 'Destino del admin');
});

prueba('un usuario común no puede ejecutar acciones de administración por POST', function () {
    $u = sesionDe(Datos::usuario());
    $objetivo = Datos::usuario();
    $r = $u->postFetch('admin-moderar-usuario', ['id_usuario' => $objetivo['id'], 'accion' => 'suspender']);
    esperar($r->estado === 303 || $r->estado === 403, 'La acción de admin no fue rechazada (estado ' . $r->estado . ')');
    esperarIgual('activo', Datos::valor('SELECT estado_usuario FROM usuarios WHERE id_usuario = ?', [$objetivo['id']]), 'Un usuario común suspendió una cuenta');
});

prueba('las páginas privadas no se cachean y todas llevan cabeceras de seguridad', function () {
    $u = sesionDe(Datos::usuario());
    $r = $u->get('dashboard');
    esperarContiene('no-store', (string) $r->cabecera('cache-control'), 'Página privada cacheable');
    esperarIgual('nosniff', $r->cabecera('x-content-type-options'), 'X-Content-Type-Options');
    esperarIgual('SAMEORIGIN', $r->cabecera('x-frame-options'), 'X-Frame-Options');
    esperarContiene("default-src", (string) $r->cabecera('content-security-policy'), 'Content-Security-Policy');
    $publica = clienteAnonimo()->get('');
    esperarIgual('nosniff', $publica->cabecera('x-content-type-options'), 'Cabecera en página pública');
});

prueba('cerrar sesión invalida la sesión', function () {
    $u = sesionDe(Datos::usuario());
    esperarIgual(200, $u->get('dashboard')->estado, 'No entró antes de cerrar');
    $u->cerrarSesion();
    esperarIgual(303, $u->get('dashboard')->estado, 'La sesión sigue activa tras cerrar');
});

prueba('si el admin suspende una cuenta conectada, se le cierra la sesión en la siguiente petición', function () {
    $usuario = Datos::usuario();
    $u = sesionDe($usuario);
    esperarIgual(200, $u->get('dashboard')->estado, 'No entró');
    Datos::bd()->prepare("UPDATE usuarios SET estado_usuario = 'inactivo' WHERE id_usuario = ?")->execute([$usuario['id']]);
    $r = $u->get('dashboard');
    esperarIgual(303, $r->estado, 'Una cuenta suspendida siguió navegando');
    esperarIgual(401, $u->get('notificaciones')->estado, 'La API siguió respondiendo a una cuenta suspendida');
});
