<?php
require_once __DIR__ . '/conexion.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../formulario.php');
    exit();
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    header('Location: ../formulario.php?error=csrf');
    exit();
}

$nombre      = trim($_POST['nombre'] ?? '');
$apellido    = trim($_POST['apellido'] ?? '');
$correo      = trim($_POST['correo'] ?? '');
$categoria   = strtolower(trim($_POST['categoria'] ?? ''));
$prioridad   = strtolower(trim($_POST['prioridad'] ?? 'media'));
$asunto      = trim($_POST['asunto'] ?? '');
$descripcion = trim($_POST['descripcion'] ?? '');

$categoriasValidas = ['incidente', 'consulta', 'solicitud'];
$prioridadesValidas = ['baja', 'media', 'alta', 'urgente'];

if (!in_array($categoria, $categoriasValidas, true)) {
    $categoria = 'consulta';
}
if (!in_array($prioridad, $prioridadesValidas, true)) {
    $prioridad = 'media';
}

if ($nombre === '' || $apellido === '' || !filter_var($correo, FILTER_VALIDATE_EMAIL) || $descripcion === '') {
    header('Location: ../formulario.php?error=ticket_campos');
    exit();
}

if ($asunto === '') {
    $primerLinea = strtok($descripcion, "\r\n");
    $asunto = mb_substr((string)$primerLinea, 0, 120);
}

$token = bin2hex(random_bytes(16));
$estado = 'abierto';

$stmt = $conexion->prepare(
    "INSERT INTO ticket (nombre, apellido, correo, categoria, asunto, descripcion, estado, prioridad, token)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
);

if (!$stmt) {
    die("Error preparando consulta: " . e($conexion->error));
}

$stmt->bind_param('sssssssss', $nombre, $apellido, $correo, $categoria, $asunto, $descripcion, $estado, $prioridad, $token);
if (!$stmt->execute()) {
    $err = $stmt->error;
    $stmt->close();
    die("Error al registrar el ticket: " . e($err));
}

$ultimo_id = (int)$conexion->insert_id;
$stmt->close();

notificar_correo_simulado(
    $correo,
    "Ticket #{$ultimo_id} recibido: {$asunto}",
    "Hola {$nombre} {$apellido},\nTu ticket #{$ultimo_id} fue registrado con éxito.\nCódigo de seguimiento: {$token}\nPuedes consultarlo en seguimiento.php?id={$ultimo_id}&token={$token}"
);

header("Location: confirmacion.php?id={$ultimo_id}&token=" . urlencode($token));
exit();
