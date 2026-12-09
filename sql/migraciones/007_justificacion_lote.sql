-- Justificaciones masivas: las que se registran a la vez para varios empleados (p. ej. todos
-- salen temprano por un evento) comparten el mismo `lote`, para poder verlas y eliminarlas juntas.
-- Las justificaciones individuales quedan con lote NULL.
-- XAMPP: ejecutar una vez en phpMyAdmin sobre la base sis-asistencia (se puede repetir sin problema).
-- Docker: se ejecuta solo al crear la base de datos por primera vez.

ALTER TABLE `justificacion`
  ADD COLUMN IF NOT EXISTS `lote` char(32) DEFAULT NULL COMMENT 'Mismo valor en las justificaciones de una captura masiva',
  ADD INDEX IF NOT EXISTS `idx_justificacion_lote` (`lote`);
