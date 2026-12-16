-- phpMyAdmin SQL Dump
-- version 5.2.3
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 16-12-2026 a las 23:46:17
-- Versión del servidor: 10.11.19-MariaDB
-- Versión de PHP: 8.3.37

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `ticketsbd`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ticket`
--

CREATE TABLE `ticket` (
  `id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `apellido` varchar(100) NOT NULL,
  `correo` varchar(160) NOT NULL,
  `categoria` varchar(40) NOT NULL,
  `asunto` varchar(200) DEFAULT NULL,
  `descripcion` text DEFAULT NULL,
  `estado` enum('abierto','en_progreso','pendiente','resuelto','cerrado','spam') NOT NULL DEFAULT 'abierto',
  `prioridad` enum('baja','media','alta','urgente') NOT NULL DEFAULT 'media',
  `asignado_id` int(11) DEFAULT NULL,
  `destacado` tinyint(1) NOT NULL DEFAULT 0,
  `token` varchar(64) DEFAULT NULL,
  `fecha_creacion` datetime NOT NULL DEFAULT current_timestamp(),
  `fecha_actualizacion` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `fecha_cierre` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `ticket`
--

INSERT INTO `ticket` (`id`, `nombre`, `apellido`, `correo`, `categoria`, `asunto`, `descripcion`, `estado`, `prioridad`, `asignado_id`, `destacado`, `token`, `fecha_creacion`, `fecha_actualizacion`, `fecha_cierre`) VALUES
(1, 'AAAAAAAA', 'AAAAAA', 'AAAAAAAAA@AAAA', 'consulta', 'Consulta #1', 'AAAAAAAAAAA', 'abierto', 'media', NULL, 0, '8d43c15df9a011f194f4d89ef3227653', '2026-12-16 18:32:17', '2026-12-16 18:32:18', NULL),
(2, 'BB', 'BBB', 'BBBBBBBB@BBBBBB', 'incidente', 'Incidente #2', 'BBBBBBBBBBBBBBBBBB', 'abierto', 'media', NULL, 0, '8d43ca2ff9a011f194f4d89ef3227653', '2026-12-16 18:32:17', '2026-12-16 18:32:18', NULL),
(3, 'CCCCCCC', 'CCCCCCCC', 'CCCCCCC@CCCCCC', 'incidente', 'Incidente #3', 'CCCCCCCCCCCC', 'abierto', 'media', NULL, 0, '8d43cb7cf9a011f194f4d89ef3227653', '2026-12-16 18:32:17', '2026-12-16 18:32:18', NULL),
(4, 'jorge', 'perez', 'jorgeperez@gmai', 'consulta', 'Consulta #4', 'la impresora falla', 'abierto', 'media', NULL, 0, '8d43cc5af9a011f194f4d89ef3227653', '2026-12-16 18:32:17', '2026-12-16 18:32:18', NULL),
(8, 'ZZZZZZZZZZZ', 'ZZZZZZZZ', 'ZZZZZZ@ZZZZ', 'solicitud', 'Solicitud #8', 'ZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZ', 'abierto', 'media', NULL, 0, '8d43cd0cf9a011f194f4d89ef3227653', '2026-12-16 18:32:17', '2026-12-16 18:32:18', NULL);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `ticket_mensajes`
--

CREATE TABLE `ticket_mensajes` (
  `id` int(11) NOT NULL,
  `ticket_id` int(11) NOT NULL,
  `autor_tipo` enum('cliente','agente','sistema') NOT NULL,
  `autor_id` int(11) DEFAULT NULL,
  `autor_nombre` varchar(160) NOT NULL,
  `autor_correo` varchar(160) DEFAULT NULL,
  `mensaje` text NOT NULL,
  `es_nota_interna` tinyint(1) NOT NULL DEFAULT 0,
  `fecha` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `usuarios`
--

CREATE TABLE `usuarios` (
  `id` int(11) NOT NULL,
  `nombre` varchar(80) NOT NULL,
  `apellido` varchar(80) NOT NULL,
  `correo` varchar(160) NOT NULL,
  `contraseña` varchar(255) NOT NULL,
  `rol` enum('admin','agente') NOT NULL DEFAULT 'admin',
  `google_id` varchar(120) DEFAULT NULL,
  `avatar_url` varchar(255) DEFAULT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `fecha_registro` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `usuarios`
--

INSERT INTO `usuarios` (`id`, `nombre`, `apellido`, `correo`, `contraseña`, `rol`, `google_id`, `avatar_url`, `activo`, `fecha_registro`) VALUES
(1, 'Administrador', 'Soporte', 'admin@soporte.local', '$2y$10$hgcYRmpwfV3r7pkLHmkZhe9B1p1dKXKE10RfjeMKgo.sqZL2wXWki', 'admin', NULL, NULL, 1, '2026-12-16 18:32:19');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `ticket`
--
ALTER TABLE `ticket`
  ADD PRIMARY KEY (`id`);

--
-- Indices de la tabla `ticket_mensajes`
--
ALTER TABLE `ticket_mensajes`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ticket_fecha` (`ticket_id`,`fecha`);

--
-- Indices de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  ADD PRIMARY KEY (`id`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `ticket`
--
ALTER TABLE `ticket`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;

--
-- AUTO_INCREMENT de la tabla `ticket_mensajes`
--
ALTER TABLE `ticket_mensajes`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT de la tabla `usuarios`
--
ALTER TABLE `usuarios`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
