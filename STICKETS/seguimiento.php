<?php
require_once __DIR__ . '/php/conexion.php';

$id     = isset($_REQUEST['id']) ? (int)$_REQUEST['id'] : 0;
$token  = trim($_REQUEST['token'] ?? '');
$correo = trim($_REQUEST['correo'] ?? '');

$ticket = null;
$error  = '';
$okMsg  = '';

if ($id > 0 && ($token !== '' || $correo !== '')) {
    if ($token !== '') {
        $stmt = $conexion->prepare("SELECT t.*, CONCAT(u.nombre, ' ', u.apellido) AS agente_nombre FROM ticket t LEFT JOIN usuarios u ON u.id = t.asignado_id WHERE t.id = ? AND t.token = ? LIMIT 1");
        $stmt->bind_param('is', $id, $token);
    } else {
        $stmt = $conexion->prepare("SELECT t.*, CONCAT(u.nombre, ' ', u.apellido) AS agente_nombre FROM ticket t LEFT JOIN usuarios u ON u.id = t.asignado_id WHERE t.id = ? AND LOWER(t.correo) = LOWER(?) LIMIT 1");
        $stmt->bind_param('is', $id, $correo);
    }
    if ($stmt) {
        $stmt->execute();
        $ticket = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if (!$ticket) {
        $error = 'No encontramos un ticket con esos datos. Verifica el número y el correo electrónico.';
    }
}

// Procesar respuesta del invitado
if ($ticket && $_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['accion'] ?? '') === 'responder_cliente') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $error = 'La sesión del formulario expiró. Recarga la página e intenta de nuevo.';
    } else {
        $respuesta = trim($_POST['mensaje'] ?? '');
        if ($respuesta === '') {
            $error = 'Escribe un mensaje antes de enviarlo.';
        } elseif (in_array($ticket['estado'], ['cerrado', 'spam'], true)) {
            $error = 'Este ticket está cerrado y no admite nuevas respuestas.';
        } else {
            $autorNombre = trim($ticket['nombre'] . ' ' . $ticket['apellido']);
            registrar_mensaje_ticket(
                $conexion,
                (int)$ticket['id'],
                'cliente',
                null,
                $autorNombre,
                $ticket['correo'],
                $respuesta,
                0
            );
            // Si estaba pendiente o resuelto, reabrir automáticamente al responder el cliente
            if (in_array($ticket['estado'], ['pendiente', 'resuelto'], true)) {
                $up = $conexion->prepare("UPDATE ticket SET estado = 'abierto', fecha_cierre = NULL WHERE id = ?");
                $tid = (int)$ticket['id'];
                $up->bind_param('i', $tid);
                $up->execute();
                $up->close();
                $ticket['estado'] = 'abierto';
            }
            $okMsg = 'Tu respuesta fue enviada al equipo de soporte.';
        }
    }
}

$mensajes = [];
if ($ticket) {
    $tid = (int)$ticket['id'];
    $stmtM = $conexion->prepare("SELECT * FROM ticket_mensajes WHERE ticket_id = ? AND es_nota_interna = 0 ORDER BY fecha ASC, id ASC");
    $stmtM->bind_param('i', $tid);
    $stmtM->execute();
    $resM = $stmtM->get_result();
    while ($m = $resM->fetch_assoc()) {
        $mensajes[] = $m;
    }
    $stmtM->close();
}

