<?php
ini_set('display_errors', 0);
error_reporting(0);

require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    die(json_encode(['success' => false, 'error' => 'No autorizado']));
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    die(json_encode(['success' => false, 'error' => 'Método no permitido']));
}

$csrf_token = $_POST['csrf_token'] ?? '';
if (!hash_equals($_SESSION['csrf_token'] ?? '', $csrf_token)) {
    die(json_encode(['success' => false, 'error' => 'Validación de seguridad CSRF fallida. Petición bloqueada.']));
}

header('Content-Type: application/json');
$action = $_POST['action'] ?? '';

// Helpers Funcionales RBAC y Logs
function tiene_permiso($modulo) {
    if (($_SESSION['admin_role'] ?? '') === 'superadmin' || ($_SESSION['admin_username'] ?? '') === 'admin') return true;
    return in_array($modulo, $_SESSION['admin_perms'] ?? []);
}

function auditar_movimiento($conn, $accion, $detalles) {
    $ip = $_SERVER['REMOTE_ADDR'];
    $operador = $_SESSION['admin_username'] ?? 'Desconocido';
    $stmt = $conn->prepare("INSERT INTO log_movimientos (operador, accion, detalles, ip) VALUES (?, ?, ?, ?)");
    $stmt->bind_param("ssss", $operador, $accion, $detalles, $ip);
    $stmt->execute();
}

$current_user = $_SESSION['admin_username'] ?? 'Desconocido';

