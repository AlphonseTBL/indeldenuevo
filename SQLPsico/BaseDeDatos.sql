-- --------------------------------------------------------
-- Host:                         127.0.0.1
-- Versión del servidor:         8.4.3 - MySQL Community Server - GPL
-- SO del servidor:              Win64
-- HeidiSQL Versión:             12.8.0.6908
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


-- Volcando estructura de base de datos para test2
CREATE DATABASE IF NOT EXISTS `test2` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci */ /*!80016 DEFAULT ENCRYPTION='N' */;
USE `test2`;

DROP TABLE IF EXISTS `staff_perfiles`;
DROP TABLE IF EXISTS `estudiantes`;

-- Volcando estructura para tabla test2.citas
CREATE TABLE IF NOT EXISTS `citas` (
  `id` int NOT NULL AUTO_INCREMENT,
  `id_usuario` int NOT NULL,
  `id_departamentos` int NOT NULL,
  `fecha_cita` datetime DEFAULT NULL,
  `estatus` int DEFAULT NULL,
  `cancelada_en` datetime DEFAULT NULL,
  `cancelada_por` int DEFAULT NULL,
  `razon_cancelacion` text COLLATE utf8mb4_unicode_ci,
  `reprogramada_en` datetime DEFAULT NULL,
  `reprogramada_por` int DEFAULT NULL,
  `justificacion_reprogramacion` text COLLATE utf8mb4_unicode_ci,
  `notify_event` enum('reagendada','cancelada') COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `notify_message` text COLLATE utf8mb4_unicode_ci,
  `notify_created_at` datetime DEFAULT NULL,
  `notify_seen_at` datetime DEFAULT NULL,
  `info` text COLLATE utf8mb4_unicode_ci,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `id_usuario` (`id_usuario`),
  KEY `id_departamentos` (`id_departamentos`),
  KEY `estatus` (`estatus`),
  KEY `fecha_cita` (`fecha_cita`),
  KEY `cancelada_por` (`cancelada_por`),
  KEY `reprogramada_por` (`reprogramada_por`),
  KEY `idx_citas_usuario_estatus_fecha` (`id_usuario`,`estatus`,`fecha_cita`),
  KEY `idx_citas_depto_estatus_fecha` (`id_departamentos`,`estatus`,`fecha_cita`),
  KEY `idx_citas_notify_seen` (`id_usuario`,`notify_seen_at`),
  CONSTRAINT `citas_ibfk_1` FOREIGN KEY (`id_departamentos`) REFERENCES `departamentos` (`id_departamento`),
  CONSTRAINT `citas_ibfk_2` FOREIGN KEY (`estatus`) REFERENCES `status` (`IdStatus`),
  CONSTRAINT `citas_ibfk_3` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`),
  CONSTRAINT `citas_ibfk_4` FOREIGN KEY (`cancelada_por`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL ON UPDATE CASCADE,
  CONSTRAINT `citas_ibfk_5` FOREIGN KEY (`reprogramada_por`) REFERENCES `usuarios` (`id_usuario`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB AUTO_INCREMENT=3 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Volcando datos para la tabla test2.citas: ~2 rows (aproximadamente)
INSERT INTO `citas` (`id`, `id_usuario`, `id_departamentos`, `fecha_cita`, `estatus`, `cancelada_en`, `cancelada_por`, `razon_cancelacion`, `reprogramada_en`, `reprogramada_por`, `justificacion_reprogramacion`, `notify_event`, `notify_message`, `notify_created_at`, `notify_seen_at`, `info`, `created_at`) VALUES
	(1, 2, 2, '2026-03-26 07:00:00', 4, '2026-03-25 21:47:46', 1, 'falta de tiempo', NULL, NULL, NULL, 'cancelada', 'Tu cita fue cancelada por el personal. Justificacion: falta de tiempo', '2026-03-25 21:47:46', '2026-03-25 21:48:19', '', '2026-03-26 04:45:45'),
	(2, 2, 2, '2026-03-26 07:00:00', 2, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, '', '2026-03-26 04:51:58');

-- Volcando estructura para tabla test2.departamentos
CREATE TABLE IF NOT EXISTS `departamentos` (
  `id_departamento` int NOT NULL AUTO_INCREMENT,
  `nombre_area` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`id_departamento`)
) ENGINE=InnoDB AUTO_INCREMENT=5 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Volcando datos para la tabla test2.departamentos: ~4 rows (aproximadamente)
INSERT INTO `departamentos` (`id_departamento`, `nombre_area`) VALUES
	(1, 'Nutriología'),
	(2, 'Psicología'),
	(3, 'Fisioterapia'),
	(4, 'Medicina General');

-- Volcando estructura para tabla test2.horarios
CREATE TABLE IF NOT EXISTS `horarios` (
  `id_horario` int NOT NULL AUTO_INCREMENT,
  `id_usuario` int NOT NULL,
  `fecha` date NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fin` time NOT NULL,
  `disponible` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_horario`),
  KEY `id_usuario` (`id_usuario`),
  CONSTRAINT `horarios_ibfk_1` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`)
) ENGINE=InnoDB AUTO_INCREMENT=6 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Volcando datos para la tabla test2.horarios: ~5 rows (aproximadamente)
INSERT INTO `horarios` (`id_horario`, `id_usuario`, `fecha`, `hora_inicio`, `hora_fin`, `disponible`, `created_at`) VALUES
	(1, 3, '2026-03-26', '07:00:00', '08:00:00', 1, '2026-03-26 04:44:40'),
	(2, 3, '2026-03-26', '08:00:00', '09:00:00', 1, '2026-03-26 04:44:40'),
	(3, 3, '2026-03-26', '09:00:00', '10:00:00', 1, '2026-03-26 04:44:40'),
	(4, 3, '2026-03-26', '11:00:00', '12:00:00', 1, '2026-03-26 04:44:40'),
	(5, 3, '2026-03-26', '12:30:00', '13:30:00', 1, '2026-03-26 04:44:40');

