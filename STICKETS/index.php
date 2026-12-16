<?php
require_once __DIR__ . '/php/conexion.php';
require_once __DIR__ . '/php/partials_layout.php';

$admin = requerir_admin('');
$csrf  = csrf_token();

// Parámetros de filtro y paginación
$carpeta   = $_GET['carpeta'] ?? 'abiertos';
$categoria = strtolower(trim($_GET['categoria'] ?? ''));
$prioridad = strtolower(trim($_GET['prioridad'] ?? ''));
$estadoF   = strtolower(trim($_GET['estado'] ?? ''));
$busqueda  = trim($_GET['q'] ?? '');
$pagina    = max(1, (int)($_GET['pagina'] ?? 1));
$porPagina = 12;

$carpetasValidas = ['sin_asignar', 'mis_tickets', 'abiertos', 'destacados', 'resueltos', 'cerrados', 'spam', 'todos'];
if (!in_array($carpeta, $carpetasValidas, true)) {
    $carpeta = 'abiertos';
}

// Conteos reales para sidebar
$conteos = obtener_conteos_sidebar($conexion, $admin['id']);

// Métricas reales del Dashboard de Tickets / Soportes
$dashSql = "SELECT
    COUNT(*) AS total_global,
    SUM(CASE WHEN estado != 'spam' THEN 1 ELSE 0 END) AS total_validos,
    SUM(CASE WHEN estado = 'abierto' THEN 1 ELSE 0 END) AS st_abierto,
    SUM(CASE WHEN estado = 'en_progreso' THEN 1 ELSE 0 END) AS st_progreso,
    SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) AS st_pendiente,
    SUM(CASE WHEN estado IN ('resuelto','cerrado') THEN 1 ELSE 0 END) AS st_resueltos,
    SUM(CASE WHEN asignado_id IS NULL AND estado NOT IN ('resuelto','cerrado','spam') THEN 1 ELSE 0 END) AS sin_asignar,
    SUM(CASE WHEN prioridad = 'urgente' AND estado NOT IN ('resuelto','cerrado','spam') THEN 1 ELSE 0 END) AS pr_urgente,
    SUM(CASE WHEN prioridad = 'alta' AND estado NOT IN ('resuelto','cerrado','spam') THEN 1 ELSE 0 END) AS pr_alta,
    SUM(CASE WHEN prioridad = 'media' AND estado NOT IN ('resuelto','cerrado','spam') THEN 1 ELSE 0 END) AS pr_media,
    SUM(CASE WHEN prioridad = 'baja' AND estado NOT IN ('resuelto','cerrado','spam') THEN 1 ELSE 0 END) AS pr_baja,
    SUM(CASE WHEN DATE(fecha_creacion) = CURDATE() THEN 1 ELSE 0 END) AS hoy
FROM ticket";
$dashRes = $conexion->query($dashSql);
$dash = $dashRes ? $dashRes->fetch_assoc() : [];

$totalValidos   = (int)($dash['total_validos'] ?? 0);
$abiertosActivos = (int)($dash['st_abierto'] ?? 0) + (int)($dash['st_progreso'] ?? 0) + (int)($dash['st_pendiente'] ?? 0);
$enGestion      = (int)($dash['st_progreso'] ?? 0) + (int)($dash['st_pendiente'] ?? 0);
$resueltosTotal = (int)($dash['st_resueltos'] ?? 0);
$tasaResolucion = $totalValidos > 0 ? round(($resueltosTotal / $totalValidos) * 100) : 0;

// Construcción dinámica del WHERE con prepared statements
$where  = [];
$types  = '';
$params = [];

