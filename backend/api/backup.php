<?php
// backend/api/backup.php
// Generador y Forzador de Descargas de Backups SQL nativo

ini_set('display_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    die("No autorizado");
}

$id_empresa = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id_empresa <= 0) {
    die("ID de empresa inválido");
}

// Obtener datos de la empresa
$stmt = $conn->prepare("SELECT db_host, db_name, db_user, db_pass, codigo_empresa FROM empresas WHERE id = ?");
$stmt->bind_param("i", $id_empresa);
$stmt->execute();
$res = $stmt->get_result();

if ($res->num_rows === 0) {
    die("Empresa no encontrada");
}

$empresa = $res->fetch_assoc();
$stmt->close();
$conn->close();

$db_host = $empresa['db_host'];
$db_name = $empresa['db_name'];
$db_user = $empresa['db_user'];
$db_pass = $empresa['db_pass'];
$codigo  = strtolower($empresa['codigo_empresa']);

// Intentar conectarnos a la base de datos del cliente
$dump_conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
if ($dump_conn->connect_error) {
    die("Error al conectar a la base de datos de la empresa: " . $dump_conn->connect_error);
}
$dump_conn->set_charset("utf8mb4");

$fecha_hora = date('Ymd_His');
$filename = "respaldo_{$codigo}_{$fecha_hora}.sql";

// Headers para forzar descarga
header('Content-Type: application/sql');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

// Generar Dump
echo "-- Respaldo Completo SaaS CRM\n";
echo "-- Empresa: " . strtoupper($codigo) . "\n";
echo "-- Base de Datos: " . $db_name . "\n";
echo "-- Fecha Generación: " . date('Y-m-d H:i:s') . "\n";
echo "-- --------------------------------------------------------\n\n";

echo "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
echo "START TRANSACTION;\n";
echo "SET time_zone = \"+00:00\";\n\n";

$tables = [];
$res_tables = $dump_conn->query("SHOW TABLES");
if ($res_tables) {
    while ($row = $res_tables->fetch_row()) {
        $tables[] = $row[0];
    }
}

foreach ($tables as $table) {
    echo "--\n-- Estructura de tabla para la tabla `{$table}`\n--\n\n";
    echo "DROP TABLE IF EXISTS `{$table}`;\n";
    $res_create = $dump_conn->query("SHOW CREATE TABLE `{$table}`");
    $row_create = $res_create->fetch_row();
    echo $row_create[1] . ";\n\n";
    
    echo "--\n-- Volcado de datos para la tabla `{$table}`\n--\n\n";
    $res_data = $dump_conn->query("SELECT * FROM `{$table}`");
    $num_rows = $res_data->num_rows;
    
    if ($num_rows > 0) {
        $fields_count = $res_data->field_count;
        $insert_head = "INSERT INTO `{$table}` VALUES ";
        echo $insert_head;
        $counter = 0;
        
        while ($row_data = $res_data->fetch_row()) {
            $counter++;
            echo "(";
            for ($i = 0; $i < $fields_count; $i++) {
                $row_data[$i] = addslashes($row_data[$i]);
                $row_data[$i] = str_replace("\n", "\\n", $row_data[$i]);
                
                if (isset($row_data[$i])) {
                    echo "'" . $row_data[$i] . "'";
                } else {
                    echo "NULL";
                }
                if ($i < ($fields_count - 1)) {
                    echo ",";
                }
            }
            if ($counter < $num_rows) {
                echo "),\n";
            } else {
                echo ");\n\n";
            }
        }
    }
    echo "-- --------------------------------------------------------\n\n";
}

echo "COMMIT;\n";
$dump_conn->close();
exit;
