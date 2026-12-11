-- ==========================================================================
-- STUDY MATCH • Migración: perfiles de tutor
-- Agrega las tablas de valoraciones y de enlaces externos del perfil.
--
-- NO borra ni modifica datos existentes: se puede ejecutar sobre una base
-- con datos y más de una vez (CREATE TABLE IF NOT EXISTS).
-- Para una base nueva alcanza con studymatch_db.sql, que ya las incluye.
-- ==========================================================================

-- --------------------------------------------------------------------------
-- Valoraciones de tutores
--    Cada valoración cuelga de una solicitud finalizada: solo la puede hacer el
--    alumno que tomó esa tutoría y una única vez (uq_valoracion_solicitud).
--    id_tutor se repite desde la oferta para calcular promedios sin joins;
--    la aplicación lo completa con un INSERT ... SELECT, así nunca se desfasa.
--    visible = 0: el administrador oculta una reseña abusiva; deja de contar
--    en el promedio y de mostrarse, pero se conserva.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS valoracion_tutor (
    id_valoracion INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_solicitud INT UNSIGNED NOT NULL,
    id_tutor INT UNSIGNED NOT NULL,
    id_alumno INT UNSIGNED NOT NULL,
    puntaje TINYINT UNSIGNED NOT NULL,
    comentario VARCHAR(500) NULL,
    visible TINYINT(1) NOT NULL DEFAULT 1,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_valoracion),
    UNIQUE KEY uq_valoracion_solicitud (id_solicitud),
    KEY idx_valoracion_tutor (id_tutor, visible, fecha),
    KEY idx_valoracion_alumno (id_alumno),
    CONSTRAINT chk_valoracion_puntaje CHECK (puntaje BETWEEN 1 AND 5),
    CONSTRAINT fk_valoracion_solicitud FOREIGN KEY (id_solicitud)
        REFERENCES solicitud_tutoria (id_solicitud) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_valoracion_tutor FOREIGN KEY (id_tutor)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE,
    CONSTRAINT fk_valoracion_alumno FOREIGN KEY (id_alumno)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------------
-- Enlaces externos del perfil (LinkedIn, GitHub)
--    Uno por tipo y usuario. La aplicación guarda la URL ya validada: https y
--    dominio del tipo (ver EnlaceUsuario). El usuario de Discord sigue en
--    usuarios.discord_usuario.
-- --------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS enlace_usuario (
    id_enlace INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario INT UNSIGNED NOT NULL,
    tipo ENUM('linkedin', 'github') NOT NULL,
    url VARCHAR(255) NOT NULL,
    PRIMARY KEY (id_enlace),
    UNIQUE KEY uq_enlace_usuario_tipo (id_usuario, tipo),
    CONSTRAINT fk_enlace_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
