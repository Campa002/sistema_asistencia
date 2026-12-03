<?php
require_role('preceptor');
require_once __DIR__ . '/../../controllers/PreceptorController.php';

$nombre = $_SESSION['nombre'] ?? 'Usuario';
$apellido = $_SESSION['apellido'] ?? '';
$nombre_completo = trim($nombre . ' ' . $apellido);

$preceptorId = (int) $_SESSION['usuario_id'];
$portal = PreceptorController::portalData($preceptorId);
$usuario = $portal['usuario'];
$turno = $portal['turnoResumen'];
?>
<link rel="stylesheet" href="../public/assets/css/preceptor.css?v=5">
<link rel="shortcut icon" href="../../public/assets/img/logo.webp" type="image/x-icon">
<div id="preceptor-portal-root">

<!-- Notificaciones propias (reemplaza alert()/confirm() del navegador) -->
<div id="toast-container" class="toast-container" aria-live="polite"></div>


<?php
// Menú lateral y encabezado comunes (los mismos del Administrador). Los
// botones conservan los id nav-* y la clase nav-item que usa preceptor.js.
$totalNoLeidos = array_sum(array_column($portal['msgs'], 'unread'));
$pendJust = count(array_filter($portal['justificaciones'], fn($j) => $j['estado'] === 'pendiente'));
$opcionMenu = fn(string $id, string $icono, string $texto, ?array $contador = null) => [
    'icono' => $icono, 'texto' => $texto, 'clase' => 'nav-item', 'activo' => $id === 'dashboard', 'contador' => $contador,
    'atributos' => ['id' => 'nav-' . $id, 'onclick' => "showView('$id')"],
];
$menu_lateral = [
    $opcionMenu('dashboard', 'panel', 'Panel'),
    $opcionMenu('asistencia', 'asistencia', 'Asistencia'),
    $opcionMenu('historial', 'historial', 'Historial'),
    $opcionMenu('alumnos', 'usuarios', 'Alumnos'),
    $opcionMenu('justificaciones', 'justificaciones', 'Justificaciones', ['id' => 'nav-just-count', 'valor' => $pendJust]),
    $opcionMenu('retiros', 'retiros', 'Retiros'),
    $opcionMenu('mensajes', 'mensajes', 'Mensajes', ['id' => 'nav-msgs-count', 'valor' => $totalNoLeidos]),
    $opcionMenu('notificaciones', 'notificaciones', 'Notificaciones', ['id' => 'nav-notif-count', 'valor' => $portal['notifNoLeidas']]),
    $opcionMenu('perfil', 'perfil', 'Mi Perfil'),
];
$encabezado_rol = 'Preceptor' . ($turno === '' ? '' : ' — ' . ($turno === 'Múltiples turnos' ? 'Varios turnos' : 'Turno ' . ucfirst($turno)));
$encabezado_acciones = '<button type="button" class="header-icon-btn" title="Notificaciones" aria-label="Notificaciones" onclick="showView(\'notificaciones\')">'
    . icono('notificaciones', 22)
    . '<span class="header-contador" id="notif-badge-count"' . ($portal['notifNoLeidas'] > 0 ? '' : ' style="display:none"') . '>' . (int) $portal['notifNoLeidas'] . '</span></button>';
