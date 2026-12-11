<?php

/**
 * Tabla de rutas: 'ruta' => [Controlador, método, requiere sesión]
 *
 * 'auth' => 'page'  requiere sesión de usuario (no admin); sin sesión redirige al inicio.
 * 'auth' => 'admin' requiere sesión de administrador; un usuario común va a su dashboard.
 * 'auth' => 'api'   requiere cualquier sesión; si no hay, responde 401 en JSON.
 */
return [
    ''                => ['HomeController', 'index', null],

    // Autenticación
    'login'           => ['AuthController', 'login', null],
    'registro'        => ['AuthController', 'register', null],
    'logout'          => ['AuthController', 'logout', null],

    // Contacto
    'contacto'        => ['ContactoController', 'validarMensaje', null],

    // Área privada (usuarios registrados)
    'dashboard'       => ['DashboardController', 'alumno', 'page'],
    'dashboard-tutor' => ['DashboardController', 'tutor', 'page'],
    'buscar-tutor'    => ['DashboardController', 'buscarTutor', 'page'],
    'perfil-tutor'    => ['TutorController', 'perfil', 'page'],

    // Solicitudes de tutoría (solo POST)
    'solicitar-tutoria'   => ['SolicitudController', 'solicitar', 'page'],
    'responder-solicitud' => ['SolicitudController', 'responder', 'page'],
    'cancelar-solicitud'  => ['SolicitudController', 'cancelar', 'page'],

    // Mis publicaciones (ofertas del tutor)
    'mis-publicaciones' => ['OfertaController', 'lista', 'page'],
    'guardar-oferta'    => ['OfertaController', 'guardar', 'page'],
    'estado-oferta'     => ['OfertaController', 'cambiarEstado', 'page'],

    // Mis tutorías y chat (compartido entre alumno y tutor)
    'mis-tutorias'     => ['TutoriaController', 'lista', 'page'],
    'tutoria'          => ['TutoriaController', 'detalle', 'page'],
    'enviar-mensaje'   => ['TutoriaController', 'enviarMensaje', 'page'],
    'mensajes-tutoria' => ['TutoriaController', 'mensajes', 'api'],

    // Valoración del tutor (solo POST)
    'valorar-tutoria'  => ['ValoracionController', 'crear', 'page'],

    // Salas públicas de Discord (compartido entre alumno y tutor)
    'salas-publicas' => ['SalaController', 'lista', 'page'],
    'guardar-sala'   => ['SalaController', 'guardar', 'page'],
    'eliminar-sala'  => ['SalaController', 'eliminar', 'page'],

    // Panel de administración (solo rol_usuario = 'admin')
    'admin'           => ['AdminController', 'dashboard', 'admin'],
    'admin-usuarios'  => ['AdminController', 'usuarios', 'admin'],
    'admin-materias'  => ['AdminController', 'materias', 'admin'],
    'admin-materia-guardar'  => ['AdminController', 'guardarMateria', 'admin'],
    'admin-materia-eliminar' => ['AdminController', 'eliminarMateria', 'admin'],
    'admin-carrera-guardar'  => ['AdminController', 'guardarCarrera', 'admin'],
    'admin-salas'     =>['AdminController', 'salas', 'admin'],
    'admin-moderar-sala'     => ['AdminController', 'moderarSala', 'admin'],
    'admin-moderar-usuario'  => ['AdminController', 'moderarUsuario', 'admin'],
    'admin-reportes'  => ['AdminController', 'reportes', 'admin'],
    'admin-resolver-reporte' => ['AdminController', 'resolverReporte', 'admin'],
    'admin-valoraciones'     => ['AdminController', 'valoraciones', 'admin'],
    'admin-moderar-valoracion' => ['AdminController', 'moderarValoracion', 'admin'],
    'admin-consultas'          => ['AdminController', 'consultas', 'admin'],
    'admin-consulta-estado'    => ['AdminController', 'estadoConsulta', 'admin'],
    'admin-consulta-eliminar'  => ['AdminController', 'eliminarConsulta', 'admin'],

    // Avisos de actividad (campana de la barra superior)
    'notificaciones'       => ['NotificacionController', 'resumen', 'api'],
    'notificaciones-leer'  => ['NotificacionController', 'leer', 'api'],
    'notificaciones-borrar' => ['NotificacionController', 'borrar', 'api'],

    // Reportes (usuarios registrados)
    'crear-reporte'   => ['ReporteController', 'crear', 'api'],

    // API
    'usuario-actual'  => ['UsuarioController', 'actual', 'api'],
    'foto-perfil'     => ['UsuarioController', 'foto', 'api'],
    'actualizar-perfil' => ['UsuarioController', 'actualizarPerfil', 'api'],
];
