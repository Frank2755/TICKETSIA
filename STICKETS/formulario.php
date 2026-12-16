<?php
require_once __DIR__ . '/php/conexion.php';
require_once __DIR__ . '/config/google_oauth.php';

$usuario = usuario_actual();
$modoLogin = isset($_GET['login']) || isset($_GET['error']) || isset($_GET['google_setup']) || isset($_GET['msg']);
$googleSetup = isset($_GET['google_setup']);
$csrf = csrf_token();

$mensajesError = [
    'auth'                 => 'Inicia sesión como administrador o agente para acceder a la bandeja de tickets.',
    'csrf'                 => 'Tu sesión expiró por seguridad. Intenta nuevamente.',
    'campos'               => 'Completa tu correo y contraseña.',
    'credenciales'         => 'Correo o contraseña incorrectos.',
    'inactivo'             => 'Tu cuenta está desactivada. Contacta al administrador.',
    'servidor'             => 'Ocurrió un error interno. Inténtalo de nuevo.',
    'google_cancel'        => 'Se canceló el inicio de sesión con Google.',
    'google_state'         => 'La verificación de seguridad de Google expiró. Intenta nuevamente.',
    'google_token'         => 'No se pudo validar el token con Google OAuth.',
    'google_email'         => 'Google no devolvió un correo verificado.',
    'google_domain'        => 'Tu dominio de correo Google no está autorizado.',
    'google_no_registrado' => 'Tu cuenta de Gmail no está registrada en el equipo de soporte.',
    'ticket_campos'        => 'Por favor completa todos los campos obligatorios del ticket.',
];

$mensajesOk = [
    'logout' => 'Has cerrado sesión correctamente.',
];