switch ($carpeta) {
    case 'sin_asignar':
        $where[] = "t.asignado_id IS NULL AND t.estado NOT IN ('resuelto','cerrado','spam')";
        $tituloCarpeta = 'Tickets sin asignar';
        $subCarpeta = 'Solicitudes nuevas de invitados pendientes de tomar por un agente.';
        break;
    case 'mis_tickets':
        $where[] = "t.asignado_id = ? AND t.estado NOT IN ('resuelto','cerrado','spam')";
        $types  .= 'i';
        $params[] = $admin['id'];
        $tituloCarpeta = 'Mis tickets asignados';
        $subCarpeta = 'Solicitudes activas bajo tu atención directa.';
        break;
    case 'destacados':
        $where[] = "t.destacado = 1 AND t.estado != 'spam'";
        $tituloCarpeta = 'Tickets destacados';
        $subCarpeta = 'Casos marcados con estrella para seguimiento prioritario.';
        break;
    case 'resueltos':
        $where[] = "t.estado = 'resuelto'";
        $tituloCarpeta = 'Tickets resueltos';
        $subCarpeta = 'Solicitudes solucionadas pendientes de cierre definitivo.';
        break;
    case 'cerrados':
        $where[] = "t.estado = 'cerrado'";
        $tituloCarpeta = 'Tickets cerrados';
        $subCarpeta = 'Historial de casos finalizados.';
        break;
    case 'spam':
        $where[] = "t.estado = 'spam'";
        $tituloCarpeta = 'Bandeja de Spam';
        $subCarpeta = 'Mensajes marcados como no deseados o duplicados.';
        break;
    case 'todos':
        $where[] = "t.estado != 'spam'";
        $tituloCarpeta = 'Todos los tickets';
        $subCarpeta = 'Vista completa de todos los tickets registrados en el sistema.';
        break;
    case 'abiertos':
    default:
        $where[] = "t.estado IN ('abierto','en_progreso','pendiente')";
        $tituloCarpeta = 'Todos los tickets abiertos';
        $subCarpeta = 'Bandeja principal de soporte activo para invitados.';
        break;
}

if (in_array($categoria, ['incidente', 'consulta', 'solicitud'], true)) {
    $where[]  = "LOWER(t.categoria) = ?";
    $types   .= 's';
    $params[] = $categoria;
    $tituloCarpeta .= ' · ' . ucfirst($categoria);
}

if (in_array($prioridad, ['baja', 'media', 'alta', 'urgente'], true)) {
    $where[]  = "t.prioridad = ?";
    $types   .= 's';
    $params[] = $prioridad;
}

if (in_array($estadoF, ['abierto', 'en_progreso', 'pendiente', 'resuelto', 'cerrado', 'spam'], true)) {
    $where[]  = "t.estado = ?";
    $types   .= 's';
    $params[] = $estadoF;
}

if ($busqueda !== '') {
    $idLimpio = ltrim($busqueda, '#');
    $like = '%' . $busqueda . '%';
    if (ctype_digit($idLimpio)) {
        $where[]  = "(t.id = ? OR t.nombre LIKE ? OR t.apellido LIKE ? OR t.correo LIKE ? OR t.asunto LIKE ? OR t.descripcion LIKE ?)";
        $types   .= 'isssss';
        $params[] = (int)$idLimpio;
        array_push($params, $like, $like, $like, $like, $like);
    } else {
        $where[]  = "(t.nombre LIKE ? OR t.apellido LIKE ? OR t.correo LIKE ? OR t.asunto LIKE ? OR t.descripcion LIKE ?)";
        $types   .= 'sssss';
        array_push($params, $like, $like, $like, $like, $like);
    }
}

$whereSql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

// CONTEO REAL DE LA CONSULTA ACTUAL (repara $conteo indefinido)
$sqlCount = "SELECT COUNT(*) AS total FROM ticket t {$whereSql}";
$stmtCount = $conexion->prepare($sqlCount);
if ($types !== '') {
    $stmtCount->bind_param($types, ...$params);
}
$stmtCount->execute();
$conteo = (int)($stmtCount->get_result()->fetch_assoc()['total'] ?? 0);
$stmtCount->close();

$totalPaginas = max(1, (int)ceil($conteo / $porPagina));
if ($pagina > $totalPaginas) {
    $pagina = $totalPaginas;
}
$offset = ($pagina - 1) * $porPagina;

// Consulta paginada con agente asignado y conteo de respuestas
$sqlLista = "SELECT t.*,
    CONCAT(u.nombre, ' ', u.apellido) AS agente_nombre,
    (SELECT COUNT(*) FROM ticket_mensajes m WHERE m.ticket_id = t.id AND m.autor_tipo != 'sistema') AS total_mensajes
    FROM ticket t
    LEFT JOIN usuarios u ON u.id = t.asignado_id
    {$whereSql}
    ORDER BY t.destacado DESC, t.fecha_actualizacion DESC, t.id DESC
    LIMIT ? OFFSET ?";