$encabezado_perfil = ['onclick' => "showView('perfil')"];
?>
<div class="dashboard-wrapper">
<?php require __DIR__ . '/../layouts/sidebar.php'; ?>
<main class="main-content">
<?php require __DIR__ . '/../layouts/header.php'; ?>
<div class="dashboard-body">


    <!-- ══════════ DASHBOARD ══════════ -->
    <section class="view active" id="view-dashboard">
      <div class="page-header">
        <div class="page-title">
          <h1>Buen día, <?= e($nombre) ?></h1>
          <p>Resumen de actividad para hoy, <?= e($portal['fechaHoyLarga']) ?>.</p>
        </div>
      </div>
      <div class="grid-2" style="margin-bottom:16px">
        <div class="stat-card">
          <div class="stat-label">Asistencia hoy</div>
          <div class="stat-value"><?= $portal['asistenciaHoyPct'] !== null ? e($portal['asistenciaHoyPct']) . '%' : '—' ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Cursos a cargo</div>
          <div class="stat-value" style="color:var(--gray-800)"><?= e(count($portal['cursos'])) ?></div>
        </div>
      </div>


      <?php if (!empty($portal['bloquesSinToma'])): ?>
      <div class="tarjeta-comun" style="margin-bottom:16px">
        <div class="tarjeta-comun-header tarjeta-comun-titulo">Turnos sin toma de asistencia <span class="turn-label">últimos 30 días</span></div>
        <div style="font-size:12px;color:var(--gray-500);margin-bottom:8px">Había clases según el horario pero no se tomó asistencia: esos bloques figuran como "Sin toma" (no como presentes).</div>
        <?php foreach ($portal['bloquesSinToma'] as $b): ?>
          <div style="font-size:13px;padding:4px 0;border-bottom:1px solid var(--gray-100)">
            <span class="status-badge inactive">Sin toma</span>
            <?= e($b['anio'] . '° ' . $b['division'] . '°') ?> — <?= e(date('d/m/Y', strtotime($b['fecha']))) ?> — turno <?= e($b['turno']) ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="tarjeta-comun">
        <div class="tarjeta-comun-header tarjeta-comun-titulo">
          Cursos a Cargo
          <span class="turn-label"><?= e($turno ?: '—') ?></span>
        </div>
        <table class="course-table data-table">
          <thead>
            <tr>
              <th>CURSO</th>
              <th>MATERIAS DE HOY</th>
              <th>ACCIÓN</th>
            </tr>
          </thead>
          <tbody>
            <?php if (empty($portal['cursos'])): ?>
              <tr><td colspan="3" style="text-align:center;color:var(--gray-400)">No tenés cursos asignados actualmente.</td></tr>
            <?php else: foreach ($portal['cursos'] as $c): ?>
              <tr>
                <td><?= e($c['name']) ?> — <?= e($c['spec']) ?></td>
                <td>
                  <?php if (empty($c['modulosHoy'])): ?>
                    <span class="status-badge inactive">Sin clases hoy</span>
                  <?php else: foreach ($c['modulosHoy'] as $m): ?>
                    <div style="margin-bottom:4px">
                      <?php if ($m['status'] === 'completa'): ?>
                        <span class="status-badge active">Completa</span>
                      <?php elseif ($m['status'] === 'no_habilitado'): ?>
                        <span class="status-badge inactive">Aún no habilitada</span>
                      <?php else: ?>
                        <span class="status-badge pending">Pendiente</span>
                      <?php endif; ?>
                      <?= e($m['materiaNombre']) ?> (<?= e($m['horario']) ?>)
                    </div>
                  <?php endforeach; endif; ?>
                </td>
                <td>
                  <?php
                    $hayModuloParaTomar = !empty(array_filter($c['modulosHoy'], fn($m) => $m['status'] === 'pendiente'));
                  ?>
                  <?php if ($hayModuloParaTomar): ?>
                    <span class="card-action-btn" onclick="openTomarAsistencia(<?= (int) $c['id'] ?>)">Tomar</span>
                  <?php elseif ($c['totalModulosHoy'] > 0): ?>
                    <span class="card-action-btn" onclick="irAHistorialDeCurso('<?= e(addslashes($c['name'])) ?>')">Ver / Editar</span>
                  <?php else: ?>
                    <span style="color:var(--gray-400);font-size:12px">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>

      <div class="tarjeta-comun" style="margin-top:16px">
        <div class="tarjeta-comun-header tarjeta-comun-titulo">
          <span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:6px"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/></svg>
            Avisos de los directivos
          </span>
        </div>
        <?php if (empty($portal['avisos'])): ?>
          <div style="padding:12px 0;color:var(--gray-400);font-size:13px">Sin avisos por el momento.</div>
        <?php else: foreach ($portal['avisos'] as $aviso): ?>
          <div class="aviso <?= $aviso['prioridad'] === 'urgente' || $aviso['prioridad'] === 'alta' ? 'aviso-red' : 'aviso-gray' ?>">
            <div class="aviso-title" style="<?= $aviso['prioridad'] === 'normal' ? 'color:var(--gray-700)' : '' ?>"><?= e($aviso['titulo']) ?></div>
            <div class="aviso-body"><?= e($aviso['contenido']) ?></div>
            <div class="aviso-tag">PRIORIDAD <?= e(mb_strtoupper($aviso['prioridad'])) ?></div>
          </div>
        <?php endforeach; endif; ?>
      </div>
    </section>

    <!-- ══════════ ASISTENCIA – selección ══════════ -->
    <section class="view" id="view-asistencia">
      <div class="page-header">
        <div class="page-title">
          <h1>Selección de Cursos</h1>
          <p>Gestión de asistencia diaria por división.</p>
        </div>
      </div>

      <div class="search-row">
        <input class="filter-input" type="text" placeholder="🔍  Buscar por año o división..." oninput="filterCourses(this.value)">
        <button class="btn btn-primary-sm">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="6" x2="20" y2="6"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="10" y1="18" x2="14" y2="18"/></svg>
          Filtrar
        </button>
      </div>

      <div class="courses-grid" id="courses-grid">
        <!-- Tarjetas generadas por JS -->
      </div>
    </section>

    <!-- ══════════ TOMAR ASISTENCIA ══════════ -->
    <section class="view" id="view-tomar">
      <div style="display:flex;align-items:center;gap:12px;margin-bottom:20px">
        <button class="btn btn-outline btn-sm" onclick="showView('asistencia')">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
          Volver
        </button>
        <div>
          <div class="page-title">
            <h1 id="tomar-title">Registro de Asistencia</h1>
            <p id="tomar-course">5to 2da – Electrónica</p>
          </div>
        </div>
      </div>

      <div class="tarjeta-comun" style="margin-bottom:16px">
        <div class="attend-selectors">
          <div>
            <div style="font-size:11px;color:var(--gray-400);font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px">MÓDULO / HORA</div>
            <select class="attend-select filter-input" id="tomar-modulo" onchange="onTomarModuloChange()"></select>
          </div>
          <div>
            <div style="font-size:11px;color:var(--gray-400);font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px">FECHA</div>
            <input type="date" class="attend-select filter-input" id="tomar-fecha" value="<?= e(date('Y-m-d')) ?>" onchange="onTomarFechaChange()">
          </div>
        </div>
      </div>

      <div class="stat-row">
        <div class="mini-stat stat-card">
          <div class="mini-stat-icon green">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><polyline points="20 6 9 17 4 12"/></svg>
          </div>
          <div><div class="stat-value" id="cnt-p">22</div><div class="stat-label">Presentes</div></div>
        </div>
        <div class="mini-stat stat-card">
          <div class="mini-stat-icon red">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><line x1="15" y1="9" x2="9" y2="15"/><line x1="9" y1="9" x2="15" y2="15"/></svg>
          </div>
          <div><div class="stat-value" id="cnt-a">3</div><div class="stat-label">Ausentes</div></div>
        </div>
        <div class="mini-stat stat-card">
          <div class="mini-stat-icon yellow">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
          </div>
          <div><div class="stat-value" id="cnt-t">2</div><div class="stat-label">Tardes</div></div>
        </div>
        <div class="mini-stat stat-card">
          <div class="mini-stat-icon blue">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
          </div>
          <div><div class="stat-value" id="cnt-ra">1</div><div class="stat-label">Retiros</div></div>
        </div>
      </div>

      <div class="tarjeta-comun">
        <table class="attend-table data-table" id="attend-table data-table">
          <thead>
            <tr>
              <th>ALUMNO</th>
              <th>REGISTRO DE ASISTENCIA</th>
            </tr>
          </thead>
          <tbody id="attend-tbody"></tbody>
        </table>
        <div class="attend-footer">
          <span class="attend-count" id="attend-count">Mostrando 28 de 28 alumnos matriculados</span>
          <button class="btn btn-primary-sm" id="btn-guardar-asistencia" onclick="guardarAsistencia()">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
            Guardar Asistencia
          </button>
        </div>
      </div>
    </section>

    <!-- ══════════ HISTORIAL ══════════ -->
    <section class="view" id="view-historial">
      <div class="page-header">
        <div class="page-title">
          <h1>Historial de Asistencias</h1>
          <p>Consulta de registros finalizados y modificados.</p>
        </div>
      </div>

      <div class="hist-stat-row">
        <div class="stat-card accent">
          <div class="stat-label white">Total finalizadas</div>
          <div class="stat-value" style="color:#fff"><?= e($portal['totalFinalizadas']) ?></div>
        </div>
        <div class="hist-stat-light stat-card">
          <div>
            <div class="stat-label gray">Modificadas</div>
            <div class="stat-value blue"><?= e($portal['totalModificadas']) ?></div>
          </div>
          <button style="background:none;border:none;cursor:pointer;color:var(--blue-accent)">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
          </button>
        </div>
      </div>

      <div style="display:flex;gap:10px;margin-bottom:16px">
        <input class="filter-input" type="text" placeholder="🔍  Buscar curso ..." id="hist-search" oninput="filterHistorial(this.value)">
      </div>

      <div class="filter-bar pestanas">
        <button class="filter-chip pestana active" onclick="filterChip(this)">Curso/División</button>
        <button class="filter-chip pestana" onclick="filterChip(this)">Horario</button>
        <button class="filter-chip pestana" onclick="filterChip(this)">Turno</button>
        <button class="filter-chip pestana" onclick="filterChip(this)">Fecha</button>
      </div>

      <div id="hist-list">
        <!-- JS generado -->
      </div>
    </section>

    <!-- ══════════ ALUMNOS ══════════ -->
    <section class="view" id="view-alumnos">
      <div class="page-header">
        <div class="page-title">
          <h1>Directorio de Alumnos</h1>
          <p>Alumnos de tus cursos.</p>
        </div>
      </div>

      <div style="background:var(--gray-100);border-radius:8px;padding:8px 14px;font-size:13px;color:var(--gray-600);display:inline-flex;align-items:center;gap:6px;margin-bottom:16px">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
        Ciclo Lectivo 2026
      </div>

      <div class="search-row">
        <input class="filter-input" type="text" placeholder="🔍  Buscar por nombre, apellido o DNI..." oninput="filterAlumnos(this.value)">
      </div>

      <div class="alumnos-filters pestanas" id="alumnos-filter-bar">
        <button class="chip-btn pestana active" onclick="filterByDivision('todos', this)">Todos</button>
        <?php foreach ($portal['cursos'] as $c): ?>
          <button class="chip-btn pestana" onclick="filterByDivision('<?= e($c['name']) ?>', this)"><?= e($c['name']) ?></button>
        <?php endforeach; ?>
      </div>

      <div class="tarjeta-comun" style="padding:0;overflow:hidden">
        <table class="alumnos-table data-table" id="alumnos-table data-table">
          <thead>
            <tr>
              <th>ALUMNO</th>
              <th>DNI</th>
              <th>CURSO</th>
              <th>ESTADO</th>
            </tr>
          </thead>
          <tbody id="alumnos-tbody"></tbody>
        </table>
        <div style="padding:12px 16px;display:flex;justify-content:space-between;align-items:center;border-top:1px solid var(--gray-100)">
          <span class="page-info" id="alumnos-count">Mostrando <?= e(min(10, count($portal['alumnos']))) ?> de <?= e(count($portal['alumnos'])) ?> alumnos</span>
          <div class="pagination">
            <button class="btn-icon" onclick="alumnosPage(-1)">&#8592;</button>
            <button class="btn-icon" onclick="alumnosPage(1)">&#8594;</button>
          </div>
        </div>
      </div>
    </section>

    <!-- ══════════ JUSTIFICACIONES ══════════ -->
    <section class="view" id="view-justificaciones">
      <div class="page-header">
        <div class="page-title">
          <h1>Justificaciones</h1>
          <p>Ausencias justificadas por padres/tutores de tus cursos.</p>
        </div>
      </div>
      <div id="justificaciones-list"></div>
    </section>

    <!-- ══════════ RETIROS ══════════ -->
    <section class="view" id="view-retiros">
      <div class="page-header">
        <div class="page-title">
          <h1>Retiros Anticipados</h1>
          <p>Asistencias de hoy — marcá el retiro anticipado de un alumno cuando corresponda.</p>
        </div>
      </div>
      <div id="retiros-list"></div>
    </section>

    <!-- ══════════ NOTIFICACIONES ══════════ -->
    <section class="view" id="view-notificaciones">
      <div class="page-header">
        <div class="page-title">
          <h1>Notificaciones</h1>
          <p>Alertas de inasistencias de tus cursos y avisos institucionales.</p>
        </div>
      </div>
      <div id="notificaciones-list"></div>
    </section>

    <!-- ══════════ MENSAJES ══════════ -->
    <section class="view" id="view-mensajes">
      <div class="page-header">
        <div class="page-title">
          <h1>Mensajes</h1>
          <p>Gestión institucional de comunicaciones con familias.</p>
        </div>
      </div>

      <div class="msg-layout">
        <div class="msg-sidebar">
          <div class="msg-sidebar-header">
            <div class="msg-sidebar-title">Bandeja de Entrada</div>
            <div style="display:flex;gap:8px">
              <input class="filter-input" style="padding:7px 12px;font-size:12px" placeholder="🔍  Buscar tutor o alumno...">
              <button class="btn btn-primary-sm btn-sm">
                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="4" y1="6" x2="20" y2="6"/><line x1="8" y1="12" x2="16" y2="12"/><line x1="10" y1="18" x2="14" y2="18"/></svg>
                Filtrar
              </button>
            </div>
          </div>
          <div id="msg-list"></div>
        </div>
        <div class="msg-panel" id="msg-panel">
          <div class="msg-no-selection" id="msg-no-sel">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            Seleccioná una conversación
          </div>
          <div id="msg-chat" style="display:none;flex:1;flex-direction:column">
            <div class="msg-panel-header">
              <div>
                <div class="msg-panel-from" id="chat-from"></div>
                <div class="msg-panel-sub" id="chat-sub"></div>
              </div>
              <button type="button" class="btn btn-outline btn-sm msg-volver" onclick="cerrarChatMovil()" aria-label="Volver a la bandeja">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg> Volver
              </button>
            </div>
            <div class="msg-panel-body" id="chat-body"></div>
            <div class="msg-input-row">
              <textarea class="msg-input" rows="2" placeholder="Escribí un mensaje..." id="chat-input"></textarea>
              <button class="btn btn-primary-sm" onclick="sendMsg()">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              </button>
            </div>
          </div>
        </div>
      </div>
      <button class="fab" onclick="newMsg()" title="Nuevo mensaje">+</button>
    </section>

    <!-- ══════════ PERFIL ══════════ -->
    <section class="view" id="view-perfil">
      <div class="tarjeta-comun">
        <div class="profile-top">
          <div class="profile-avatar">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
            <div class="profile-edit-btn">
              <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2.5"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            </div>
          </div>
          <div>
            <div class="profile-name"><?php echo e($nombre_completo); ?></div>
            <div style="font-size:13px;color:var(--gray-500);margin-bottom:8px">DNI: <?= e($usuario['dni'] ?? '—') ?></div>
            <div class="profile-tags">
              <span class="status-badge inactive">Preceptor</span>
              <?php if ($turno): ?><span class="status-badge inactive"><?= e($turno) ?></span><?php endif; ?>
            </div>
          </div>
        </div>
        <div class="profile-actions">
          <form method="POST" action="index.php" style="display:inline;">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="btn btn-danger">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              Cerrar Sesión
            </button>
          </form>
          <button class="btn btn-danger" onclick="abrirModalAusencia()">Indicar ausencia</button>
        </div>
        <hr class="div">
        <div class="profile-data-row">
          <div class="profile-data-label">Correo Institucional</div>
          <div class="profile-data-val"><?= e($usuario['email'] ?? '—') ?></div>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Fecha de Registro</div>
          <div class="profile-data-val"><?= e($usuario['created_at'] ? date('d/m/Y', strtotime($usuario['created_at'])) : '—') ?></div>
        </div>
        <div class="profile-data-row" style="border-bottom:none">
          <div class="profile-data-label">Estado Administrativo</div>
          <div class="profile-data-val" style="display:flex;align-items:center;gap:6px">
            <span style="width:8px;height:8px;border-radius:50%;background:var(--green);display:inline-block"></span>
            <?= $usuario['estado'] === 'activo' ? 'Cuenta activa' : e(ucfirst($usuario['estado'])) ?>
          </div>
        </div>
        <hr class="div">
        <button class="btn btn-outline" style="width:100%;justify-content:center">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="3"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/><path d="M4.93 4.93a10 10 0 0 0 0 14.14"/></svg>
          Configuración de Cuenta
        </button>
      </div>

      <div class="tarjeta-comun" style="margin-top:16px">
        <div class="tarjeta-comun-header tarjeta-comun-titulo">
          <span>
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="vertical-align:middle;margin-right:6px"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/></svg>
            Cursos Asignados
          </span>
          <a href="#" class="card-action-btn" onclick="showView('asistencia');return false">Ver todos los cursos →</a>
        </div>
        <?php if (empty($portal['cursos'])): ?>
          <div style="padding:8px 0;color:var(--gray-400);font-size:13px">Sin cursos asignados.</div>
        <?php else: foreach ($portal['cursos'] as $c): ?>
          <div class="course-list-item"><span class="course-list-name"><?= e($c['name']) ?> – <?= e($c['spec']) ?></span><span class="status-badge info">Activo</span></div>
        <?php endforeach; endif; ?>
      </div>
    </section>

