<?php
require_role('padre_tutor');
require_once __DIR__ . '/../../controllers/PadreTutorController.php';
require_once __DIR__ . '/../../models/ArchivoJustificacion.php';

$nombre = $_SESSION['nombre'] ?? 'Usuario';
$apellido = $_SESSION['apellido'] ?? '';
$nombre_completo = trim($nombre . ' ' . $apellido);

$padreTutorId = (int) $_SESSION['usuario_id'];
$alumnoIdSeleccionado = isset($_GET['alumno_id']) ? (int) $_GET['alumno_id'] : null;
$portal = PadreTutorController::portalData($padreTutorId, $alumnoIdSeleccionado);
$usuario = $portal['usuario'];
$sinAlumno = (bool) $portal['sinAlumnoVinculado'];
$ptNoLeidas = (int) $portal['notifNoLeidas'];
$noLeidosPT = count(array_filter($portal['msgs'], fn($m) => $m['unread']));

// Menú lateral y encabezado comunes (los del Administrador).
$opcionMenu = static function (string $vista, string $icono, string $texto, ?array $contador = null): array {
    return [
        'icono' => $icono,
        'texto' => $texto,
        'clase' => 'nav-item',
        'activo' => $vista === 'resumen',
        'atributos' => ['id' => 'nav-' . $vista, 'onclick' => "showView('" . $vista . "')"],
        'contador' => $contador,
    ];
};
$menu_lateral = [$opcionMenu('resumen', 'panel', 'Resumen')];
if (!$sinAlumno) {
    $menu_lateral[] = $opcionMenu('registro', 'calendario', 'Registro');
}
$menu_lateral[] = $opcionMenu('mensajes', 'mensajes', 'Mensajes', ['id' => 'nav-msgs-count', 'valor' => $noLeidosPT]);
if (!$sinAlumno) {
    $menu_lateral[] = $opcionMenu('justificaciones', 'justificaciones', 'Justificaciones');
}
$menu_lateral[] = $opcionMenu('notificaciones', 'notificaciones', 'Notificaciones', ['id' => 'nav-notif-count', 'valor' => $ptNoLeidas]);
$menu_lateral[] = $opcionMenu('perfil', 'perfil', 'Mi Perfil');

$encabezado_rol = $sinAlumno
    ? 'Sin alumno vinculado'
    : 'Tutor/a de ' . trim($portal['alumno']['nombre'] . ' ' . $portal['alumno']['apellido']);
$encabezado_acciones = '<button type="button" class="header-icon-btn" onclick="showView(\'notificaciones\')" title="Notificaciones" aria-label="Notificaciones">'
    . icono('notificaciones', 22)
    . '<span class="header-contador" id="pt-notif-badge"' . ($ptNoLeidas > 0 ? '' : ' style="display:none"') . '>' . $ptNoLeidas . '</span>'
    . '</button>';
