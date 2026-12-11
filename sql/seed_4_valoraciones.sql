-- ==========================================================================
-- Datos de prueba 4/4: tutorías finalizadas y sus valoraciones
-- Requiere haber ejecutado studymatch_db.sql (y, si la base es antigua, sql\migrar.bat)
-- y los seeds 1 y 3 (tutores con tutorías y alumnos sin tutorías).
-- Se puede ejecutar más de una vez sin duplicar datos.
-- ==========================================================================

USE StudyMatch_DB;
SET NAMES utf8mb4;

-- 1) Solicitudes finalizadas (el mensaje sirve de marca para no duplicarlas)
INSERT INTO solicitud_tutoria (id_oferta, id_alumno, estado, mensaje, fecha, fecha_actualizacion)
SELECT t.id_tutoria, a.id_usuario, 'finalizada', 'Seed: valoraciones de prueba',
       DATE_SUB(NOW(), INTERVAL x.dias + 3 DAY), DATE_SUB(NOW(), INTERVAL x.dias DAY)
FROM (
    SELECT 'taguirre@alumnos.frh.utn.edu.ar' AS alumno, 'lfernandez@alumnos.frh.utn.edu.ar' AS tutor, 'Programación I' AS materia, 40 AS dias
    UNION ALL SELECT 'amolina@alumnos.frh.utn.edu.ar',  'lfernandez@alumnos.frh.utn.edu.ar', 'Programación I',  25
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'lfernandez@alumnos.frh.utn.edu.ar', 'Programación II', 12
    UNION ALL SELECT 'taguirre@alumnos.frh.utn.edu.ar', 'msosa@alumnos.frh.utn.edu.ar',      'Base de Datos I', 30
    UNION ALL SELECT 'amolina@alumnos.frh.utn.edu.ar',  'msosa@alumnos.frh.utn.edu.ar',      'Base de Datos II', 8
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'cortega@alumnos.frh.utn.edu.ar',    'Matemática',      20
    UNION ALL SELECT 'taguirre@alumnos.frh.utn.edu.ar', 'cortega@alumnos.frh.utn.edu.ar',    'Matemática',      6
    UNION ALL SELECT 'amolina@alumnos.frh.utn.edu.ar',  'nbenitez@alumnos.frh.utn.edu.ar',   'Programación III', 15
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'nbenitez@alumnos.frh.utn.edu.ar',   'Arquitectura y Sistemas Operativos', 10
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'sparedes@alumnos.frh.utn.edu.ar',   'Inglés I',        5
) AS x
JOIN usuarios a ON a.correo_usuario = x.alumno
JOIN usuarios tu ON tu.correo_usuario = x.tutor
JOIN carreras c ON c.codigo_carrera = 'TUP'
JOIN materia m ON m.id_carrera = c.id_carrera AND m.nombre = x.materia
JOIN oferta_tutoria t ON t.id_tutor = tu.id_usuario AND t.id_materia = m.id_materia
WHERE NOT EXISTS (
    SELECT 1 FROM solicitud_tutoria s
    WHERE s.id_oferta = t.id_tutoria AND s.id_alumno = a.id_usuario AND s.mensaje = 'Seed: valoraciones de prueba'
);

-- 2) Valoraciones de esas solicitudes (la última queda oculta, para probar la moderación)
INSERT IGNORE INTO valoracion_tutor (id_solicitud, id_tutor, id_alumno, puntaje, comentario, visible, fecha)
SELECT s.id_solicitud, t.id_tutor, s.id_alumno, v.puntaje, v.comentario, v.visible, s.fecha_actualizacion
FROM (
    SELECT 'taguirre@alumnos.frh.utn.edu.ar' AS alumno, 'lfernandez@alumnos.frh.utn.edu.ar' AS tutor, 'Programación I' AS materia, 5 AS puntaje, 'Explica con paciencia y con ejemplos claros. Aprobé el parcial gracias a sus clases.' AS comentario, 1 AS visible
    UNION ALL SELECT 'amolina@alumnos.frh.utn.edu.ar',  'lfernandez@alumnos.frh.utn.edu.ar', 'Programación I',  4, 'Muy buena onda, las clases se pasan rápido.', 1
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'lfernandez@alumnos.frh.utn.edu.ar', 'Programación II', 5, 'Me aclaró punteros de una vez por todas.', 1
    UNION ALL SELECT 'taguirre@alumnos.frh.utn.edu.ar', 'msosa@alumnos.frh.utn.edu.ar',      'Base de Datos I', 5, 'Los ejercicios de JOIN con casos reales ayudan un montón.', 1
    UNION ALL SELECT 'amolina@alumnos.frh.utn.edu.ar',  'msosa@alumnos.frh.utn.edu.ar',      'Base de Datos II', 4, NULL, 1
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'cortega@alumnos.frh.utn.edu.ar',    'Matemática',      3, 'Buen contenido, pero a veces nos quedamos cortos de tiempo.', 1
    UNION ALL SELECT 'taguirre@alumnos.frh.utn.edu.ar', 'cortega@alumnos.frh.utn.edu.ar',    'Matemática',      5, 'Excelente para lógica proposicional.', 1
    UNION ALL SELECT 'amolina@alumnos.frh.utn.edu.ar',  'nbenitez@alumnos.frh.utn.edu.ar',   'Programación III', 4, 'Ordenado y puntual.', 1
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'nbenitez@alumnos.frh.utn.edu.ar',   'Arquitectura y Sistemas Operativos', 1, 'Reseña de prueba oculta por moderación.', 0
    UNION ALL SELECT 'jherrera@alumnos.frh.utn.edu.ar', 'sparedes@alumnos.frh.utn.edu.ar',   'Inglés I',        5, 'Me ayudó a perder el miedo a leer documentación en inglés.', 1
) AS v
JOIN usuarios a ON a.correo_usuario = v.alumno
JOIN usuarios tu ON tu.correo_usuario = v.tutor
JOIN carreras c ON c.codigo_carrera = 'TUP'
JOIN materia m ON m.id_carrera = c.id_carrera AND m.nombre = v.materia
JOIN oferta_tutoria t ON t.id_tutor = tu.id_usuario AND t.id_materia = m.id_materia
JOIN solicitud_tutoria s ON s.id_oferta = t.id_tutoria AND s.id_alumno = a.id_usuario
                        AND s.estado = 'finalizada' AND s.mensaje = 'Seed: valoraciones de prueba';

SELECT u.nombre_usuario AS tutor, COUNT(v.id_valoracion) AS valoraciones, ROUND(AVG(v.puntaje), 1) AS promedio
FROM usuarios u
LEFT JOIN valoracion_tutor v ON v.id_tutor = u.id_usuario AND v.visible = 1
WHERE u.rol_usuario = 'usuario'
GROUP BY u.id_usuario ORDER BY u.id_usuario;
