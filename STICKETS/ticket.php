<?php
require_once __DIR__ . '/php/conexion.php';
require_once __DIR__ . '/php/partials_layout.php';

$admin = requerir_admin('');
$csrf  = csrf_token();

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($id <= 0) {
    header('Location: index.php');
    exit();
}

$stmt = $conexion->prepare(
    "SELECT t.*, CONCAT(u.nombre, ' ', u.apellido) AS agente_nombre
     FROM ticket t
     LEFT JOIN usuarios u ON u.id = t.asignado_id
     WHERE t.id = ?
     LIMIT 1"
);
$stmt->bind_param('i', $id);
$stmt->execute();
$ticket = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$ticket) {
    header('Location: index.php?msg=no_encontrado');
    exit();
}

// Mensajes del hilo
$mensajes = [];
$stmtM = $conexion->prepare("SELECT * FROM ticket_mensajes WHERE ticket_id = ? ORDER BY fecha ASC, id ASC");
$stmtM->bind_param('i', $id);
$stmtM->execute();
$resM = $stmtM->get_result();
while ($m = $resM->fetch_assoc()) {
    $mensajes[] = $m;
}
$stmtM->close();

// Lista de agentes para asignar
$agentes = [];
$resAg = $conexion->query("SELECT id, nombre, apellido, correo, rol FROM usuarios WHERE activo = 1 ORDER BY nombre ASC");
if ($resAg) {
    while ($ag = $resAg->fetch_assoc()) {
        $agentes[] = $ag;
    }
}

// Otros tickets del mismo invitado
$stmtOtros = $conexion->prepare("SELECT COUNT(*) AS total FROM ticket WHERE correo = ? AND id != ?");
$stmtOtros->bind_param('si', $ticket['correo'], $id);
$stmtOtros->execute();
$otrosTickets = (int)($stmtOtros->get_result()->fetch_assoc()['total'] ?? 0);
$stmtOtros->close();

$conteos = obtener_conteos_sidebar($conexion, $admin['id']);
$stMeta  = meta_estado($ticket['estado']);
$prMeta  = meta_prioridad($ticket['prioridad']);
$catMeta = meta_categoria($ticket['categoria']);

$scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dirBase = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/STICKETS/ticket.php')), '/');
$urlSeguimiento = $scheme . '://' . $host . $dirBase . '/seguimiento.php?id=' . (int)$ticket['id'] . '&token=' . urlencode($ticket['token']);