$encabezado_perfil = ['onclick' => "showView('perfil')"];
?>
<link rel="stylesheet" href="../public/assets/css/padretutor.css?v=13">
<div id="toast-container" class="toast-container"></div>
<div id="pt-portal-root">
<div class="dashboard-wrapper">
  <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

  <main class="main-content">
    <?php require __DIR__ . '/../layouts/header.php'; ?>

    <div class="dashboard-body">

  <?php if ($sinAlumno): ?>
    <section class="view active" id="view-resumen">
      <div class="page-header">
        <div class="page-title">
          <h1>Hola, <?= e($nombre) ?></h1>
          <p>Todavía no hay ningún alumno vinculado a tu cuenta.</p>
        </div>
      </div>
      <div class="tarjeta-comun mb-24">
        <h3 class="tarjeta-comun-titulo mb-16">Sin alumnos vinculados</h3>
        <p class="texto-gris">Cuando la institución apruebe una vinculación entre tu cuenta y un alumno, vas a poder ver acá su asistencia, materias y horarios.</p>
      </div>
      <?php $avisosRecientes = array_map([Notificacion::class, 'paraPanel'], $portal['avisos']);
            require __DIR__ . '/../partials/avisos_recientes.php'; ?>
    </section>
  <?php else:
    $alumno = $portal['alumno'];
    $curso = $portal['curso'];
    $nombreAlumno = trim($alumno['nombre'] . ' ' . $alumno['apellido']);
    $cursoLabel = $curso ? ($curso['anio'] . '° Año – ' . $curso['especialidad_nombre']) : 'Sin curso asignado';
    $pct = $portal['porcentajeAsistencia'];
    $calificacionPct = $pct === null ? '' : ($pct >= 90 ? 'EXCELENTE' : ($pct >= 80 ? 'BUENA' : ($pct >= 70 ? 'REGULAR' : 'A MEJORAR')));
    $variosVinculados = count($portal['vinculados']) > 1;
  ?>
    <!-- ══════════ RESUMEN ══════════ -->
    <section class="view active" id="view-resumen">
      <?php
        $advertencia = $portal['advertenciaFaltas'];
        $advertenciaNombre = $alumno['nombre'];
        $advertenciaId = 'advertencia-faltas-hijo';
        if ($advertencia && $advertencia['nivel'] !== 'normal') require __DIR__ . '/../layouts/advertencia_faltas.php';
      ?>
      <div class="page-header">
        <div class="page-title">
          <h1>Buenos días, <?= e($nombre) ?></h1>
          <p>Resumen de asistencia de <?= e($alumno['nombre']) ?></p>
        </div>
      </div>

      <!-- Alumno (con varios vinculados, se puede cambiar) -->
      <div class="alumno-selector-wrap">
        <div class="tarjeta-comun alumno-selector<?= $variosVinculados ? ' alumno-selector--elegible' : '' ?>" <?= $variosVinculados ? 'onclick="toggleSelectorAlumno()"' : '' ?>>
          <div class="alumno-avatar">
            <?= icono('perfil', 24) ?>
            <div class="dot"></div>
          </div>
          <div class="alumno-info">
            <div class="alumno-name"><?= e($nombreAlumno) ?></div>
            <div class="alumno-course"><?= e($cursoLabel) ?></div>
          </div>
          <?php if ($variosVinculados): ?>
          <div class="alumno-chevron">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"/></svg>
          </div>
          <?php endif; ?>
        </div>
        <?php if ($variosVinculados): ?>
        <div id="selector-alumno-dropdown" class="selector-alumno-dropdown" style="display:none;">
          <?php foreach ($portal['vinculados'] as $v): ?>
            <a href="index.php?page=padre_tutor/padre-tutor&alumno_id=<?= (int) $v['alumno_id'] ?>"
               class="<?= (int) $v['alumno_id'] === (int) $alumno['id'] ? 'actual' : '' ?>">
              <?= e($v['apellido'] . ', ' . $v['nombre']) ?>
              <span> — <?= e(ucfirst($v['relacion'])) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- Indicadores -->
      <div class="stats-grid" id="indicadores-hijo">
        <div class="stat-card accent">
          <div class="stat-label">Asistencia</div>
          <div class="stat-value" data-dato="porcentaje"><?= $pct !== null ? e(formato_numero($pct, 1)) . '%' : '—' ?></div>
          <?php if ($calificacionPct): ?><div class="stat-desc"><?= e($calificacionPct) ?></div><?php endif; ?>
          <div class="asist-barra"><div class="asist-relleno" style="width:<?= e($pct ?? 0) ?>%"></div></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Días con clase</div>
          <div class="stat-value texto-oscuro" data-dato="dias-con-clase"><?= e((string) $portal['diasConClase']) ?></div>
          <div class="stat-desc"><?= e((string) (int) $portal['presentes']) ?> presentes</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Faltas</div>
          <div class="stat-value texto-rojo" data-dato="faltas"><?= e(formato_numero($portal['faltasTotales'])) ?></div>
          <div class="stat-desc">Ciclo lectivo</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Llegadas tarde</div>
          <div class="stat-value texto-naranja"><?= e(str_pad((string) $portal['llegadasTarde'], 2, '0', STR_PAD_LEFT)) ?></div>
          <div class="stat-desc">Acumuladas</div>
        </div>
      </div>
      <?php if ($advertencia && $advertencia['nivel'] === 'normal'): ?>
        <div class="advertencia-faltas-hijo"><?php require __DIR__ . '/../layouts/advertencia_faltas.php'; ?></div>
      <?php endif; ?>

      <div class="resumen-cuadricula">
        <!-- Registros recientes -->
        <div class="tarjeta-comun">
          <div class="tarjeta-comun-header">
            <div>
              <h3 class="tarjeta-comun-titulo">Registros recientes</h3>
              <span class="registro-ayuda">Últimos 10 días con clase</span>
            </div>
            <button type="button" class="card-action-btn" onclick="showView('registro')">Ver todo</button>
          </div>
          <?php
            $diasRecientes = $portal['registrosRecientes'];
            $registrosRecientesId = 'registros-recientes-hijo';
            require __DIR__ . '/../layouts/registros_recientes.php';
          ?>
        </div>

        <!-- Avisos recientes (comunicados vigentes; cada uno abre el modal) -->
        <?php $avisosRecientes = array_map([Notificacion::class, 'paraPanel'], $portal['avisos']);
              require __DIR__ . '/../partials/avisos_recientes.php'; ?>
      </div>
    </section>

    <!-- ══════════ REGISTRO ══════════ -->
    <section class="view" id="view-registro">
      <div class="page-header">
        <div class="page-title">
          <h1>Registro de Asistencia</h1>
          <p>Historial detallado por día de <?= e($nombreAlumno) ?> · <?= e($cursoLabel) ?></p>
        </div>
      </div>

      <div class="stats-grid stats-grid--ocho stats-grid--siete">
        <div class="stat-card">
          <div class="stat-label">Días con clase</div>
          <div class="stat-value texto-oscuro"><?= e((string) $portal['diasConClase']) ?></div>
          <div class="stat-desc">Ciclo lectivo, hasta hoy</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Presentes</div>
          <div class="stat-value texto-verde"><?= e((string) (int) $portal['presentes']) ?></div>
          <div class="stat-desc">Días con clase menos las faltas</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Faltas</div>
          <div class="stat-value texto-rojo"><?= e(formato_numero($portal['faltasTotales'])) ?></div>
          <div class="stat-desc">Ausente 1 · retiro ½ · tarde ¼</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Asistencia total</div>
          <div class="stat-value texto-verde"><?= $pct !== null ? e(formato_numero($pct, 1)) . '%' : '—' ?></div>
          <div class="stat-desc">Según las faltas del ciclo</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Justificados</div>
          <div class="stat-value texto-azul"><?= e((string) $portal['diasJustificado']) ?></div>
          <div class="stat-desc">Días ausente con justificación</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Llegadas tarde</div>
          <div class="stat-value texto-naranja"><?= e((string) $portal['llegadasTarde']) ?></div>
          <div class="stat-desc">Clases con llegada tarde</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Retiro anticipado</div>
          <div class="stat-value texto-oscuro"><?= e((string) $portal['retiros']) ?></div>
          <div class="stat-desc">Clases con retiro</div>
        </div>
      </div>

      <div class="tarjeta-comun">
        <div class="month-nav">
          <button type="button" onclick="changeMonth(-1)" aria-label="Mes anterior">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
          </button>
          <span class="month-label tarjeta-comun-titulo" id="month-label">—</span>
          <button type="button" onclick="changeMonth(1)" aria-label="Mes siguiente">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
          </button>
        </div>
        <p class="registro-ayuda registro-ayuda--bloque">Tocá un día para ver cada clase: horario, turno, materia, estado y la falta que sumó.</p>
        <div id="day-rows"></div>
      </div>

      <?php if (!empty($portal['retirosDetalle'])): ?>
      <div class="tarjeta-comun">
        <h3 class="tarjeta-comun-titulo mb-16">Retiros anticipados</h3>
        <?php foreach ($portal['retirosDetalle'] as $ret): ?>
          <div class="retiro-item">
            <div class="retiro-titulo"><?= e(format_date_short_argentina($ret['fecha'])) ?> — <?= e($ret['materia_nombre']) ?></div>
            <div class="retiro-detalle"><?= e(RetiroAnticipado::resumen($ret)) ?></div>
            <?php if (!empty($ret['observaciones'])): ?><div class="retiro-detalle">Obs.: <?= e($ret['observaciones']) ?></div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
  <?php endif; ?>

    <!-- ══════════ MENSAJES ══════════ -->
    <section class="view" id="view-mensajes">
      <div class="page-header">
        <div class="page-title">
          <h1>Mensajes</h1>
          <p>Comunicación con los preceptores de tu hijo/a.</p>
        </div>
      </div>

      <div class="msg-layout">
        <!-- Lista -->
        <div class="msg-sidebar" id="msg-list-panel">
          <div class="msg-sidebar-header">
            <div class="msg-sidebar-fila">
              <div class="msg-sidebar-title">Bandeja de Entrada</div>
              <?php if (!empty($portal['contactosPreceptores'])): ?>
                <button type="button" class="btn-primary-sm btn-sm btn-nuevo-msg" onclick="abrirModalNuevoMensajePT()">Nuevo mensaje</button>
              <?php endif; ?>
            </div>
            <input type="text" class="filter-input msg-buscar" placeholder="Buscar preceptor..." oninput="filterMsgs(this.value)">
          </div>
          <div id="msg-list"></div>
        </div>

        <!-- Chat -->
        <div class="msg-panel" id="msg-panel">
          <div class="msg-empty" id="chat-empty">
            <?= icono('mensajes', 40) ?>
            <p>Seleccioná una conversación</p>
          </div>
          <div id="chat-panel" style="display:none;flex:1;flex-direction:column;overflow:hidden;">
            <div class="chat-header">
              <div>
                <div class="chat-name" id="chat-name-head">—</div>
                <div class="chat-status" id="chat-status-head"></div>
              </div>
              <button type="button" class="btn-outline btn-sm chat-back" onclick="closeChatMobile()" aria-label="Volver a la bandeja">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg> Volver
              </button>
            </div>
            <div class="chat-body" id="chat-body"></div>
            <div class="chat-input-row">
              <button type="button" class="chat-attach" onclick="document.getElementById('chat-file').click()" aria-label="Adjuntar archivo">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21.44 11.05l-9.19 9.19a6 6 0 0 1-8.49-8.49l9.19-9.19a4 4 0 0 1 5.66 5.66l-9.2 9.19a2 2 0 0 1-2.83-2.83l8.49-8.48"/></svg>
              </button>
              <input type="file" id="chat-file" style="display:none" onchange="attachFile(this)">
              <textarea class="chat-input" id="chat-input" rows="1" placeholder="Escribí un mensaje..."
                onkeydown="if(event.key==='Enter'&&!event.shiftKey){event.preventDefault();sendMsg()}"
                oninput="autoGrow(this)"></textarea>
              <button type="button" class="btn-primary-sm" onclick="sendMsg()" aria-label="Enviar">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              </button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <?php if (!$sinAlumno): ?>
    <!-- ══════════ JUSTIFICACIONES ══════════ -->
    <section class="view" id="view-justificaciones">
      <div class="page-header">
        <div class="page-title">
          <h1>Justificaciones</h1>
          <p>Justificá una ausencia real de <?= e($alumno['nombre']) ?> o revisá el estado de las que ya enviaste.</p>
        </div>
      </div>

      <div class="tarjeta-comun">
        <h3 class="tarjeta-comun-titulo mb-16">Ausencias sin justificar</h3>
        <div id="ausencias-justificables-list"></div>
        <p class="nota-gris">Se pueden justificar las ausencias del mes actual y del anterior. Para ausencias más viejas, comunicate con el preceptor del curso.</p>
      </div>

      <div class="tarjeta-comun">
        <h3 class="tarjeta-comun-titulo mb-16">Justificaciones enviadas</h3>
        <div id="justificaciones-enviadas-list"></div>
      </div>
    </section>
    <?php endif; ?>

    <!-- ══════════ NOTIFICACIONES ══════════ -->
    <section class="view" id="view-notificaciones">
      <div class="page-header">
        <div class="page-title">
          <h1>Notificaciones</h1>
          <p>Comunicados de la Dirección y avisos sobre la asistencia de tus hijos.</p>
        </div>
      </div>
      <div class="tarjeta-comun">
        <div id="notificaciones-pantalla"></div>
      </div>
    </section>

    <!-- ══════════ PERFIL ══════════ -->
    <section class="view" id="view-perfil">
      <div class="page-header">
        <div class="page-title">
          <h1>Mi Perfil</h1>
          <p>Información del Portal Familiar.</p>
        </div>
      </div>

      <div class="tarjeta-comun">
        <div class="profile-top">
          <div class="profile-avatar">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
          </div>
          <div>
            <div class="profile-name"><?php echo e($apellido . ', ' . $nombre); ?></div>
            <div class="profile-tags">
              <span class="status-badge info">Tutor Responsable</span>
              <span class="status-badge inactive">DNI: <?= e($usuario['dni'] ?? 'No informado') ?></span>
            </div>
          </div>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Correo Electrónico</div>
          <div class="profile-data-val"><?= e($usuario['email'] ?? '—') ?></div>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Teléfono de Contacto</div>
          <div class="profile-data-val"><?= e($usuario['telefono'] ?? 'No informado') ?></div>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Domicilio Declarado</div>
          <div class="profile-data-val"><?= e($usuario['domicilio'] ?? 'No informado') ?></div>
        </div>
      </div>

      <?php if (!$sinAlumno): ?>
      <div class="tarjeta-comun">
        <h3 class="tarjeta-comun-titulo mb-16">Alumno Asociado</h3>
        <div class="alumno-assoc-card">
          <div class="alumno-avatar"><?= icono('perfil', 22) ?></div>
          <div class="alumno-info">
            <div class="alumno-name"><?= e($alumno['apellido'] . ', ' . $alumno['nombre']) ?></div>
            <div class="alumno-course"><?= e($cursoLabel) ?></div>
          </div>
          <span class="status-badge active"><?= e(ucfirst($alumno['matricula_estado'] ?? $alumno['estado'])) ?></span>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Asistencia</div>
          <div class="profile-data-val texto-verde"><?= $pct !== null ? e($pct) . '%' : '—' ?></div>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Faltas Totales</div>
          <div class="profile-data-val"><?= e(formato_numero($portal['faltasTotales'])) ?></div>
        </div>
      </div>
      <?php endif; ?>

      <div class="tarjeta-comun">
        <div class="profile-actions">
          <form method="POST" action="index.php">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="btn-danger">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              Cerrar Sesión
            </button>
          </form>
        </div>
      </div>
    </section>

    </div>
  </main>
