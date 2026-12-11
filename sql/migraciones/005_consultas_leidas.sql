-- ==========================================================================
-- STUDY MATCH • Migración: bandeja de consultas del administrador
-- Agrega a consultausuarios la marca "leida", para que el administrador sepa
-- qué consultas del formulario de contacto todavía no revisó.
-- Las consultas que ya existían quedan como no leídas.
--
-- Repetible: solo agrega la columna y el índice si todavía no existen.
-- ==========================================================================

SET @existe := (SELECT COUNT(*) FROM information_schema.columns
                WHERE table_schema = DATABASE() AND table_name = 'consultausuarios' AND column_name = 'leida');
SET @sentencia := IF(@existe = 0,
    'ALTER TABLE consultausuarios ADD COLUMN leida TINYINT(1) NOT NULL DEFAULT 0 AFTER mensaje',
    'DO 0');
PREPARE agregar_columna FROM @sentencia;
EXECUTE agregar_columna;
DEALLOCATE PREPARE agregar_columna;

SET @existe := (SELECT COUNT(*) FROM information_schema.statistics
                WHERE table_schema = DATABASE() AND table_name = 'consultausuarios' AND index_name = 'idx_consulta_leida_fecha');
SET @sentencia := IF(@existe = 0,
    'ALTER TABLE consultausuarios ADD KEY idx_consulta_leida_fecha (leida, fecha_consulta)',
    'DO 0');
PREPARE agregar_indice FROM @sentencia;
EXECUTE agregar_indice;
DEALLOCATE PREPARE agregar_indice;
