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
    die(json_encode(['success' => false, 'error' => 'Validación de seguridad CSRF fallida.']));
}

header('Content-Type: application/json');
$action = $_POST['action'] ?? '';

// Verificar conexión a base de datos ifix
if (!isset($conn_ifix) || $conn_ifix->connect_error) {
     die(json_encode(['success' => false, 'error' => 'Error de conexión a DB iFix']));
}

// Helper RBAC
function tiene_permiso($modulo) {
    if (($_SESSION['admin_role'] ?? '') === 'superadmin' || ($_SESSION['admin_username'] ?? '') === 'admin') return true;
    return in_array($modulo, $_SESSION['admin_perms'] ?? []);
}

try {
    switch($action) {
        case 'listar':
            $tabla = $_POST['tabla'] ?? '';
            $tablas_permitidas = ['dev_complejidades', 'dev_tipos', 'maint_equipos', 'rep_fallas', 'rep_marcas', 'rep_categorias', 'rep_familias', 'rep_modelos', 'leads_cotizaciones', 'leads_reciclaje'];
            
            if (!in_array($tabla, $tablas_permitidas)) {
                throw new Exception("Tabla no permitida");
            }

            // Validar permiso de visualización por grupo
            $prefix = explode('_', $tabla)[0];
            $map = [
                'dev' => 'ifix_ver_dev',
                'maint' => 'ifix_ver_maint',
                'rep' => 'ifix_ver_rep',
                'leads' => 'ifix_ver_leads'
            ];
            if (isset($map[$prefix]) && !tiene_permiso($map[$prefix])) {
                throw new Exception("No tienes permiso para ver esta sección ($prefix)");
            }
            
            // Para algunas tablas, recuperar nombre a través del FK en vez de mostrar ID
            if ($tabla === 'rep_categorias') {
                $res = $conn_ifix->query("SELECT c.*, m.nombre as marca_nombre FROM rep_categorias c LEFT JOIN rep_marcas m ON c.marca_id = m.id ORDER BY c.id DESC");
            } else if ($tabla === 'rep_familias') {
                $res = $conn_ifix->query("SELECT f.*, c.nombre as categoria_nombre, m.nombre as marca_nombre FROM rep_familias f LEFT JOIN rep_categorias c ON f.categoria_id = c.id LEFT JOIN rep_marcas m ON c.marca_id = m.id ORDER BY f.id DESC");
            } else if ($tabla === 'rep_modelos') {
                $res = $conn_ifix->query("SELECT m.*, f.nombre as familia_nombre, c.nombre as categoria_nombre, mar.nombre as marca_nombre FROM rep_modelos m LEFT JOIN rep_familias f ON m.familia_id = f.id LEFT JOIN rep_categorias c ON m.categoria_id = c.id LEFT JOIN rep_marcas mar ON m.marca_id = mar.id ORDER BY m.id DESC");
            } else if ($tabla === 'rep_fallas') {
                $res = $conn_ifix->query("SELECT f.*, mdl.equipo_nombre as modelo_nombre, fam.nombre as familia_nombre FROM rep_fallas f LEFT JOIN rep_modelos mdl ON f.modelo_id = mdl.id LEFT JOIN rep_familias fam ON mdl.familia_id = fam.id ORDER BY f.id DESC");
            } else if ($tabla === 'leads_cotizaciones' || $tabla === 'leads_reciclaje') {
                $atendido = isset($_POST['filtro_atendido']) ? (int)$_POST['filtro_atendido'] : 0;
                $order = $atendido === 1 ? 'DESC' : 'ASC';
                $res = $conn_ifix->query("SELECT * FROM $tabla WHERE atendido = $atendido ORDER BY fecha_registro $order");
            } else {
                $res = $conn_ifix->query("SELECT * FROM $tabla ORDER BY id DESC");
            }
            
            echo json_encode(['success' => true, 'data' => $res->fetch_all(MYSQLI_ASSOC)]);
            break;
            
        case 'guardar':
            $tabla = $_POST['tabla'] ?? '';
            $tablas_permitidas = ['dev_complejidades', 'dev_tipos', 'maint_equipos', 'rep_fallas', 'rep_marcas', 'rep_categorias', 'rep_familias', 'rep_modelos'];
            if (!in_array($tabla, $tablas_permitidas)) throw new Exception("Tabla no permitida");
            
            $id = $_POST['id'] ?? '';
            
            // Validar permiso de acción
            if (empty($id)) {
                if (!tiene_permiso('ifix_crear')) throw new Exception("No tienes permiso para crear registros");
            } else {
                if (!tiene_permiso('ifix_editar')) throw new Exception("No tienes permiso para editar registros");
            }

            $datos = json_decode($_POST['datos'], true);
            
            if (!$datos || empty($datos)) throw new Exception("Datos vacíos");
            
            // KEY Automation
            if (!isset($datos['key_name']) || empty(trim($datos['key_name']))) {
                $raw_name = $datos['nombre'] ?? ($datos['equipo_nombre'] ?? ($datos['descripcion'] ?? 'gen_' . time()));
                $slug = strtolower(trim((string)$raw_name));
                $slug = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $slug);
                $slug = preg_replace('/[^a-z0-9]/i', '_', $slug);
                $slug = preg_replace('/_+/', '_', $slug);
                $datos['key_name'] = trim($slug, '_');
            }

            if (empty($id)) {
                // INSERT
                $cols = array_keys($datos);
                $vals = array_values($datos);
                
                $placeholders = str_repeat('?,', count($vals) - 1) . '?';
                $tipos = '';
                foreach ($vals as $v) {
                    if (is_numeric($v)) {
                         $tipos .= (strpos($v, '.') !== false) ? 'd' : 'i';
                    } else {
                         $tipos .= 's';
                    }
                }
                
                $sql = "INSERT INTO $tabla (" . implode(',', $cols) . ") VALUES ($placeholders)";
                $stmt = $conn_ifix->prepare($sql);
                if (!$stmt) throw new Exception($conn_ifix->error);
                $stmt->bind_param($tipos, ...$vals);
                
                if ($stmt->execute()) echo json_encode(['success' => true]);
                else throw new Exception($stmt->error);
                
            } else {
                // UPDATE
                $set_parts = [];
                $vals = [];
                $tipos = '';
                foreach ($datos as $col => $val) {
                    $set_parts[] = "$col = ?";
                    $vals[] = $val;
                    if (is_numeric($val)) {
                         $tipos .= (strpos($val, '.') !== false) ? 'd' : 'i';
                    } else {
                         $tipos .= 's';
                    }
                }
                
                $vals[] = $id;
                $tipos .= 'i';
                
                $sql = "UPDATE $tabla SET " . implode(', ', $set_parts) . " WHERE id = ?";
                $stmt = $conn_ifix->prepare($sql);
                if (!$stmt) throw new Exception($conn_ifix->error);
                $stmt->bind_param($tipos, ...$vals);
                
                if ($stmt->execute()) echo json_encode(['success' => true]);
                else throw new Exception($stmt->error);
            }
            break;
            
        case 'eliminar':
            $tabla = $_POST['tabla'] ?? '';
            $tablas_permitidas = ['dev_complejidades', 'dev_tipos', 'maint_equipos', 'rep_fallas', 'rep_marcas', 'rep_categorias', 'rep_familias', 'rep_modelos', 'leads_cotizaciones', 'leads_reciclaje'];
            if (!in_array($tabla, $tablas_permitidas)) throw new Exception("Tabla no permitida");
            
            if (!tiene_permiso('ifix_eliminar')) throw new Exception("No tienes permiso para eliminar registros");

            $id = (int)$_POST['id'];
            
            $stmt = $conn_ifix->prepare("DELETE FROM $tabla WHERE id = ?");
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) echo json_encode(['success' => true]);
            else throw new Exception($stmt->error);
            break;
            
        case 'obtener_deps':
            // Auxiliar para popular selects dinámicos y en cascada en frontend
            $res_marcas = $conn_ifix->query("SELECT id, nombre, key_name FROM rep_marcas ORDER BY nombre");
            $res_categorias = $conn_ifix->query("SELECT id, marca_id, nombre, key_name FROM rep_categorias ORDER BY nombre");
            $res_familias = $conn_ifix->query("SELECT id, categoria_id, nombre, key_name FROM rep_familias ORDER BY nombre");
            $res_modelos = $conn_ifix->query("SELECT id, familia_id, equipo_nombre FROM rep_modelos ORDER BY equipo_nombre");
            echo json_encode([
                'success' => true,
                'marcas' => $res_marcas ? $res_marcas->fetch_all(MYSQLI_ASSOC) : [],
                'categorias' => $res_categorias ? $res_categorias->fetch_all(MYSQLI_ASSOC) : [],
                'familias' => $res_familias ? $res_familias->fetch_all(MYSQLI_ASSOC) : [],
                'modelos' => $res_modelos ? $res_modelos->fetch_all(MYSQLI_ASSOC) : []
            ]);
            break;

        case 'atender_lead':
            $tabla = $_POST['tabla'] ?? '';
            if ($tabla !== 'leads_cotizaciones' && $tabla !== 'leads_reciclaje') throw new Exception("Tabla no permitida");
            
            if (!tiene_permiso('leads_atender')) throw new Exception("No tienes permiso para atender prospectos");

            $id = (int)$_POST['id'];
            
            $stmt = $conn_ifix->prepare("UPDATE $tabla SET atendido = 1 WHERE id = ?");
            if (!$stmt) throw new Exception($conn_ifix->error);
            $stmt->bind_param("i", $id);
            if ($stmt->execute()) echo json_encode(['success' => true]);
            else throw new Exception($stmt->error);
            break;

        default:
            throw new Exception("Acción no válida");
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'error' => $e->getMessage()]);
}
?>