</div>
</main>
</div>

<!-- ══════════ MODAL: Ver Detalle / Editar Asistencia (Historial) ══════════ -->
<div class="modal" id="modal-detalle-overlay" style="display:none" onclick="if(event.target===this) cerrarModalDetalle()">
  <div class="modal-content">
    <div class="modal-header">
      <div>
        <div class="modal-titulo" id="detalle-curso">—</div>
        <div class="modal-sub" id="detalle-sub">—</div>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="cerrarModalDetalle()">Cerrar</button>
    </div>
    <div class="modal-body">
      <div id="detalle-solo-lectura-aviso" class="modal-aviso" style="display:none">
        El mes de este registro está cerrado (o Administración ya lo corrigió). Se muestra solo para consulta.
      </div>
      <table class="attend-table data-table">
        <thead>
          <tr><th>ALUMNO</th><th>REGISTRO DE ASISTENCIA</th></tr>
        </thead>
        <tbody id="detalle-tbody"></tbody>
      </table>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="cerrarModalDetalle()">Cerrar</button>
      <button type="button" class="btn btn-primary-sm" id="btn-guardar-edicion" onclick="guardarEdicionAsistencia()" style="display:none">Guardar Cambios</button>
    </div>
  </div>
</div>

<!-- ══════════ MODAL: Retiro anticipado ══════════ -->
<div class="modal" id="modal-retiro-overlay" style="display:none" onclick="if(event.target===this) cerrarModalRetiro()">
  <div class="modal-content modal-medium">
    <div class="modal-header">
      <div>
        <div class="modal-titulo">Retiro anticipado</div>
        <div class="modal-sub" id="retiro-sub">—</div>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="cerrarModalRetiro()">Cerrar</button>
    </div>
    <div class="modal-body">
      <div class="retiro-campos">
        <label class="retiro-label" for="retiro-hora">HORA DEL RETIRO</label>
        <input type="time" class="attend-select filter-input" id="retiro-hora">

        <label class="retiro-label" for="retiro-motivo">MOTIVO</label>
        <textarea class="msg-input" id="retiro-motivo" rows="2" maxlength="500" placeholder="Ej: turno médico"></textarea>

        <div class="retiro-label">EDAD DEL ALUMNO</div>
        <div class="retiro-radios">
          <label><input type="radio" name="retiro-mayor" value="0" onchange="actualizarCamposAdulto()"> Menor de edad</label>
          <label><input type="radio" name="retiro-mayor" value="1" onchange="actualizarCamposAdulto()"> Mayor de edad</label>
        </div>
        <div class="retiro-ayuda" id="retiro-sugerencia"></div>

        <div id="retiro-adulto">
          <div class="retiro-label">ADULTO AUTORIZADO QUE LO RETIRA</div>
          <div class="retiro-fila">
            <input type="text" class="attend-select filter-input" id="retiro-adulto-nombre" maxlength="100" placeholder="Nombre">
            <input type="text" class="attend-select filter-input" id="retiro-adulto-apellido" maxlength="100" placeholder="Apellido">
          </div>
          <input type="text" class="attend-select filter-input" id="retiro-adulto-dni" inputmode="numeric" maxlength="10" placeholder="DNI (sin puntos)">
        </div>

        <label class="retiro-label" for="retiro-observaciones">OBSERVACIONES (OPCIONAL)</label>
        <textarea class="msg-input" id="retiro-observaciones" rows="2" maxlength="500"></textarea>
      </div>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="cerrarModalRetiro()">Cancelar</button>
      <button type="button" class="btn btn-primary-sm" id="btn-confirmar-retiro" onclick="confirmarRetiro()">Registrar retiro</button>
    </div>
  </div>
