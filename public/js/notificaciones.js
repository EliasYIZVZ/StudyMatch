/**
 * STUDY MATCH • Campana de avisos
 *
 * Pinta el contador y la lista de la campana de la barra superior
 * (app/views/partials/campana-avisos.php) con los datos de index.php?r=notificaciones.
 * Se actualiza al cargar la página, al abrir el menú y cada minuto mientras la pestaña está visible.
 *
 * Los avisos de "mensajes sin leer" y "tutorías por valorar" se calculan en el servidor
 * y desaparecen solos al resolverlos. Los demás se guardan: se marcan como leídos al abrirlos,
 * se siguen mostrando y solo se borran si el usuario lo pide (uno por uno, los leídos o todos).
 */
(function () {
  'use strict';

  var INTERVALO_MS = 60000;
  var ESPERA_CONFIRMAR_MS = 4000;

  var contenedor = document.getElementById('campanaAvisos');
  if (!contenedor) return;

  var boton = document.getElementById('campanaBoton');
  var badge = document.getElementById('campanaBadge');
  var lista = document.getElementById('campanaLista');
  var btnMarcarTodos = document.getElementById('campanaMarcarTodos');
  var pie = document.getElementById('campanaPie');
  var btnBorrarLeidos = document.getElementById('campanaBorrarLeidos');
  var btnBorrarTodos = document.getElementById('campanaBorrarTodos');
  var cargando = false;
  var temporizadorConfirmar = null;

  // Icono y color de cada tipo de aviso
  var ICONOS = {
    mensaje:             ['bi-chat-dots-fill', 'text-primary'],
    por_valorar:         ['bi-star-fill', 'text-warning'],
    solicitud_nueva:     ['bi-person-plus-fill', 'text-primary'],
    solicitud_aceptada:  ['bi-check-circle-fill', 'text-success'],
    solicitud_rechazada: ['bi-x-circle-fill', 'text-danger'],
    solicitud_cancelada: ['bi-slash-circle-fill', 'text-secondary'],
    valoracion_recibida: ['bi-star-fill', 'text-warning']
  };

  function crear(etiqueta, clases, texto) {
    var el = document.createElement(etiqueta);
    if (clases) el.className = clases;
    if (texto !== undefined) el.textContent = texto;
    return el;
  }

  // Solo se siguen enlaces internos de la aplicación
  function urlSegura(url) {
    return typeof url === 'string' && url.indexOf('index.php?') === 0 ? url : 'index.php?r=mis-tutorias';
  }

  function pedir(ruta, datos) {
    var opciones = { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' }, keepalive: true };
    if (datos) {
      opciones.method = 'POST';
      opciones.body = new URLSearchParams(datos);
    }
    return fetch('index.php?r=' + ruta, opciones);
  }

  function pintarContador(total) {
    var hay = total > 0;
    badge.textContent = total > 9 ? '9+' : String(total);
    badge.classList.toggle('d-none', !hay);
    var etiqueta = hay ? 'Avisos (' + total + ' sin leer)' : 'Avisos';
    boton.setAttribute('aria-label', etiqueta);
    boton.setAttribute('title', etiqueta);
  }

  function pintarLista(items) {
    lista.textContent = '';

    if (!items.length) {
      var vacio = crear('div', 'text-center text-secondary px-3 py-4');
      vacio.appendChild(crear('i', 'bi bi-bell-slash fs-3 d-block mb-1'));
      vacio.appendChild(crear('span', 'small', 'No tenés avisos por ahora.'));
      lista.appendChild(vacio);
      return;
    }

    items.forEach(function (item) {
      var icono = ICONOS[item.tipo] || ['bi-bell-fill', 'text-secondary'];
      var fila = crear('div', 'campana-fila d-flex align-items-stretch');
      fila.setAttribute('role', 'listitem');

      var enlace = crear('a', 'campana-item flex-grow-1 d-flex align-items-start gap-2 ps-3 pe-2 py-2 text-decoration-none' + (item.leida ? '' : ' sin-leer'));
      enlace.href = urlSegura(item.url);
      if (item.id) enlace.dataset.id = String(item.id);

      enlace.appendChild(crear('i', 'bi ' + icono[0] + ' ' + icono[1] + ' mt-1 flex-shrink-0'));

      var texto = crear('div', 'flex-grow-1');
      texto.appendChild(crear('span', 'campana-texto d-block', item.mensaje));
      if (item.fecha) texto.appendChild(crear('span', 'campana-fecha d-block', item.fecha));
      enlace.appendChild(texto);

      if (!item.leida) {
        var punto = crear('span', 'campana-punto flex-shrink-0 mt-2');
        punto.setAttribute('aria-label', 'Sin leer');
        enlace.appendChild(punto);
      }
      fila.appendChild(enlace);

      // Solo los avisos guardados se pueden borrar
      if (item.id) {
        var borrar = crear('button', 'campana-borrar btn btn-link text-secondary px-2 flex-shrink-0');
        borrar.type = 'button';
        borrar.dataset.id = String(item.id);
        borrar.setAttribute('aria-label', 'Borrar aviso');
        borrar.title = 'Borrar aviso';
        borrar.appendChild(crear('i', 'bi bi-x-lg'));
        fila.appendChild(borrar);
      } else {
        fila.appendChild(crear('span', 'campana-borrar-vacio flex-shrink-0'));
      }

      lista.appendChild(fila);
    });
  }

  function restablecerConfirmacion() {
    clearTimeout(temporizadorConfirmar);
    btnBorrarTodos.textContent = 'Borrar todos';
    btnBorrarTodos.dataset.confirmar = '';
  }

  function actualizar() {
    if (cargando) return Promise.resolve();
    cargando = true;

    return pedir('notificaciones')
      .then(function (r) { return r.ok ? r.json() : Promise.reject(r.status); })
      .then(function (datos) {
        var items = datos.items || [];
        var guardados = items.filter(function (i) { return i.id; });
        pintarContador(datos.sin_leer || 0);
        pintarLista(items);
        btnMarcarTodos.classList.toggle('d-none', !guardados.some(function (i) { return !i.leida; }));
        // Acciones masivas: solo si hay avisos guardados que borrar
        pie.classList.toggle('d-none', guardados.length === 0);
        pie.classList.toggle('d-flex', guardados.length > 0);
        btnBorrarLeidos.classList.toggle('d-none', !guardados.some(function (i) { return i.leida; }));
        restablecerConfirmacion();
      })
      .catch(function () {
        // Sin conexión o sesión vencida: se conserva lo último mostrado
        if (!lista.querySelector('.campana-item')) {
          lista.textContent = '';
          lista.appendChild(crear('p', 'text-secondary small text-center my-4 px-3 mb-0', 'No se pudieron cargar los avisos.'));
        }
      })
      .then(function () { cargando = false; });
  }

  lista.addEventListener('click', function (evento) {
    var objetivo = evento.target.closest ? evento.target : null;
    if (!objetivo) return;

    // Borrar un aviso
    var borrar = objetivo.closest('.campana-borrar');
    if (borrar && borrar.dataset.id) {
      evento.preventDefault();
      pedir('notificaciones-borrar', { id: borrar.dataset.id }).then(actualizar);
      return;
    }

    // Abrir un aviso guardado sin leer: se marca como leído
    // (keepalive: la petición sigue aunque la página cambie)
    var enlace = objetivo.closest('.campana-item');
    if (enlace && enlace.dataset.id && enlace.classList.contains('sin-leer')) {
      pedir('notificaciones-leer', { id: enlace.dataset.id });
    }
  });

  btnMarcarTodos.addEventListener('click', function () {
    pedir('notificaciones-leer', {}).then(actualizar);
  });

  btnBorrarLeidos.addEventListener('click', function () {
    pedir('notificaciones-borrar', { alcance: 'leidas' }).then(actualizar);
  });

  // "Borrar todos" pide un segundo clic para confirmar (se cancela solo a los pocos segundos)
  btnBorrarTodos.addEventListener('click', function () {
    if (btnBorrarTodos.dataset.confirmar !== '1') {
      btnBorrarTodos.dataset.confirmar = '1';
      btnBorrarTodos.textContent = '¿Seguro? Borrar todos';
      temporizadorConfirmar = setTimeout(restablecerConfirmacion, ESPERA_CONFIRMAR_MS);
      return;
    }
    restablecerConfirmacion();
    pedir('notificaciones-borrar', { alcance: 'todas' }).then(actualizar);
  });

  contenedor.addEventListener('show.bs.dropdown', actualizar);
  contenedor.addEventListener('hide.bs.dropdown', restablecerConfirmacion);

  actualizar();
  setInterval(function () {
    if (!document.hidden) actualizar();
  }, INTERVALO_MS);
})();
