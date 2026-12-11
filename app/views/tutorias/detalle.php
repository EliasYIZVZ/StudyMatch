<?php defined('APP_PATH') || exit('Acceso denegado.'); ?>
<?php
/**
 * Detalle de una tutoría con su chat.
 * Espera: $tutoria, $rol, $mensajes, $idUsuario, $chatHabilitado, $chatVisible, $maxMensaje,
 * $valoracion (fila de Valoracion::buscarDeSolicitud o false) y $valoracionDisponible.
 */
$t = $tutoria;
$tituloPagina = 'Tutoría de ' . $t['materia'];
$volver = 'tutoria';
$otro = $rol === 'tutor' ? $t['alumno'] : $t['tutor'];
list($estadoTexto, $estadoClase) = Vista::estadoSolicitud($t['estado']);

$modalidades = ['Virtual' => 'Virtual', 'Presencial en UTN' => 'Presencial en UTN', 'Hibrido' => 'Híbrido'];
$nombresMedios = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia', 'mercado_pago' => 'Mercado Pago'];
$medios = [];
foreach (explode(',', (string) $t['medios_pago']) as $medio) {
    if (isset($nombresMedios[$medio])) {
        $medios[] = $nombresMedios[$medio];
    }
}
$precio = (float) $t['precio'] > 0
    ? '$ ' . number_format((float) $t['precio'], 2, ',', '.') . ' por clase'
    : 'Gratuita';

$ultimoMensaje = end($mensajes);
$ultimoId = $ultimoMensaje ? (int) $ultimoMensaje['id_mensaje'] : 0;
$scriptsExtra = ['public/js/chat-tutoria.js?v=20261106_reportes'];
$estilosExtra = ['public/css/valoracion.css?v=20261210'];

