/**
 * STUDY MATCH • Token CSRF en las peticiones fetch
 *
 * Toda petición fetch que modifica datos (POST, PUT, PATCH, DELETE) al mismo sitio
 * lleva la cabecera X-CSRF-Token con el token de <meta name="csrf-token">.
 * Los formularios HTML llevan el token en un campo oculto (PHP: Csrf::campo()).
 * Debe cargarse antes que los demás scripts de la página.
 */
(function () {
  'use strict';

  var meta = document.querySelector('meta[name="csrf-token"]');
  var token = meta ? meta.getAttribute('content') : '';
  if (!token || typeof window.fetch !== 'function') return;

  var fetchOriginal = window.fetch;
  var SEGUROS = ['GET', 'HEAD', 'OPTIONS'];

  window.fetch = function (entrada, opciones) {
    var esRequest = typeof Request !== 'undefined' && entrada instanceof Request;
    var metodo = String((opciones && opciones.method) || (esRequest ? entrada.method : 'GET')).toUpperCase();

    if (SEGUROS.indexOf(metodo) === -1) {
      var destino;
      try {
        destino = new URL(esRequest ? entrada.url : String(entrada), window.location.href);
      } catch (e) {
        destino = null;
      }

      // Solo al propio sitio: el token no debe viajar a otros dominios
      if (destino && destino.origin === window.location.origin) {
        opciones = Object.assign({}, opciones);
        var cabeceras = new Headers(opciones.headers || (esRequest ? entrada.headers : undefined));
        cabeceras.set('X-CSRF-Token', token);
        opciones.headers = cabeceras;
      }
    }

    return fetchOriginal.call(this, entrada, opciones);
  };
})();
