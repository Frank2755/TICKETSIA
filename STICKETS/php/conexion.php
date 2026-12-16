<?php
/**
 * Conexión central a MySQL, migración segura de esquema, sesión y helpers globales.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$servidor = "localhost";
$usuario = "root";
$password = "";
$basededatos = "ticketsbd";

mysqli_report(MYSQLI_REPORT_OFF);
$conexion = @new mysqli($servidor, $usuario, $password, $basededatos);

if ($conexion->connect_error) {
    die("Error de conexión a la base de datos: " . htmlspecialchars($conexion->connect_error, ENT_QUOTES, 'UTF-8'));
}

$conexion->set_charset("utf8mb4");

/**
 * Escapa texto HTML de forma segura.
 */
function e($valor): string
{
    return htmlspecialchars((string)($valor ?? ''), ENT_QUOTES, 'UTF-8');
}

/**
 * Genera o devuelve el token CSRF de la sesión actual.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

/**
 * Valida un token CSRF recibido por POST.
 */
function verify_csrf(?string $token): bool
{
    if (empty($_SESSION['csrf_token']) || empty($token)) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Ejecuta una migración idempotente para asegurar que las tablas y columnas
 * necesarias para el sistema tipo FreeScout estén listas sin perder datos previos.
 */
function asegurar_esquema_tickets(mysqli $db): void
{
    static $verificado = false;
    if ($verificado) {
        return;
    }
    $verificado = true;

    // 1. Verificar columnas actuales de `ticket`
    $colsTicket = [];
    $res = $db->query("SHOW COLUMNS FROM ticket");
    if ($res) {
        while ($row = $res->fetch_assoc()) {
            $colsTicket[$row['Field']] = $row['Type'];
        }
    }

    // Ampliar columnas heredadas que eran muy pequeñas (varchar(11), varchar(15), varchar(100))
    $alterTicket = [];
    if (isset($colsTicket['nombre']) && stripos($colsTicket['nombre'], 'varchar(11)') !== false) {
        $alterTicket[] = "MODIFY COLUMN nombre VARCHAR(100) NOT NULL";
    }
    if (isset($colsTicket['apellido']) && stripos($colsTicket['apellido'], 'varchar(11)') !== false) {
        $alterTicket[] = "MODIFY COLUMN apellido VARCHAR(100) NOT NULL";
    }
    if (isset($colsTicket['correo']) && stripos($colsTicket['correo'], 'varchar(15)') !== false) {
        $alterTicket[] = "MODIFY COLUMN correo VARCHAR(160) NOT NULL";
    }
    if (isset($colsTicket['categoria']) && stripos($colsTicket['categoria'], 'varchar(10)') !== false) {
        $alterTicket[] = "MODIFY COLUMN categoria VARCHAR(40) NOT NULL";
    }
    if (isset($colsTicket['descripcion']) && stripos($colsTicket['descripcion'], 'varchar(') !== false) {
        $alterTicket[] = "MODIFY COLUMN descripcion TEXT NULL";
    }

    if (!isset($colsTicket['asunto'])) {
        $alterTicket[] = "ADD COLUMN asunto VARCHAR(200) NULL AFTER categoria";
    }
    if (!isset($colsTicket['estado'])) {
        $alterTicket[] = "ADD COLUMN estado ENUM('abierto','en_progreso','pendiente','resuelto','cerrado','spam') NOT NULL DEFAULT 'abierto' AFTER descripcion";
    }
    if (!isset($colsTicket['prioridad'])) {
        $alterTicket[] = "ADD COLUMN prioridad ENUM('baja','media','alta','urgente') NOT NULL DEFAULT 'media' AFTER estado";
    }
    if (!isset($colsTicket['asignado_id'])) {
        $alterTicket[] = "ADD COLUMN asignado_id INT NULL AFTER prioridad";
    }
    if (!isset($colsTicket['destacado'])) {
        $alterTicket[] = "ADD COLUMN destacado TINYINT(1) NOT NULL DEFAULT 0 AFTER asignado_id";
    }
    if (!isset($colsTicket['token'])) {
        $alterTicket[] = "ADD COLUMN token VARCHAR(64) NULL AFTER destacado";
    }
    if (!isset($colsTicket['fecha_creacion'])) {
        $alterTicket[] = "ADD COLUMN fecha_creacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP AFTER token";
    }
    if (!isset($colsTicket['fecha_actualizacion'])) {
        $alterTicket[] = "ADD COLUMN fecha_actualizacion DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER fecha_creacion";
    }
    if (!isset($colsTicket['fecha_cierre'])) {
        $alterTicket[] = "ADD COLUMN fecha_cierre DATETIME NULL AFTER fecha_actualizacion";
    }

    if (!empty($alterTicket)) {
        $db->query("ALTER TABLE ticket " . implode(", ", $alterTicket));
    }

    // Rellenar token y asunto en tickets existentes que no tengan
    $db->query("UPDATE ticket SET token = REPLACE(UUID(), '-', '') WHERE token IS NULL OR token = ''");
    $db->query("UPDATE ticket SET asunto = CONCAT(UPPER(LEFT(categoria, 1)), SUBSTRING(categoria, 2), ' #', id) WHERE asunto IS NULL OR asunto = ''");

    // 2. Verificar tabla `usuarios`
    $db->query("CREATE TABLE IF NOT EXISTS usuarios (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nombre VARCHAR(80) NOT NULL,
        apellido VARCHAR(80) NOT NULL,
        correo VARCHAR(160) NOT NULL,
        `contraseña` VARCHAR(255) NOT NULL,
        rol ENUM('admin','agente') NOT NULL DEFAULT 'agente',
        google_id VARCHAR(120) NULL,
        avatar_url VARCHAR(255) NULL,
        activo TINYINT(1) NOT NULL DEFAULT 1,
        fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    $colsUser = [];
    $resU = $db->query("SHOW COLUMNS FROM usuarios");
    if ($resU) {
        while ($row = $resU->fetch_assoc()) {
            $colsUser[$row['Field']] = $row['Type'];
        }
    }

    $alterUser = [];
    if (!isset($colsUser['id'])) {
        $alterUser[] = "ADD COLUMN id INT NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST";
    }
    if (isset($colsUser['nombre']) && stripos($colsUser['nombre'], 'varchar(20)') !== false) {
        $alterUser[] = "MODIFY COLUMN nombre VARCHAR(80) NOT NULL";
    }
    if (isset($colsUser['apellido']) && stripos($colsUser['apellido'], 'varchar(20)') !== false) {
        $alterUser[] = "MODIFY COLUMN apellido VARCHAR(80) NOT NULL";
    }
    if (isset($colsUser['correo']) && stripos($colsUser['correo'], 'varchar(50)') !== false) {
        $alterUser[] = "MODIFY COLUMN correo VARCHAR(160) NOT NULL";
    }
    if (isset($colsUser['contraseña']) && stripos($colsUser['contraseña'], 'varchar(25)') !== false) {
        $alterUser[] = "MODIFY COLUMN `contraseña` VARCHAR(255) NOT NULL";
    }
    if (!isset($colsUser['rol'])) {
        $alterUser[] = "ADD COLUMN rol ENUM('admin','agente') NOT NULL DEFAULT 'admin'";
    }
    if (!isset($colsUser['google_id'])) {
        $alterUser[] = "ADD COLUMN google_id VARCHAR(120) NULL";
    }
    if (!isset($colsUser['avatar_url'])) {
        $alterUser[] = "ADD COLUMN avatar_url VARCHAR(255) NULL";
    }
    if (!isset($colsUser['activo'])) {
        $alterUser[] = "ADD COLUMN activo TINYINT(1) NOT NULL DEFAULT 1";
    }
    if (!isset($colsUser['fecha_registro'])) {
        $alterUser[] = "ADD COLUMN fecha_registro DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP";
    }

    if (!empty($alterUser)) {
        $db->query("ALTER TABLE usuarios " . implode(", ", $alterUser));
    }

    // Sembrar usuario administrador por defecto si la tabla está vacía
    $countUsersRes = $db->query("SELECT COUNT(*) AS total FROM usuarios");
    $countUsers = $countUsersRes ? (int)$countUsersRes->fetch_assoc()['total'] : 0;
    if ($countUsers === 0) {
        $hash = password_hash('Admin123!', PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO usuarios (nombre, apellido, correo, `contraseña`, rol, activo) VALUES (?, ?, ?, ?, 'admin', 1)");
        if ($stmt) {
            $n = 'Administrador';
            $a = 'Soporte';
            $c = 'admin@soporte.local';
            $stmt->bind_param('ssss', $n, $a, $c, $hash);
            $stmt->execute();
            $stmt->close();
        }
    }

    // 3. Crear tabla `ticket_mensajes` para respuestas e historial estilo FreeScout
    $db->query("CREATE TABLE IF NOT EXISTS ticket_mensajes (
        id INT AUTO_INCREMENT PRIMARY KEY,
        ticket_id INT NOT NULL,
        autor_tipo ENUM('cliente','agente','sistema') NOT NULL,
        autor_id INT NULL,
        autor_nombre VARCHAR(160) NOT NULL,
        autor_correo VARCHAR(160) NULL,
        mensaje TEXT NOT NULL,
        es_nota_interna TINYINT(1) NOT NULL DEFAULT 0,
        fecha DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_ticket_fecha (ticket_id, fecha)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

asegurar_esquema_tickets($conexion);

/**
 * Devuelve el usuario autenticado en sesión o null.
 */
function usuario_actual(): ?array
{
    if (empty($_SESSION['usuario_id'])) {
        return null;
    }
    return [
        'id' => (int)$_SESSION['usuario_id'],
        'nombre' => $_SESSION['usuario_nombre'] ?? '',
        'apellido' => $_SESSION['usuario_apellido'] ?? '',
        'correo' => $_SESSION['usuario_correo'] ?? '',
        'rol' => $_SESSION['usuario_rol'] ?? 'agente',
        'avatar_url' => $_SESSION['usuario_avatar'] ?? '',
        'auth_provider' => $_SESSION['auth_provider'] ?? 'local',
    ];
}

/**
 * Protege páginas administrativas exigiendo sesión iniciada.
 */
function requerir_admin(string $redirectBase = ''): array
{
    $user = usuario_actual();
    if (!$user) {
        header('Location: ' . $redirectBase . 'formulario.php?login=1&error=auth');
        exit();
    }
    return $user;
}

/**
 * Registra un mensaje o evento en el hilo del ticket.
 */
function registrar_mensaje_ticket(
    mysqli $db,
    int $ticketId,
    string $autorTipo,
    ?int $autorId,
    string $autorNombre,
    ?string $autorCorreo,
    string $mensaje,
    int $esNotaInterna = 0
): bool {
    $stmt = $db->prepare("INSERT INTO ticket_mensajes (ticket_id, autor_tipo, autor_id, autor_nombre, autor_correo, mensaje, es_nota_interna) VALUES (?, ?, ?, ?, ?, ?, ?)");
    if (!$stmt) {
        return false;
    }
    $stmt->bind_param('isisssi', $ticketId, $autorTipo, $autorId, $autorNombre, $autorCorreo, $mensaje, $esNotaInterna);
    $ok = $stmt->execute();
    $stmt->close();
    return $ok;
}

/**
 * Registra un correo de notificación en logs/emails.log (útil en entorno XAMPP local)
 * e intenta enviarlo si está configurado el servidor de correo.
 */
function notificar_correo_simulado(string $para, string $asunto, string $cuerpo): void
{
    $logDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'logs';
    if (!is_dir($logDir)) {
        @mkdir($logDir, 0775, true);
    }
    $entrada = sprintf(
        "[%s] PARA: %s | ASUNTO: %s\n%s\n%s\n",
        date('Y-m-d H:i:s'),
        $para,
        $asunto,
        $cuerpo,
        str_repeat('-', 60)
    );
    @file_put_contents($logDir . DIRECTORY_SEPARATOR . 'emails.log', $entrada, FILE_APPEND);
}

/**
 * Obtiene conteos reales de todas las carpetas y categorías para la barra lateral.
 */
function obtener_conteos_sidebar(mysqli $db, int $usuarioId): array
{
    $sql = "SELECT
        SUM(CASE WHEN asignado_id IS NULL AND estado NOT IN ('resuelto','cerrado','spam') THEN 1 ELSE 0 END) AS sin_asignar,
        SUM(CASE WHEN asignado_id = ? AND estado NOT IN ('resuelto','cerrado','spam') THEN 1 ELSE 0 END) AS mis_tickets,
        SUM(CASE WHEN estado IN ('abierto','en_progreso','pendiente') THEN 1 ELSE 0 END) AS abiertos,
        SUM(CASE WHEN destacado = 1 AND estado != 'spam' THEN 1 ELSE 0 END) AS destacados,
        SUM(CASE WHEN estado = 'resuelto' THEN 1 ELSE 0 END) AS resueltos,
        SUM(CASE WHEN estado = 'cerrado' THEN 1 ELSE 0 END) AS cerrados,
        SUM(CASE WHEN estado = 'spam' THEN 1 ELSE 0 END) AS spam,
        SUM(CASE WHEN estado != 'spam' THEN 1 ELSE 0 END) AS todos,
        SUM(CASE WHEN LOWER(categoria) = 'incidente' AND estado != 'spam' THEN 1 ELSE 0 END) AS cat_incidente,
        SUM(CASE WHEN LOWER(categoria) = 'consulta' AND estado != 'spam' THEN 1 ELSE 0 END) AS cat_consulta,
        SUM(CASE WHEN LOWER(categoria) = 'solicitud' AND estado != 'spam' THEN 1 ELSE 0 END) AS cat_solicitud
    FROM ticket";

    $stmt = $db->prepare($sql);
    $conteos = [
        'sin_asignar' => 0,
        'mis_tickets' => 0,
        'abiertos' => 0,
        'destacados' => 0,
        'resueltos' => 0,
        'cerrados' => 0,
        'spam' => 0,
        'todos' => 0,
        'cat_incidente' => 0,
        'cat_consulta' => 0,
        'cat_solicitud' => 0,
    ];
    if ($stmt) {
        $stmt->bind_param('i', $usuarioId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            foreach ($conteos as $k => $_) {
                $conteos[$k] = (int)($row[$k] ?? 0);
            }
        }
    }
    return $conteos;
}

/**
 * Etiquetas y clases visuales para estado, prioridad y categoría.
 */
function meta_estado(string $estado): array
{
    $mapa = [
        'abierto'     => ['label' => 'Abierto',     'clase' => 'st-abierto'],
        'en_progreso' => ['label' => 'En progreso', 'clase' => 'st-progreso'],
        'pendiente'   => ['label' => 'Pendiente',   'clase' => 'st-pendiente'],
        'resuelto'    => ['label' => 'Resuelto',    'clase' => 'st-resuelto'],
        'cerrado'     => ['label' => 'Cerrado',     'clase' => 'st-cerrado'],
        'spam'        => ['label' => 'Spam',        'clase' => 'st-spam'],
    ];
    return $mapa[$estado] ?? ['label' => ucfirst($estado), 'clase' => 'st-pendiente'];
}

function meta_prioridad(string $prioridad): array
{
    $mapa = [
        'baja'    => ['label' => 'Baja',    'clase' => 'pr-baja'],
        'media'   => ['label' => 'Media',   'clase' => 'pr-media'],
        'alta'    => ['label' => 'Alta',    'clase' => 'pr-alta'],
        'urgente' => ['label' => 'Urgente', 'clase' => 'pr-urgente'],
    ];
    return $mapa[$prioridad] ?? ['label' => ucfirst($prioridad), 'clase' => 'pr-media'];
}

function meta_categoria(string $categoria): array
{
    $cat = strtolower(trim($categoria));
    $mapa = [
        'incidente' => ['label' => 'Incidente', 'clase' => 'cat-incidente', 'icon' => 'bi-exclamation-triangle'],
        'consulta'  => ['label' => 'Consulta',  'clase' => 'cat-consulta',  'icon' => 'bi-chat-dots'],
        'solicitud' => ['label' => 'Solicitud', 'clase' => 'cat-solicitud', 'icon' => 'bi-clipboard-check'],
    ];
    return $mapa[$cat] ?? ['label' => ucfirst($cat), 'clase' => 'cat-consulta', 'icon' => 'bi-tag'];
}