-- Volcando estructura para tabla test2.status
CREATE TABLE IF NOT EXISTS `status` (
  `IdStatus` int NOT NULL,
  `Status` varchar(50) COLLATE utf8mb4_general_ci NOT NULL,
  PRIMARY KEY (`IdStatus`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Volcando datos para la tabla test2.status: ~4 rows (aproximadamente)
INSERT INTO `status` (`IdStatus`, `Status`) VALUES
	(1, 'Pendiente'),
	(2, 'Agendada'),
	(3, 'Finalizada'),
	(4, 'Cancelada');

-- Volcando estructura para tabla test2.usuarios
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id_usuario` int NOT NULL AUTO_INCREMENT,
  `nombre_completo` varchar(180) COLLATE utf8mb4_general_ci NOT NULL,
  `matricula` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `correo` varchar(100) COLLATE utf8mb4_general_ci NOT NULL,
  `telefono` varchar(50) COLLATE utf8mb4_general_ci DEFAULT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_general_ci NOT NULL,
  `id_departamento` int DEFAULT NULL,
  `rol` enum('admin','encargado','alumnos') COLLATE utf8mb4_general_ci DEFAULT 'encargado',
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `matricula` (`matricula`),
  UNIQUE KEY `correo` (`correo`),
  KEY `id_departamento` (`id_departamento`),
  CONSTRAINT `usuarios_ibfk_1` FOREIGN KEY (`id_departamento`) REFERENCES `departamentos` (`id_departamento`)
) ENGINE=InnoDB AUTO_INCREMENT=4 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Volcando datos para la tabla test2.usuarios: ~3 rows (aproximadamente)
INSERT INTO `usuarios` (`id_usuario`, `nombre_completo`, `matricula`, `correo`, `telefono`, `password_hash`, `id_departamento`, `rol`) VALUES
	(1, 'Administrador', NULL, 'admin@gmail.com', '6311234567', '$2y$10$CbWoLO/JVf/b2eiST2x8t.mJHS0M3Z51fi.NssDEQHtfRJjiboQTe', 2, 'admin'),
  (2, 'Alonso Gaxiola Romero', '24306031', '24306031@unison.edu.mx', '5636529985', '$2y$10$CbWoLO/JVf/b2eiST2x8t.mJHS0M3Z51fi.NssDEQHtfRJjiboQTe', NULL, 'alumnos'),
	(3, 'Dra. primera', NULL, 'encargado@gmail.com', '1231231234', '$2y$10$CbWoLO/JVf/b2eiST2x8t.mJHS0M3Z51fi.NssDEQHtfRJjiboQTe', 2, 'encargado');

-- Volcando estructura para tabla test2.avisos_posts
CREATE TABLE IF NOT EXISTS `avisos_posts` (
  `id_aviso` int NOT NULL AUTO_INCREMENT,
  `id_autor` int NOT NULL,
  `titulo` varchar(180) COLLATE utf8mb4_unicode_ci NOT NULL,
  `contenido` text COLLATE utf8mb4_unicode_ci,
  `imagen_path` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `estado` enum('borrador','publicado') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'borrador',
  `published_at` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_aviso`),
  KEY `idx_avisos_estado_fecha` (`estado`,`published_at`,`created_at`),
  KEY `idx_avisos_autor` (`id_autor`),
  CONSTRAINT `avisos_posts_ibfk_1` FOREIGN KEY (`id_autor`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Volcando estructura para tabla test2.avisos_vistos
CREATE TABLE IF NOT EXISTS `avisos_vistos` (
  `id_aviso` int NOT NULL,
  `id_usuario` int NOT NULL,
  `visto_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id_aviso`,`id_usuario`),
  KEY `idx_avisos_vistos_usuario` (`id_usuario`,`visto_at`),
  CONSTRAINT `avisos_vistos_ibfk_1` FOREIGN KEY (`id_aviso`) REFERENCES `avisos_posts` (`id_aviso`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `avisos_vistos_ibfk_2` FOREIGN KEY (`id_usuario`) REFERENCES `usuarios` (`id_usuario`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