</div>

<!-- Modal: nuevo mensaje al preceptor -->
<div class="modal" id="modal-nuevo-msg-pt">
  <div class="modal-content modal-medium">
    <div class="modal-header">
      <h2>Nuevo mensaje al preceptor</h2>
      <button type="button" class="modal-close-btn" onclick="cerrarModalNuevoMensajePT()" aria-label="Cerrar">&times;</button>
    </div>
    <div class="form-group" id="nuevo-msg-pt-hijo-wrap">
      <label for="nuevo-msg-pt-hijo">Hijo/a</label>
      <select id="nuevo-msg-pt-hijo" onchange="cargarPreceptoresPT()"></select>
    </div>
    <div class="form-group">
      <label for="nuevo-msg-pt-preceptor">Preceptor</label>
      <select id="nuevo-msg-pt-preceptor"></select>
    </div>
    <div class="form-group">
      <label for="nuevo-msg-pt-texto">Mensaje</label>
      <textarea id="nuevo-msg-pt-texto" rows="4" maxlength="5000" placeholder="Escribí tu consulta..."></textarea>
    </div>
    <p class="nota-gris">Si ya tenés una conversación con ese preceptor, el mensaje se agrega a esa.</p>
    <div class="modal-actions">
      <button type="button" class="btn-outline" onclick="cerrarModalNuevoMensajePT()">Cancelar</button>
      <button type="button" class="btn-primary" id="btn-nuevo-msg-pt" onclick="enviarNuevoMensajePT()">Enviar</button>
    </div>
  </div>
