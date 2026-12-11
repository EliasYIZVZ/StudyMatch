-- ==========================================================================
-- STUDY MATCH • Migración: seguridad
-- Agrega la tabla de intentos fallidos de inicio de sesión (límite de intentos).
--
-- NO borra ni modifica datos existentes: se puede ejecutar sobre una base
-- con datos y más de una vez (CREATE TABLE IF NOT EXISTS).
-- Para una base nueva alcanza con studymatch_db.sql, que ya la incluye.
-- Sin esta tabla el inicio de sesión funciona igual, pero sin límite de intentos.
--
-- ==========================================================================

CREATE TABLE IF NOT EXISTS intento_login (
    id_intento INT UNSIGNED NOT NULL AUTO_INCREMENT,
    correo VARCHAR(100) NOT NULL,
    ip VARCHAR(45) NOT NULL,
    fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id_intento),
    KEY idx_intento_login_ip (ip, fecha),
    KEY idx_intento_login_correo (correo, fecha)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
