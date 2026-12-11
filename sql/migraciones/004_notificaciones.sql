-- ==========================================================================
-- STUDY MATCH • Migración: avisos de actividad (campana de notificaciones)
-- Agrega la tabla notificacion.
--
-- NO borra ni modifica datos existentes: se puede ejecutar sobre una base
-- con datos y más de una vez (CREATE TABLE IF NOT EXISTS).
-- Para una base nueva alcanza con studymatch_db.sql, que ya la incluye.
-- Sin esta tabla la aplicación funciona igual: solo faltan los avisos guardados
-- (los de mensajes sin leer y tutorías por valorar se calculan en vivo).
--
-- ==========================================================================

CREATE TABLE IF NOT EXISTS notificacion (
    id_notificacion INT UNSIGNED NOT NULL AUTO_INCREMENT,
    id_usuario INT UNSIGNED NOT NULL,
    tipo VARCHAR(30) NOT NULL,
    mensaje VARCHAR(255) NOT NULL,
    url VARCHAR(255) NOT NULL,
    leida TINYINT(1) NOT NULL DEFAULT 0,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_notificacion),
    KEY idx_notificacion_usuario (id_usuario, leida, fecha),
    CONSTRAINT fk_notificacion_usuario FOREIGN KEY (id_usuario)
        REFERENCES usuarios (id_usuario) ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
