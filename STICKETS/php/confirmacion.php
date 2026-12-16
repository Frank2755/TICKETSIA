<?php
require_once __DIR__ . '/conexion.php';

$id    = isset($_GET['id']) ? (int)$_GET['id'] : 0;
$token = trim($_GET['token'] ?? '');

if ($id <= 0 || $token === '') {
    header('Location: ../formulario.php');
    exit();
}

$stmt = $conexion->prepare("SELECT * FROM ticket WHERE id = ? AND token = ? LIMIT 1");
$stmt->bind_param('is', $id, $token);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ticket) {
    header('Location: ../formulario.php');
    exit();
}

$catMeta = meta_categoria($ticket['categoria']);
$priMeta = meta_prioridad($ticket['prioridad']);
$urlSeguimiento = "../seguimiento.php?id=" . (int)$ticket['id'] . "&token=" . urlencode($ticket['token']);
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ticket #<?php echo (int)$ticket['id']; ?> enviado | Soporte</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-MKn5NWVBEuQXJE7TSKSgPUmMiSCmVTfCsR+VSSeQpHnoyJQZZFn/kBn+Ht5jZDPQ" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="../css/styles.css">
</head>

<body class="tk-page">

  <nav class="tk-nav">
    <div class="tk-nav-inner">
      <a href="../formulario.php" class="tk-brand">
        <span class="tk-brand-mark">S</span>
        <span>Soporte</span>
      </a>
      <div class="tk-nav-links">
        <a href="../formulario.php" class="tk-nav-link"><i class="bi bi-plus-circle"></i> Nuevo ticket</a>
        <a href="<?php echo e($urlSeguimiento); ?>" class="tk-nav-btn"><i class="bi bi-chat-square-text"></i> Seguir este ticket</a>
      </div>
    </div>
  </nav>

  <main class="tk-main">

    <div class="card tk-card tk-confirm">
      <div class="card-body">

        <div class="tk-check" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="34" height="34" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 12.5l4.5 4.5L19 7.5"></path>
          </svg>
        </div>

        <h1 class="tk-confirm-title">¡Tu ticket fue enviado con éxito!</h1>
        <p class="tk-confirm-sub">Recibimos tu solicitud correctamente.</p>

        <div class="tk-ticket-number">
          <span class="tk-ticket-label">Número de ticket</span>
          <span class="tk-ticket-value">#<?php echo (int)$ticket['id']; ?></span>
        </div>

        <p class="tk-confirm-text">
          El equipo de soporte ya fue avisado de tu caso y lo atenderá en breve.
          Guarda tu número de ticket o utiliza el enlace de seguimiento para ver respuestas y responder sin necesidad de registro.
        </p>

        <h2 class="tk-summary-title">Resumen de tu solicitud</h2>
        <dl class="tk-summary">
          <div class="tk-summary-row">
            <dt>Ticket</dt>
            <dd>#<?php echo (int)$ticket['id']; ?></dd>
          </div>
          <div class="tk-summary-row">
            <dt>Solicitante</dt>
            <dd><?php echo e($ticket['nombre'] . ' ' . $ticket['apellido']); ?></dd>
          </div>
          <div class="tk-summary-row">
            <dt>Correo</dt>
            <dd><?php echo e($ticket['correo']); ?></dd>
          </div>
          <div class="tk-summary-row">
            <dt>Categoría</dt>
            <dd><?php echo e($catMeta['label']); ?></dd>
          </div>
          <div class="tk-summary-row">
            <dt>Prioridad</dt>
            <dd><?php echo e($priMeta['label']); ?></dd>
          </div>
          <div class="tk-summary-row">
            <dt>Asunto</dt>
            <dd><?php echo e($ticket['asunto']); ?></dd>
          </div>
          <div class="tk-summary-row tk-summary-block">
            <dt>Descripción</dt>
            <dd><?php echo nl2br(e($ticket['descripcion'])); ?></dd>
          </div>
        </dl>

        <div class="d-grid gap-2">
          <a href="<?php echo e($urlSeguimiento); ?>" class="btn-solid theme-primary tk-submit tk-again">
            <i class="bi bi-eye"></i> Ver estado y seguimiento del ticket
          </a>
          <a href="../formulario.php" class="tk-btn-secondary tk-again">
            ¿Tienes otro problema? Crear nuevo ticket
          </a>
        </div>

      </div>
    </div>

  </main>

  <script type="module" src="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-+PW0IDVGGwmpaBQvcXY+W0BcpHpITFB3dSfSoGvDdHtLbrLpSbpGcvtQRM/BJpz+" crossorigin="anonymous"></script>
</body>
</html>
