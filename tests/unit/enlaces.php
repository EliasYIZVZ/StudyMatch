<?php

grupo('Enlaces externos del perfil (EnlaceUsuario::normalizarUrl)');

prueba('acepta perfiles válidos y los normaliza a https', function () {
    esperarIgual('https://www.linkedin.com/in/ana-perez', EnlaceUsuario::normalizarUrl('linkedin', 'https://www.linkedin.com/in/ana-perez'), 'LinkedIn válido');
    esperarIgual('https://linkedin.com/in/ana', EnlaceUsuario::normalizarUrl('linkedin', 'linkedin.com/in/ana'), 'Sin esquema');
    esperarIgual('https://github.com/ana', EnlaceUsuario::normalizarUrl('github', 'http://github.com/ana'), 'http se mejora a https');
    esperarIgual('https://ar.linkedin.com/in/ana', EnlaceUsuario::normalizarUrl('linkedin', 'https://ar.linkedin.com/in/ana'), 'Subdominio permitido');
});

prueba('rechaza esquemas peligrosos', function () {
    foreach (['javascript:alert(1)', 'data:text/html,hola', 'ftp://github.com/ana', 'file:///etc/passwd'] as $url) {
        esperarIgual(null, EnlaceUsuario::normalizarUrl('github', $url), "Aceptó $url");
    }
});

prueba('rechaza dominios que solo se parecen', function () {
    foreach (['https://github.com.malo.example/ana', 'https://notgithub.com/ana', 'https://github.com@malo.example/ana', 'https://malo.example/github.com/ana'] as $url) {
        esperarIgual(null, EnlaceUsuario::normalizarUrl('github', $url), "Aceptó $url");
    }
});

prueba('rechaza la portada, puertos, credenciales, espacios y tipos desconocidos', function () {
    esperarIgual(null, EnlaceUsuario::normalizarUrl('github', 'https://github.com/'), 'Aceptó la portada');
    esperarIgual(null, EnlaceUsuario::normalizarUrl('github', 'https://github.com:8080/ana'), 'Aceptó un puerto');
    esperarIgual(null, EnlaceUsuario::normalizarUrl('github', 'https://user:pass@github.com/ana'), 'Aceptó credenciales');
    esperarIgual(null, EnlaceUsuario::normalizarUrl('github', 'https://github.com/a na'), 'Aceptó espacios');
    esperarIgual(null, EnlaceUsuario::normalizarUrl('facebook', 'https://facebook.com/ana'), 'Aceptó un tipo desconocido');
    esperarIgual(null, EnlaceUsuario::normalizarUrl('github', 'https://github.com/' . str_repeat('a', 300)), 'Aceptó una URL demasiado larga');
});
