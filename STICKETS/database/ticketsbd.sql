-- Esquema completo del sistema de tickets basado en FreeScout para invitados (ticketsbd)

CREATE DATABASE IF NOT EXISTS `ticketsbd`
  DEFAULT CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `ticketsbd`;

CREATE TABLE IF NOT EXISTS `usuarios` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(80) NOT NULL,
  `apellido` VARCHAR(80) NOT NULL,
  `correo` VARCHAR(160) NOT NULL,
  `contraseña` VARCHAR(255) NOT NULL,
  `rol` ENUM('admin','agente') NOT NULL DEFAULT 'agente',
  `google_id` VARCHAR(120) DEFAULT NULL,
  `avatar_url` VARCHAR(255) DEFAULT NULL,
  `activo` TINYINT(1) NOT NULL DEFAULT 1,
  `fecha_registro` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ticket` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `nombre` VARCHAR(100) NOT NULL,
  `apellido` VARCHAR(100) NOT NULL,
  `correo` VARCHAR(160) NOT NULL,
  `categoria` VARCHAR(40) NOT NULL,
  `asunto` VARCHAR(200) DEFAULT NULL,
  `descripcion` TEXT DEFAULT NULL,
  `estado` ENUM('abierto','en_progreso','pendiente','resuelto','cerrado','spam') NOT NULL DEFAULT 'abierto',
  `prioridad` ENUM('baja','media','alta','urgente') NOT NULL DEFAULT 'media',
  `asignado_id` INT DEFAULT NULL,
  `destacado` TINYINT(1) NOT NULL DEFAULT 0,
  `token` VARCHAR(64) DEFAULT NULL,
  `fecha_creacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `fecha_actualizacion` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `fecha_cierre` DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_estado` (`estado`),
  KEY `idx_asignado` (`asignado_id`),
  KEY `idx_correo` (`correo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `ticket_mensajes` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `ticket_id` INT NOT NULL,
  `autor_tipo` ENUM('cliente','agente','sistema') NOT NULL,
  `autor_id` INT DEFAULT NULL,
  `autor_nombre` VARCHAR(160) NOT NULL,
  `autor_correo` VARCHAR(160) DEFAULT NULL,
  `mensaje` TEXT NOT NULL,
  `es_nota_interna` TINYINT(1) NOT NULL DEFAULT 0,
  `fecha` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ticket_fecha` (`ticket_id`, `fecha`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
