-- Correcciones de entrada/salida hechas por el administrador (botón "Corregir" de Asistencias).
-- Sirven cuando el terminal Hikvision no registró un marcaje o lo registró mal: la corrección
-- se guarda en asistencia con origen = 'correccion' y manda sobre lo que marcó el terminal ese
-- día para ese tipo (entrada o salida). Los marcajes crudos del terminal no se tocan.
-- Cada alta o eliminación de una corrección queda aquí para auditoría.
-- XAMPP: ejecutar una vez en phpMyAdmin sobre la base sis-asistencia (se puede repetir sin problema).
-- Docker: se ejecuta solo al crear la base de datos por primera vez.

CREATE TABLE IF NOT EXISTS `correccion_asistencia` (
  `id_correccion` int(11) NOT NULL AUTO_INCREMENT,
  `id_asistencia` int(11) DEFAULT NULL COMMENT 'Registro de asistencia creado o eliminado',
  `dni` varchar(255) NOT NULL COMMENT 'Empleado',
  `tipo` varchar(20) NOT NULL COMMENT 'entrada | salida',
  `fecha` datetime NOT NULL COMMENT 'Fecha y hora corregidas',
  `estado` varchar(20) DEFAULT NULL COMMENT 'Estado calculado con el horario del empleado',
  `accion` varchar(10) NOT NULL DEFAULT 'alta' COMMENT 'alta | eliminada',
  `anterior` varchar(255) DEFAULT NULL COMMENT 'Lo que había antes ese día para ese tipo',
  `motivo` varchar(255) NOT NULL,
  `realizado_por` varchar(255) DEFAULT NULL COMMENT 'Número de empleado del administrador',
  `creado_en` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_correccion`),
  KEY `idx_correccion_dni_fecha` (`dni`, `fecha`),
  KEY `idx_correccion_asistencia` (`id_asistencia`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
