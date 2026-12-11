<?php defined('APP_PATH') || exit('Acceso denegado.'); ?>
<?php
/**
 * Admin: bandeja de consultas del formulario de contacto (las envía cualquiera, con o sin cuenta).
 * Espera: $consultas (Consulta::listarParaAdmin), $totalConsultas, $consultasSinLeer,
 * $consultasLeidas, $errorConsultas y $maxListado.
 */
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php require APP_PATH . '/views/partials/csrf-head.php'; ?>
  <title>Study Match - Consultas</title>

  <!-- Script preventivo para evitar parpadeo de modo oscuro -->
  <script>
    (function() {
      const savedTheme = localStorage.getItem('study-match-theme') || 'light';
      document.documentElement.setAttribute('data-bs-theme', savedTheme);
    })();
  </script>

  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

  <link rel="stylesheet" href="public/css/dashboard.css?v=20261210_avisos3">
  <link rel="stylesheet" href="public/css/admin-global.css?v=20261125_responsive">
  <!-- La tabla, las etiquetas de estado y los botones son los mismos que en Reportes -->
  <link rel="stylesheet" href="public/css/admin-reportes.css?v=20261210_valoracion">
  <link rel="stylesheet" href="public/css/popup-simple.css?v=20261113">
</head>
<body class="dashboard-body" data-role="admin">

  <?php $sidebarAdminActivo = 'consultas'; require APP_PATH . '/views/partials/sidebar-admin.php'; ?>

  <div class="dashboard-main-wrapper">

    <header class="topbar-header px-3 px-md-4 py-3 sticky-top">
      <div class="d-flex align-items-center justify-content-between gap-3">
        <div class="d-flex align-items-center gap-3 flex-grow-1" style="max-width: 650px;">
          <button id="btnToggleSidebar" class="btn btn-light border text-secondary p-2 rounded-3" title="Expandir/Contraer menú lateral">
            <i class="bi bi-layout-sidebar fs-5"></i>
          </button>
          <div>
            <nav aria-label="breadcrumb">
              <ol class="breadcrumb mb-0" style="font-size: 0.72rem;">
                <li class="breadcrumb-item"><a href="index.php?r=admin" class="text-decoration-none text-muted">Administración</a></li>
                <li class="breadcrumb-item active text-danger fw-semibold" aria-current="page">Consultas</li>
              </ol>
            </nav>
            <h1 class="h6 fw-bold mb-0 text-dark" style="text-shadow: none;">Consultas de contacto</h1>
          </div>
        </div>

        <div class="d-flex align-items-center gap-2">
          <button id="btnToggleTheme" class="btn btn-light border text-secondary p-2 rounded-3" title="Alternar Modo Claro / Oscuro" onclick="toggleTemaModo()">
            <i class="bi bi-moon-stars" id="themeIcon"></i>
          </button>

          <div class="dropdown">
            <button class="btn p-1 border-0 d-flex align-items-center gap-2 rounded-pill hover-bg-light" type="button" data-bs-toggle="dropdown" aria-expanded="false">
              <div class="avatar-user-display avatar-admin">AD</div>
              <div class="d-none d-md-block text-start lh-1 pe-1">
                <span class="d-block fw-bold text-dark small"><?= $e($adminNombre) ?></span>
                <span class="text-secondary" style="font-size: 0.72rem;"><?= $e($adminRol) ?></span>
              </div>
              <i class="bi bi-chevron-down text-secondary small d-none d-md-inline"></i>
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 p-2 mt-2" style="min-width: 250px;">
              <li class="px-3 py-2 border-bottom mb-1 bg-light rounded-3">
                <div class="fw-bold text-dark"><?= $e($adminNombre) ?></div>
                <div class="text-secondary small text-truncate"><?= $e($adminEmail) ?></div>
                <div class="mt-1"><span class="badge bg-dark text-white" style="font-size: 0.65rem;">Superadministrador</span></div>
              </li>
              <li>
                <a class="dropdown-item text-danger rounded-3 py-2 d-flex align-items-center gap-2" href="index.php?r=logout">
                  <i class="bi bi-box-arrow-left fs-6"></i><span>Cerrar sesión</span>
                </a>
              </li>
            </ul>
          </div>
        </div>
      </div>
    </header>

    <main class="container-fluid p-4 view-fade">

      <div class="card border-0 shadow-sm rounded-4 p-4 mb-4 text-white"
           style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 65%, #0e7490 100%);">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
          <div>
            <span class="badge rounded-pill px-3 py-1 small fw-semibold mb-2 d-inline-flex align-items-center gap-2"
                  style="background-color: rgba(6, 182, 212, 0.25); color: #a5f3fc; border: 1px solid rgba(6, 182, 212, 0.4);">
              <i class="bi bi-envelope-fill"></i> Formulario público de contacto
            </span>
            <h1 class="h3 fw-bold mb-1 text-white" style="text-shadow: none;">Consultas recibidas</h1>
            <p class="text-white text-opacity-75 small mb-0">
              Mensajes de personas que escribieron desde la página de contacto, tengan cuenta o no. Para responder se abre tu programa de correo con el mensaje ya dirigido a quien consultó.
            </p>
          </div>
          <button type="button" class="btn btn-outline-light rounded-pill btn-sm px-3 fw-semibold shadow-sm d-inline-flex align-items-center gap-2" id="btnTodasLeidas" onclick="marcarTodasLeidas()">
            <i class="bi bi-check2-all"></i><span>Marcar todas como leídas</span>
          </button>
        </div>
      </div>

      <!-- Resumen -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
          <div class="card border-0 shadow-sm rounded-4 h-100 stat-card"><div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon stat-icon--blue"><i class="bi bi-envelope-fill"></i></span>
            <div><div class="stat-value" id="statTotal"><?= (int) $totalConsultas ?></div><div class="stat-label">Consultas</div></div>
          </div></div>
        </div>
        <div class="col-6 col-xl-3">
          <div class="card border-0 shadow-sm rounded-4 h-100 stat-card"><div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon stat-icon--amber"><i class="bi bi-envelope-exclamation-fill"></i></span>
            <div><div class="stat-value" id="statSinLeer"><?= (int) $consultasSinLeer ?></div><div class="stat-label">Sin leer</div></div>
          </div></div>
        </div>
        <div class="col-6 col-xl-3">
          <div class="card border-0 shadow-sm rounded-4 h-100 stat-card"><div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon stat-icon--green"><i class="bi bi-envelope-open-fill"></i></span>
            <div><div class="stat-value" id="statLeidas"><?= (int) $consultasLeidas ?></div><div class="stat-label">Leídas</div></div>
          </div></div>
        </div>
      </div>

      <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">

        <div class="p-4 border-bottom">
          <div class="mb-3">
            <h5 class="fw-bold mb-0">Todas las consultas</h5>
            <span class="text-secondary small">Las más recientes primero<?= (int) $totalConsultas >= (int) $maxListado ? ' (se muestran las últimas ' . (int) $maxListado . ')' : '' ?></span>
          </div>

          <div class="row g-2 align-items-center">
            <div class="col-12 col-lg">
              <div class="position-relative">
                <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-secondary"></i>
                <input type="text" id="consultaSearchInput" class="form-control rounded-pill ps-5 py-2 search-input-wide shadow-none"
                       placeholder="Buscar por nombre, correo, asunto o mensaje...">
              </div>
            </div>
            <div class="col-6 col-lg-auto">
              <select id="filtroLectura" class="form-select rounded-pill filtro-select shadow-none" aria-label="Filtrar por lectura">
                <option value="">Todas</option>
                <option value="nueva">Sin leer</option>
                <option value="leida">Leídas</option>
              </select>
            </div>
            <div class="col-6 col-lg-auto">
              <button type="button" class="btn btn-outline-secondary rounded-pill btn-sm px-3 fw-semibold d-inline-flex align-items-center justify-content-center gap-2 w-100" onclick="restablecerFiltrosConsultas()">
                <i class="bi bi-funnel"></i><span>Limpiar</span>
              </button>
            </div>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-reportes align-middle mb-0" id="tablaConsultas">
            <thead>
              <tr>
                <th scope="col" style="min-width: 200px;">Remitente</th>
                <th scope="col" style="min-width: 220px;">Asunto</th>
                <th scope="col" style="min-width: 240px;">Mensaje</th>
                <th scope="col" style="width: 130px;">Fecha</th>
                <th scope="col" style="width: 110px;">Estado</th>
                <th scope="col" class="text-end" style="width: 120px;">Acción</th>
              </tr>
            </thead>
            <tbody id="tablaConsultasBody">
              <?php foreach ($consultas as $c): ?>
                <?php $nueva = (int) $c['leida'] === 0; ?>
                <tr class="consulta-row<?= $nueva ? '' : ' fila-resuelta' ?>"
                    id="row-consulta-<?= (int) $c['id_consulta'] ?>"
                    data-id="<?= (int) $c['id_consulta'] ?>"
                    data-estado="<?= $nueva ? 'nueva' : 'leida' ?>"
                    data-nombre="<?= $e($c['nombre_usuario']) ?>"
                    data-correo="<?= $e($c['correo_usuario']) ?>"
                    data-motivo="<?= $e($c['motivo']) ?>"
                    data-asunto="<?= $e($c['asunto']) ?>"
                    data-mensaje="<?= $e($c['mensaje']) ?>"
                    data-fecha="<?= $e(Vista::fecha($c['fecha_consulta'])) ?>">
                  <td>
                    <div class="d-flex flex-column">
                      <span class="fw-semibold text-truncate" style="max-width: 220px;"><?= $e($c['nombre_usuario']) ?></span>
                      <span class="text-secondary text-truncate" style="font-size: 0.76rem; max-width: 220px;"><?= $e($c['correo_usuario']) ?></span>
                    </div>
                  </td>
                  <td>
                    <div class="d-flex flex-column">
                      <span class="text-truncate<?= $nueva ? ' fw-semibold' : '' ?>" style="max-width: 260px;"><?= $e($c['asunto'] !== null && $c['asunto'] !== '' ? $c['asunto'] : '(sin asunto)') ?></span>
                      <?php if ($c['motivo'] !== null && $c['motivo'] !== ''): ?>
                        <span class="text-secondary text-truncate" style="font-size: 0.76rem; max-width: 260px;"><?= $e($c['motivo']) ?></span>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td><span class="d-inline-block text-truncate small" style="max-width: 320px;"><?= $e($c['mensaje']) ?></span></td>
                  <td><span class="text-secondary small text-nowrap"><?= $e(Vista::fecha($c['fecha_consulta'])) ?></span></td>
                  <td class="estado-badge-slot">
                    <?php if ($nueva): ?>
                      <span class="badge-estado estado-pendiente"><i class="bi bi-envelope-fill"></i>Nueva</span>
                    <?php else: ?>
                      <span class="badge-estado estado-finalizado"><i class="bi bi-envelope-open"></i>Leída</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end">
                    <button type="button" class="btn btn-sm btn-outline-primary btn-action-pill d-inline-flex align-items-center justify-content-center gap-1"
                            onclick="abrirConsulta(<?= (int) $c['id_consulta'] ?>)">
                      <i class="bi bi-book"></i><span>Leer</span>
                    </button>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <?php if ($errorConsultas): ?>
            <div class="p-5 text-center">
              <i class="bi bi-exclamation-triangle text-warning fs-1 d-block mb-2"></i>
              <p class="text-secondary mb-0">No se pudieron cargar las consultas. ¿Están aplicadas las migraciones pendientes? Se actualiza con <code>sql\migrar.bat</code>.</p>
            </div>
          <?php endif; ?>

          <div id="emptySearchConsultas" class="p-5 text-center text-secondary d-none">
            <i class="bi bi-inbox text-info fs-2 d-block mb-2"></i>
            <h6 class="fw-bold mb-1"><?= empty($consultas) && !$errorConsultas ? 'Todavía no hay consultas' : 'Sin consultas que coincidan' ?></h6>
            <p class="small mb-0">Aparecen cuando alguien completa el formulario de la página de contacto.</p>
          </div>
        </div>

        <div class="card-footer border-top px-4 py-3 d-flex align-items-center justify-content-between flex-wrap gap-3" id="paginacionConsultasCard">
          <div class="text-secondary small" id="paginacionConsultasInfo"></div>
          <nav aria-label="Navegación de consultas">
            <ul class="pagination pagination-sm mb-0" id="paginacionConsultasControles"></ul>
          </nav>
        </div>

      </div>
    </main>
  </div>

  <!-- Lectura de una consulta -->
  <div class="modal fade" id="modalConsulta" tabindex="-1" aria-labelledby="modalConsultaTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
      <div class="modal-content rounded-4 border-0 shadow-lg">
        <div class="modal-header border-0 pb-0">
          <div class="min-w-0">
            <h2 class="h5 fw-bold mb-1 text-break" id="modalConsultaTitulo"></h2>
            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle rounded-pill d-none" id="modalConsultaMotivo"></span>
          </div>
          <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
        </div>
        <div class="modal-body">
          <dl class="row small mb-3">
            <dt class="col-sm-3 text-secondary fw-semibold">De</dt>
            <dd class="col-sm-9 mb-1 text-break" id="modalConsultaNombre"></dd>
            <dt class="col-sm-3 text-secondary fw-semibold">Correo</dt>
            <dd class="col-sm-9 mb-1 text-break" id="modalConsultaCorreo"></dd>
            <dt class="col-sm-3 text-secondary fw-semibold">Recibida</dt>
            <dd class="col-sm-9 mb-0" id="modalConsultaFecha"></dd>
          </dl>
          <div class="p-3 rounded-3 border bg-body-tertiary" id="modalConsultaMensaje" style="white-space: pre-wrap; overflow-wrap: anywhere;"></div>
        </div>
        <div class="modal-footer border-0 flex-wrap gap-2">
          <button type="button" class="btn btn-outline-danger rounded-pill btn-sm px-3 fw-semibold me-auto d-inline-flex align-items-center gap-2" id="btnEliminarConsulta">
            <i class="bi bi-trash"></i><span>Eliminar</span>
          </button>
          <button type="button" class="btn btn-outline-secondary rounded-pill btn-sm px-3 fw-semibold d-inline-flex align-items-center gap-2" id="btnAlternarLectura">
            <i class="bi bi-envelope"></i><span>Marcar como no leída</span>
          </button>
          <a class="btn btn-primary rounded-pill btn-sm px-3 fw-semibold d-inline-flex align-items-center gap-2" id="btnResponder" href="#">
            <i class="bi bi-reply"></i><span>Responder por correo</span>
          </a>
        </div>
      </div>
    </div>
  </div>

  <!-- Pop-up simple: confirmaciones y avisos -->
  <div class="modal fade popup-simple" id="popupSimple" tabindex="-1" aria-labelledby="popupSimpleTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
      <div class="modal-content popup-simple-content">
        <div class="popup-simple-cuerpo">
          <h2 class="popup-simple-titulo" id="popupSimpleTitulo"></h2>
          <p class="popup-simple-texto" id="popupSimpleTexto"></p>
          <div class="popup-simple-acciones">
            <button type="button" class="btn popup-simple-boton" id="popupSimpleCancelar" data-bs-dismiss="modal">Cancelar</button>
            <button type="button" class="btn popup-simple-boton popup-simple-boton--principal" id="popupSimpleConfirmar">Aceptar</button>
          </div>
        </div>
      </div>
    </div>
  </div>

  <div class="toast-container position-fixed bottom-0 end-0 p-3" style="z-index: 1090;">
    <div id="toastAdminConsultas" class="toast align-items-center text-bg-dark border-0 rounded-4 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
      <div class="d-flex">
        <div class="toast-body d-flex align-items-center gap-2">
          <i class="bi bi-check-circle-fill text-success fs-5"></i>
          <span data-toast-mensaje>Acción procesada correctamente.</span>
        </div>
        <button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Cerrar"></button>
      </div>
    </div>
  </div>

  <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
  <script src="public/js/sidebar.js?v=20261125_admin"></script>
  <script src="public/js/admin.js?v=20261125_admin"></script>
  <script>
    const ITEMS_POR_PAGINA = 10;
    let paginaActual = 1;
    let consultaAbierta = null;

    const buscador = document.getElementById('consultaSearchInput');
    const filtroLectura = document.getElementById('filtroLectura');

    function filasConsultas() {
      return Array.from(document.querySelectorAll('#tablaConsultasBody .consulta-row'));
    }

    function actualizarTabla() {
      const filas = filasConsultas();
      const consulta = buscador.value.toLowerCase().trim();
      const filtro = filtroLectura.value;

      const coincidentes = filas.filter(fila =>
        (!consulta || fila.textContent.toLowerCase().includes(consulta) || (fila.dataset.mensaje || '').toLowerCase().includes(consulta))
        && (!filtro || fila.dataset.estado === filtro)
      );

      const total = coincidentes.length;
      const totalPaginas = Math.max(1, Math.ceil(total / ITEMS_POR_PAGINA));
      paginaActual = Math.min(Math.max(1, paginaActual), totalPaginas);

      const inicio = (paginaActual - 1) * ITEMS_POR_PAGINA;
      const visibles = new Set(coincidentes.slice(inicio, inicio + ITEMS_POR_PAGINA));
      filas.forEach(fila => { fila.style.display = visibles.has(fila) ? '' : 'none'; });

      document.getElementById('emptySearchConsultas').classList.toggle('d-none', total > 0);
      document.getElementById('tablaConsultas').classList.toggle('d-none', total === 0);
      document.getElementById('paginacionConsultasCard').classList.toggle('d-none', total === 0);
      document.getElementById('paginacionConsultasInfo').innerHTML = total === 0
        ? ''
        : `Mostrando <strong>${inicio + 1} - ${Math.min(inicio + ITEMS_POR_PAGINA, total)}</strong> de <strong>${total}</strong> consultas`;

      dibujarPaginacion(totalPaginas);
    }

    function dibujarPaginacion(totalPaginas) {
      const ul = document.getElementById('paginacionConsultasControles');
      ul.innerHTML = '';
      if (totalPaginas <= 1) return;

      const item = (texto, pagina, opciones) => {
        const o = opciones || {};
        const li = document.createElement('li');
        li.className = 'page-item' + (o.activo ? ' active' : '') + (o.deshabilitado ? ' disabled' : '');
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'page-link ' + (o.clase || '');
        b.textContent = texto;
        b.addEventListener('click', () => { paginaActual = pagina; actualizarTabla(); });
        li.appendChild(b);
        ul.appendChild(li);
      };

      item('Anterior', paginaActual - 1, { deshabilitado: paginaActual <= 1, clase: 'rounded-start-pill px-3' });
      for (let p = 1; p <= totalPaginas; p++) item(String(p), p, { activo: p === paginaActual });
      item('Siguiente', paginaActual + 1, { deshabilitado: paginaActual >= totalPaginas, clase: 'rounded-end-pill px-3' });
    }

    buscador.addEventListener('input', () => { paginaActual = 1; actualizarTabla(); });
    filtroLectura.addEventListener('change', () => { paginaActual = 1; actualizarTabla(); });

    function restablecerFiltrosConsultas() {
      buscador.value = '';
      filtroLectura.value = '';
      paginaActual = 1;
      actualizarTabla();
    }

    // Pop-up simple (reemplaza a confirm() y alert())
    function mostrarPopup(titulo, texto, opciones) {
      const o = Object.assign({ conCancelar: false, textoConfirmar: 'Aceptar' }, opciones || {});
      const el = document.getElementById('popupSimple');
      const btnConfirmar = document.getElementById('popupSimpleConfirmar');
      let confirmado = false;

      document.getElementById('popupSimpleTitulo').textContent = titulo;
      document.getElementById('popupSimpleTexto').textContent = texto;
      document.getElementById('popupSimpleCancelar').classList.toggle('d-none', !o.conCancelar);
      btnConfirmar.textContent = o.textoConfirmar;

      return new Promise(resolve => {
        const alConfirmar = () => { confirmado = true; bootstrap.Modal.getInstance(el).hide(); };
        btnConfirmar.addEventListener('click', alConfirmar, { once: true });
        el.addEventListener('hidden.bs.modal', () => {
          btnConfirmar.removeEventListener('click', alConfirmar);
          resolve(o.conCancelar ? confirmado : true);
        }, { once: true });
        bootstrap.Modal.getOrCreateInstance(el).show();
      });
    }

    function enviar(ruta, datos) {
      const cuerpo = new FormData();
      Object.keys(datos).forEach(k => cuerpo.append(k, datos[k]));
      return fetch('index.php?r=' + ruta, { method: 'POST', body: cuerpo }).then(res => res.json());
    }

    // Refleja el estado de lectura en la fila, las tarjetas de resumen y el contador del menú
    function pintarLectura(id, leida) {
      const fila = document.getElementById('row-consulta-' + id);
      if (!fila) return;

      fila.dataset.estado = leida ? 'leida' : 'nueva';
      fila.classList.toggle('fila-resuelta', leida);
      fila.querySelector('.estado-badge-slot').innerHTML = leida
        ? '<span class="badge-estado estado-finalizado"><i class="bi bi-envelope-open"></i>Leída</span>'
        : '<span class="badge-estado estado-pendiente"><i class="bi bi-envelope-fill"></i>Nueva</span>';
      fila.querySelectorAll('td:nth-child(2) > div > span:first-child').forEach(s => s.classList.toggle('fw-semibold', !leida));
      actualizarContadores();
    }

    function actualizarContadores() {
      const filas = filasConsultas();
      const sinLeer = filas.filter(f => f.dataset.estado === 'nueva').length;
      document.getElementById('statTotal').textContent = filas.length;
      document.getElementById('statSinLeer').textContent = sinLeer;
      document.getElementById('statLeidas').textContent = filas.length - sinLeer;

      const insignia = document.getElementById('badgeSidebarConsultas');
      if (insignia) {
        insignia.textContent = sinLeer;
        insignia.classList.toggle('d-none', sinLeer === 0);
      }
      actualizarTabla();
    }

    function abrirConsulta(id) {
      const fila = document.getElementById('row-consulta-' + id);
      if (!fila) return;
      consultaAbierta = id;
      const d = fila.dataset;

      document.getElementById('modalConsultaTitulo').textContent = d.asunto || '(sin asunto)';
      const motivo = document.getElementById('modalConsultaMotivo');
      motivo.textContent = d.motivo || '';
      motivo.classList.toggle('d-none', !d.motivo);
      document.getElementById('modalConsultaNombre').textContent = d.nombre;
      document.getElementById('modalConsultaCorreo').textContent = d.correo;
      document.getElementById('modalConsultaFecha').textContent = d.fecha;
      document.getElementById('modalConsultaMensaje').textContent = d.mensaje;
      document.getElementById('btnResponder').href = 'mailto:' + encodeURIComponent(d.correo).replace(/%40/g, '@')
        + '?subject=' + encodeURIComponent('Re: ' + (d.asunto || 'Tu consulta a Study Match'));
      pintarBotonLectura();

      bootstrap.Modal.getOrCreateInstance(document.getElementById('modalConsulta')).show();

      // Abrirla equivale a leerla
      if (d.estado === 'nueva') cambiarLectura(id, true, true);
    }

    function pintarBotonLectura() {
      const fila = document.getElementById('row-consulta-' + consultaAbierta);
      const leida = fila && fila.dataset.estado === 'leida';
      const boton = document.getElementById('btnAlternarLectura');
      boton.querySelector('span').textContent = leida ? 'Marcar como no leída' : 'Marcar como leída';
      boton.querySelector('i').className = 'bi ' + (leida ? 'bi-envelope' : 'bi-envelope-open');
    }

    function cambiarLectura(id, leida, silencioso) {
      enviar('admin-consulta-estado', { id_consulta: id, accion: leida ? 'leida' : 'no_leida' })
        .then(data => {
          if (!data.ok) { mostrarPopup('Aviso', data.error || 'No se pudo actualizar la consulta.'); return; }
          pintarLectura(id, leida);
          if (consultaAbierta === id) pintarBotonLectura();
          if (!silencioso) mostrarToast(leida ? 'Consulta marcada como leída.' : 'Consulta marcada como no leída.');
        })
        .catch(() => mostrarPopup('Aviso', 'Error al comunicar con el servidor.'));
    }

    document.getElementById('btnAlternarLectura').addEventListener('click', () => {
      const fila = document.getElementById('row-consulta-' + consultaAbierta);
      if (fila) cambiarLectura(consultaAbierta, fila.dataset.estado !== 'leida', false);
    });

    document.getElementById('btnEliminarConsulta').addEventListener('click', () => {
      const id = consultaAbierta;
      const modal = bootstrap.Modal.getInstance(document.getElementById('modalConsulta'));
      modal.hide();
      document.getElementById('modalConsulta').addEventListener('hidden.bs.modal', () => {
        mostrarPopup('Eliminar consulta', 'Se borra de forma definitiva y no se puede recuperar. ¿Ya la respondiste o no la necesitás?', {
          conCancelar: true,
          textoConfirmar: 'Eliminar'
        }).then(confirmado => { if (confirmado) eliminarConsulta(id); });
      }, { once: true });
    });

    function eliminarConsulta(id) {
      enviar('admin-consulta-eliminar', { id_consulta: id })
        .then(data => {
          if (!data.ok) { mostrarPopup('Aviso', data.error || 'No se pudo eliminar la consulta.'); return; }
          const fila = document.getElementById('row-consulta-' + id);
          if (fila) fila.remove();
          actualizarContadores();
          mostrarToast(data.mensaje);
        })
        .catch(() => mostrarPopup('Aviso', 'Error al comunicar con el servidor.'));
    }

    function marcarTodasLeidas() {
      if (!filasConsultas().some(f => f.dataset.estado === 'nueva')) {
        mostrarToast('No hay consultas sin leer.');
        return;
      }
      enviar('admin-consulta-estado', { accion: 'todas_leidas' })
        .then(data => {
          if (!data.ok) { mostrarPopup('Aviso', data.error || 'No se pudieron marcar las consultas.'); return; }
          filasConsultas().forEach(f => pintarLectura(f.dataset.id, true));
          mostrarToast('Todas las consultas quedaron como leídas.');
        })
        .catch(() => mostrarPopup('Aviso', 'Error al comunicar con el servidor.'));
    }

    document.addEventListener('DOMContentLoaded', actualizarTabla);
  </script>
</body>
</html>