</div>

<!-- Modal: justificar ausencia -->
<div class="modal" id="modal-justificar-overlay">
  <div class="modal-content modal-medium">
    <div class="modal-header">
      <h2>Justificar ausencia</h2>
      <button type="button" class="modal-close-btn" onclick="cerrarModalJustificar()" aria-label="Cerrar">&times;</button>
    </div>
    <p class="texto-gris mb-16" id="just-detalle-info"></p>
    <div class="form-group">
      <label for="just-tipo">Tipo</label>
      <select id="just-tipo" onchange="actualizarCamposJustificar()">
        <option value="" selected disabled>Elegí el tipo</option>
        <option value="medica">Médica</option>
        <option value="personal">Personal</option>
      </select>
    </div>
    <!-- Médica: se adjunta el certificado. -->
    <div class="form-group" id="just-campo-archivo" hidden>
      <label for="just-archivo">Certificado médico</label>
      <input type="file" id="just-archivo" class="input-archivo" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" aria-describedby="just-archivo-ayuda">
      <small class="nota-gris" id="just-archivo-ayuda">PDF, JPG o PNG (hasta <?= e(ArchivoJustificacion::tamanioLegible(ArchivoJustificacion::maxBytes())) ?>).</small>
    </div>
    <!-- Personal: se escribe el motivo. -->
    <div class="form-group" id="just-campo-motivo" hidden>
      <label for="just-motivo">Motivo</label>
      <textarea id="just-motivo" rows="3" maxlength="500" placeholder="Contá por qué faltó..."></textarea>
    </div>
    <div class="modal-actions">
      <button type="button" class="btn-outline" onclick="cerrarModalJustificar()">Cancelar</button>
      <button type="button" class="btn-primary" id="btn-enviar-justificacion" onclick="enviarJustificacion()">Enviar</button>
    </div>
  </div>
