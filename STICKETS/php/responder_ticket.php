<?php
require_once __DIR__ . '/conexion.php';

$admin = requerir_admin('../');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit();
}

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    header('Location: ../index.php?msg=csrf');
    exit();
}

$ticketId     = (int)($_POST['ticket_id'] ?? 0);
$tipo         = ($_POST['tipo_respuesta'] ?? 'publica') === 'nota' ? 'nota' : 'publica';
$mensaje      = trim($_POST['mensaje'] ?? '');
$nuevoEstado  = trim($_POST['nuevo_estado'] ?? '');

if ($ticketId <= 0 || $mensaje === '') {
    header('Location: ../ticket.php?id=' . $ticketId . '&error=mensaje_vacio');
    exit();
}

$stmt = $conexion->prepare("SELECT * FROM ticket WHERE id = ? LIMIT 1");
$stmt->bind_param('i', $ticketId);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ticket) {
    header('Location: ../index.php');
    exit();
}

$esNotaInterna = ($tipo === 'nota') ? 1 : 0;
$autorNombre = trim($admin['nombre'] . ' ' . $admin['apellido']);

registrar_mensaje_ticket(
    $conexion,
    $ticketId,
    'agente',
    $admin['id'],
    $autorNombre,
    $admin['correo'],
    $mensaje,
    $esNotaInterna
);

$estadosValidos = ['abierto', 'en_progreso', 'pendiente', 'resuelto', 'cerrado', 'spam'];
$estadoFinal = $ticket['estado'];

if ($nuevoEstado !== '' && in_array($nuevoEstado, $estadosValidos, true)) {
    $estadoFinal = $nuevoEstado;
} elseif (!$esNotaInterna && $ticket['estado'] === 'abierto') {
    $estadoFinal = 'en_progreso';
}

$fechaCierre = in_array($estadoFinal, ['resuelto', 'cerrado'], true) ? date('Y-m-d H:i:s') : null;
$asignadoFinal = $ticket['asignado_id'] !== null ? (int)$ticket['asignado_id'] : $admin['id'];

$up = $conexion->prepare("UPDATE ticket SET estado = ?, asignado_id = ?, fecha_cierre = ?, fecha_actualizacion = NOW() WHERE id = ?");
$up->bind_param('sisi', $estadoFinal, $asignadoFinal, $fechaCierre, $ticketId);
$up->execute();
$up->close();

if (!$esNotaInterna) {
    notificar_correo_simulado(
        $ticket['correo'],
        "Re: [Ticket #{$ticketId}] " . ($ticket['asunto'] ?? 'Soporte'),
        "Hola {$ticket['nombre']},\n\n{$autorNombre} respondió a tu ticket #{$ticketId}:\n\n{$mensaje}\n\nVer conversación completa en: seguimiento.php?id={$ticketId}&token={$ticket['token']}"
    );
}

$flag = $esNotaInterna ? 'nota_ok' : 'respuesta_ok';
header("Location: ../ticket.php?id={$ticketId}&msg={$flag}");
exit();
