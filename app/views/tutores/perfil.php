<?php defined('APP_PATH') || exit('Acceso denegado.'); ?>
<?php
/**
 * Perfil público de un tutor (TutorController::perfil).
 * Espera: $perfil (User::findPerfilPublico), $estadisticas (SolicitudTutoria::resumenDeTutor),
 * $tutorias (OfertaTutoria::listarActivasDeTutor, con 'ya_solicitada'), $enlaces
 * (EnlaceUsuario, [tipo => url ya validada]), $valoraciones (disponible, resumen, lista,
 * pagina, hayMas; ver TutorController) y $esPropio.
 */
$tituloPagina = 'Perfil de ' . $perfil['nombre_usuario'];
$estilosExtra = ['public/css/perfil-tutor.css?v=20261210_enlaces'];
$scriptsExtra = $esPropio ? [] : ['public/js/solicitud-tutoria.js?v=20261103_descripcion'];

$idTutor = (int) $perfil['id_usuario'];
$datosAcademicos = array_filter([$perfil['carrera_usuario'], Vista::anioCursada($perfil['anio_cursada_usuario'])]);
$tutoriasDadas = (int) $estadisticas['finalizadas'];
$alumnos = (int) $estadisticas['alumnos'];
$cantidadTutorias = count($tutorias);
$idUsuarioActual = (int) Session::userId();
$resumenValoraciones = $valoraciones['resumen'];
$totalValoraciones = $resumenValoraciones ? (int) $resumenValoraciones['total'] : 0;
?>
<?php require APP_PATH . '/views/partials/privado-head.php'; ?>
<body class="dashboard-body" data-role="alumno">

  <?php $sidebarActivo = 'buscar'; require APP_PATH . '/views/partials/sidebar-alumno.php'; ?>

  <div class="dashboard-main-wrapper">
    <?php require APP_PATH . '/views/partials/topbar-privado.php'; ?>

    <main class="p-3 p-md-4 flex-grow-1 view-fade">
      <?php require APP_PATH . '/views/partials/flash.php'; ?>

      <a href="index.php?r=buscar-tutor" class="small text-decoration-none d-inline-flex align-items-center gap-1 mb-3">
        <i class="bi bi-arrow-left"></i> Volver a Buscar Tutor
      </a>

      <?php if ($esPropio): ?>
        <div class="alert alert-info d-flex align-items-center gap-2 rounded-4 small" role="status">
          <i class="bi bi-eye flex-shrink-0"></i>
          <div>Así ven tu perfil los demás alumnos. Podés editar tus datos desde el menú de tu perfil, en "Editar mi información".</div>
        </div>
      <?php endif; ?>

      <!-- ======================================================================
           Cabecera: quién es el tutor
           ====================================================================== -->
      <section class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4" aria-labelledby="perfilNombre">
        <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3 gap-sm-4">
          <?= Vista::avatar($perfil['nombre_usuario'], $perfil['foto_usuario'], 'avatar-circle avatar-perfil bg-primary-subtle text-primary') ?>

          <div class="min-w-0 flex-grow-1">
            <h1 class="page-title fw-bold text-dark mb-1" id="perfilNombre"><?= Vista::e($perfil['nombre_usuario']) ?></h1>

            <?php if (!empty($datosAcademicos)): ?>
              <p class="text-secondary mb-2"><?= Vista::e(implode(' • ', $datosAcademicos)) ?></p>
            <?php endif; ?>

            <div class="d-flex flex-wrap align-items-center gap-2">
              <?php if ($totalValoraciones > 0): ?>
                <a href="#valoraciones" class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill text-decoration-none">
                  <?= Vista::estrellas($resumenValoraciones['promedio'], '') ?>
                  <span class="ms-1"><?= Vista::e(Vista::puntaje($resumenValoraciones['promedio'])) ?> · <?= $totalValoraciones ?> <?= $totalValoraciones === 1 ? 'valoración' : 'valoraciones' ?></span>
                </a>
              <?php endif; ?>
              <?php if ($tutoriasDadas === 0): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle rounded-pill">Tutor/a nuevo/a</span>
              <?php endif; ?>
              <span class="badge bg-light text-secondary border rounded-pill">
                <i class="bi bi-calendar3 me-1"></i>En StudyMatch desde <?= Vista::e(Vista::mesAnio($perfil['fecha_registro'])) ?>
              </span>
              <?php if (!empty($perfil['discord_usuario'])): ?>
                <span class="badge bg-light text-secondary border rounded-pill" title="Usuario de Discord">
                  <i class="bi bi-discord me-1"></i><?= Vista::e($perfil['discord_usuario']) ?>
                </span>
              <?php endif; ?>
            </div>

            <?php if (!empty($enlaces)): ?>
              <div class="d-flex flex-wrap gap-2 mt-3" aria-label="Enlaces externos de <?= Vista::e($perfil['nombre_usuario']) ?>">
                <?php foreach ($enlaces as $tipo => $url): ?>
                  <a href="<?= Vista::e($url) ?>" target="_blank" rel="noopener noreferrer nofollow"
                     class="btn btn-outline-secondary btn-sm rounded-pill d-inline-flex align-items-center gap-2 perfil-enlace perfil-enlace--<?= Vista::e($tipo) ?>">
                    <i class="bi <?= Vista::e(EnlaceUsuario::TIPOS[$tipo]['icono']) ?>"></i>
                    <?= Vista::e(EnlaceUsuario::TIPOS[$tipo]['etiqueta']) ?>
                    <i class="bi bi-box-arrow-up-right small opacity-50" aria-hidden="true"></i>
                    <span class="visually-hidden">(se abre en una pestaña nueva)</span>
                  </a>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>

          <?php if (!$esPropio): ?>
            <button type="button"
                    class="btn btn-link text-muted p-0 text-decoration-none small align-self-sm-start d-inline-flex align-items-center gap-1 flex-shrink-0"
                    style="font-size: 0.78rem;"
                    onclick="abrirModalReporte('tutor', <?= $idTutor ?>, '<?= Vista::e(addslashes($perfil['nombre_usuario'])) ?>')">
              <i class="bi bi-flag"></i> Reportar perfil
            </button>
          <?php endif; ?>
        </div>

        <?php if (!empty($perfil['bio_usuario'])): ?>
          <div class="border-top mt-4 pt-3">
            <span class="oferta-card-label">Sobre mí</span>
            <p class="perfil-bio text-dark mb-0"><?= Vista::e($perfil['bio_usuario']) ?></p>
          </div>
        <?php endif; ?>
      </section>

      <!-- ======================================================================
           Estadísticas (solicitudes finalizadas y alumnos atendidos)
           ====================================================================== -->
      <section class="row g-3 mb-4" aria-label="Estadísticas del tutor">
        <div class="col-sm-6 col-xl-4">
          <div class="metric-card metric-card--finalizadas p-3 p-xl-4 h-100">
            <span class="d-block text-secondary small fw-semibold mb-2">Tutorías dadas</span>
            <h2 class="h3 fw-bold text-dark mb-1"><?= $tutoriasDadas ?></h2>
            <span class="text-secondary small" style="font-size: 0.72rem;">
              <?= $tutoriasDadas > 0 ? 'Tutorías finalizadas' : 'Todavía no finalizó ninguna' ?>
            </span>
          </div>
        </div>

        <div class="col-sm-6 col-xl-4">
          <div class="metric-card metric-card--en-curso p-3 p-xl-4 h-100">
            <span class="d-block text-secondary small fw-semibold mb-2">Alumnos atendidos</span>
            <h2 class="h3 fw-bold text-dark mb-1"><?= $alumnos ?></h2>
            <span class="text-secondary small" style="font-size: 0.72rem;">
              <?= $alumnos > 0 ? 'Con tutorías aceptadas o finalizadas' : 'Todavía no atendió alumnos' ?>
            </span>
          </div>
        </div>

        <div class="col-sm-12 col-xl-4">
          <div class="metric-card metric-card--publicaciones p-3 p-xl-4 h-100">
            <span class="d-block text-secondary small fw-semibold mb-2">Tutorías publicadas</span>
            <h2 class="h3 fw-bold text-dark mb-1"><?= $cantidadTutorias ?></h2>
            <span class="text-secondary small" style="font-size: 0.72rem;">Disponibles para solicitar ahora</span>
          </div>
        </div>
      </section>

      <!-- ======================================================================
           Tutorías que ofrece (misma card que el dashboard, sin repetir al tutor)
           ====================================================================== -->
      <section aria-labelledby="perfilTutoriasTitulo">
        <div class="mb-3">
          <h2 class="h4 fw-bold text-dark mb-1" id="perfilTutoriasTitulo">Tutorías que ofrece</h2>
          <p class="text-secondary small mb-0">
            <?= $esPropio ? 'Las tutorías activas que ven los alumnos.' : 'Elegí la materia y enviale tu solicitud.' ?>
          </p>
        </div>

        <?php if (empty($tutorias)): ?>
          <div class="public-room-card p-4 p-md-5 text-center">
            <i class="bi bi-journal-x fs-1 text-secondary d-block mb-2"></i>
            <?php if ($esPropio): ?>
              <p class="text-secondary mb-2">No tenés tutorías activas.</p>
              <a href="index.php?r=mis-publicaciones" class="btn btn-outline-primary rounded-pill btn-sm px-4">Ir a Mis publicaciones</a>
            <?php else: ?>
              <p class="text-secondary mb-0">Por ahora no tiene tutorías activas. Volvé a mirar más adelante.</p>
            <?php endif; ?>
          </div>
        <?php else: ?>
          <div class="row row-cols-1 row-cols-xl-2 g-4">
            <?php
            $ocultarTutor = true;
            $soloLectura = $esPropio;
            $volverA = 'perfil-tutor:' . $idTutor;
            foreach ($tutorias as $oferta) {
                require APP_PATH . '/views/partials/oferta-tutoria-card.php';
            }
            ?>
          </div>
        <?php endif; ?>
      </section>

      <!-- ======================================================================
           Valoraciones de los alumnos (solo de tutorías finalizadas)
           ====================================================================== -->
      <?php if ($valoraciones['disponible']): ?>
      <section id="valoraciones" class="mt-5" aria-labelledby="perfilValoracionesTitulo">
        <div class="mb-3">
          <h2 class="h4 fw-bold text-dark mb-1" id="perfilValoracionesTitulo">Valoraciones</h2>
          <p class="text-secondary small mb-0">Opiniones de alumnos que terminaron una tutoría con <?= $esPropio ? 'vos' : Vista::e(strtok($perfil['nombre_usuario'], ' ')) ?>.</p>
        </div>

        <?php if ($totalValoraciones === 0): ?>
          <div class="public-room-card p-4 p-md-5 text-center">
            <i class="bi bi-star fs-1 text-secondary d-block mb-2"></i>
            <p class="text-secondary mb-0">Todavía no tiene valoraciones. Aparecen cuando un alumno valora una tutoría finalizada.</p>
          </div>
        <?php else: ?>
          <div class="row g-4">
            <!-- Promedio y distribución -->
            <div class="col-lg-4">
              <div class="card border-0 shadow-sm rounded-4 p-4 bg-white h-100">
                <div class="text-center mb-3">
                  <div class="display-5 fw-bold text-dark lh-1"><?= Vista::e(Vista::puntaje($resumenValoraciones['promedio'])) ?></div>
                  <div class="fs-5 my-1"><?= Vista::estrellas($resumenValoraciones['promedio']) ?></div>
                  <div class="small text-secondary"><?= $totalValoraciones ?> <?= $totalValoraciones === 1 ? 'valoración' : 'valoraciones' ?></div>
                </div>
                <div class="d-flex flex-column gap-2" aria-label="Distribución de las valoraciones">
                  <?php foreach ($resumenValoraciones['distribucion'] as $estrellas => $cantidad): ?>
                    <?php $porcentaje = (int) round($cantidad * 100 / $totalValoraciones); ?>
                    <div class="d-flex align-items-center gap-2 small">
                      <span class="text-nowrap text-secondary" style="width: 2.2rem;"><?= (int) $estrellas ?> <i class="bi bi-star-fill text-warning" aria-hidden="true"></i></span>
                      <div class="progress flex-grow-1" style="height: 8px;" role="progressbar"
                           aria-label="<?= (int) $estrellas ?> estrellas" aria-valuenow="<?= $porcentaje ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar bg-warning" style="width: <?= $porcentaje ?>%;"></div>
                      </div>
                      <span class="text-secondary text-end" style="width: 1.6rem;"><?= (int) $cantidad ?></span>
                    </div>
                  <?php endforeach; ?>
                </div>
              </div>
            </div>

            <!-- Opiniones -->
            <div class="col-lg-8">
              <div class="d-flex flex-column gap-3">
                <?php foreach ($valoraciones['lista'] as $v): ?>
                  <article class="card border-0 shadow-sm rounded-4 p-3 p-md-4 bg-white">
                    <div class="d-flex align-items-center gap-3 mb-2">
                      <?= Vista::avatar($v['alumno'], $v['alumno_foto'], 'avatar-circle bg-primary-subtle text-primary') ?>
                      <div class="min-w-0 flex-grow-1">
                        <div class="fw-semibold text-dark text-truncate"><?= Vista::e(Vista::nombreCorto($v['alumno'])) ?></div>
                        <div class="small text-secondary"><?= Vista::e(Vista::fecha($v['fecha'], 'd/m/Y')) ?></div>
                      </div>
                      <?= Vista::estrellas($v['puntaje']) ?>
                    </div>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle rounded-pill align-self-start mb-2"><?= Vista::e($v['materia']) ?></span>
                    <?php if ($v['comentario'] !== null && $v['comentario'] !== ''): ?>
                      <p class="perfil-bio text-dark mb-0"><?= Vista::e($v['comentario']) ?></p>
                    <?php else: ?>
                      <p class="small text-secondary fst-italic mb-0">Sin comentario.</p>
                    <?php endif; ?>
                    <?php if ((int) $v['id_alumno'] !== $idUsuarioActual): ?>
                      <!-- El tutor valorado (o cualquier usuario) puede reportar una reseña; el autor no -->
                      <button type="button"
                              class="btn btn-link text-muted p-0 text-decoration-none small align-self-end mt-2 d-inline-flex align-items-center gap-1"
                              style="font-size: 0.78rem;"
                              onclick="abrirModalReporte('valoracion', <?= (int) $v['id_valoracion'] ?>, '<?= Vista::e(addslashes('Valoración de ' . Vista::nombreCorto($v['alumno']))) ?>')">
                        <i class="bi bi-flag"></i> Reportar valoración
                      </button>
                    <?php endif; ?>
                  </article>
                <?php endforeach; ?>
              </div>

              <?php if ($valoraciones['hayMas']): ?>
                <div class="text-center mt-3">
                  <a href="index.php?r=perfil-tutor&amp;id=<?= $idTutor ?>&amp;vp=<?= (int) $valoraciones['pagina'] + 1 ?>#valoraciones"
                     class="btn btn-outline-primary rounded-pill px-4 fw-semibold">
                    Ver más valoraciones <i class="bi bi-chevron-down ms-1"></i>
                  </a>
                </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endif; ?>
      </section>
      <?php endif; ?>
    </main>
  </div>

  <?php if (!$esPropio): ?>
    <?php require APP_PATH . '/views/partials/modal-solicitar-tutoria.php'; ?>
  <?php endif; ?>
  <?php if (!$esPropio || !empty($valoraciones['lista'])): ?>
    <?php require APP_PATH . '/views/partials/modal-reportar.php'; ?>
  <?php endif; ?>
  <?php require APP_PATH . '/views/partials/privado-scripts.php'; ?>
</body>
</html>
