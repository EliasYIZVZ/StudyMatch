-- ==========================================================================
-- Migración: permitir reportar valoraciones de tutores
--
-- Agrega 'valoracion' a reportes.tipo_entidad (id_referencia = id_valoracion).
-- Es repetible (se puede correr más de una vez) y no borra ni modifica datos.
-- Requiere que exista la tabla reportes (studymatch_db.sql).
--
-- ==========================================================================

ALTER TABLE reportes
    MODIFY tipo_entidad ENUM('sala', 'tutoria', 'mensaje', 'tutor', 'alumno', 'valoracion') NOT NULL;