$csrf = csrf_token();
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?php echo $ticket ? 'Ticket #' . (int)$ticket['id'] . ' | Seguimiento' : 'Seguir mi ticket | Soporte'; ?></title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-MKn5NWVBEuQXJE7TSKSgPUmMiSCmVTfCsR+VSSeQpHnoyJQZZFn/kBn+Ht5jZDPQ" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="css/styles.css">
</head>
<body class="tk-page">

  <nav class="tk-nav">
    <div class="tk-nav-inner">
      <a href="formulario.php" class="tk-brand">
        <span class="tk-brand-mark">S</span>
        <span>Soporte</span>
      </a>
      <div class="tk-nav-links">
        <a href="formulario.php" class="tk-nav-link"><i class="bi bi-plus-circle"></i> Nuevo ticket</a>
        <a href="seguimiento.php" class="tk-nav-link is-active"><i class="bi bi-search"></i> Seguir mi ticket</a>
        <a href="formulario.php?login=1" class="tk-nav-link"><i class="bi bi-shield-lock"></i> Acceso equipo</a>
      </div>
    </div>
  </nav>

  <main class="tk-main">

    <?php if (!$ticket): ?>
      <div class="tk-intro">
        <h1>Consulta el estado de tu ticket</h1>
        <p>Ingresa tu número de ticket y el correo con el que lo enviaste.</p>
      </div>

      <?php if ($error): ?>
        <div class="tk-alert tk-alert-danger"><i class="bi bi-exclamation-circle"></i> <?php echo e($error); ?></div>
      <?php endif; ?>

      <div class="card tk-card">
        <div class="card-body">
          <h4 class="card-title">Buscar solicitud</h4>
          <p class="card-text">No necesitas cuenta ni contraseña para dar seguimiento.</p>

          <form method="get" action="seguimiento.php" class="row g-3">
            <div class="col-md-4">
              <label for="id" class="form-label">Número de ticket</label>
              <input type="number" min="1" class="form-control" id="id" name="id" placeholder="Ej. 4" value="<?php echo $id > 0 ? $id : ''; ?>" required>
            </div>
            <div class="col-md-8">
              <label for="correo" class="form-label">Correo electrónico</label>
              <input type="email" class="form-control" id="correo" name="correo" placeholder="tu@correo.com" value="<?php echo e($correo); ?>" required>
            </div>
            <div class="col-12 tk-actions">
              <button type="submit" class="tk-submit"><i class="bi bi-search"></i> Consultar ticket</button>
            </div>
          </form>
        </div>
      </div>

    <?php else:
      $stMeta  = meta_estado($ticket['estado']);
      $prMeta  = meta_prioridad($ticket['prioridad']);
      $catMeta = meta_categoria($ticket['categoria']);
    ?>
      <div class="tk-track-wrap">
        <div class="tk-track-head">
          <div>
            <span class="tk-track-id">Ticket #<?php echo (int)$ticket['id']; ?></span>
            <h1><?php echo e($ticket['asunto']); ?></h1>
            <p class="tk-track-meta">
              Enviado por <strong><?php echo e($ticket['nombre'] . ' ' . $ticket['apellido']); ?></strong> (<?php echo e($ticket['correo']); ?>)
              · <?php echo e(date('d/m/Y H:i', strtotime($ticket['fecha_creacion']))); ?>
            </p>
          </div>
          <div class="tk-track-badges">
            <span class="fs-badge <?php echo e($stMeta['clase']); ?>"><?php echo e($stMeta['label']); ?></span>
            <span class="fs-badge <?php echo e($prMeta['clase']); ?>">Prioridad: <?php echo e($prMeta['label']); ?></span>
            <span class="fs-badge <?php echo e($catMeta['clase']); ?>"><?php echo e($catMeta['label']); ?></span>
          </div>
        </div>

        <?php if ($error): ?>
          <div class="tk-alert tk-alert-danger w-100"><i class="bi bi-exclamation-circle"></i> <?php echo e($error); ?></div>
        <?php endif; ?>
        <?php if ($okMsg): ?>
          <div class="tk-alert tk-alert-success w-100"><i class="bi bi-check-circle"></i> <?php echo e($okMsg); ?></div>
        <?php endif; ?>

        <div class="tk-thread">
          <article class="tk-msg tk-msg-client">
            <header class="tk-msg-head">
              <div>
                <strong><?php echo e($ticket['nombre'] . ' ' . $ticket['apellido']); ?></strong>
                <span class="tk-msg-role">Invitado · Solicitud inicial</span>
              </div>
              <time><?php echo e(date('d/m/Y H:i', strtotime($ticket['fecha_creacion']))); ?></time>
            </header>
            <div class="tk-msg-body"><?php echo nl2br(e($ticket['descripcion'])); ?></div>
          </article>

          <?php foreach ($mensajes as $m): ?>
            <?php
              $esAgente = $m['autor_tipo'] === 'agente';
              $esSistema = $m['autor_tipo'] === 'sistema';
            ?>
            <?php if ($esSistema): ?>
              <div class="tk-msg-system">
                <i class="bi bi-info-circle"></i>
                <span><?php echo e($m['mensaje']); ?></span>
                <time><?php echo e(date('d/m/Y H:i', strtotime($m['fecha']))); ?></time>
              </div>
            <?php else: ?>
              <article class="tk-msg <?php echo $esAgente ? 'tk-msg-agent' : 'tk-msg-client'; ?>">
                <header class="tk-msg-head">
                  <div>
                    <strong><?php echo e($m['autor_nombre']); ?></strong>
                    <span class="tk-msg-role"><?php echo $esAgente ? 'Equipo de soporte' : 'Invitado'; ?></span>
                  </div>
                  <time><?php echo e(date('d/m/Y H:i', strtotime($m['fecha']))); ?></time>
                </header>
                <div class="tk-msg-body"><?php echo nl2br(e($m['mensaje'])); ?></div>
              </article>
            <?php endif; ?>
          <?php endforeach; ?>
        </div>

        <?php if (!in_array($ticket['estado'], ['cerrado', 'spam'], true)): ?>
          <div class="card tk-card w-100 mt-3">
            <div class="card-body">
              <h5 class="card-title mb-2">Enviar respuesta adicional</h5>
              <form method="post" action="seguimiento.php">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
                <input type="hidden" name="accion" value="responder_cliente">
                <input type="hidden" name="id" value="<?php echo (int)$ticket['id']; ?>">
                <?php if ($token !== ''): ?>
                  <input type="hidden" name="token" value="<?php echo e($token); ?>">
                <?php else: ?>
                  <input type="hidden" name="correo" value="<?php echo e($correo); ?>">
                <?php endif; ?>

                <textarea class="form-control mb-3" name="mensaje" rows="4" placeholder="Escribe detalles adicionales o responde al equipo de soporte…" required></textarea>
                <button type="submit" class="tk-submit"><i class="bi bi-reply"></i> Enviar respuesta</button>
              </form>
            </div>
          </div>
        <?php else: ?>
          <div class="tk-alert tk-alert-info w-100 mt-3">
            <i class="bi bi-lock"></i> Este ticket se encuentra cerrado. Si necesitas ayuda adicional, <a href="formulario.php" class="text-decoration-underline">crea un nuevo ticket</a>.
          </div>
        <?php endif; ?>

        <p class="tk-note mt-3">
          <a href="seguimiento.php">Buscar otro ticket</a> · <a href="formulario.php">Crear nuevo ticket</a>
        </p>
      </div>
    <?php endif; ?>

  </main>

  <script type="module" src="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-+PW0IDVGGwmpaBQvcXY+W0BcpHpITFB3dSfSoGvDdHtLbrLpSbpGcvtQRM/BJpz+" crossorigin="anonymous"></script>
</body>
</html>
