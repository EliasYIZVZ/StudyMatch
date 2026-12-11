<?php defined('APP_PATH') || exit('Acceso denegado.'); ?>
<?php /* Campana de avisos de la barra superior (alumno y tutor). Lógica en public/js/notificaciones.js */ ?>
          <!-- CAMPANA DE AVISOS -->
          <div class="dropdown campana-avisos" id="campanaAvisos">
            <button class="btn btn-sm campana-boton d-inline-flex align-items-center justify-content-center rounded-pill position-relative" type="button" id="campanaBoton" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false" aria-label="Avisos" title="Avisos">
              <i class="bi bi-bell-fill"></i>
              <span class="campana-badge d-none" id="campanaBadge" aria-hidden="true">0</span>
            </button>
            <div class="dropdown-menu dropdown-menu-end shadow-lg border-0 rounded-4 p-0 mt-2 campana-menu" aria-labelledby="campanaBoton">
              <div class="d-flex align-items-center justify-content-between gap-2 px-3 py-2 border-bottom">
                <span class="fw-bold small">Avisos</span>
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none d-none" id="campanaMarcarTodos">Marcar como leídos</button>
              </div>
              <div class="campana-lista" id="campanaLista" role="list" aria-live="polite">
                <p class="text-secondary small text-center my-4 px-3 mb-0">Cargando avisos…</p>
              </div>
              <div class="d-none align-items-center justify-content-between gap-2 px-3 py-2 border-top campana-pie" id="campanaPie">
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-secondary" id="campanaBorrarLeidos">Borrar leídos</button>
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none text-danger" id="campanaBorrarTodos">Borrar todos</button>
              </div>
            </div>
          </div>
          <script src="public/js/notificaciones.js?v=20261210_avisos4" defer></script>
