<?php

grupo('Protección CSRF (app/core/Csrf.php)');

function csrfRestaurar()
{
    $_SESSION = [];
    $_POST = [];
    unset($_SERVER['HTTP_X_CSRF_TOKEN'], $_SERVER['HTTP_ORIGIN'], $_SERVER['HTTP_HOST']);
}

prueba('el token es largo, estable dentro de la sesión y se renueva con renovar()', function () {
    csrfRestaurar();
    $a = Csrf::token();
    esperar(strlen($a) >= 32, 'El token es demasiado corto');
    esperarIgual($a, Csrf::token(), 'El token cambió dentro de la misma sesión');
    Csrf::renovar();
    esperar($a !== Csrf::token(), 'renovar() no generó un token nuevo');
});

prueba('sin token en la sesión nada es válido', function () {
    csrfRestaurar();
    $_POST['csrf_token'] = 'x';
    esperar(!Csrf::esValido(), 'Aceptó un token sin sesión');
});

prueba('acepta el token por campo de formulario o por cabecera, y rechaza otro valor', function () {
    csrfRestaurar();
    $t = Csrf::token();
    esperar(!Csrf::esValido(), 'Aceptó un POST sin token');
    $_POST['csrf_token'] = $t;
    esperar(Csrf::esValido(), 'Rechazó el token del formulario');
    $_POST = [];
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $t;
    esperar(Csrf::esValido(), 'Rechazó el token de la cabecera');
    $_SERVER['HTTP_X_CSRF_TOKEN'] = $t . 'x';
    esperar(!Csrf::esValido(), 'Aceptó un token distinto');
    $_POST['csrf_token'] = ['arreglo'];
    unset($_SERVER['HTTP_X_CSRF_TOKEN']);
    esperar(!Csrf::esValido(), 'Aceptó un token que no es texto');
});

prueba('el origen debe ser el mismo sitio (y se tolera si el navegador no lo envía)', function () {
    csrfRestaurar();
    $_SERVER['HTTP_HOST'] = 'localhost';
    esperar(Csrf::origenValido(), 'Rechazó una petición sin cabecera Origin');
    $_SERVER['HTTP_ORIGIN'] = 'http://localhost';
    esperar(Csrf::origenValido(), 'Rechazó el mismo origen');
    $_SERVER['HTTP_ORIGIN'] = 'http://sitio-malo.example';
    esperar(!Csrf::origenValido(), 'Aceptó otro origen');
    $_SERVER['HTTP_ORIGIN'] = 'http://localhost.sitio-malo.example';
    esperar(!Csrf::origenValido(), 'Aceptó un dominio que solo empieza igual');
    $_SERVER['HTTP_ORIGIN'] = 'null';
    esperar(!Csrf::origenValido(), 'Aceptó el origen "null"');
    csrfRestaurar();
});
