<?php defined('APP_PATH') || exit('Acceso denegado.'); ?>
<?php
/**
 * Admin: moderación de valoraciones de tutores.
 * Espera: $valoraciones (Valoracion::listarParaAdmin), $totalValoraciones,
 * $valoracionesVisibles, $valoracionesOcultas y $errorValoraciones.
 */
$e = function ($v) { return htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8'); };
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <?php require APP_PATH . '/views/partials/csrf-head.php'; ?>
  <title>Study Match - Valoraciones</title>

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

  <?php $sidebarAdminActivo = 'valoraciones'; require APP_PATH . '/views/partials/sidebar-admin.php'; ?>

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
                <li class="breadcrumb-item active text-danger fw-semibold" aria-current="page">Valoraciones</li>
              </ol>
            </nav>
            <h1 class="h6 fw-bold mb-0 text-dark" style="text-shadow: none;">Valoraciones de tutores</h1>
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
           style="background: linear-gradient(135deg, #0f172a 0%, #1e293b 65%, #92400e 100%);">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
          <div>
            <span class="badge rounded-pill px-3 py-1 small fw-semibold mb-2 d-inline-flex align-items-center gap-2"
                  style="background-color: rgba(245, 158, 11, 0.25); color: #fde68a; border: 1px solid rgba(245, 158, 11, 0.4);">
              <i class="bi bi-star-fill"></i> Reputación de los tutores
            </span>
            <h1 class="h3 fw-bold mb-1 text-white" style="text-shadow: none;">Moderación de valoraciones</h1>
            <p class="text-white text-opacity-75 small mb-0">
              Una valoración oculta deja de mostrarse en el perfil del tutor y de contar en su promedio. Podés volver a mostrarla cuando quieras.
            </p>
          </div>
          <a href="index.php?r=admin-reportes" class="btn btn-outline-light rounded-pill btn-sm px-3 fw-semibold shadow-sm d-inline-flex align-items-center gap-2">
            <i class="bi bi-flag"></i><span>Ver reportes</span>
          </a>
        </div>
      </div>

      <!-- Resumen -->
      <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
          <div class="card border-0 shadow-sm rounded-4 h-100 stat-card"><div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon stat-icon--blue"><i class="bi bi-star-fill"></i></span>
            <div><div class="stat-value" id="statTotal"><?= (int) $totalValoraciones ?></div><div class="stat-label">Valoraciones</div></div>
          </div></div>
        </div>
        <div class="col-6 col-xl-3">
          <div class="card border-0 shadow-sm rounded-4 h-100 stat-card"><div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon stat-icon--green"><i class="bi bi-eye-fill"></i></span>
            <div><div class="stat-value" id="statVisibles"><?= (int) $valoracionesVisibles ?></div><div class="stat-label">Visibles</div></div>
          </div></div>
        </div>
        <div class="col-6 col-xl-3">
          <div class="card border-0 shadow-sm rounded-4 h-100 stat-card"><div class="card-body d-flex align-items-center gap-3">
            <span class="stat-icon stat-icon--slate"><i class="bi bi-eye-slash-fill"></i></span>
            <div><div class="stat-value" id="statOcultas"><?= (int) $valoracionesOcultas ?></div><div class="stat-label">Ocultas</div></div>
          </div></div>
        </div>
      </div>

      <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4">

        <div class="p-4 border-bottom">
          <div class="mb-3">
            <h5 class="fw-bold mb-0">Todas las valoraciones</h5>
            <span class="text-secondary small">Las más recientes primero</span>
          </div>

          <div class="row g-2 align-items-center">
            <div class="col-12 col-lg">
              <div class="position-relative">
                <i class="bi bi-search position-absolute top-50 start-0 translate-middle-y ms-3 text-secondary"></i>
                <input type="text" id="valoracionSearchInput" class="form-control rounded-pill ps-5 py-2 search-input-wide shadow-none"
                       placeholder="Buscar por tutor, alumno, materia o comentario...">
              </div>
            </div>
            <div class="col-6 col-lg-auto">
              <select id="filtroVisibilidad" class="form-select rounded-pill filtro-select shadow-none" aria-label="Filtrar por visibilidad">
                <option value="">Todas</option>
                <option value="visible">Visibles</option>
                <option value="oculta">Ocultas</option>
                <option value="reportada">Con reportes pendientes</option>
              </select>
            </div>
            <div class="col-6 col-lg-auto">
              <button type="button" class="btn btn-outline-secondary rounded-pill btn-sm px-3 fw-semibold d-inline-flex align-items-center justify-content-center gap-2 w-100" onclick="restablecerFiltrosValoraciones()">
                <i class="bi bi-funnel"></i><span>Limpiar</span>
              </button>
            </div>
          </div>
        </div>

        <div class="table-responsive">
          <table class="table table-reportes align-middle mb-0" id="tablaValoraciones">
            <thead>
              <tr>
                <th scope="col" style="min-width: 170px;">Tutor</th>
                <th scope="col" style="min-width: 150px;">Alumno</th>
                <th scope="col" style="width: 130px;">Puntaje</th>
                <th scope="col" style="min-width: 240px;">Comentario</th>
                <th scope="col" style="width: 110px;">Fecha</th>
                <th scope="col" style="width: 130px;">Estado</th>
                <th scope="col" class="text-end" style="width: 140px;">Acción</th>
              </tr>
            </thead>
            <tbody id="tablaValoracionesBody">
              <?php foreach ($valoraciones as $v): ?>
                <?php
                  $oculta = (int) $v['visible'] === 0;
                  $reportada = (int) $v['reportes_pendientes'] > 0;
                  $tieneComentario = $v['comentario'] !== null && $v['comentario'] !== '';
                ?>
                <tr class="valoracion-row<?= $oculta ? ' fila-resuelta' : '' ?>"
                    id="row-valoracion-<?= (int) $v['id_valoracion'] ?>"
                    data-id="<?= (int) $v['id_valoracion'] ?>"
                    data-estado="<?= $oculta ? 'oculta' : 'visible' ?>"
                    data-reportada="<?= $reportada ? '1' : '0' ?>">
                  <td>
                    <div class="d-flex flex-column">
                      <span class="fw-semibold text-truncate" style="max-width: 200px;"><?= $e($v['tutor']) ?></span>
                      <span class="text-secondary text-truncate" style="font-size: 0.76rem; max-width: 200px;"><?= $e($v['materia']) ?></span>
                    </div>
                  </td>
                  <td><span class="text-truncate d-inline-block" style="max-width: 170px;"><?= $e($v['alumno']) ?></span></td>
                  <td>
                    <?= Vista::estrellas($v['puntaje']) ?>
                    <span class="visually-hidden"><?= (int) $v['puntaje'] ?> de 5</span>
                  </td>
                  <td>
                    <?php if ($tieneComentario): ?>
                      <span class="d-inline-block text-truncate small" style="max-width: 300px;" title="<?= $e($v['comentario']) ?>"><?= $e($v['comentario']) ?></span>
                    <?php else: ?>
                      <span class="small text-secondary fst-italic">Sin comentario</span>
                    <?php endif; ?>
                    <?php if ($reportada): ?>
                      <span class="badge-estado estado-pendiente ms-1" title="Reportes pendientes de revisión"><i class="bi bi-flag-fill"></i><?= (int) $v['reportes_pendientes'] ?></span>
                    <?php endif; ?>
                  </td>
                  <td><span class="text-secondary small text-nowrap"><?= $e(Vista::fecha($v['fecha'], 'd/m/Y')) ?></span></td>
                  <td class="estado-badge-slot">
                    <?php if ($oculta): ?>
                      <span class="badge-estado estado-rechazado"><i class="bi bi-eye-slash"></i>Oculta</span>
                    <?php else: ?>
                      <span class="badge-estado estado-finalizado"><i class="bi bi-eye"></i>Visible</span>
                    <?php endif; ?>
                  </td>
                  <td class="text-end acciones-slot">
                    <?php if ($oculta): ?>
                      <button type="button" class="btn btn-sm btn-outline-secondary btn-action-pill d-inline-flex align-items-center justify-content-center gap-1"
                              onclick="moderarValoracion(<?= (int) $v['id_valoracion'] ?>, 'mostrar')">
                        <i class="bi bi-eye"></i><span>Mostrar</span>
                      </button>
                    <?php else: ?>
                      <button type="button" class="btn btn-sm btn-outline-danger btn-action-pill d-inline-flex align-items-center justify-content-center gap-1"
                              onclick="confirmarOcultar(<?= (int) $v['id_valoracion'] ?>)">
                        <i class="bi bi-eye-slash"></i><span>Ocultar</span>
                      </button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>

          <?php if ($errorValoraciones): ?>
            <div class="p-5 text-center">
              <i class="bi bi-exclamation-triangle text-warning fs-1 d-block mb-2"></i>
              <p class="text-secondary mb-0">No se pudieron cargar las valoraciones. ¿Están aplicadas las migraciones pendientes? Se actualiza con <code>sql\migrar.bat</code>.</p>
            </div>
          <?php endif; ?>

          <div id="emptySearchValoraciones" class="p-5 text-center text-secondary d-none">
            <i class="bi bi-star text-warning fs-2 d-block mb-2"></i>
            <h6 class="fw-bold mb-1"><?= empty($valoraciones) && !$errorValoraciones ? 'Todavía no hay valoraciones' : 'Sin valoraciones que coincidan' ?></h6>
            <p class="small mb-0">Aparecen cuando un alumno valora una tutoría finalizada.</p>
          </div>
        </div>

        <div class="card-footer border-top px-4 py-3 d-flex align-items-center justify-content-between flex-wrap gap-3" id="paginacionValoracionesCard">
          <div class="text-secondary small" id="paginacionValoracionesInfo"></div>
          <nav aria-label="Navegación de valoraciones">
            <ul class="pagination pagination-sm mb-0" id="paginacionValoracionesControles"></ul>
          </nav>
        </div>

      </div>
    </main>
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
    <div id="toastAdminValoraciones" class="toast align-items-center text-bg-dark border-0 rounded-4 shadow-lg" role="alert" aria-live="assertive" aria-atomic="true">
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

    const buscador = document.getElementById('valoracionSearchInput');
    const filtroVisibilidad = document.getElementById('filtroVisibilidad');

    function actualizarTabla() {
      const filas = Array.from(document.querySelectorAll('#tablaValoracionesBody .valoracion-row'));
      const consulta = buscador.value.toLowerCase().trim();
      const filtro = filtroVisibilidad.value;

      const coincidentes = filas.filter(fila =>
        (!consulta || fila.textContent.toLowerCase().includes(consulta))
        && (!filtro
            || (filtro === 'reportada' ? fila.dataset.reportada === '1' : fila.dataset.estado === filtro))
      );

      const total = coincidentes.length;
      const totalPaginas = Math.max(1, Math.ceil(total / ITEMS_POR_PAGINA));
      paginaActual = Math.min(Math.max(1, paginaActual), totalPaginas);

      const inicio = (paginaActual - 1) * ITEMS_POR_PAGINA;
      const visibles = new Set(coincidentes.slice(inicio, inicio + ITEMS_POR_PAGINA));
      filas.forEach(fila => { fila.style.display = visibles.has(fila) ? '' : 'none'; });

      document.getElementById('emptySearchValoraciones').classList.toggle('d-none', total > 0);
      document.getElementById('tablaValoraciones').classList.toggle('d-none', total === 0);
      document.getElementById('paginacionValoracionesCard').classList.toggle('d-none', total === 0);
      document.getElementById('paginacionValoracionesInfo').innerHTML = total === 0
        ? ''
        : `Mostrando <strong>${inicio + 1} - ${Math.min(inicio + ITEMS_POR_PAGINA, total)}</strong> de <strong>${total}</strong> valoraciones`;

      dibujarPaginacion(totalPaginas);
    }

    function dibujarPaginacion(totalPaginas) {
      const ul = document.getElementById('paginacionValoracionesControles');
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
    filtroVisibilidad.addEventListener('change', () => { paginaActual = 1; actualizarTabla(); });

    function restablecerFiltrosValoraciones() {
      buscador.value = '';
      filtroVisibilidad.value = '';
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

    function confirmarOcultar(id) {
      mostrarPopup('Ocultar valoración', 'Dejará de verse en el perfil del tutor y de contar en su promedio. Podés volver a mostrarla cuando quieras.', {
        conCancelar: true,
        textoConfirmar: 'Ocultar'
      }).then(confirmado => { if (confirmado) moderarValoracion(id, 'ocultar'); });
    }

    function moderarValoracion(id, accion) {
      const datos = new FormData();
      datos.append('id_valoracion', id);
      datos.append('accion', accion);

      fetch('index.php?r=admin-moderar-valoracion', { method: 'POST', body: datos })
        .then(res => res.json())
        .then(data => {
          if (!data.ok) {
            mostrarPopup('Aviso', data.error || 'No se pudo cambiar la valoración.');
            return;
          }
          marcarFila(id, data.visible);
          mostrarToast(data.mensaje);
        })
        .catch(() => mostrarPopup('Aviso', 'Error al comunicar con el servidor.'));
    }

    function marcarFila(id, visible) {
      const fila = document.getElementById('row-valoracion-' + id);
      if (!fila) return;

      fila.dataset.estado = visible ? 'visible' : 'oculta';
      fila.classList.toggle('fila-resuelta', !visible);
      fila.querySelector('.estado-badge-slot').innerHTML = visible
        ? '<span class="badge-estado estado-finalizado"><i class="bi bi-eye"></i>Visible</span>'
        : '<span class="badge-estado estado-rechazado"><i class="bi bi-eye-slash"></i>Oculta</span>';
      fila.querySelector('.acciones-slot').innerHTML = visible
        ? `<button type="button" class="btn btn-sm btn-outline-danger btn-action-pill d-inline-flex align-items-center justify-content-center gap-1" onclick="confirmarOcultar(${id})"><i class="bi bi-eye-slash"></i><span>Ocultar</span></button>`
        : `<button type="button" class="btn btn-sm btn-outline-secondary btn-action-pill d-inline-flex align-items-center justify-content-center gap-1" onclick="moderarValoracion(${id}, 'mostrar')"><i class="bi bi-eye"></i><span>Mostrar</span></button>`;

      const todas = document.querySelectorAll('#tablaValoracionesBody .valoracion-row');
      const ocultas = document.querySelectorAll('#tablaValoracionesBody .valoracion-row[data-estado="oculta"]').length;
      document.getElementById('statVisibles').textContent = todas.length - ocultas;
      document.getElementById('statOcultas').textContent = ocultas;
      actualizarTabla();
    }

    document.addEventListener('DOMContentLoaded', actualizarTabla);
  </script>
</body>
</html>