</div>

<script>
  // Datos reales inyectados por el servidor (ver PadreTutorController::portalData()).
  window.SERVER_DATA = <?php
    echo json_encode([
      'porMes' => $sinAlumno ? [] : $portal['porMes'],
      'alumnoId' => $sinAlumno ? 0 : (int) $portal['alumno']['id'],
      'anioInicial' => $sinAlumno ? (int) date('Y') : $portal['anioInicial'],
      'mesInicial' => $sinAlumno ? (int) date('n') : $portal['mesInicial'],
      'msgs' => $portal['msgs'],
      'alumnoNombre' => $nombreAlumno ?? '',
      'ausenciasJustificables' => $sinAlumno ? [] : array_map(fn($a) => [
        'detalleId' => (int) $a['detalle_id'],
        'fecha' => $a['fecha'],
        'materia' => $a['materia_nombre'],
      ], $portal['ausenciasJustificables']),
      'justificacionesEnviadas' => $sinAlumno ? [] : array_map(fn($j) => [
        'id' => (int) $j['id'],
        'fecha' => $j['fecha'],
        'materia' => $j['materia_nombre'],
        'tipo' => $j['tipo'],
        'motivo' => $j['motivo'],
        'archivoUrl' => ArchivoJustificacion::url($j),
        'archivoNombre' => $j['archivo_nombre'],
        'estado' => $j['estado'],
        'comentarioRevisor' => $j['comentario_revisor'],
      ], $portal['justificacionesEnviadas']),
      'csrfToken' => csrf_token(),
      'archivoMaxBytes' => ArchivoJustificacion::maxBytes(),
      'contactosPreceptores' => $portal['contactosPreceptores'] ?? [],
      'ultimaNotifId' => !empty($portal['notificaciones']) ? max(array_map(fn($n) => (int) $n['id'], $portal['notificaciones'])) : 0,
      'notificaciones' => array_map([Notificacion::class, 'paraPanel'], $portal['notificaciones']),
      'avisos' => array_map([Notificacion::class, 'paraPanel'], $portal['avisos']),
      'notifNoLeidas' => $ptNoLeidas,
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
  ?>;
</script>
<script src="../public/assets/js/toast.js?v=3"></script>
<script src="../public/assets/js/polling.js?v=3"></script>
<?php require __DIR__ . '/../partials/modal_notificacion.php'; ?>
<script src="../public/assets/js/detalle-dia.js?v=4"></script>
<script src="../public/assets/js/notificaciones.js?v=4"></script>
<script src="../public/assets/js/padretutor.js?v=18"></script>

</div>