try {
    switch($action) {
    // ---------------------------------------------------------
    // 1. LISTAR EMPRESAS
    // ---------------------------------------------------------
    case 'listar':
        if (!tiene_permiso('ver_empresas')) throw new Exception("Permiso DENEGADO (ver_empresas)");
        $res = $conn->query("SELECT * FROM empresas ORDER BY creado_en DESC");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    // ---------------------------------------------------------
    // 2. CREAR EMPRESA Y SU BASE DE DATOS FÍSICA
    // ---------------------------------------------------------
    case 'crear_empresa':
        // Recoger datos del formulario
        $nombre = trim($_POST['nombre_empresa']);
        $codigo = strtoupper(trim($_POST['codigo_empresa']));
        $rfc = trim($_POST['rfc'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo = trim($_POST['correo'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $licencia_input = trim($_POST['licencia_codigo'] ?? '');
        
        // Datos por defecto para el entorno de la empresa
        $db_name = "tickets_" . strtolower($codigo);
        $db_host = "127.0.0.1";
        $db_user = "root";
        $db_pass = "";
        $activation = 0; // Por defecto desactivada hasta que la apruebes
        
        $fecha_vencimiento = date('Y-m-d', strtotime('+14 days')); // Trial by default

        $id_licencia = null;

        // Validar licencia si se mandó
        if (!empty($licencia_input)) {
            $stmt_lic = $conn->prepare("SELECT id, tipo, dias_duracion, usada FROM licencias WHERE codigo_licencia = ?");
            if (!$stmt_lic) throw new Exception("Error en query de licencias: " . $conn->error);
            $stmt_lic->bind_param("s", $licencia_input);
            $stmt_lic->execute();
            $res_lic = $stmt_lic->get_result();
            if ($res_lic->num_rows > 0) {
                $row_lic = $res_lic->fetch_assoc();
                if ($row_lic['usada'] == 1) {
                    echo json_encode(['success' => false, 'error' => 'La licencia ingresada ya ha sido utilizada.']);
                    exit;
                }
                
                $id_licencia = $row_lic['id'];
                
                if ($row_lic['tipo'] == 'permanente') {
                    $fecha_vencimiento = '2099-12-31'; 
                } else {
                    $dias = (int)$row_lic['dias_duracion'];
                    $fecha_vencimiento = date('Y-m-d', strtotime("+$dias days"));
                }
                $activation = 1; // Auto-activate si la licencia es válida
            } else {
                echo json_encode(['success' => false, 'error' => 'Código de licencia totalmente inválido.']);
                exit;
            }
        }

        if (!tiene_permiso('empresas_crear')) throw new Exception("Permiso DENEGADO (empresas_crear)");

        $sql = "INSERT INTO empresas (codigo_empresa, nombre_empresa, rfc, telefono, correo_contacto, direccion, db_host, db_name, db_user, db_pass, activation, fecha_vencimiento, licencia_asignada, creado_por) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
        
        $stmt = $conn->prepare($sql);
        if (!$stmt) throw new Exception("Error insertando empresa: " . $conn->error);
        $stmt->bind_param("ssssssssssisss", $codigo, $nombre, $rfc, $telefono, $correo, $direccion, $db_host, $db_name, $db_user, $db_pass, $activation, $fecha_vencimiento, $licencia_input, $current_user);
        
        if($stmt->execute()) {
            auditar_movimiento($conn, "Creación de Empresa", "Empresa $codigo creada");
            
            // 2.2 Crear la base de datos física
            $sql_create_db = "CREATE DATABASE IF NOT EXISTS `$db_name` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
            
            if ($conn->query($sql_create_db) === TRUE) {
                
                // 2.3 Conectarse a la nueva base de datos recién creada
                $new_db_conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
                
                // Ruta actualizada para el archivo tickets.sql
                $archivo_sql = __DIR__ . '/../../database/tickets.sql'; 
                
                if (file_exists($archivo_sql)) {
                    
                    // Función para importar SQL con soporte para DELIMITER (Triggers)
                    $importar_sql = function($conexion, $ruta) {
                        $query = ''; $delimiter = ';'; $lineas = file($ruta);
                        foreach ($lineas as $linea) {
                            $linea_trim = trim($linea);
                            if (empty($linea_trim) || strpos($linea_trim, '--') === 0 || strpos($linea_trim, '/*') === 0) continue;
                            if (preg_match('/^DELIMITER\s+(.+)$/i', $linea_trim, $matches)) { $delimiter = $matches[1]; continue; }
                            $query .= $linea;
                            if (preg_match('/' . preg_quote($delimiter, '/') . '\s*$/i', $linea_trim)) {
                                $query_ejecutar = preg_replace('/' . preg_quote($delimiter, '/') . '\s*$/i', '', trim($query));
                                if (!$conexion->query($query_ejecutar)) return "Error en BD: " . $conexion->error;
                                $query = '';
                            }
                        }
                        return true;
                    };
                    
                    // Ejecutar la importación
                    $resultado = $importar_sql($new_db_conn, $archivo_sql);
                    $new_db_conn->close();
                    
                    if ($resultado === true) {
                        if ($id_licencia) {
                            $id_emp = $stmt->insert_id;
                            $conn->query("UPDATE licencias SET usada = 1, empresa_asignada_id = $id_emp WHERE id = $id_licencia");
                        }
                        echo json_encode(['success' => true, 'message' => 'Empresa y Base de Datos creadas con éxito.']);
                    } else {
                        echo json_encode(['success' => false, 'error' => 'Empresa creada, pero falló la importación: ' . $resultado]);
                    }
                } else {
                    echo json_encode(['success' => false, 'error' => 'Empresa y BD creadas, pero no se encontró el archivo tickets.sql para poblar las tablas.']);
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Registro creado, pero no se pudo crear la base de datos física: ' . $conn->error]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'El código de empresa ya existe o hubo un error: ' . $conn->error]);
        }
        break;

    // ---------------------------------------------------------
    // 3. EDITAR EMPRESA
    // ---------------------------------------------------------
    case 'editar_empresa':
        if (!tiene_permiso('empresas_editar')) throw new Exception("Permiso DENEGADO (empresas_editar)");
        $id = (int)$_POST['id_empresa'];
        $nombre = trim($_POST['nombre_empresa']);
        $rfc = trim($_POST['rfc'] ?? '');
        $telefono = trim($_POST['telefono'] ?? '');
        $correo = trim($_POST['correo'] ?? '');
        $direccion = trim($_POST['direccion'] ?? '');
        $licencia_input = trim($_POST['licencia_codigo'] ?? '');
        
        $id_licencia = null;
        $nueva_fecha = null;

        // Si se envió una licencia nueva, validarla
        if (!empty($licencia_input)) {
            $stmt_lic = $conn->prepare("SELECT id, tipo, dias_duracion, usada FROM licencias WHERE codigo_licencia = ?");
            if (!$stmt_lic) throw new Exception("Error en query de licencias: " . $conn->error);
            $stmt_lic->bind_param("s", $licencia_input);
            $stmt_lic->execute();
            $res_lic = $stmt_lic->get_result();
            if ($res_lic->num_rows > 0) {
                $row_lic = $res_lic->fetch_assoc();
                if ($row_lic['usada'] == 1) {
                    echo json_encode(['success' => false, 'error' => 'La licencia ingresada ya ha sido utilizada.']);
                    exit;
                }
                
                $id_licencia = $row_lic['id'];
                
                if ($row_lic['tipo'] == 'permanente') {
                    $nueva_fecha = '2099-12-31'; 
                } else {
                    $dias = (int)$row_lic['dias_duracion'];
                    $nueva_fecha = date('Y-m-d', strtotime("+$dias days"));
                }
            } else {
                echo json_encode(['success' => false, 'error' => 'Código de licencia totalmente inválido.']);
                exit;
            }
        }
        
        if ($id_licencia) {
            $stmt = $conn->prepare("UPDATE empresas SET nombre_empresa=?, rfc=?, telefono=?, correo_contacto=?, direccion=?, fecha_vencimiento=?, activation=1, licencia_asignada=? WHERE id=?");
            if (!$stmt) throw new Exception("Error editando: " . $conn->error);
            $stmt->bind_param("sssssssi", $nombre, $rfc, $telefono, $correo, $direccion, $nueva_fecha, $licencia_input, $id);
        } else {
            $stmt = $conn->prepare("UPDATE empresas SET nombre_empresa=?, rfc=?, telefono=?, correo_contacto=?, direccion=? WHERE id=?");
            if (!$stmt) throw new Exception("Error editando: " . $conn->error);
            $stmt->bind_param("sssssi", $nombre, $rfc, $telefono, $correo, $direccion, $id);
        }
        
        if($stmt->execute()) {
            auditar_movimiento($conn, "Editar Empresa", "Editada empresa con ID $id");
            if ($id_licencia) {
                $conn->query("UPDATE licencias SET usada = 1, empresa_asignada_id = $id WHERE id = $id_licencia");
            }
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $conn->error]);
        }
        break;

    // ---------------------------------------------------------
    // 4. CAMBIAR ESTADO (ACTIVACIÓN)
    // ---------------------------------------------------------
    case 'toggle_activation':
        if (!tiene_permiso('empresas_activar')) throw new Exception("Permiso DENEGADO (empresas_activar)");
        $estado = (int)$_POST['activation'];
        $id = (int)$_POST['id_empresa'];
        
        $stmt = $conn->prepare("UPDATE empresas SET activation=? WHERE id=?");
        $stmt->bind_param("ii", $estado, $id);
        
        if($stmt->execute()) {
            auditar_movimiento($conn, "Cambio de Estado", "Empresa $id - Nuevo estado $estado");
            echo json_encode(['success' => true]);
        } else {
            echo json_encode(['success' => false, 'error' => $conn->error]);
        }
        break;

    // ---------------------------------------------------------
    // 5. GESTIÓN DE LICENCIAS
    // ---------------------------------------------------------
    case 'listar_licencias':
        if (!tiene_permiso('ver_licencias')) throw new Exception("Permiso DENEGADO (ver_licencias)");
        $res = $conn->query("
            SELECT l.*, e.nombre_empresa 
            FROM licencias l 
            LEFT JOIN empresas e ON l.empresa_asignada_id = e.id 
            ORDER BY l.fecha_creacion DESC
        ");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    case 'generar_licencia':
        if (!tiene_permiso('licencias_gestionar')) throw new Exception("Permiso DENEGADO (licencias_gestionar)");
        $tipo = trim($_POST['tipo_licencia'] ?? 'temporal');
        $dias = (int)($_POST['dias_duracion'] ?? 30);
        
        // Generar un hash seguro
        $hash = strtoupper(bin2hex(random_bytes(6))); // 12 chars
        $codigo_licencia = "HD-" . substr($hash, 0, 4) . "-" . substr($hash, 4, 4) . "-" . substr($hash, 8, 4);

        if ($tipo == 'permanente') {
            $dias = 0;
        }

        $stmt = $conn->prepare("INSERT INTO licencias (codigo_licencia, tipo, dias_duracion, creado_por) VALUES (?, ?, ?, ?)");
        if (!$stmt) throw new Exception("Error insertando licencia: " . $conn->error);
        $stmt->bind_param("ssis", $codigo_licencia, $tipo, $dias, $current_user);
        if ($stmt->execute()) {
            auditar_movimiento($conn, "Licencia Generada", "Creada $codigo_licencia ($tipo)");
            echo json_encode(['success' => true, 'codigo' => $codigo_licencia]);
        } else {
            echo json_encode(['success' => false, 'error' => $conn->error]);
        }
        break;

    // ---------------------------------------------------------
    // 6. REGENERAR O ELIMINAR BASE DE DATOS FÍSICA
    // ---------------------------------------------------------
    case 'regenerar_db':
        if (!tiene_permiso('db_regenerar')) throw new Exception("Permiso DENEGADO (db_regenerar)");
        $id = (int)$_POST['id_empresa'];
        
        $stmt = $conn->prepare("SELECT db_host, db_name, db_user, db_pass FROM empresas WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        
        if ($res->num_rows === 0) {
            echo json_encode(['success' => false, 'error' => 'Empresa no encontrada']);
            exit;
        }
        $emp = $res->fetch_assoc();
        
        $db_host = $emp['db_host'];
        $db_name = $emp['db_name'];
        $db_user = $emp['db_user'];
        $db_pass = $emp['db_pass'];
        
        // 6.1 Drop database
        if (!$conn->query("DROP DATABASE IF EXISTS `$db_name`")) {
            echo json_encode(['success' => false, 'error' => 'Error al eliminar: ' . $conn->error]);
            exit;
        }
        
        // 6.2 Create database
        if (!$conn->query("CREATE DATABASE `$db_name` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci")) {
            echo json_encode(['success' => false, 'error' => 'Error al crear la BD blanca: ' . $conn->error]);
            exit;
        }
        
        // 6.3 Conectar e importar tickets.sql
        $new_db_conn = new mysqli($db_host, $db_user, $db_pass, $db_name);
        $archivo_sql = __DIR__ . '/../../database/tickets.sql'; 
        
        if (file_exists($archivo_sql)) {
            $importar_sql = function($conexion, $ruta) {
                $query = ''; $delimiter = ';'; $lineas = file($ruta);
                foreach ($lineas as $linea) {
                    $linea_trim = trim($linea);
                    if (empty($linea_trim) || strpos($linea_trim, '--') === 0 || strpos($linea_trim, '/*') === 0) continue;
                    if (preg_match('/^DELIMITER\s+(.+)$/i', $linea_trim, $matches)) { $delimiter = $matches[1]; continue; }
                    $query .= $linea;
                    if (preg_match('/' . preg_quote($delimiter, '/') . '\s*$/i', $linea_trim)) {
                        $query_ejecutar = preg_replace('/' . preg_quote($delimiter, '/') . '\s*$/i', '', trim($query));
                        if (!$conexion->query($query_ejecutar)) return "Error en BD: " . $conexion->error;
                        $query = '';
                    }
                }
                return true;
            };
            
            $resultado = $importar_sql($new_db_conn, $archivo_sql);
            $new_db_conn->close();
            
            if ($resultado === true) {
                auditar_movimiento($conn, "Regeneración DB", "Formateo exitoso BD: $db_name");
                echo json_encode(['success' => true, 'message' => 'Base de datos regenerada al estado de fábrica correctamente.']);
            } else {
                echo json_encode(['success' => false, 'error' => 'Regeneración falló en importación: ' . $resultado]);
            }
        } else {
            echo json_encode(['success' => false, 'error' => 'Base de Datos limpiada, pero archivo tickets.sql maestro no detectado.']);
        }
        break;

    case 'eliminar_db':
        if (!tiene_permiso('db_eliminar')) throw new Exception("Permiso DENEGADO (db_eliminar)");
        $id = (int)$_POST['id_empresa'];
        
        $stmt = $conn->prepare("SELECT codigo_empresa, db_name FROM empresas WHERE id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($res->num_rows === 0) throw new Exception("Empresa no encontrada");
        $emp = $res->fetch_assoc();
        
        // Dropping db
        if (!$conn->query("DROP DATABASE IF EXISTS `{$emp['db_name']}`")) {
            throw new Exception("Error al destruir la base de datos MySQL: " . $conn->error);
        }

        // Eliminar fila
        $stmt_del = $conn->prepare("DELETE FROM empresas WHERE id = ?");
        $stmt_del->bind_param("i", $id);
        $stmt_del->execute();
        
        auditar_movimiento($conn, "Destrucción Total DB", "Se borró la empresa: " . $emp['codigo_empresa']);
        echo json_encode(['success' => true, 'message' => 'Se ha eliminado sin dejar rastro']);
        break;

    // ---------------------------------------------------------
    // 7. GESTION DE SUB-ADMINS (RBAC)
    // ---------------------------------------------------------
    case 'listar_usuarios':
        if (!tiene_permiso('admin_usuarios_gestionar')) throw new Exception("Permiso DENEGADO (admin_usuarios_gestionar)");
        $res = $conn->query("SELECT id, username, rol, permisos, created_at FROM admins ORDER BY id ASC");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    case 'crear_usuario':
        if (!tiene_permiso('admin_usuarios_gestionar')) throw new Exception("Permiso DENEGADO (admin_usuarios_gestionar)");
        $username = trim($_POST['username']);
        $password = trim($_POST['password']);
        $rol = trim($_POST['rol']);
        if (empty($password)) throw new Exception("La clave es requerida para un usuario nuevo.");
        
        $perms = isset($_POST['permisos']) ? json_encode($_POST['permisos']) : json_encode([]);
        // Ya no forzamos 'subadmin', permitimos el valor del $rol que viene del frontend
        
        $hash = password_hash($password, PASSWORD_BCRYPT);
        $st = $conn->prepare("INSERT INTO admins (username, password_hash, rol, permisos) VALUES (?, ?, ?, ?)");
        $st->bind_param("ssss", $username, $hash, $rol, $perms);
        
        if($st->execute()) {
            auditar_movimiento($conn, "Gestión Usuarios", "Creado usuario $username ($rol)");
            echo json_encode(['success' => true]);
        } else {
            throw new Exception("Error al crear usuario o ya existe.");
        }
        break;
        
    case 'editar_usuario':
        if (!tiene_permiso('admin_usuarios_gestionar')) throw new Exception("Permiso DENEGADO (admin_usuarios_gestionar)");
        $id = (int)$_POST['id_usuario'];
        $rol = trim($_POST['rol']);
        // Sanitizar rol si no es superadmin
        if (($_SESSION['admin_role'] ?? '') !== 'superadmin' && $rol === 'superadmin') $rol = 'subadmin_saas';
        
        $perms = isset($_POST['permisos']) ? json_encode($_POST['permisos']) : json_encode([]);
        
        if (!empty($_POST['password'])) {
            $hash = password_hash(trim($_POST['password']), PASSWORD_BCRYPT);
            $st = $conn->prepare("UPDATE admins SET password_hash=?, rol=?, permisos=? WHERE id=?");
            $st->bind_param("sssi", $hash, $rol, $perms, $id);
        } else {
            $st = $conn->prepare("UPDATE admins SET rol=?, permisos=? WHERE id=?");
            $st->bind_param("ssi", $rol, $perms, $id);
        }
        
        if($st->execute()) {
            auditar_movimiento($conn, "Gestión Usuarios", "Editado usuario ID $id");
            echo json_encode(['success' => true]);
        } else {
            throw new Exception("Error modificando usuario: " . $conn->error);
        }
        break;

    case 'eliminar_usuario':
        if (!tiene_permiso('admin_usuarios_gestionar')) throw new Exception("Permiso DENEGADO (admin_usuarios_gestionar)");
        $id = (int)$_POST['id_usuario'];
        if ($id === 1) throw new Exception("El Master #1 jamás se elimina.");
        
        $st = $conn->prepare("DELETE FROM admins WHERE id=?");
        $st->bind_param("i", $id);
        if($st->execute()) {
            auditar_movimiento($conn, "Gestión Usuarios", "Borrado usuario ID $id");
            echo json_encode(['success' => true]);
        }
        break;
        
    case 'listar_logs':
        if (!tiene_permiso('ver_log_auditoria')) throw new Exception("Permiso DENEGADO para ver log de auditoria");
        $res = $conn->query("SELECT * FROM log_movimientos ORDER BY id DESC LIMIT 200");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    case 'listar_conexiones':
        if (!tiene_permiso('ver_log_conexiones')) throw new Exception("Permiso DENEGADO para ver log de conexiones");
        $res = $conn->query("SELECT * FROM log_conexiones ORDER BY id DESC LIMIT 200");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    case 'listar_accesos':
        if (!tiene_permiso('ver_log_accesos')) throw new Exception("Permiso DENEGADO para ver log de accesos");
        $res = $conn->query("SELECT * FROM log_accesos ORDER BY id DESC LIMIT 200");
        echo json_encode($res->fetch_all(MYSQLI_ASSOC));
        break;

    // ---------------------------------------------------------
    // 8. SINCRONIZACIÓN EN TIEMPO REAL
    // ---------------------------------------------------------
    case 'sync_session':
        $userId = $_SESSION['admin_id'] ?? 0;
        if (!$userId) throw new Exception("Sin sesión activa");
        
        $res = $conn->query("SELECT rol, permisos FROM admins WHERE id = $userId");
        if ($u = $res->fetch_assoc()) {
            $_SESSION['admin_role'] = $u['rol'];
            $_SESSION['admin_perms'] = json_decode($u['permisos'] ?: '[]', true);
            echo json_encode([
                'success' => true, 
                'rol' => $_SESSION['admin_role'], 
                'permisos' => $_SESSION['admin_perms']
            ]);
        } else {
            throw new Exception("Usuario no encontrado");
        }
        break;

    default:
        echo json_encode(['success' => false, 'error' => 'Acción no válida']);
        break;
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => 'Error Interno: ' . $e->getMessage()]);
}

$conn->close();
?>