$stmtLista = $conexion->prepare($sqlLista);
$typesLista = $types . 'ii';
$paramsLista = array_merge($params, [$porPagina, $offset]);
$stmtLista->bind_param($typesLista, ...$paramsLista);
$stmtLista->execute();
$resultado = $stmtLista->get_result();

// Lista de agentes para acción masiva de asignación
$agentes = [];
$resAg = $conexion->query("SELECT id, nombre, apellido FROM usuarios WHERE activo = 1 ORDER BY nombre ASC");
if ($resAg) {
    while ($ag = $resAg->fetch_assoc()) {
        $agentes[] = $ag;
    }
}

$queryBase = [
    'carpeta'   => $carpeta,
    'categoria' => $categoria,
    'prioridad' => $prioridad,
    'estado'    => $estadoF,
    'q'         => $busqueda,
];
$queryBase = array_filter($queryBase, fn($v) => $v !== '');
$urlActual = 'index.php' . (!empty($queryBase) ? ('?' . http_build_query($queryBase)) : '');

$msgKey = $_GET['msg'] ?? '';
$toasts = [
    'estado_ok'    => 'Estado actualizado en los tickets seleccionados.',
    'asignado_ok'  => 'Asignación actualizada correctamente.',
    'eliminado_ok' => 'Tickets seleccionados eliminados.',
    'no_encontrado'=> 'El ticket solicitado no existe o fue eliminado.',
    'csrf'         => 'Token de seguridad expirado. Intenta nuevamente.',
];
$toastMsg = $toasts[$msgKey] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Soporte | Dashboard y Bandeja de Tickets</title>

  <link href="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-MKn5NWVBEuQXJE7TSKSgPUmMiSCmVTfCsR+VSSeQpHnoyJQZZFn/kBn+Ht5jZDPQ" crossorigin="anonymous">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
  <link rel="stylesheet" href="css/styles.css">