$errorKey = $_GET['error'] ?? '';
$okKey    = $_GET['msg'] ?? '';
$errorMsg = $mensajesError[$errorKey] ?? '';
$okMsg    = $mensajesOk[$okKey] ?? '';
?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Soporte | Portal de Tickets</title>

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
        <a href="formulario.php" class="tk-nav-link <?php echo !$modoLogin ? 'is-active' : ''; ?>" data-tk-tab="ticket">
          <i class="bi bi-plus-circle"></i> Nuevo ticket
        </a>
        <a href="seguimiento.php" class="tk-nav-link">
          <i class="bi bi-search"></i> Seguir mi ticket
        </a>
        <?php if ($usuario): ?>
          <a href="index.php" class="tk-nav-btn">
            <i class="bi bi-inbox"></i> Ir a Bandeja (<?php echo e($usuario['nombre']); ?>)
          </a>
        <?php else: ?>
          <a href="formulario.php?login=1" class="tk-nav-link <?php echo $modoLogin ? 'is-active' : ''; ?>" data-tk-tab="login">
            <i class="bi bi-shield-lock"></i> Acceso equipo
          </a>
        <?php endif; ?>
      </div>
    </div>
  </nav>

  <main class="tk-main">

    <!-- SECCIÓN 1: FORMULARIO INVITADO -->
    <section id="panel-ticket" class="tk-panel <?php echo $modoLogin ? 'is-hidden' : ''; ?>">
      <div class="tk-intro">
        <h1>¿Tienes un problema? Cuéntanos.</h1>
        <p>Crea tu ticket como invitado en menos de un minuto, sin registrarte.</p>
      </div>

      <?php if ($errorMsg && !$modoLogin): ?>
        <div class="tk-alert tk-alert-danger" role="alert">
          <i class="bi bi-exclamation-circle"></i> <?php echo e($errorMsg); ?>
        </div>
      <?php endif; ?>

      <div class="card tk-card">
        <div class="card-body">
          <h4 class="card-title">Nuevo ticket</h4>
          <p class="card-text">Ingresa tu información para procesar tu solicitud y recibir seguimiento.</p>

          <form class="row g-3" action="php/procesar_ticket.php" method="post">
            <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">

            <div class="col-md-6">
              <label for="nombre" class="form-label">Nombre</label>
              <input type="text" class="form-control" id="nombre" name="nombre" maxlength="100" required>
            </div>

            <div class="col-md-6">
              <label for="apellido" class="form-label">Apellido</label>
              <input type="text" class="form-control" id="apellido" name="apellido" maxlength="100" required>
            </div>

            <div class="col-12">
              <label for="correo" class="form-label">Correo electrónico</label>
              <input type="email" class="form-control" id="correo" name="correo" maxlength="160" placeholder="nombre@ejemplo.com" required>
            </div>

            <div class="col-md-6">
              <label for="categoria" class="form-label">Categoría</label>
              <select class="form-control" id="categoria" name="categoria" required>
                <option value="" selected disabled>Selecciona una opción</option>
                <option value="incidente">Incidente</option>
                <option value="consulta">Consulta</option>
                <option value="solicitud">Solicitud</option>
              </select>
            </div>

            <div class="col-md-6">
              <label for="prioridad" class="form-label">Prioridad</label>
              <select class="form-control" id="prioridad" name="prioridad">
                <option value="baja">Baja</option>
                <option value="media" selected>Media</option>
                <option value="alta">Alta</option>
                <option value="urgente">Urgente</option>
              </select>
            </div>

            <div class="col-12">
              <label for="asunto" class="form-label">Asunto</label>
              <input type="text" class="form-control" id="asunto" name="asunto" maxlength="200" placeholder="Resumen breve de tu solicitud" required>
            </div>

            <div class="col-12">
              <label for="descripcion" class="form-label">Descripción</label>
              <textarea class="form-control" id="descripcion" name="descripcion" rows="6" placeholder="Describe detalladamente tu problema…" required></textarea>
            </div>

            <div class="col-12 tk-actions">
              <button type="submit" class="btn-solid theme-primary tk-submit">
                <i class="bi bi-send"></i> Enviar ticket
              </button>
            </div>
          </form>
        </div>
      </div>

      <p class="tk-note">
        ¿Ya enviaste un ticket? <a href="seguimiento.php">Consulta su estado aquí</a> ·
        <?php if ($usuario): ?>
          Sesión iniciada como <strong><?php echo e($usuario['nombre']); ?></strong> (<a href="index.php">Ir al panel</a>)
        <?php else: ?>
          ¿Eres parte del equipo? <a href="formulario.php?login=1" id="btn-abrir-login">Accede aquí</a>
        <?php endif; ?>
      </p>
    </section>

    <!-- SECCIÓN 2: LOGIN ADMINISTRADOR / EQUIPO EN LA MISMA PÁGINA -->
    <section id="panel-login" class="tk-panel <?php echo $modoLogin ? '' : 'is-hidden'; ?>">
      <div class="tk-intro">
        <h1>Acceso para el equipo de soporte</h1>
        <p>Inicia sesión para gestionar tickets, responder invitados y revisar el dashboard.</p>
      </div>

      <?php if ($errorMsg && $modoLogin): ?>
        <div class="tk-alert tk-alert-danger" role="alert">
          <i class="bi bi-exclamation-triangle"></i> <?php echo e($errorMsg); ?>
        </div>
      <?php endif; ?>

      <?php if ($okMsg): ?>
        <div class="tk-alert tk-alert-success" role="status">
          <i class="bi bi-check-circle"></i> <?php echo e($okMsg); ?>
        </div>
      <?php endif; ?>

      <?php if ($googleSetup): ?>
        <div class="tk-alert tk-alert-info" role="note">
          <div>
            <strong><i class="bi bi-google"></i> Falta configurar las credenciales de Gmail / Google OAuth</strong>
            <p class="mb-1 mt-1">El flujo OAuth 2.0 ya está integrado en el proyecto. Para activarlo:</p>
            <ol class="tk-setup-list">
              <li>Abre <code>config/google_oauth.php</code> y completa <code>GOOGLE_CLIENT_ID</code> y <code>GOOGLE_CLIENT_SECRET</code>.</li>
              <li>En Google Cloud Console agrega esta URI de redirección autorizada:<br>
                <code><?php echo e(GOOGLE_REDIRECT_URI); ?></code>
              </li>
            </ol>
          </div>
        </div>
      <?php endif; ?>

      <div class="card tk-card">
        <div class="card-body">
          <h4 class="card-title">Iniciar sesión</h4>
          <p class="card-text">Usa tu cuenta de administrador/agente o accede con tu correo Gmail.</p>

          <?php if ($usuario): ?>
            <div class="tk-alert tk-alert-success mb-3">
              Ya tienes sesión activa como <strong><?php echo e($usuario['nombre'] . ' ' . $usuario['apellido']); ?></strong>.
            </div>
            <div class="d-grid gap-2">
              <a href="index.php" class="tk-submit text-center">Ir al Dashboard y Bandeja</a>
              <a href="php/logout.php" class="tk-btn-secondary text-center">Cerrar sesión</a>
            </div>
          <?php else: ?>
            <!-- Botón listo para Google / Gmail -->
            <a href="php/google_login.php" class="tk-google-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/>
                <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24z"/>
                <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14z"/>
                <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96z"/>
              </svg>
              <span>Continuar con Gmail / Google</span>
              <?php if (!google_oauth_is_configured()): ?>
                <span class="tk-pill-setup">Configurar</span>
              <?php endif; ?>
            </a>

            <div class="tk-divider"><span>o con correo y contraseña</span></div>

            <form class="row g-3" action="php/auth.php" method="post">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>">

              <div class="col-12">
                <label for="login_correo" class="form-label">Correo electrónico</label>
                <input type="email" class="form-control" id="login_correo" name="correo" placeholder="admin@soporte.local" required>
              </div>

              <div class="col-12">
                <label for="login_password" class="form-label">Contraseña</label>
                <input type="password" class="form-control" id="login_password" name="password" placeholder="••••••••" required>
              </div>

              <div class="col-12 tk-actions">
                <button type="submit" class="btn-solid theme-primary tk-submit">
                  <i class="bi bi-box-arrow-in-right"></i> Entrar al panel
                </button>
              </div>
            </form>

            <div class="tk-demo-hint">
              <i class="bi bi-info-circle"></i>
              <span>Acceso inicial por defecto: <code>admin@soporte.local</code> / <code>Admin123!</code></span>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <p class="tk-note">
        ¿Necesitas reportar un problema como invitado? <a href="formulario.php" id="btn-volver-ticket">Volver al formulario de ticket</a>
      </p>
    </section>

  </main>

  <script>
    (function () {
      const panelTicket = document.getElementById('panel-ticket');
      const panelLogin = document.getElementById('panel-login');
      const btnAbrirLogin = document.getElementById('btn-abrir-login');
      const btnVolverTicket = document.getElementById('btn-volver-ticket');
      const navLinks = document.querySelectorAll('[data-tk-tab]');

      function mostrarTab(tab) {
        const esLogin = tab === 'login';
        panelTicket.classList.toggle('is-hidden', esLogin);
        panelLogin.classList.toggle('is-hidden', !esLogin);
        navLinks.forEach((el) => {
          el.classList.toggle('is-active', el.dataset.tkTab === tab);
        });
        const url = new URL(window.location.href);
        if (esLogin) {
          url.searchParams.set('login', '1');
        } else {
          url.searchParams.delete('login');
          url.searchParams.delete('google_setup');
        }
        window.history.replaceState({}, '', url.toString());
      }

      navLinks.forEach((el) => {
        el.addEventListener('click', (e) => {
          e.preventDefault();
          mostrarTab(el.dataset.tkTab);
        });
      });

      if (btnAbrirLogin) {
        btnAbrirLogin.addEventListener('click', (e) => {
          e.preventDefault();
          mostrarTab('login');
        });
      }
      if (btnVolverTicket) {
        btnVolverTicket.addEventListener('click', (e) => {
          e.preventDefault();
          mostrarTab('ticket');
        });
      }
    })();
  </script>
  <script type="module" src="https://cdn.jsdelivr.net/npm/bootstrap@6.0.0-alpha.2/dist/js/bootstrap.bundle.min.js" integrity="sha384-+PW0IDVGGwmpaBQvcXY+W0BcpHpITFB3dSfSoGvDdHtLbrLpSbpGcvtQRM/BJpz+" crossorigin="anonymous"></script>
</body>
</html>
