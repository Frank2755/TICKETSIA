<?php
require_once __DIR__ . '/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../formulario.php?login=1');
    exit();
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    header('Location: ../formulario.php?login=1&error=csrf');
    exit();
}

$correo = trim($_POST['correo'] ?? '');
$clave  = $_POST['password'] ?? '';

if ($correo === '' || $clave === '') {
    header('Location: ../formulario.php?login=1&error=campos');
    exit();
}

$stmt = $conexion->prepare("SELECT id, nombre, apellido, correo, `contraseña` AS pass_hash, rol, avatar_url, activo FROM usuarios WHERE correo = ? LIMIT 1");
if (!$stmt) {
    header('Location: ../formulario.php?login=1&error=servidor');
    exit();
}

$stmt->bind_param('s', $correo);
$stmt->execute();
$res = $stmt->get_result();
$user = $res ? $res->fetch_assoc() : null;
$stmt->close();

if (!$user || (int)$user['activo'] !== 1) {
    header('Location: ../formulario.php?login=1&error=credenciales');
    exit();
}

$hashGuardado = (string)$user['pass_hash'];
$valido = password_verify($clave, $hashGuardado);

// Soporte de compatibilidad si un administrador creó la clave en texto plano desde phpMyAdmin
if (!$valido && hash_equals($hashGuardado, $clave)) {
    $valido = true;
    $nuevoHash = password_hash($clave, PASSWORD_DEFAULT);
    $up = $conexion->prepare("UPDATE usuarios SET `contraseña` = ? WHERE id = ?");
    if ($up) {
        $uid = (int)$user['id'];
        $up->bind_param('si', $nuevoHash, $uid);
        $up->execute();
        $up->close();
    }
}

if (!$valido) {
    header('Location: ../formulario.php?login=1&error=credenciales');
    exit();
}

session_regenerate_id(true);
$_SESSION['usuario_id'] = (int)$user['id'];
$_SESSION['usuario_nombre'] = $user['nombre'];
$_SESSION['usuario_apellido'] = $user['apellido'];
$_SESSION['usuario_correo'] = $user['correo'];
$_SESSION['usuario_rol'] = $user['rol'];
$_SESSION['usuario_avatar'] = $user['avatar_url'] ?? '';
$_SESSION['auth_provider'] = 'local';

header('Location: ../index.php');
exit();
