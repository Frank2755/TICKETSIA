<?php
/**
 * Helpers de renderizado compartido (Topbar y Sidebar estilo FreeScout) para index.php y ticket.php.
 */

function render_topbar(array $usuario, string $busqueda = ''): void
{
    $iniciales = strtoupper(mb_substr($usuario['nombre'], 0, 1) . mb_substr($usuario['apellido'], 0, 1));
    $esGoogle = ($usuario['auth_provider'] ?? 'local') === 'google';
    ?>
    <header class="topbar">
      <div class="brand">
        <button type="button" class="btn-icon-mobile" id="btn-toggle-sidebar" aria-label="Abrir menú">
          <i class="bi bi-list"></i>
        </button>
        <a href="index.php" class="brand-link">
          <span class="brand-mark">S</span>
          <span class="brand-name">Soporte</span>
        </a>
      </div>

      <form class="search" role="search" method="get" action="index.php">
        <i class="bi bi-search search-ico" aria-hidden="true"></i>
        <input type="search" name="q" value="<?php echo e($busqueda); ?>" placeholder="Buscar por #ID, asunto, correo o solicitante…" aria-label="Buscar tickets">
      </form>

      <div class="topbar-actions">
        <a href="formulario.php" class="btn btn-ghost btn-sm-top" title="Ver portal público de invitados">
          <i class="bi bi-box-arrow-up-right"></i> <span class="hide-sm">Portal invitados</span>
        </a>

        <div class="user-pill">
          <?php if (!empty($usuario['avatar_url'])): ?>
            <img src="<?php echo e($usuario['avatar_url']); ?>" alt="" class="user-avatar-img">
          <?php else: ?>
            <span class="user-avatar"><?php echo e($iniciales ?: 'A'); ?></span>
          <?php endif; ?>
          <div class="user-meta hide-sm">
            <strong><?php echo e(trim($usuario['nombre'] . ' ' . $usuario['apellido'])); ?></strong>
            <span>
              <?php echo e(ucfirst($usuario['rol'])); ?>
              <?php if ($esGoogle): ?> · <i class="bi bi-google" title="Sesión Google"></i><?php endif; ?>
            </span>
          </div>
          <a href="php/logout.php" class="btn-logout" title="Cerrar sesión">
            <i class="bi bi-box-arrow-right"></i>
          </a>
        </div>
      </div>
    </header>
    <?php
}

function render_sidebar(array $conteos, string $carpetaActiva = 'abiertos', string $catActiva = ''): void
{
    $carpetas = [
        'sin_asignar' => ['label' => 'Sin asignar',       'icon' => 'bi-inbox',          'count' => $conteos['sin_asignar']],
        'mis_tickets' => ['label' => 'Mis tickets',       'icon' => 'bi-person-check',   'count' => $conteos['mis_tickets']],
        'abiertos'    => ['label' => 'Todos los abiertos','icon' => 'bi-folder2-open',   'count' => $conteos['abiertos']],
        'destacados'  => ['label' => 'Destacados',        'icon' => 'bi-star',           'count' => $conteos['destacados']],
        'resueltos'   => ['label' => 'Resueltos',         'icon' => 'bi-check2-circle',  'count' => $conteos['resueltos']],
        'cerrados'    => ['label' => 'Cerrados',          'icon' => 'bi-archive',        'count' => $conteos['cerrados']],
        'spam'        => ['label' => 'Spam',              'icon' => 'bi-shield-x',       'count' => $conteos['spam']],
        'todos'       => ['label' => 'Todos los tickets', 'icon' => 'bi-collection',     'count' => $conteos['todos']],
    ];

    $categorias = [
        'incidente' => ['label' => 'Incidente', 'dot' => 'dot-red',   'count' => $conteos['cat_incidente']],
        'consulta'  => ['label' => 'Consulta',  'dot' => 'dot-blue',  'count' => $conteos['cat_consulta']],
        'solicitud' => ['label' => 'Solicitud', 'dot' => 'dot-green', 'count' => $conteos['cat_solicitud']],
    ];
    ?>
    <aside class="sidebar" id="app-sidebar">
      <div class="side-head-mobile">
        <strong>Carpetas</strong>
        <button type="button" class="btn-icon-mobile" id="btn-close-sidebar" aria-label="Cerrar menú">
          <i class="bi bi-x-lg"></i>
        </button>
      </div>

      <a href="index.php#dashboard" class="side-dash-link">
        <i class="bi bi-speedometer2"></i>
        <span>Dashboard</span>
      </a>

      <nav aria-label="Carpetas">
        <ul class="folders">
          <?php foreach ($carpetas as $slug => $info): ?>
            <?php $isActive = ($catActiva === '' && $carpetaActiva === $slug); ?>
            <li class="<?php echo $isActive ? 'active' : ''; ?>">
              <a href="index.php?carpeta=<?php echo e($slug); ?>">
                <span class="folder-name"><i class="bi <?php echo e($info['icon']); ?>"></i> <?php echo e($info['label']); ?></span>
                <span class="count" <?php echo $slug === 'destacados' ? 'id="sidebar-count-destacados"' : ''; ?>><?php echo (int)$info['count']; ?></span>
              </a>
            </li>
          <?php endforeach; ?>
        </ul>
      </nav>

      <div class="side-title">Categorías</div>
      <ul class="tags">
        <?php foreach ($categorias as $slug => $cat): ?>
          <li class="<?php echo ($catActiva === $slug) ? 'active' : ''; ?>">
            <a href="index.php?carpeta=todos&amp;categoria=<?php echo e($slug); ?>">
              <span class="folder-name"><span class="dot <?php echo e($cat['dot']); ?>"></span><?php echo e($cat['label']); ?></span>
              <span class="count"><?php echo (int)$cat['count']; ?></span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </aside>
    <?php
}
