-- Script para crear la base de datos y las tablas de referencia (basado en el volcado proporcionado)
CREATE DATABASE IF NOT EXISTS `test2` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `test2`;

-- Tabla departamentos
CREATE TABLE IF NOT EXISTS `departamentos` (
  `id_departamento` int(11) NOT NULL AUTO_INCREMENT,
  `nombre_area` varchar(50) NOT NULL,
  PRIMARY KEY (`id_departamento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `departamentos` (`id_departamento`, `nombre_area`) VALUES
(1, 'Nutriología'),
(2, 'Psicología'),
(3, 'Fisioterapia'),
(4, 'Medicina General')
ON DUPLICATE KEY UPDATE nombre_area=VALUES(nombre_area);

-- Tabla citas (solicitudes) — ahora incluye `fecha_cita` (puede ser NULL)
CREATE TABLE IF NOT EXISTS `citas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `apellidos` varchar(150) NOT NULL,
  `correo` varchar(150) NOT NULL,
  `telefono` varchar(50) NOT NULL,
  `matricula` varchar(50) DEFAULT NULL,
  `info` text DEFAULT NULL,
  `fecha_cita` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `id_departamentos` int(11) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `id_departamentos` (`id_departamentos`),
  CONSTRAINT `citas_ibfk_1` FOREIGN KEY (`id_departamentos`) REFERENCES `departamentos` (`id_departamento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabla usuarios (estructura de referencia)
CREATE TABLE IF NOT EXISTS `usuarios` (
  `id_usuario` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `correo` varchar(100) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `id_departamento` int(11) DEFAULT NULL,
  `rol` enum('admin','encargado') DEFAULT 'encargado',
  PRIMARY KEY (`id_usuario`),
  UNIQUE KEY `correo` (`correo`),
  KEY `id_departamento` (`id_departamento`),
  CONSTRAINT `usuarios_ibfk_1` FOREIGN KEY (`id_departamento`) REFERENCES `departamentos` (`id_departamento`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
