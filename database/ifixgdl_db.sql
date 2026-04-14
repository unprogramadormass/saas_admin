-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Servidor: 127.0.0.1
-- Tiempo de generación: 13-04-2026 a las 05:38:14
-- Versión del servidor: 10.4.32-MariaDB
-- Versión de PHP: 8.0.30

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Base de datos: `ifixgdl_db`
--

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `dev_complejidades`
--

CREATE TABLE IF NOT EXISTS `dev_complejidades` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_name` varchar(100) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `multiplicador` decimal(4,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `dev_complejidades`
--

INSERT IGNORE INTO `dev_complejidades` (`id`, `key_name`, `nombre`, `multiplicador`) VALUES
(1, 'basic', 'Funciones Esenciales (MVP)', 1.00),
(2, 'standard', 'Profesional (Módulos Medios)', 1.40),
(3, 'premium', 'Premium (Animado, Intranet, Complejidad Alta)', 2.20);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `dev_tipos`
--

CREATE TABLE IF NOT EXISTS `dev_tipos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_name` varchar(100) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `precio_base` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `dev_tipos`
--

INSERT IGNORE INTO `dev_tipos` (`id`, `key_name`, `nombre`, `precio_base`) VALUES
(1, 'landing', 'Landing Page (Informativa, 1 Vista)', 2500.00),
(2, 'corporate', 'Sitio Web Corporativo (5-10 secciones)', 5500.00),
(3, 'ecommerce', 'Tienda en Línea (Con carrito y pagos)', 8500.00),
(4, 'webapp', 'Sistema a Medida / App Híbrida', 18000.00);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `leads_cotizaciones`
--

CREATE TABLE IF NOT EXISTS `leads_cotizaciones` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `telefono` varchar(20) NOT NULL,
  `servicio_tipo` varchar(50) NOT NULL,
  `equipo` varchar(50) DEFAULT NULL,
  `problema` varchar(100) DEFAULT NULL,
  `total_estimado` varchar(50) DEFAULT NULL,
  `atendido` tinyint(1) DEFAULT 0,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `leads_reciclaje`
--

CREATE TABLE IF NOT EXISTS `leads_reciclaje` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `nombre` varchar(100) NOT NULL,
  `telefono` varchar(20) NOT NULL,
  `tipo_equipo` varchar(50) NOT NULL,
  `estado` varchar(50) NOT NULL,
  `solicita_recoleccion` tinyint(1) DEFAULT 0,
  `atendido` tinyint(1) DEFAULT 0,
  `fecha_registro` timestamp NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `maint_equipos`
--

CREATE TABLE IF NOT EXISTS `maint_equipos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_name` varchar(100) NOT NULL,
  `nombre` varchar(150) NOT NULL,
  `costo` decimal(10,2) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Volcado de datos para la tabla `maint_equipos`
--

INSERT IGNORE INTO `maint_equipos` (`id`, `key_name`, `nombre`, `costo`) VALUES
(1, 'pc_basic', 'PC de Escritorio / Laptop (Básico)', 450.00),
(2, 'pc_gaming', 'PC Gamer (Limpieza y Pasta Térmica Alta Calidad)', 750.00),
(3, 'console', 'Consola (Limpieza Profunda)', 500.00),
(4, 'macbook', 'MacBook Air/Pro (Mantenimiento interno)', 700.00);

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rep_marcas`
--

CREATE TABLE IF NOT EXISTS `rep_marcas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `key_name` varchar(100) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `key_name` (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rep_categorias`
--

CREATE TABLE IF NOT EXISTS `rep_categorias` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `marca_id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `key_name` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `marca_id` (`marca_id`),
  CONSTRAINT `rep_categorias_ibfk_1` FOREIGN KEY (`marca_id`) REFERENCES `rep_marcas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rep_familias`
--

CREATE TABLE IF NOT EXISTS `rep_familias` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `categoria_id` int(11) NOT NULL,
  `nombre` varchar(100) NOT NULL,
  `key_name` varchar(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `categoria_id` (`categoria_id`),
  CONSTRAINT `rep_familias_ibfk_1` FOREIGN KEY (`categoria_id`) REFERENCES `rep_categorias` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rep_modelos`
--

CREATE TABLE IF NOT EXISTS `rep_modelos` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `marca_id` int(11) NOT NULL,
  `categoria_id` int(11) NOT NULL DEFAULT 0,
  `familia_id` int(11) NOT NULL DEFAULT 0,
  `equipo_nombre` varchar(100) NOT NULL,
  `key_name` varchar(100) NOT NULL,
  PRIMARY KEY (`id`),
  KEY `marca_id` (`marca_id`),
  KEY `categoria_id` (`categoria_id`),
  KEY `familia_id` (`familia_id`),
  CONSTRAINT `rep_modelos_ibfk_1` FOREIGN KEY (`marca_id`) REFERENCES `rep_marcas` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Estructura de tabla para la tabla `rep_fallas`
--

CREATE TABLE IF NOT EXISTS `rep_fallas` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `modelo_id` int(11) NOT NULL,
  `key_name` varchar(100) NOT NULL,
  `descripcion` varchar(150) NOT NULL,
  `costo_diagnostico` decimal(10,2) DEFAULT 0.00,
  `costo_refaccion` decimal(10,2) NOT NULL DEFAULT 0.00,
  `costo_mano_obra` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `modelo_id` (`modelo_id`),
  CONSTRAINT `rep_fallas_ibfk_1` FOREIGN KEY (`modelo_id`) REFERENCES `rep_modelos` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