</div>

<!-- ══════════ MODAL: Nuevo Mensaje ══════════ -->
<div class="modal" id="modal-nuevo-msg-overlay" style="display:none" onclick="if(event.target===this) cerrarModalNuevoMensaje()">
  <div class="modal-content modal-medium">
    <div class="modal-header">
      <div class="modal-titulo">Nuevo Mensaje</div>
      <button type="button" class="btn btn-outline btn-sm" onclick="cerrarModalNuevoMensaje()">Cerrar</button>
    </div>
    <div class="modal-body">
      <div style="font-size:11px;color:var(--gray-400);font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px">DESTINATARIO</div>
      <select class="attend-select filter-input" id="nuevo-msg-destinatario" style="width:100%;margin-bottom:14px"></select>
      <div style="font-size:11px;color:var(--gray-400);font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px">MENSAJE</div>
      <textarea class="msg-input" style="width:100%" rows="4" id="nuevo-msg-texto" placeholder="Escribí tu mensaje..."></textarea>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="cerrarModalNuevoMensaje()">Cancelar</button>
      <button type="button" class="btn btn-primary-sm" id="btn-enviar-nuevo-msg" onclick="enviarNuevoMensaje()">Enviar</button>
    </div>
  </div>
</div>

<!-- ══════════ MODAL: Indicar Ausencia ══════════ -->
<div class="modal" id="modal-ausencia-overlay" style="display:none" onclick="if(event.target===this) cerrarModalAusencia()">
  <div class="modal-content modal-medium">
    <div class="modal-header">
      <div>
        <div class="modal-titulo">Indicar Ausencia</div>
        <div class="modal-sub">Genera pedidos de reemplazo para el Directivo en los cursos/materias sin cubrir ese día.</div>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="cerrarModalAusencia()">Cerrar</button>
    </div>
    <div class="modal-body">
      <div style="font-size:11px;color:var(--gray-400);font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px">FECHA DE LA AUSENCIA</div>
      <input type="date" class="attend-select filter-input" id="ausencia-fecha" style="width:100%;margin-bottom:14px">
      <div style="font-size:11px;color:var(--gray-400);font-weight:600;text-transform:uppercase;letter-spacing:.4px;margin-bottom:6px">MOTIVO (OPCIONAL)</div>
      <textarea class="msg-input" style="width:100%" rows="3" id="ausencia-motivo" placeholder="Ej: motivos de salud..."></textarea>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="cerrarModalAusencia()">Cancelar</button>
      <button type="button" class="btn btn-danger" id="btn-confirmar-ausencia" onclick="confirmarAusencia()">Confirmar ausencia</button>
    </div>
  </div>