$msgParam = $_GET['msg'] ?? '';
$flashMensajes = [
    'respuesta_ok' => 'Respuesta enviada al invitado y registrada en el hilo.',
    'nota_ok'      => 'Nota interna guardada (solo visible para el equipo).',
    'actualizado'  => 'Propiedades del ticket actualizadas.',
];
$flashTexto = $flashMensajes[$msgParam] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Ticket #<?php echo (int)$ticket['id']; ?> | Soporte</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-MKn5NWVBEuQXJE7TSKSgPUmMiSCmVTfCsR+VSSeQpHnoyJQZZFn/kBn+Ht5jZDPQ" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="css/styles.css">
</head>
<body>

  <?php render_topbar($admin); ?>

  <div class="layout">
    <?php render_sidebar($conteos, 'abiertos', ''); ?>

    <main class="content">
      <div class="tv-breadcrumb">
        <a href="index.php" class="btn btn-ghost btn-small"><i class="bi bi-arrow-left"></i> Volver a la bandeja</a>
        <span class="tv-crumb-id">Ticket #<?php echo (int)$ticket['id']; ?></span>
      </div>

      <?php if ($flashTexto): ?>
        <div class="tk-alert tk-alert-success mb-3" role="status">
          <i class="bi bi-check-circle"></i> <?php echo e($flashTexto); ?>
        </div>
      <?php endif; ?>

      <div class="tv-grid">
        <!-- COLUMNA PRINCIPAL: CONVERSACIÓN Y RESPUESTA -->
        <div class="tv-main">
          <section class="tv-card tv-header-card">
            <div class="tv-header-top">
              <div>
                <div class="tv-badges">
                  <span class="fs-badge <?php echo e($stMeta['clase']); ?>"><?php echo e($stMeta['label']); ?></span>
                  <span class="fs-badge <?php echo e($prMeta['clase']); ?>"><?php echo e($prMeta['label']); ?></span>
                  <span class="fs-badge <?php echo e($catMeta['clase']); ?>"><i class="bi <?php echo e($catMeta['icon']); ?>"></i> <?php echo e($catMeta['label']); ?></span>
                </div>
                <h1 class="tv-subject"><?php echo e($ticket['asunto']); ?></h1>
                <p class="tv-requester">
                  <strong><?php echo e($ticket['nombre'] . ' ' . $ticket['apellido']); ?></strong>
                  &lt;<?php echo e($ticket['correo']); ?>&gt;
                  · <span title="Fecha de creación"><?php echo e(date('d/m/Y H:i', strtotime($ticket['fecha_creacion']))); ?></span>
                </p>
              </div>

              <button type="button"
                      class="tv-star-btn js-star-btn <?php echo ((int)$ticket['destacado'] === 1) ? 'is-on' : ''; ?>"
                      data-id="<?php echo (int)$ticket['id']; ?>"
                      data-csrf="<?php echo e($csrf); ?>"
                      title="Destacar ticket">
                <i class="bi <?php echo ((int)$ticket['destacado'] === 1) ? 'bi-star-fill' : 'bi-star'; ?>"></i>
              </button>
            </div>
          </section>

          <!-- Hilo de conversación estilo FreeScout -->
          <section class="tv-thread">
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
              <?php if ($m['autor_tipo'] === 'sistema'): ?>
                <div class="tk-msg-system">
                  <i class="bi bi-gear"></i>
                  <span><?php echo e($m['mensaje']); ?></span>
                  <time><?php echo e(date('d/m/Y H:i', strtotime($m['fecha']))); ?></time>
                </div>
              <?php elseif ((int)$m['es_nota_interna'] === 1): ?>
                <article class="tk-msg tk-msg-internal">
                  <header class="tk-msg-head">
                    <div>
                      <strong><i class="bi bi-sticky"></i> <?php echo e($m['autor_nombre']); ?></strong>
                      <span class="tk-msg-role tk-role-internal">Nota interna (privada)</span>
                    </div>
                    <time><?php echo e(date('d/m/Y H:i', strtotime($m['fecha']))); ?></time>
                  </header>
                  <div class="tk-msg-body"><?php echo nl2br(e($m['mensaje'])); ?></div>
                </article>
              <?php else: ?>
                <?php $esAgente = ($m['autor_tipo'] === 'agente'); ?>
                <article class="tk-msg <?php echo $esAgente ? 'tk-msg-agent' : 'tk-msg-client'; ?>">
                  <header class="tk-msg-head">
                    <div>
                      <strong><?php echo e($m['autor_nombre']); ?></strong>
                      <span class="tk-msg-role"><?php echo $esAgente ? 'Agente de soporte' : 'Invitado'; ?></span>
                    </div>
                    <time><?php echo e(date('d/m/Y H:i', strtotime($m['fecha']))); ?></time>
                  </header>
                  <div class="tk-msg-body"><?php echo nl2br(e($m['mensaje'])); ?></div>
                </article>
              <?php endif; ?>
            <?php endforeach; ?>
          </section>

          <!-- Composer para responder o agregar nota interna -->
          <section class="tv-card tv-composer">
            <div class="tv-composer-tabs" role="tablist">
              <button type="button" class="tv-tab is-active" data-composer-mode="publica">
                <i class="bi bi-reply-fill"></i> Responder al invitado
              </button>
              <button type="button" class="tv-tab tv-tab-note" data-composer-mode="nota">
                <i class="bi bi-sticky-fill"></i> Nota interna
              </button>

              <select id="macro-select" class="tv-macro-select" aria-label="Insertar respuesta rápida">
                <option value="">Insertar respuesta rápida…</option>
                <option value="Hola <?php echo e($ticket['nombre']); ?>, gracias por escribirnos. Ya estamos revisando tu caso y te actualizaremos pronto.">Acuse de recibo</option>
                <option value="Hola <?php echo e($ticket['nombre']); ?>, ¿podrías confirmarnos más detalles o capturas de pantalla para continuar con la revisión?">Solicitar más información</option>
                <option value="Hola <?php echo e($ticket['nombre']); ?>, el inconveniente ya fue solucionado. Por favor verifica y avísanos si necesitas algo más.">Caso resuelto</option>
              </select>
            </div>

            <form action="php/responder_ticket.php" method="post" id="composer-form">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
              <input type="hidden" name="ticket_id" value="<?php echo (int)$ticket['id']; ?>">
              <input type="hidden" name="tipo_respuesta" id="tipo_respuesta" value="publica">

              <textarea class="tv-textarea" id="composer-textarea" name="mensaje" rows="5" placeholder="Escribe tu respuesta para el cliente invitado…" required></textarea>

              <div class="tv-composer-foot">
                <div class="tv-composer-status">
                  <label for="nuevo_estado">Cambiar estado al enviar:</label>
                  <select name="nuevo_estado" id="nuevo_estado" class="tv-select-inline">
                    <option value="">Mantener actual (<?php echo e($stMeta['label']); ?>)</option>
                    <option value="en_progreso">En progreso</option>
                    <option value="pendiente">Pendiente (esperando cliente)</option>
                    <option value="resuelto">Resuelto</option>
                    <option value="cerrado">Cerrado</option>
                  </select>
                </div>

                <button type="submit" id="composer-submit" class="btn btn-primary">
                  <i class="bi bi-send"></i> Enviar respuesta
                </button>
              </div>
            </form>
          </section>
        </div>

        <!-- COLUMNA DERECHA: PROPIEDADES Y ACCIONES DEL TICKET -->
        <aside class="tv-side">
          <div class="tv-card">
            <h2 class="tv-side-title"><i class="bi bi-sliders"></i> Propiedades del ticket</h2>
            <form action="php/acciones_ticket.php" method="post" class="tv-props-form">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
              <input type="hidden" name="accion" value="actualizar_propiedades">
              <input type="hidden" name="id" value="<?php echo (int)$ticket['id']; ?>">

              <div class="tv-field">
                <label for="prop-estado">Estado</label>
                <select name="estado" id="prop-estado" class="form-control">
                  <?php foreach (['abierto' => 'Abierto', 'en_progreso' => 'En progreso', 'pendiente' => 'Pendiente', 'resuelto' => 'Resuelto', 'cerrado' => 'Cerrado', 'spam' => 'Spam'] as $val => $lbl): ?>
                    <option value="<?php echo e($val); ?>" <?php echo $ticket['estado'] === $val ? 'selected' : ''; ?>><?php echo e($lbl); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="tv-field">
                <label for="prop-prioridad">Prioridad</label>
                <select name="prioridad" id="prop-prioridad" class="form-control">
                  <?php foreach (['baja' => 'Baja', 'media' => 'Media', 'alta' => 'Alta', 'urgente' => 'Urgente'] as $val => $lbl): ?>
                    <option value="<?php echo e($val); ?>" <?php echo $ticket['prioridad'] === $val ? 'selected' : ''; ?>><?php echo e($lbl); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="tv-field">
                <label for="prop-categoria">Categoría</label>
                <select name="categoria" id="prop-categoria" class="form-control">
                  <?php foreach (['incidente' => 'Incidente', 'consulta' => 'Consulta', 'solicitud' => 'Solicitud'] as $val => $lbl): ?>
                    <option value="<?php echo e($val); ?>" <?php echo strtolower($ticket['categoria']) === $val ? 'selected' : ''; ?>><?php echo e($lbl); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="tv-field">
                <label for="prop-asignado">Asignado a</label>
                <select name="asignado_id" id="prop-asignado" class="form-control">
                  <option value="">Sin asignar</option>
                  <?php foreach ($agentes as $ag): ?>
                    <option value="<?php echo (int)$ag['id']; ?>" <?php echo ((int)$ticket['asignado_id'] === (int)$ag['id']) ? 'selected' : ''; ?>>
                      <?php echo e($ag['nombre'] . ' ' . $ag['apellido']); ?><?php echo ((int)$ag['id'] === $admin['id']) ? ' (Yo)' : ''; ?>
                    </option>
                  <?php endforeach; ?>
                </select>
              </div>

              <button type="submit" class="btn btn-primary btn-block">Guardar cambios</button>
            </form>
          </div>

          <div class="tv-card">
            <h2 class="tv-side-title"><i class="bi bi-person-badge"></i> Datos del invitado</h2>
            <dl class="tv-info-list">
              <div>
                <dt>Nombre</dt>
                <dd><?php echo e($ticket['nombre'] . ' ' . $ticket['apellido']); ?></dd>
              </div>
              <div>
                <dt>Correo</dt>
                <dd class="tv-break"><?php echo e($ticket['correo']); ?></dd>
              </div>
              <div>
                <dt>Otros tickets</dt>
                <dd>
                  <a href="index.php?carpeta=todos&amp;q=<?php echo urlencode($ticket['correo']); ?>" class="tv-link">
                    <?php echo $otrosTickets; ?> adicional(es)
                  </a>
                </dd>
              </div>
              <div>
                <dt>Actualizado</dt>
                <dd><?php echo e(date('d/m/Y H:i', strtotime($ticket['fecha_actualizacion']))); ?></dd>
              </div>
            </dl>
          </div>

          <div class="tv-card">
            <h2 class="tv-side-title"><i class="bi bi-link-45deg"></i> Seguimiento del invitado</h2>
            <p class="tv-help">Comparte este enlace para que el invitado vea respuestas sin iniciar sesión:</p>
            <div class="tv-copy-box">
              <input type="text" id="tracking-url" readonly value="<?php echo e($urlSeguimiento); ?>">
              <button type="button" class="btn btn-ghost btn-small" id="btn-copy-tracking" title="Copiar enlace">
                <i class="bi bi-clipboard"></i>
              </button>
            </div>
            <a href="<?php echo e($urlSeguimiento); ?>" target="_blank" class="tv-link d-inline-block mt-2">
              Abrir vista de invitado <i class="bi bi-box-arrow-up-right"></i>
            </a>
          </div>

          <div class="tv-card tv-danger-card">
            <form action="php/acciones_ticket.php" method="post" onsubmit="return confirm('¿Seguro que deseas eliminar permanentemente el ticket #<?php echo (int)$ticket['id']; ?>?');">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
              <input type="hidden" name="accion" value="eliminar_ticket">
              <input type="hidden" name="ids[]" value="<?php echo (int)$ticket['id']; ?>">
              <input type="hidden" name="redirect" value="../index.php">
              <button type="submit" class="btn-danger-outline btn-block">
                <i class="bi bi-trash3"></i> Eliminar ticket
              </button>
            </form>
          </div>
        </aside>
      </div>
    </main>
  </div>

  <script src="js/app.js"></script>
  <script type="module" src="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-+PW0IDVGGwmpaBQvcXY+W0BcpHpITFB3dSfSoGvDdHtLbrLpSbpGcvtQRM/BJpz+" crossorigin="anonymous"></script>
</body>
</html>
