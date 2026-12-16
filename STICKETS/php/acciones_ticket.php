<?php
require_once __DIR__ . '/conexion.php';

$admin = requerir_admin('../');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../index.php');
    exit();
}

$esAjax = (
    (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
    || (isset($_SERVER['HTTP_ACCEPT']) && stripos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
);

if (!verify_csrf($_POST['csrf_token'] ?? null)) {
    if ($esAjax) {
        header('Content-Type: application/json');
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'Token CSRF inválido']);
        exit();
    }
    header('Location: ../index.php?msg=csrf');
    exit();
}

$accion = $_POST['accion'] ?? '';
$redirect = $_POST['redirect'] ?? '../index.php';
// Validar redirect local seguro (sin esquemas externos)
if (preg_match('/^(https?:)?\/\//i', $redirect)) {
    $redirect = '../index.php';
}

function parsear_ids($rawIds): array
{
    if (!is_array($rawIds)) {
        $rawIds = explode(',', (string)$rawIds);
    }
    $ids = [];
    foreach ($rawIds as $val) {
        $n = (int)$val;
        if ($n > 0) {
            $ids[$n] = $n;
        }
    }
    return array_values($ids);
}

// 1. Toggle destacado (estrella) por AJAX o POST
if ($accion === 'toggle_destacado') {
    $id = (int)($_POST['id'] ?? 0);
    if ($id <= 0) {
        if ($esAjax) {
            header('Content-Type: application/json');
            echo json_encode(['ok' => false]);
            exit();
        }
        header('Location: ' . $redirect);
        exit();
    }

    $stmt = $conexion->prepare("UPDATE ticket SET destacado = IF(destacado = 1, 0, 1) WHERE id = ?");
    $stmt->bind_param('i', $id);
    $stmt->execute();
    $stmt->close();

    $res = $conexion->query("SELECT destacado FROM ticket WHERE id = " . $id);
    $destacado = $res ? (int)$res->fetch_assoc()['destacado'] : 0;
    $conteos = obtener_conteos_sidebar($conexion, $admin['id']);

    if ($esAjax) {
        header('Content-Type: application/json');
        echo json_encode([
            'ok' => true,
            'destacado' => $destacado,
            'total_destacados' => $conteos['destacados'],
        ]);
        exit();
    }
    header('Location: ' . $redirect);
    exit();
}

// 2. Actualizar propiedades individuales desde ticket.php
if ($accion === 'actualizar_propiedades') {
    $id = (int)($_POST['id'] ?? 0);
    $estado = $_POST['estado'] ?? 'abierto';
    $prioridad = $_POST['prioridad'] ?? 'media';
    $categoria = strtolower(trim($_POST['categoria'] ?? 'consulta'));
    $asignadoRaw = $_POST['asignado_id'] ?? '';
    $asignadoId = ($asignadoRaw !== '' && (int)$asignadoRaw > 0) ? (int)$asignadoRaw : null;

    $estadosValidos = ['abierto', 'en_progreso', 'pendiente', 'resuelto', 'cerrado', 'spam'];
    $prioridadesValidas = ['baja', 'media', 'alta', 'urgente'];
    $categoriasValidas = ['incidente', 'consulta', 'solicitud'];

    if (
        $id <= 0
        || !in_array($estado, $estadosValidos, true)
        || !in_array($prioridad, $prioridadesValidas, true)
        || !in_array($categoria, $categoriasValidas, true)
    ) {
        header('Location: ../ticket.php?id=' . $id . '&error=datos');
        exit();
    }

    // Obtener estado previo para registrar cambios reales en historial
    $prevStmt = $conexion->prepare("SELECT estado, prioridad, categoria, asignado_id FROM ticket WHERE id = ? LIMIT 1");
    $prevStmt->bind_param('i', $id);
    $prevStmt->execute();
    $prev = $prevStmt->get_result()->fetch_assoc();
    $prevStmt->close();

    if (!$prev) {
        header('Location: ../index.php');
        exit();
    }

    $fechaCierreSql = in_array($estado, ['resuelto', 'cerrado'], true) ? date('Y-m-d H:i:s') : null;

    if ($asignadoId === null) {
        $up = $conexion->prepare("UPDATE ticket SET estado = ?, prioridad = ?, categoria = ?, asignado_id = NULL, fecha_cierre = ? WHERE id = ?");
        $up->bind_param('ssssi', $estado, $prioridad, $categoria, $fechaCierreSql, $id);
    } else {
        $up = $conexion->prepare("UPDATE ticket SET estado = ?, prioridad = ?, categoria = ?, asignado_id = ?, fecha_cierre = ? WHERE id = ?");
        $up->bind_param('sssisi', $estado, $prioridad, $categoria, $asignadoId, $fechaCierreSql, $id);
    }
    $up->execute();
    $up->close();

    $cambios = [];
    if ($prev['estado'] !== $estado) {
        $cambios[] = 'Estado: ' . meta_estado($estado)['label'];
    }
    if ($prev['prioridad'] !== $prioridad) {
        $cambios[] = 'Prioridad: ' . meta_prioridad($prioridad)['label'];
    }
    if ($prev['categoria'] !== $categoria) {
        $cambios[] = 'Categoría: ' . meta_categoria($categoria)['label'];
    }
    $prevAsig = $prev['asignado_id'] !== null ? (int)$prev['asignado_id'] : null;
    if ($prevAsig !== $asignadoId) {
        if ($asignadoId === null) {
            $cambios[] = 'Asignación: Sin asignar';
        } else {
            $agStmt = $conexion->prepare("SELECT CONCAT(nombre, ' ', apellido) AS nombre_completo FROM usuarios WHERE id = ?");
            $agStmt->bind_param('i', $asignadoId);
            $agStmt->execute();
            $agRow = $agStmt->get_result()->fetch_assoc();
            $agStmt->close();
            $cambios[] = 'Asignado a: ' . ($agRow['nombre_completo'] ?? ('Agente #' . $asignadoId));
        }
    }

    if (!empty($cambios)) {
        $actor = trim($admin['nombre'] . ' ' . $admin['apellido']);
        registrar_mensaje_ticket(
            $conexion,
            $id,
            'sistema',
            $admin['id'],
            $actor,
            $admin['correo'],
            $actor . ' actualizó -> ' . implode(' · ', $cambios),
            0
        );
    }

    header('Location: ../ticket.php?id=' . $id . '&msg=actualizado');
    exit();
}