</head>
<body>

  <?php render_topbar($admin, $busqueda); ?>

  <div class="layout">

    <?php render_sidebar($conteos, $carpeta, $categoria); ?>

    <main class="content">

      <!-- DASHBOARD DE TICKETS / SOPORTES -->
      <section class="dash-section" id="dashboard" aria-label="Dashboard de tickets">
        <div class="dash-header">
          <div>
            <h1 class="dash-title">Dashboard de Soporte</h1>
            <p class="dash-sub">Resumen en tiempo real de tickets de invitados y atención del equipo.</p>
          </div>
          <div class="dash-quick">
            <span class="dash-today"><i class="bi bi-calendar-check"></i> Hoy: <strong><?php echo (int)($dash['hoy'] ?? 0); ?></strong> nuevos</span>
            <a href="formulario.php" class="btn btn-primary btn-sm-top"><i class="bi bi-plus-lg"></i> Nuevo ticket</a>
          </div>
        </div>

        <div class="dash-kpis">
          <a href="index.php?carpeta=todos" class="kpi-card">
            <div class="kpi-icon kpi-purple"><i class="bi bi-ticket-detailed"></i></div>
            <div>
              <span class="kpi-label">Total válidos</span>
              <strong class="kpi-val"><?php echo $totalValidos; ?></strong>
              <span class="kpi-foot"><?php echo (int)($dash['total_global'] ?? 0); ?> incluyendo spam</span>
            </div>
          </a>

          <a href="index.php?carpeta=sin_asignar" class="kpi-card">
            <div class="kpi-icon kpi-amber"><i class="bi bi-inbox-fill"></i></div>
            <div>
              <span class="kpi-label">Abiertos / Sin asignar</span>
              <strong class="kpi-val"><?php echo $abiertosActivos; ?></strong>
              <span class="kpi-foot"><?php echo (int)($dash['sin_asignar'] ?? 0); ?> sin agente asignado</span>
            </div>
          </a>

          <a href="index.php?carpeta=abiertos" class="kpi-card">
            <div class="kpi-icon kpi-blue"><i class="bi bi-hourglass-split"></i></div>
            <div>
              <span class="kpi-label">En progreso / Pendientes</span>
              <strong class="kpi-val"><?php echo $enGestion; ?></strong>
              <span class="kpi-foot"><?php echo (int)($dash['st_progreso'] ?? 0); ?> en curso · <?php echo (int)($dash['st_pendiente'] ?? 0); ?> en espera</span>
            </div>
          </a>

          <a href="index.php?carpeta=resueltos" class="kpi-card">
            <div class="kpi-icon kpi-green"><i class="bi bi-check2-all"></i></div>
            <div>
              <span class="kpi-label">Resueltos y cerrados</span>
              <strong class="kpi-val"><?php echo $resueltosTotal; ?></strong>
              <span class="kpi-foot">Tasa de resolución: <strong><?php echo $tasaResolucion; ?>%</strong></span>
            </div>
          </a>
        </div>

        <div class="dash-charts">
          <div class="dash-panel">
            <h2 class="dash-panel-title">Distribución por categoría</h2>
            <?php
              $catBase = max(1, $conteos['cat_incidente'] + $conteos['cat_consulta'] + $conteos['cat_solicitud']);
              $catItems = [
                  ['slug' => 'incidente', 'label' => 'Incidentes', 'count' => $conteos['cat_incidente'], 'color' => 'bar-red'],
                  ['slug' => 'consulta',  'label' => 'Consultas',  'count' => $conteos['cat_consulta'],  'color' => 'bar-blue'],
                  ['slug' => 'solicitud', 'label' => 'Solicitudes','count' => $conteos['cat_solicitud'], 'color' => 'bar-green'],
              ];
            ?>
            <div class="dash-bars">
              <?php foreach ($catItems as $ci):
                $pct = round(($ci['count'] / $catBase) * 100);
              ?>
                <a href="index.php?carpeta=todos&amp;categoria=<?php echo e($ci['slug']); ?>" class="dash-bar-row">
                  <div class="dash-bar-meta">
                    <span><?php echo e($ci['label']); ?></span>
                    <strong><?php echo (int)$ci['count']; ?> (<?php echo $pct; ?>%)</strong>
                  </div>
                  <div class="dash-bar-track">
                    <div class="dash-bar-fill <?php echo e($ci['color']); ?>" style="width: <?php echo $pct; ?>%;"></div>
                  </div>
                </a>
              <?php endforeach; ?>
            </div>
          </div>

          <div class="dash-panel">
            <h2 class="dash-panel-title">Tickets activos por prioridad</h2>
            <div class="dash-prio-grid">
              <a href="index.php?carpeta=abiertos&amp;prioridad=urgente" class="prio-box prio-urgente">
                <span>Urgente</span>
                <strong><?php echo (int)($dash['pr_urgente'] ?? 0); ?></strong>
              </a>
              <a href="index.php?carpeta=abiertos&amp;prioridad=alta" class="prio-box prio-alta">
                <span>Alta</span>
                <strong><?php echo (int)($dash['pr_alta'] ?? 0); ?></strong>
              </a>
              <a href="index.php?carpeta=abiertos&amp;prioridad=media" class="prio-box prio-media">
                <span>Media</span>
                <strong><?php echo (int)($dash['pr_media'] ?? 0); ?></strong>
              </a>
              <a href="index.php?carpeta=abiertos&amp;prioridad=baja" class="prio-box prio-baja">
                <span>Baja</span>
                <strong><?php echo (int)($dash['pr_baja'] ?? 0); ?></strong>
              </a>
            </div>
          </div>
        </div>
      </section>

      <!-- BANDEJA COMPLETA DE TICKETS -->
      <section class="tcs-root" id="tcs-root" data-bs-theme="light" aria-labelledby="tcs-title">

        <div class="tcs-card">
          <header class="tcs-head">
            <div>
              <h2 class="tcs-title" id="tcs-title"><?php echo e($tituloCarpeta); ?></h2>
              <p class="tcs-sub"><?php echo e($subCarpeta); ?></p>
            </div>

            <div class="tcs-head-right">
              <form method="get" action="index.php" class="tcs-filters">
                <input type="hidden" name="carpeta" value="<?php echo e($carpeta); ?>">
                <?php if ($busqueda !== ''): ?>
                  <input type="hidden" name="q" value="<?php echo e($busqueda); ?>">
                <?php endif; ?>

                <select name="categoria" aria-label="Filtrar por categoría" onchange="this.form.submit()">
                  <option value="">Todas las categorías</option>
                  <option value="incidente" <?php echo $categoria === 'incidente' ? 'selected' : ''; ?>>Incidente</option>
                  <option value="consulta" <?php echo $categoria === 'consulta' ? 'selected' : ''; ?>>Consulta</option>
                  <option value="solicitud" <?php echo $categoria === 'solicitud' ? 'selected' : ''; ?>>Solicitud</option>
                </select>

                <select name="prioridad" aria-label="Filtrar por prioridad" onchange="this.form.submit()">
                  <option value="">Todas las prioridades</option>
                  <option value="urgente" <?php echo $prioridad === 'urgente' ? 'selected' : ''; ?>>Urgente</option>
                  <option value="alta" <?php echo $prioridad === 'alta' ? 'selected' : ''; ?>>Alta</option>
                  <option value="media" <?php echo $prioridad === 'media' ? 'selected' : ''; ?>>Media</option>
                  <option value="baja" <?php echo $prioridad === 'baja' ? 'selected' : ''; ?>>Baja</option>
                </select>

                <?php if ($categoria !== '' || $prioridad !== '' || $estadoF !== '' || $busqueda !== ''): ?>
                  <a href="index.php?carpeta=<?php echo e($carpeta); ?>" class="btn btn-ghost btn-small">Limpiar filtros</a>
                <?php endif; ?>
              </form>

              <span class="badge badge-outline theme-secondary rounded-pill tcs-total-pill">
                <span class="tcs-total"><?php echo $conteo; ?></span> ticket<?php echo $conteo === 1 ? '' : 's'; ?>
              </span>
            </div>
          </header>

          <!-- Barra de acciones masivas -->
          <div class="tcs-bulk" role="toolbar" aria-label="Acciones masivas sobre tickets seleccionados">
            <p class="tcs-bulk-info" aria-live="polite">
              <span class="tcs-bulk-on">
                <strong class="tcs-count">0</strong> seleccionado(s)
              </span>
              <span class="tcs-bulk-off">
                <i class="bi bi-info-circle" aria-hidden="true"></i> Selecciona uno o más tickets para asignarlos, cambiar estado, exportar o eliminar.
              </span>
            </p>

            <div class="tcs-bulk-actions">
              <button type="button" class="btn-solid theme-primary btn-sm js-bulk-assign-me">
                <i class="bi bi-person-check" aria-hidden="true"></i> Asignarme
              </button>

              <div class="tcs-inline-group">
                <select id="bulk-asignar-select" class="tcs-bulk-select" aria-label="Asignar a agente">
                  <option value="">Asignar a…</option>
                  <option value="0">Sin asignar</option>
                  <?php foreach ($agentes as $ag): ?>
                    <option value="<?php echo (int)$ag['id']; ?>"><?php echo e($ag['nombre'] . ' ' . $ag['apellido']); ?></option>
                  <?php endforeach; ?>
                </select>
              </div>

              <div class="tcs-inline-group">
                <select id="bulk-estado-select" class="tcs-bulk-select" aria-label="Cambiar estado">
                  <option value="">Cambiar estado…</option>
                  <option value="abierto">Abierto</option>
                  <option value="en_progreso">En progreso</option>
                  <option value="pendiente">Pendiente</option>
                  <option value="resuelto">Resuelto</option>
                  <option value="cerrado">Cerrado</option>
                  <option value="spam">Spam</option>
                </select>
              </div>

              <button type="button" class="btn-subtle theme-primary btn-sm" data-tcs-export="CSV">
                <i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV
              </button>
              <button type="button" class="btn-subtle theme-primary btn-sm" data-tcs-export="JSON">
                <i class="bi bi-filetype-json" aria-hidden="true"></i> JSON
              </button>

              <button type="button" class="btn-subtle theme-danger btn-sm" id="btn-bulk-delete">
                <i class="bi bi-trash3" aria-hidden="true"></i> Eliminar
              </button>

              <button type="button" class="btn-text theme-secondary btn-sm" id="btn-bulk-clear">Limpiar</button>
            </div>
          </div>

          <form id="bulk-action-form" action="php/acciones_ticket.php" method="post" hidden>
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">
            <input type="hidden" name="accion" id="bulk-form-accion" value="">
            <input type="hidden" name="estado" id="bulk-form-estado" value="">
            <input type="hidden" name="asignado_id" id="bulk-form-asignado" value="">
            <input type="hidden" name="redirect" value="../<?php echo e($urlActual); ?>">
            <div id="bulk-form-ids"></div>
          </form>

          <!-- Tabla fija y responsiva: nunca se desconfigura con texto largo -->
          <div class="table-responsive tcs-scroll">
            <table class="table table-hover align-middle tcs-table">
              <caption class="visually-hidden">Lista de tickets de soporte</caption>
              <colgroup>
                <col class="col-check">
                <col class="col-star">
                <col class="col-id">
                <col class="col-client">
                <col class="col-desc">
                <col class="col-cat">
                <col class="col-prio">
                <col class="col-agent">
                <col class="col-status">
                <col class="col-action">
              </colgroup>

              <thead>
                <tr>
                  <th scope="col" class="tcs-col-check">
                    <input type="checkbox" class="check tcs-all" aria-label="Seleccionar todos los tickets">
                  </th>
                  <th scope="col" class="tcs-col-star" title="Destacado"><i class="bi bi-star"></i></th>
                  <th scope="col">ID</th>
                  <th scope="col">Solicitante</th>
                  <th scope="col">Asunto y descripción</th>
                  <th scope="col">Categoría</th>
                  <th scope="col">Prioridad</th>
                  <th scope="col">Asignado</th>
                  <th scope="col">Estado</th>
                  <th scope="col" class="text-end">Acción</th>
                </tr>
              </thead>

              <tbody class="tcs-body">
                <?php if ($resultado && $resultado->num_rows > 0): ?>
                  <?php while ($fila = $resultado->fetch_assoc()):
                    $tid     = (int)$fila['id'];
                    $stMeta  = meta_estado($fila['estado']);
                    $prMeta  = meta_prioridad($fila['prioridad']);
                    $catMeta = meta_categoria($fila['categoria']);
                    $esDest  = ((int)$fila['destacado'] === 1);
                    $clienteNombre = trim($fila['nombre'] . ' ' . $fila['apellido']);
                    $agenteNombre  = $fila['agente_nombre'] ? trim($fila['agente_nombre']) : 'Sin asignar';
                  ?>
                    <tr class="tcs-row"
                        data-href="ticket.php?id=<?php echo $tid; ?>"
                        data-id="<?php echo $tid; ?>"
                        data-nombre="<?php echo e($clienteNombre); ?>"
                        data-correo="<?php echo e($fila['correo']); ?>"
                        data-asunto="<?php echo e($fila['asunto']); ?>"
                        data-descripcion="<?php echo e($fila['descripcion']); ?>"
                        data-categoria="<?php echo e($catMeta['label']); ?>"
                        data-prioridad="<?php echo e($prMeta['label']); ?>"
                        data-estado="<?php echo e($stMeta['label']); ?>"
                        data-asignado="<?php echo e($agenteNombre); ?>"
                        data-fecha="<?php echo e($fila['fecha_creacion']); ?>">

                      <td class="tcs-col-check">
                        <input type="checkbox" class="check tcs-row-check" value="<?php echo $tid; ?>" aria-label="Seleccionar ticket #<?php echo $tid; ?>">
                      </td>

                      <td class="tcs-col-star">
                        <button type="button"
                                class="tcs-star-btn js-star-btn <?php echo $esDest ? 'is-on' : ''; ?>"
                                data-id="<?php echo $tid; ?>"
                                data-csrf="<?php echo e($csrf); ?>"
                                aria-label="Destacar ticket #<?php echo $tid; ?>">
                          <i class="bi <?php echo $esDest ? 'bi-star-fill' : 'bi-star'; ?>"></i>
                        </button>
                      </td>

                      <th scope="row">
                        <a href="ticket.php?id=<?php echo $tid; ?>" class="tcs-id">#<?php echo $tid; ?></a>
                      </th>

                      <td>
                        <div class="tcs-cell-ellipsis">
                          <span class="tcs-name" title="<?php echo e($clienteNombre); ?>"><?php echo e($clienteNombre); ?></span>
                          <span class="tcs-meta" title="<?php echo e($fila['correo']); ?>"><?php echo e($fila['correo']); ?></span>
                        </div>
                      </td>

                      <td>
                        <div class="tcs-desc-wrap">
                          <div class="tcs-subject-line" title="<?php echo e($fila['asunto']); ?>">
                            <i class="bi <?php echo e($catMeta['icon']); ?> tcs-ch" aria-hidden="true"></i>
                            <strong><?php echo e($fila['asunto']); ?></strong>
                            <?php if ((int)$fila['total_mensajes'] > 0): ?>
                              <span class="tcs-replies" title="Mensajes en el hilo"><i class="bi bi-chat-left-text"></i> <?php echo (int)$fila['total_mensajes']; ?></span>
                            <?php endif; ?>
                          </div>
                          <p class="preview" title="<?php echo e($fila['descripcion']); ?>"><?php echo e($fila['descripcion']); ?></p>
                        </div>
                      </td>

                      <td>
                        <span class="fs-badge <?php echo e($catMeta['clase']); ?>"><?php echo e($catMeta['label']); ?></span>
                      </td>

                      <td>
                        <span class="fs-badge <?php echo e($prMeta['clase']); ?>"><?php echo e($prMeta['label']); ?></span>
                      </td>

                      <td>
                        <div class="tcs-cell-ellipsis">
                          <span class="tcs-agent <?php echo $fila['agente_nombre'] ? '' : 'is-unassigned'; ?>" title="<?php echo e($agenteNombre); ?>">
                            <?php echo e($agenteNombre); ?>
                          </span>
                        </div>
                      </td>

                      <td>
                        <span class="fs-badge <?php echo e($stMeta['clase']); ?>"><?php echo e($stMeta['label']); ?></span>
                      </td>

                      <td class="text-end">
                        <a href="ticket.php?id=<?php echo $tid; ?>" class="btn btn-ghost btn-small">Atender</a>
                      </td>
                    </tr>
                  <?php endwhile; ?>
                <?php else: ?>
                  <tr>
                    <td colspan="10" class="tcs-empty">
                      <i class="bi bi-inbox"></i> No hay tickets que coincidan con esta vista.
                    </td>
                  </tr>
                <?php endif; ?>
              </tbody>
            </table>
          </div>

          <?php if ($conteo > 0): ?>
            <footer class="tcs-pager">
              <span>
                Mostrando página <strong><?php echo $pagina; ?></strong> de <strong><?php echo $totalPaginas; ?></strong>
                (<?php echo $conteo; ?> ticket<?php echo $conteo === 1 ? '' : 's'; ?> en total)
              </span>
              <div class="tcs-pager-btns">
                <?php
                  $prevParams = array_merge($queryBase, ['pagina' => max(1, $pagina - 1)]);
                  $nextParams = array_merge($queryBase, ['pagina' => min($totalPaginas, $pagina + 1)]);
                ?>
                <a href="index.php?<?php echo e(http_build_query($prevParams)); ?>"
                   class="btn btn-small <?php echo $pagina <= 1 ? 'is-disabled' : ''; ?>">
                  <i class="bi bi-chevron-left"></i> Anterior
                </a>
                <a href="index.php?<?php echo e(http_build_query($nextParams)); ?>"
                   class="btn btn-small <?php echo $pagina >= $totalPaginas ? 'is-disabled' : ''; ?>">
                  Siguiente <i class="bi bi-chevron-right"></i>
                </a>
              </div>
            </footer>
          <?php endif; ?>
        </div>

        <!-- Toast dinámico -->
        <div class="toast-container tcs-toasts">
          <div class="toast tcs-toast <?php echo $toastMsg ? 'show' : ''; ?>" id="tcs-toast" role="status" aria-live="polite" aria-atomic="true">
            <div class="toast-body tcs-toast-body">
              <i class="bi bi-check2-circle tcs-toast-icon" aria-hidden="true"></i>
              <span class="tcs-toast-text" id="tcs-toast-text"><?php echo e($toastMsg ?: 'Listo.'); ?></span>
              <button type="button" class="btn-close ms-auto" aria-label="Cerrar" onclick="document.getElementById('tcs-toast').classList.remove('show')"></button>
            </div>
          </div>
        </div>
      </section>

    </main>
  </div>

  <script src="js/app.js"></script>
  <script type="module" src="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-+PW0IDVGGwmpaBQvcXY+W0BcpHpITFB3dSfSoGvDdHtLbrLpSbpGcvtQRM/BJpz+" crossorigin="anonymous"></script>
</body>
</html>
