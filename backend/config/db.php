<?php
// Configuración de Sesión Global y Segura
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => $_SERVER['HTTP_HOST'] ?? 'localhost',
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
    session_start();
}

$master_host = "127.0.0.1";
$master_user = "root";
$master_pass = "";
$master_db   = "saas_master";

$conn = new mysqli($master_host, $master_user, $master_pass);
if ($conn->connect_error) {
    die(json_encode(['success' => false, 'error' => 'Error de conexión: ' . $conn->connect_error]));
}
$conn->set_charset("utf8mb4");

// Create database if not exists
$conn->query("CREATE DATABASE IF NOT EXISTS `$master_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$conn->select_db($master_db);

// Second Connection for iFix Section
$ifix_db = "ifixgdl_db";
$conn_ifix = new mysqli($master_host, $master_user, $master_pass);
if (!$conn_ifix->connect_error) {
    $conn_ifix->set_charset("utf8mb4");
    $conn_ifix->query("CREATE DATABASE IF NOT EXISTS `$ifix_db` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $conn_ifix->select_db($ifix_db);
    
    // Auto-instalar tablas de ifix si no existen
    $check_ifix_table = $conn_ifix->query("SHOW TABLES LIKE 'dev_complejidades'");
    if ($check_ifix_table && $check_ifix_table->num_rows == 0) {
        $ifix_sql_file = __DIR__ . '/../../database/ifixgdl_db.sql';
        if(file_exists($ifix_sql_file)){
            $ifix_sql_content = file_get_contents($ifix_sql_file);
            $conn_ifix->multi_query($ifix_sql_content);
            while ($conn_ifix->more_results() && $conn_ifix->next_result()) {;}
        }
    }

    // Auto-patch for "atendido" columns in leads tables
    $colAtendidoCot = $conn_ifix->query("SHOW COLUMNS FROM leads_cotizaciones LIKE 'atendido'");
    if ($colAtendidoCot && $colAtendidoCot->num_rows == 0) {
        $conn_ifix->query("ALTER TABLE leads_cotizaciones ADD atendido TINYINT(1) DEFAULT 0");
    }

    $colAtendidoRec = $conn_ifix->query("SHOW COLUMNS FROM leads_reciclaje LIKE 'atendido'");
    if ($colAtendidoRec && $colAtendidoRec->num_rows == 0) {
        $conn_ifix->query("ALTER TABLE leads_reciclaje ADD atendido TINYINT(1) DEFAULT 0");
    }

    // Auto-patch for hierarchical database (Categorias, Familias)
    $conn_ifix->query("CREATE TABLE IF NOT EXISTS rep_categorias (
        id INT AUTO_INCREMENT PRIMARY KEY,
        marca_id INT NOT NULL,
        nombre VARCHAR(100) NOT NULL,
        key_name VARCHAR(100)
    )");

    $conn_ifix->query("CREATE TABLE IF NOT EXISTS rep_familias (
        id INT AUTO_INCREMENT PRIMARY KEY,
        categoria_id INT NOT NULL,
        nombre VARCHAR(100) NOT NULL,
        key_name VARCHAR(100)
    )");

    $colCatMod = $conn_ifix->query("SHOW COLUMNS FROM rep_modelos LIKE 'categoria_id'");
    if ($colCatMod && $colCatMod->num_rows == 0) {
        $conn_ifix->query("ALTER TABLE rep_modelos ADD categoria_id INT NOT NULL DEFAULT 0, ADD familia_id INT NOT NULL DEFAULT 0");
    }

    $colDiagFalla = $conn_ifix->query("SHOW COLUMNS FROM rep_fallas LIKE 'costo_diagnostico'");
    if ($colDiagFalla && $colDiagFalla->num_rows == 0) {
        $conn_ifix->query("ALTER TABLE rep_fallas ADD costo_diagnostico DECIMAL(10,2) DEFAULT 0.00");
    }

    // Database Cleanup Patch
    $colFamNom = $conn_ifix->query("SHOW COLUMNS FROM rep_modelos LIKE 'familia_nombre'");
    if ($colFamNom && $colFamNom->num_rows > 0) {
        $conn_ifix->query("ALTER TABLE rep_modelos DROP COLUMN familia_nombre");
    }
    // Resize KEYs to 100
    $conn_ifix->query("ALTER TABLE rep_modelos MODIFY COLUMN key_name VARCHAR(100)");
    $conn_ifix->query("ALTER TABLE rep_marcas MODIFY COLUMN key_name VARCHAR(100)");
    $conn_ifix->query("ALTER TABLE rep_fallas MODIFY COLUMN key_name VARCHAR(100)");
}

// Auto-instalar tablas si no existen
$check_table = $conn->query("SHOW TABLES LIKE 'empresas'");
if ($check_table->num_rows == 0) {
    $sql_file = __DIR__ . '/../../database/saas_master.sql';
    if(file_exists($sql_file)){
        $sql_content = file_get_contents($sql_file);
        $conn->multi_query($sql_content);
        while ($conn->more_results() && $conn->next_result()) {;}
    }
} else {
    // Asegurar que la tabla admins exista (Por compatibilidad si ya tenían empresas)
    $sql_admins = "CREATE TABLE IF NOT EXISTS admins (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(50) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        rol VARCHAR(50) NOT NULL DEFAULT 'subadmin',
        permisos TEXT DEFAULT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )";
    $conn->query($sql_admins);

    $check_admin = $conn->query("SELECT id FROM admins LIMIT 1");
    if ($check_admin && $check_admin->num_rows == 0) {
        $default_pass = password_hash('admin123', PASSWORD_BCRYPT);
        $conn->query("INSERT INTO admins (username, password_hash) VALUES ('admin', '$default_pass')");
    } else {
        // FORZAR RESEt (Elimina esto en produccion)
        $default_pass = password_hash('admin123', PASSWORD_BCRYPT);
        $conn->query("UPDATE admins SET password_hash = '$default_pass' WHERE username = 'admin'");
    }
    
    // Auto-patch (Updates iterativos sin romper instalacion vieja)
    $colCheck = $conn->query("SHOW COLUMNS FROM empresas LIKE 'licencia_asignada'");
    if ($colCheck && $colCheck->num_rows == 0) {
        $conn->query("ALTER TABLE empresas ADD licencia_asignada VARCHAR(50) DEFAULT NULL AFTER fecha_vencimiento");
    }

    // Role & Permissions Patch
    $colRol = $conn->query("SHOW COLUMNS FROM admins LIKE 'rol'");
    if ($colRol && $colRol->num_rows > 0) {
        $conn->query("ALTER TABLE admins MODIFY COLUMN rol VARCHAR(50) NOT NULL DEFAULT 'subadmin'");
    } else {
        $conn->query("ALTER TABLE admins ADD rol VARCHAR(50) NOT NULL DEFAULT 'subadmin', ADD permisos TEXT DEFAULT NULL");
    }

    // Author Marks
    $colFirmaEmpresa = $conn->query("SHOW COLUMNS FROM empresas LIKE 'creado_por'");
    if ($colFirmaEmpresa && $colFirmaEmpresa->num_rows == 0) {
        $conn->query("ALTER TABLE empresas ADD creado_por VARCHAR(50) DEFAULT NULL");
    }
    $colFirmaLicencia = $conn->query("SHOW COLUMNS FROM licencias LIKE 'creado_por'");
    if ($colFirmaLicencia && $colFirmaLicencia->num_rows == 0) {
        $conn->query("ALTER TABLE licencias ADD creado_por VARCHAR(50) DEFAULT NULL");
    }

    // Logging Tables Auto-Generation
    $conn->query("CREATE TABLE IF NOT EXISTS log_conexiones (
        id INT AUTO_INCREMENT PRIMARY KEY,
        usuario VARCHAR(50), ip VARCHAR(45) NOT NULL, coordenadas VARCHAR(255) DEFAULT NULL,
        pais VARCHAR(100) DEFAULT NULL, fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS log_accesos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        intento_usuario VARCHAR(50), ip VARCHAR(45) NOT NULL, coordenadas VARCHAR(255) DEFAULT NULL,
        exitoso TINYINT(1) DEFAULT 0, motivo VARCHAR(255) DEFAULT NULL, fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $conn->query("CREATE TABLE IF NOT EXISTS log_movimientos (
        id INT AUTO_INCREMENT PRIMARY KEY,
        operador VARCHAR(50) NOT NULL, accion VARCHAR(100) NOT NULL, detalles TEXT,
        ip VARCHAR(45), fecha TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");
}
?>
