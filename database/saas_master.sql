-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 05-03-2026 a las 18:56:10
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `saas_master`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `empresas`
--

CREATE TABLE `empresas` (
  `id` int(11) NOT NULL,
  `codigo_empresa` varchar(50) NOT NULL,
  `nombre_empresa` varchar(100) NOT NULL,
  `rfc` varchar(50) DEFAULT NULL,
  `telefono` varchar(20) DEFAULT NULL,
  `correo_contacto` varchar(100) DEFAULT NULL,
  `direccion` text DEFAULT NULL,
  `db_host` varchar(100) DEFAULT '127.0.0.1',
  `db_name` varchar(100) NOT NULL,
  `db_user` varchar(100) DEFAULT 'root',
  `db_pass` varchar(255) DEFAULT '',
  `activation` int(1) NOT NULL DEFAULT 0,
  `fecha_vencimiento` date DEFAULT NULL,
  `licencia_asignada` varchar(50) DEFAULT NULL,
  `creado_en` timestamp NOT NULL DEFAULT current_timestamp(),
  `creado_por` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `empresas`
--

INSERT INTO `empresas` (`id`, `codigo_empresa`, `nombre_empresa`, `rfc`, `telefono`, `correo_contacto`, `direccion`, `db_host`, `db_name`, `db_user`, `db_pass`, `activation`, `fecha_vencimiento`, `licencia_asignada`, `creado_en`) VALUES
(1, 'EMP001', 'Empresa de Prueba S.A.', NULL, NULL, NULL, NULL, '127.0.0.1', 'tickets_emp001', 'root', '', 0, '2026-12-31', NULL, '2026-03-03 18:45:45'),
(2, 'IFX01', 'iFixGDL', NULL, NULL, NULL, NULL, '127.0.0.1', 'tickets_ifx01', 'root', '', 1, '2026-03-17', NULL, '2026-03-03 21:43:51'),
(3, 'CSP02', 'CPSP', NULL, NULL, NULL, NULL, '127.0.0.1', 'tickets_csp02', 'root', '', 0, '2026-03-17', NULL, '2026-03-03 21:44:22');

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `licencias`
--

CREATE TABLE `licencias` (
  `id` int(11) NOT NULL,
  `codigo_licencia` varchar(50) NOT NULL,
  `tipo` enum('permanente','temporal') NOT NULL,
  `dias_duracion` int(11) DEFAULT 0,
  `usada` tinyint(1) DEFAULT 0,
  `empresa_asignada_id` int(11) DEFAULT NULL,
  `fecha_creacion` timestamp NOT NULL DEFAULT current_timestamp(),
  `creado_por` varchar(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `licencias`
--

INSERT INTO `licencias` (`id`, `codigo_licencia`, `tipo`, `dias_duracion`, `usada`, `empresa_asignada_id`, `fecha_creacion`) VALUES
(1, 'HD-75CD-A460-9EC1', 'permanente', 0, 0, NULL, '2026-03-03 21:44:39'),
(2, 'HD-6CC4-3ACB-8349', 'permanente', 0, 0, NULL, '2026-03-03 21:59:30'),
(3, 'HD-F159-B492-AA25', 'permanente', 0, 0, NULL, '2026-03-03 22:00:03');

--
-- Estructura de tabla para la tabla `admins`
--

CREATE TABLE `admins` (
  `id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `rol` enum('superadmin','subadmin') NOT NULL DEFAULT 'superadmin',
  `permisos` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `log_conexiones` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `usuario` VARCHAR(50),
  `ip` VARCHAR(45) NOT NULL,
  `coordenadas` VARCHAR(255) DEFAULT NULL,
  `pais` VARCHAR(100) DEFAULT NULL,
  `fecha` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `log_accesos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `intento_usuario` VARCHAR(50),
  `ip` VARCHAR(45) NOT NULL,
  `coordenadas` VARCHAR(255) DEFAULT NULL,
  `exitoso` TINYINT(1) DEFAULT 0,
  `motivo` VARCHAR(255) DEFAULT NULL,
  `fecha` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS `log_movimientos` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `operador` VARCHAR(50) NOT NULL,
  `accion` VARCHAR(100) NOT NULL,
  `detalles` TEXT,
  `ip` VARCHAR(45),
  `fecha` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `admins`
-- (Contraseña predeterminada: admin123)
--

INSERT INTO `admins` (`id`, `username`, `password_hash`, `created_at`) VALUES
(1, 'admin', '$2y$10$wE/x3u5i.U.0S5vYl7CUKO2D.A3Cq6I3179YdCHoOEKpD2.Y8A9wG', '2026-03-03 18:45:45');

--
-- Índices para tablas volcadas
--

--
-- Indices de la tabla `empresas`
--
ALTER TABLE `empresas`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo_empresa` (`codigo_empresa`);

--
-- Indices de la tabla `licencias`
--
ALTER TABLE `licencias`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `codigo_licencia` (`codigo_licencia`);

--
-- Indices de la tabla `admins`
--
ALTER TABLE `admins`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `username` (`username`);

--
-- AUTO_INCREMENT de las tablas volcadas
--

--
-- AUTO_INCREMENT de la tabla `empresas`
--
ALTER TABLE `empresas`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `licencias`
--
ALTER TABLE `licencias`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT de la tabla `admins`
--
ALTER TABLE `admins`
  MODIFY `id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