// 3. Acciones masivas (Bulk)
$ids = parsear_ids($_POST['ids'] ?? []);
if (empty($ids)) {
    header('Location: ' . $redirect);
    exit();
}

$placeholders = implode(',', array_fill(0, count($ids), '?'));
$typesIds = str_repeat('i', count($ids));
$actor = trim($admin['nombre'] . ' ' . $admin['apellido']);

if ($accion === 'bulk_estado') {
    $estado = $_POST['estado'] ?? '';
    $estadosValidos = ['abierto', 'en_progreso', 'pendiente', 'resuelto', 'cerrado', 'spam'];
    if (in_array($estado, $estadosValidos, true)) {
        $fechaCierre = in_array($estado, ['resuelto', 'cerrado'], true) ? date('Y-m-d H:i:s') : null;
        $sql = "UPDATE ticket SET estado = ?, fecha_cierre = ? WHERE id IN ($placeholders)";
        $stmt = $conexion->prepare($sql);
        $params = array_merge([$estado, $fechaCierre], $ids);
        $stmt->bind_param('ss' . $typesIds, ...$params);
        $stmt->execute();
        $stmt->close();

        foreach ($ids as $tid) {
            registrar_mensaje_ticket(
                $conexion,
                $tid,
                'sistema',
                $admin['id'],
                $actor,
                $admin['correo'],
                $actor . ' cambió el estado a ' . meta_estado($estado)['label'],
                0
            );
        }
    }
    $sep = (strpos($redirect, '?') !== false) ? '&' : '?';
    header('Location: ' . $redirect . $sep . 'msg=estado_ok');
    exit();
}

if ($accion === 'bulk_asignar') {
    $asignadoRaw = $_POST['asignado_id'] ?? '';
    $asignadoId = ($asignadoRaw === 'me') ? $admin['id'] : (((int)$asignadoRaw > 0) ? (int)$asignadoRaw : null);

    if ($asignadoId === null) {
        $sql = "UPDATE ticket SET asignado_id = NULL WHERE id IN ($placeholders)";
        $stmt = $conexion->prepare($sql);
        $stmt->bind_param($typesIds, ...$ids);
        $stmt->execute();
        $stmt->close();
        $texto = $actor . ' dejó el ticket sin asignar';
    } else {
        $sql = "UPDATE ticket SET asignado_id = ? WHERE id IN ($placeholders)";
        $stmt = $conexion->prepare($sql);
        $params = array_merge([$asignadoId], $ids);
        $stmt->bind_param('i' . $typesIds, ...$params);
        $stmt->execute();
        $stmt->close();

        $agStmt = $conexion->prepare("SELECT CONCAT(nombre, ' ', apellido) AS nombre_completo FROM usuarios WHERE id = ?");
        $agStmt->bind_param('i', $asignadoId);
        $agStmt->execute();
        $agRow = $agStmt->get_result()->fetch_assoc();
        $agStmt->close();
        $texto = $actor . ' asignó el ticket a ' . ($agRow['nombre_completo'] ?? ('Agente #' . $asignadoId));
    }

    foreach ($ids as $tid) {
        registrar_mensaje_ticket($conexion, $tid, 'sistema', $admin['id'], $actor, $admin['correo'], $texto, 0);
    }
    $sep = (strpos($redirect, '?') !== false) ? '&' : '?';
    header('Location: ' . $redirect . $sep . 'msg=asignado_ok');
    exit();
}

if ($accion === 'bulk_eliminar' || $accion === 'eliminar_ticket') {
    $stmtMsg = $conexion->prepare("DELETE FROM ticket_mensajes WHERE ticket_id IN ($placeholders)");
    if ($stmtMsg) {
        $stmtMsg->bind_param($typesIds, ...$ids);
        $stmtMsg->execute();
        $stmtMsg->close();
    }

    $stmtDel = $conexion->prepare("DELETE FROM ticket WHERE id IN ($placeholders)");
    if ($stmtDel) {
        $stmtDel->bind_param($typesIds, ...$ids);
        $stmtDel->execute();
        $stmtDel->close();
    }

    $sep = (strpos($redirect, '?') !== false) ? '&' : '?';
    header('Location: ' . $redirect . $sep . 'msg=eliminado_ok');
    exit();
}

header('Location: ' . $redirect);
exit();