// Bloque de valoración: el alumno la hace (o ve la suya); el tutor ve la que recibió, si no está oculta
$valoracionVisible = $valoracion !== false && (int) $valoracion['visible'] === 1;
$puedeValorar = $valoracionDisponible && $rol === 'alumno' && $valoracion === false;
$mostrarValoracion = $valoracionDisponible && ($puedeValorar || ($rol === 'alumno' && $valoracion !== false) || ($rol === 'tutor' && $valoracionVisible));
?>
<?php require APP_PATH . '/views/partials/privado-head.php'; ?>
<body class="dashboard-body" data-role="<?= $rol ?>">

  <?php $sidebarActivo = 'tutorias'; require APP_PATH . '/views/partials/sidebar-' . $rol . '.php'; ?>

  <div class="dashboard-main-wrapper">
    <?php require APP_PATH . '/views/partials/topbar-privado.php'; ?>

    <main class="p-3 p-md-4 flex-grow-1 view-fade">
      <?php require APP_PATH . '/views/partials/flash.php'; ?>

      <a href="index.php?r=mis-tutorias&amp;rol=<?= $rol ?>" class="small text-decoration-none d-inline-flex align-items-center gap-1 mb-3">
        <i class="bi bi-arrow-left"></i> Volver a Mis tutorías
      </a>

      <div class="row g-4">
        <!-- Datos de la tutoría -->
        <div class="col-lg-4">
          <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100">
            <div class="d-flex align-items-center gap-2 flex-wrap mb-2">
              <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill px-3 py-1"><?= Vista::e($t['materia']) ?></span>
              <span class="badge rounded-pill <?= $estadoClase ?>"><?= Vista::e($estadoTexto) ?></span>
            </div>
            <div class="d-flex align-items-center gap-3 mb-3">
              <?= Vista::avatar($otro, $rol === 'tutor' ? $t['alumno_foto'] : $t['tutor_foto'], 'avatar-circle avatar-grande bg-primary-subtle text-primary') ?>
              <div>
                <span class="text-secondary small d-block"><?= $rol === 'tutor' ? 'Alumno' : 'Tutor' ?></span>
                <h1 class="h5 fw-bold text-dark mb-0"><?= Vista::e($otro) ?></h1>
              </div>
            </div>

            <ul class="list-unstyled small text-secondary d-flex flex-column gap-2 mb-3">
              <li class="d-flex gap-2"><i class="bi bi-laptop"></i><span><?= Vista::e(isset($modalidades[$t['modalidad']]) ? $modalidades[$t['modalidad']] : $t['modalidad']) ?></span></li>
              <li class="d-flex gap-2"><i class="bi bi-clock"></i><span><?= Vista::e($t['disponibilidad']) ?></span></li>
              <li class="d-flex gap-2"><i class="bi bi-cash-coin"></i><span><?= Vista::e($precio) ?><?= !empty($medios) ? ' • ' . Vista::e(implode(', ', $medios)) : '' ?></span></li>
              <li class="d-flex gap-2"><i class="bi bi-calendar-event"></i><span>Solicitada el <?= Vista::e(Vista::fecha($t['fecha'])) ?></span></li>
            </ul>

            <div class="border-top pt-3 mb-3">
              <span class="small fw-semibold text-dark d-block mb-1">Mensaje de la solicitud</span>
              <?php if ($t['mensaje'] !== null && $t['mensaje'] !== ''): ?>
                <p class="small text-secondary mb-0 chat-texto">"<?= Vista::enlazar($t['mensaje']) ?>"</p>
              <?php else: ?>
                <p class="small text-secondary fst-italic mb-0">Sin mensaje.</p>
              <?php endif; ?>
            </div>

            <?php if ($mostrarValoracion): ?>
              <!-- Valoración del tutor, una vez finalizada la tutoría -->
              <section id="valoracion" class="border-top pt-3 mb-3" aria-labelledby="valoracionTitulo">
                <?php if ($puedeValorar): ?>
                  <h2 class="h6 fw-bold text-dark mb-1" id="valoracionTitulo">¿Cómo fue la tutoría?</h2>
                  <p class="small text-secondary mb-2">Tu valoración queda en el perfil de <?= Vista::e($t['tutor']) ?> y ayuda a otros alumnos.</p>
                  <form method="POST" action="index.php?r=valorar-tutoria" onsubmit="this.querySelector('button[type=submit]').disabled = true;"><?= Csrf::campo() ?>
                    <input type="hidden" name="id_solicitud" value="<?= (int) $t['id_solicitud'] ?>">

                    <fieldset class="estrellas-input mb-2">
                      <legend class="visually-hidden">Puntaje de 1 a 5 estrellas</legend>
                      <?php for ($i = Valoracion::PUNTAJE_MAX; $i >= Valoracion::PUNTAJE_MIN; $i--): ?>
                        <input type="radio" class="visually-hidden" name="puntaje" id="puntaje<?= $i ?>" value="<?= $i ?>" required>
                        <label for="puntaje<?= $i ?>" title="<?= $i ?> de 5">
                          <i class="bi bi-star-fill" aria-hidden="true"></i>
                          <span class="visually-hidden"><?= $i ?> <?= $i === 1 ? 'estrella' : 'estrellas' ?></span>
                        </label>
                      <?php endfor; ?>
                    </fieldset>

                    <label for="valoracionComentario" class="form-label small fw-semibold text-dark mb-1">Comentario <span class="text-secondary fw-normal">(opcional)</span></label>
                    <textarea class="form-control form-control-sm mb-2" id="valoracionComentario" name="comentario" rows="3"
                              maxlength="<?= (int) Valoracion::MAX_COMENTARIO ?>" style="resize: none;"
                              placeholder="Contá cómo fue: claridad, puntualidad, si te sirvió…"></textarea>
                    <button type="submit" class="btn btn-primary btn-sm rounded-pill px-4 fw-semibold">
                      <i class="bi bi-star me-1"></i> Enviar valoración
                    </button>
                  </form>
                <?php else: ?>
                  <h2 class="h6 fw-bold text-dark mb-2" id="valoracionTitulo"><?= $rol === 'alumno' ? 'Tu valoración' : 'Valoración del alumno' ?></h2>
                  <div class="d-flex align-items-center gap-2 mb-1">
                    <?= Vista::estrellas($valoracion['puntaje']) ?>
                    <span class="small fw-semibold text-dark"><?= (int) $valoracion['puntaje'] ?> de 5</span>
                  </div>
                  <?php if ($valoracion['comentario'] !== null && $valoracion['comentario'] !== ''): ?>
                    <p class="small text-secondary mb-1 chat-texto">"<?= Vista::e($valoracion['comentario']) ?>"</p>
                  <?php endif; ?>
                  <p class="small text-secondary mb-0" style="font-size: 0.72rem;">
                    <?= Vista::e(Vista::fecha($valoracion['fecha'], 'd/m/Y')) ?>
                    <?php if (!$valoracionVisible): ?> · <span class="text-warning-emphasis">Oculta por moderación</span><?php endif; ?>
                  </p>
                <?php endif; ?>
              </section>
            <?php endif; ?>

            <?php if ($rol === 'alumno' && $t['estado'] === 'aceptada'): ?>
              <p class="small text-secondary mt-auto mb-0">
                <i class="bi bi-info-circle me-1"></i>La tutoría la finaliza el tutor. Si no te sirve o pasó algo inadecuado, usá <strong>Reportar tutor</strong> en el chat.
              </p>
            <?php endif; ?>
            <div class="<?= $rol === 'alumno' && $t['estado'] === 'aceptada' ? 'mt-2' : 'mt-auto' ?> d-flex flex-wrap gap-2">
              <?php require APP_PATH . '/views/partials/tutoria-acciones.php'; ?>
            </div>
          </div>
        </div>

        <!-- Chat -->
        <div class="col-lg-8">
          <section id="chat" class="card border-0 shadow-sm rounded-4 bg-white h-100 d-flex flex-column chat-card"
                   data-id-solicitud="<?= (int) $t['id_solicitud'] ?>"
                   data-ultimo-id="<?= $ultimoId ?>"
                   data-habilitado="<?= $chatHabilitado ? '1' : '0' ?>"
                   data-otro-nombre="<?= Vista::e($otro) ?>">
            <div class="d-flex align-items-center justify-content-between px-4 py-3 border-bottom">
              <h2 class="h6 fw-bold text-dark mb-0"><i class="bi bi-chat-dots me-2"></i>Chat de la tutoría</h2>
              <div class="d-flex align-items-center gap-3">
                <?php if (!$chatHabilitado && $chatVisible): ?>
                  <span class="badge bg-secondary-subtle text-secondary border rounded-pill"><i class="bi bi-lock me-1"></i>Solo lectura</span>
                <?php endif; ?>
                <!-- Reporta siempre a la otra persona: el tutor al alumno y el alumno al tutor -->
                <button type="button"
                        class="btn btn-link text-muted p-0 text-decoration-none small d-inline-flex align-items-center gap-1"
                        style="font-size: 0.8rem;"
                        onclick="abrirModalReporte('<?= $rol === 'tutor' ? 'alumno' : 'tutor' ?>', <?= (int) ($rol === 'tutor' ? $t['id_alumno'] : $t['id_tutor']) ?>, '<?= Vista::e(addslashes($otro)) ?>')">
                  <i class="bi bi-flag"></i> Reportar <?= $rol === 'tutor' ? 'alumno' : 'tutor' ?>
                </button>
              </div>
            </div>

            <?php if ($chatVisible): ?>
              <div id="chatMensajes" class="chat-mensajes flex-grow-1 p-3 p-md-4" aria-live="polite">
                <?php if (empty($mensajes)): ?>
                  <p id="chatVacio" class="text-center text-secondary small my-auto">Todavía no hay mensajes. ¡Escribí para coordinar el primer encuentro!</p>
                <?php endif; ?>
                <?php foreach ($mensajes as $m): ?>
                  <?php $esPropio = (int) $m['id_emisor'] === $idUsuario; ?>
                  <div class="chat-msg<?= $esPropio ? ' chat-msg-propio' : '' ?>" data-id="<?= (int) $m['id_mensaje'] ?>">
                    <?php if (!$esPropio && $chatHabilitado): ?>
                      <!-- Mensaje del otro usuario: la bandera aparece al dejar el mouse encima 2 s (o al mantener presionado 1 s en el celular) -->
                      <div class="chat-fila">
                        <div class="chat-burbuja chat-texto"><?= Vista::enlazar($m['contenido']) ?></div>
                        <button type="button" class="chat-flag" title="Reportar mensaje" aria-label="Reportar mensaje"><i class="bi bi-flag"></i></button>
                      </div>
                    <?php else: ?>
                      <div class="chat-burbuja chat-texto"><?= Vista::enlazar($m['contenido']) ?></div>
                    <?php endif; ?>
                    <div class="chat-meta"><?= Vista::e(Vista::fecha($m['fecha'], 'd/m H:i')) ?></div>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="flex-grow-1 d-flex align-items-center justify-content-center p-4 text-center">
                <div>
                  <i class="bi bi-chat-square-text fs-1 text-secondary d-block mb-2"></i>
                  <p class="text-secondary small mb-0">
                    <?php if ($t['estado'] === 'pendiente'): ?>
                      El chat se habilita cuando el tutor acepte la solicitud.
                    <?php elseif ($t['estado'] === 'rechazada'): ?>
                      La solicitud fue rechazada: no hay chat disponible.
                    <?php else: ?>
                      La solicitud fue cancelada antes de iniciar el chat.
                    <?php endif; ?>
                  </p>
                </div>
              </div>
            <?php endif; ?>

            <div class="border-top px-3 px-md-4 py-3">
              <?php if ($chatHabilitado): ?>
                <form id="chatForm" method="POST" action="index.php?r=enviar-mensaje" class="d-flex align-items-start gap-2"><?= Csrf::campo() ?>
                  <input type="hidden" name="id_solicitud" value="<?= (int) $t['id_solicitud'] ?>">
                  <div class="flex-grow-1">
                    <label for="chatTexto" class="visually-hidden">Mensaje</label>
                    <textarea id="chatTexto" name="contenido" class="form-control rounded-4" rows="2" maxlength="<?= (int) $maxMensaje ?>" style="resize: none;" required
                              placeholder="Escribí un mensaje o pegá un link. Enter envía, Shift+Enter hace un salto de línea."></textarea>
                    <div class="d-flex justify-content-between small mt-1">
                      <span id="chatError" class="text-danger" role="alert"></span>
                      <span class="text-secondary"><span id="chatContador">0</span> / <?= (int) $maxMensaje ?></span>
                    </div>
                  </div>
                  <button type="submit" id="chatEnviar" class="btn btn-primary rounded-pill px-3 py-2" title="Enviar">
                    <i class="bi bi-send-fill"></i><span class="visually-hidden">Enviar</span>
                  </button>
                </form>
              <?php elseif ($t['estado'] === 'finalizada'): ?>
                <p class="small text-secondary mb-0 text-center"><i class="bi bi-lock me-1"></i>La tutoría finalizó: el chat quedó en modo solo lectura.</p>
              <?php elseif ($t['estado'] === 'cancelada' && $chatVisible): ?>
                <p class="small text-secondary mb-0 text-center"><i class="bi bi-lock me-1"></i>La tutoría fue cancelada: el chat quedó en modo solo lectura.</p>
              <?php elseif ($t['estado'] === 'pendiente'): ?>
                <p class="small text-secondary mb-0 text-center"><i class="bi bi-hourglass-split me-1"></i>Esperando la respuesta del tutor.</p>
              <?php else: ?>
                <p class="small text-secondary mb-0 text-center"><i class="bi bi-lock me-1"></i>Chat no disponible.</p>
              <?php endif; ?>
            </div>
          </section>
        </div>
      </div>
    </main>
  </div>

  <?php require APP_PATH . '/views/partials/modal-reportar.php'; ?>
  <?php require APP_PATH . '/views/partials/privado-scripts.php'; ?>
</body>
</html>