</div>

<!-- Modal: rechazar justificación -->
<div class="modal" id="modal-rechazo-just-overlay" style="display:none" onclick="if(event.target===this) cerrarModalRechazoJustificacion()">
  <div class="modal-content modal-medium">
    <div class="modal-header">
      <div>
        <div class="modal-titulo">Rechazar justificación</div>
        <div class="modal-sub">Explicá brevemente por qué se rechaza.</div>
      </div>
      <button type="button" class="btn btn-outline btn-sm" onclick="cerrarModalRechazoJustificacion()">Cerrar</button>
    </div>
    <div class="modal-body">
      <textarea class="msg-input" style="width:100%" rows="3" id="rechazo-just-comentario" placeholder="Ej: falta certificado médico..."></textarea>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn btn-outline" onclick="cerrarModalRechazoJustificacion()">Cancelar</button>
      <button type="button" class="btn btn-danger" id="btn-confirmar-rechazo-just" onclick="confirmarRechazoJustificacion()">Rechazar</button>
    </div>
  </div>
</div>

<script>
  // Datos reales inyectados por el servidor (reemplazan los mocks
  // hardcodeados que tenía preceptor.js). Ver PreceptorController::portalData().
  window.SERVER_DATA = <?php
    $bloques = [
      'mañana' => [Asistencia::getBloqueHorarioInfo('mañana', 'primera_hora'), Asistencia::getBloqueHorarioInfo('mañana', 'segunda_hora')],
      'tarde' => [Asistencia::getBloqueHorarioInfo('tarde', 'primera_hora'), Asistencia::getBloqueHorarioInfo('tarde', 'segunda_hora')],
      'vespertino' => [Asistencia::getBloqueHorarioInfo('vespertino', 'primera_hora'), Asistencia::getBloqueHorarioInfo('vespertino', 'segunda_hora')],
    ];
    // Horario real por curso (asignaciones_materias), recortado a lo que
    // necesita el selector de "Tomar Asistencia": qué materia corresponde a
    // cada día/horario — nunca se inventa ni se deja elegir un materia_id
    // que no esté realmente agendado (el backend vuelve a validar esto).
    $horariosPorCurso = [];
    foreach ($portal['horariosPorCurso'] as $cid => $asignaciones) {
      $horariosPorCurso[$cid] = array_map(fn($a) => [
        'materiaId' => (int) $a['materia_id'],
        'materiaNombre' => $a['materia_nombre'],
        'diaSemana' => (int) $a['dia_semana'],
        'horaInicio' => substr($a['hora_inicio'], 0, 5),
        'horaFin' => substr($a['hora_fin'], 0, 5),
      ], $asignaciones);
    }

    $justificacionesJs = array_map(fn($j) => [
      'id' => (int) $j['id'],
      'alumno' => $j['alumno_apellido'] . ', ' . $j['alumno_nombre'],
      'curso' => $j['anio'] . '° ' . $j['division'] . '°',
      'materia' => $j['materia_nombre'],
      'fecha' => $j['fecha'],
      'tipo' => $j['tipo'],
      'motivo' => $j['motivo'],
      'estado' => $j['estado'],
      'enviadoPor' => $j['enviado_por_nombre'] . ' ' . $j['enviado_por_apellido'] . ' (' . ucfirst(str_replace('_', ' ', $j['enviado_por_rol'])) . ')',
      'creado' => $j['created_at'],
      'comentarioRevisor' => $j['comentario_revisor'],
    ], $portal['justificaciones']);

    $retirosJs = array_map(fn($r) => [
      'detalleId' => (int) $r['detalle_id'],
      'alumno' => $r['apellido'] . ', ' . $r['nombre'],
      'curso' => $r['anio'] . '° ' . $r['division'] . '°',
      'materia' => $r['materia_nombre'],
      'horario' => substr($r['hora_inicio'], 0, 5) . ' - ' . substr($r['hora_fin'], 0, 5),
      'estado' => $r['estado'],
      'horaRetiro' => $r['hora_retiro'] ? substr($r['hora_retiro'], 0, 5) : null,
      'horaInicio' => substr($r['hora_inicio'], 0, 5),
      'editable' => (bool) $r['editable'],
      'mayorSugerido' => $r['mayor_sugerido'],
      'retiroResumen' => $r['retiro'] ? RetiroAnticipado::resumen($r['retiro']) : null,
    ], $portal['retirosHoy']);

    echo json_encode([
      'cursos' => $portal['cursos'],
      'alumnos' => $portal['alumnos'],
      'historial' => $portal['historial'],
      'msgs' => $portal['msgs'],
      'bloques' => $bloques,
      'horariosPorCurso' => $horariosPorCurso,
      'contactos' => $portal['contactos'],
      'justificaciones' => $justificacionesJs,
      'retiros' => $retirosJs,
      'notificaciones' => array_map(fn($n) => [
        'id' => (int) $n['id'],
        'titulo' => $n['titulo'],
        'contenido' => $n['contenido'],
        'tipo' => $n['tipo'],
        'prioridad' => $n['prioridad'],
        'fecha' => format_date_short_argentina($n['created_at']),
        'leida' => (bool) $n['leida'],
      ], $portal['notificaciones']),
      'csrfToken' => csrf_token(),
      'regla15' => ConfiguracionSistema::getValor('regla_15_minutos', '1') === '1',
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
  ?>;
</script>
<script src="../public/assets/js/polling.js?v=2"></script>
<script src="../public/assets/js/preceptor.js?v=12"></script>

</div>