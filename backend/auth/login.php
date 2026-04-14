<?php
header('Content-Type: application/json');
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');

    function getGeoData($ip) {
        if ($ip == '127.0.0.1' || $ip == '::1') return ['coords' => 'Localhost', 'country' => 'Red Local'];
        $ctx = stream_context_create(['http' => ['timeout' => 2]]);
        $json = @file_get_contents("http://ip-api.com/json/{$ip}?fields=status,country,lat,lon", false, $ctx);
        if ($json) {
            $data = json_decode($json, true);
            if ($data && $data['status'] === 'success') {
                return ['coords' => $data['lat'] . ', ' . $data['lon'], 'country' => $data['country']];
            }
        }
        return ['coords' => 'Desconocido', 'country' => 'Desconocido'];
    }

    $ip = $_SERVER['REMOTE_ADDR'];
    $geo = getGeoData($ip);
    $coords = $geo['coords'];
    $country = $geo['country'];

    if (empty($username) || empty($password)) {
        $motivo = "Campos vacíos";
        $exito = 0;
        $st = $conn->prepare("INSERT INTO log_accesos (intento_usuario, ip, coordenadas, exitoso, motivo) VALUES (?, ?, ?, ?, ?)");
        $st->bind_param("sssis", $username, $ip, $coords, $exito, $motivo); $st->execute();
        
        echo json_encode(['success' => false, 'error' => 'Por favor, ingrese usuario y contraseña.']);
        exit;
    }

    $stmt = $conn->prepare("SELECT id, password_hash, rol, permisos FROM admins WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 1) {
        $admin = $result->fetch_assoc();
        if (password_verify($password, $admin['password_hash'])) {
            session_regenerate_id(true); // Anti-Hijacking
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_id'] = $admin['id'];
            $_SESSION['admin_username'] = $username;
            $_SESSION['admin_role'] = $admin['rol'];
            $_SESSION['admin_perms'] = $admin['permisos'] ? json_decode($admin['permisos'], true) : [];
            
            // Log Éxito Conexiones
            $st1 = $conn->prepare("INSERT INTO log_conexiones (usuario, ip, coordenadas, pais) VALUES (?, ?, ?, ?)");
            $st1->bind_param("ssss", $username, $ip, $coords, $country); $st1->execute();
            
            // Log Éxito Accesos
            $motivo = "Login válido"; $exito = 1;
            $st2 = $conn->prepare("INSERT INTO log_accesos (intento_usuario, ip, coordenadas, exitoso, motivo) VALUES (?, ?, ?, ?, ?)");
            $st2->bind_param("sssis", $username, $ip, $coords, $exito, $motivo); $st2->execute();

            echo json_encode(['success' => true]);
        } else {
            $motivo = "Clave incorrecta"; $exito = 0;
            $st3 = $conn->prepare("INSERT INTO log_accesos (intento_usuario, ip, coordenadas, exitoso, motivo) VALUES (?, ?, ?, ?, ?)");
            $st3->bind_param("sssis", $username, $ip, $coords, $exito, $motivo); $st3->execute();
            
            echo json_encode(['success' => false, 'error' => 'Credenciales inválidas.']);
        }
    } else {
        $motivo = "Usuario inexistente"; $exito = 0;
        $st4 = $conn->prepare("INSERT INTO log_accesos (intento_usuario, ip, coordenadas, exitoso, motivo) VALUES (?, ?, ?, ?, ?)");
        $st4->bind_param("sssis", $username, $ip, $coords, $exito, $motivo); $st4->execute();
        
        echo json_encode(['success' => false, 'error' => 'Credenciales inválidas.']);
    }
    
    $stmt->close();
} else {
    echo json_encode(['success' => false, 'error' => 'Método no permitido.']);
}
$conn->close();
?>
