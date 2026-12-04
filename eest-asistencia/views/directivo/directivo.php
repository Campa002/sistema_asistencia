<?php
require_role('directivo');
require_once __DIR__ . '/../../controllers/DirectivoController.php';

date_default_timezone_set('America/Argentina/Buenos_Aires');

$directivoId = (int) $_SESSION['usuario_id'];
$portal = DirectivoController::portalData($directivoId);
$usuario = $portal['usuario'];

$nombre = $_SESSION['nombre'] ?? 'Usuario';
$apellido = $_SESSION['apellido'] ?? '';
$nombre_completo = trim($nombre . ' ' . $apellido);
$email = $usuario['email'] ?? ($_SESSION['email'] ?? '');
$dni = $usuario['dni'] ?? '';

$fecha_larga = $portal['fechaHoyLarga'];

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
?>

<script src="<?= url('assets/vendor/chart/chart.umd.min.js') ?>"></script>
<link rel="stylesheet" href="../public/assets/css/directivo.css?v=6">
<link rel="shortcut icon" href="../public/assets/img/logo.webp" type="image/x-icon">
<div id="directivo-portal-root">

<!-- Notificaciones propias (reemplaza alert()/confirm() del navegador) -->
<div id="toast-container" class="toast-container"></div>

<!-- Modal: motivo de rechazo de una solicitud -->
<div class="modal" id="modal-rechazo-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo">Rechazar solicitud</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalRechazo()" aria-label="Cerrar">&times;</button>
    </div>
    <div class="form-group">
      <label for="rechazo-motivo">Motivo del rechazo</label>
      <textarea id="rechazo-motivo" rows="3" placeholder="Explicá brevemente por qué se rechaza..."></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalRechazo()">Cancelar</button>
      <button class="btn-primary-sm" style="background:var(--rojo)" onclick="confirmarRechazoSolicitud()">Rechazar</button>
    </div>
  </div>
</div>

<!-- Modal: aprobar solicitud (alumno: confirmar/corregir curso) -->
<div class="modal" id="modal-aprobar-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo" id="aprobar-titulo">Aprobar solicitud</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalAprobar()" aria-label="Cerrar">&times;</button>
    </div>
    <div id="aprobar-texto" style="font-size:14px;color:var(--gris-texto);margin-bottom:12px;"></div>
    <div class="form-group" id="aprobar-campo-curso">
      <label for="aprobar-curso">Curso en el que se matricula</label>
      <select id="aprobar-curso">
        <option value="">Elegí un curso...</option>
        <?php foreach ($portal['cursosActivos'] as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= e($c['etiqueta']) ?></option>
        <?php endforeach; ?>
      </select>
      <div id="aprobar-curso-pedido" style="font-size:12px;color:var(--gris-texto);margin-top:6px;"></div>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalAprobar()">Cancelar</button>
      <button class="btn-primary-sm" id="btn-confirmar-aprobar" onclick="confirmarAprobarSolicitud()">Aprobar</button>
    </div>
  </div>
</div>

<!-- Modal: código de primer acceso del Padre/Tutor (se muestra una sola vez) -->
<div class="modal" id="modal-codigo-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-titulo">Código de primer acceso</div>
    <div style="font-size:14px;color:var(--gris-texto);margin-bottom:10px;">
      Entregale este código al Padre/Tutor (<strong id="codigo-tutor-email"></strong>). Lo usa junto con su email y su DNI en la pantalla <strong>Primer acceso</strong> para crear su contraseña.
    </div>
    <div id="codigo-tutor-valor" style="font-size:34px;font-weight:800;letter-spacing:8px;text-align:center;color:var(--azul-oscuro, #1A2B4C);padding:14px 0;border:2px dashed #dfe3e8;border-radius:10px;margin-bottom:10px;"></div>
    <div id="codigo-tutor-info" style="font-size:12px;color:var(--gris-texto);margin-bottom:6px;"></div>
    <div style="font-size:12px;color:var(--gris-texto);">Por seguridad no se vuelve a mostrar. Si se pierde, generá uno nuevo desde la solicitud aprobada.</div>
    <div class="modal-actions">
      <button class="btn-primary-sm" onclick="cerrarModalCodigo()">Listo</button>
    </div>
  </div>
</div>

<!-- Modal: crear / editar comunicado -->
<div class="modal" id="modal-comunicado" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo" id="modal-comunicado-titulo">Nuevo comunicado</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalComunicado()" aria-label="Cerrar">&times;</button>
    </div>
    <form id="form-comunicado" onsubmit="guardarComunicado(event)">
      <input type="hidden" name="id" id="com-id" value="">
      <div class="form-group">
        <label class="form-label" for="com-titulo">Título</label>
        <input type="text" class="form-control" name="titulo" id="com-titulo" maxlength="255" required>
      </div>
      <div class="form-group">
        <label class="form-label" for="com-contenido">Mensaje</label>
        <textarea class="form-control" name="contenido" id="com-contenido" rows="4" maxlength="5000" required></textarea>
      </div>
      <div class="form-group">
        <label class="form-label" for="com-prioridad">Prioridad</label>
        <select class="form-control" name="prioridad" id="com-prioridad">
          <option value="normal">Normal</option>
          <option value="alta">Alta</option>
          <option value="urgente">Urgente</option>
        </select>
      </div>
      <div class="form-grid-2">
        <div class="form-group">
          <label class="form-label" for="com-desde">Se muestra desde (opcional)</label>
          <input type="date" class="form-control" name="fecha_inicio" id="com-desde">
        </div>
        <div class="form-group">
          <label class="form-label" for="com-vence">Vigente hasta (opcional)</label>
          <input type="date" class="form-control" name="fecha_expiracion" id="com-vence" min="<?= e(date('Y-m-d')) ?>">
        </div>
      </div>
      <p class="texto-gris comunicado-ayuda">Sin fecha de inicio, les llega como notificación apenas lo publicás.</p>
      <div class="form-group">
        <span class="form-label">Destinatarios</span>
        <div class="check-grupo" id="com-destinatarios">
        <label class="check-opcion"><input type="checkbox" name="destinatarios[]" value="admin"> Administrador</label>
        <label class="check-opcion"><input type="checkbox" name="destinatarios[]" value="directivo"> Directivo</label>
        <label class="check-opcion"><input type="checkbox" name="destinatarios[]" value="preceptor"> Preceptor</label>
        <label class="check-opcion"><input type="checkbox" name="destinatarios[]" value="alumno"> Alumno</label>
        <label class="check-opcion"><input type="checkbox" name="destinatarios[]" value="padre_tutor"> Padre/Tutor</label>
        <label class="check-opcion check-opcion--todos"><input type="checkbox" name="destinatarios[]" value="todos"> Toda la comunidad</label>
        </div>
      </div>
      <div class="modal-actions">
        <button type="button" class="btn-outline" onclick="cerrarModalComunicado()">Cancelar</button>
        <button type="submit" class="btn-primary-sm" id="btn-guardar-comunicado">Publicar</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: acta de inasistencias realizada -->
<div class="modal" id="modal-acta-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo">Acta de inasistencias</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalActa()" aria-label="Cerrar">&times;</button>
    </div>
    <div id="acta-texto" style="font-size:14px;color:var(--gris-texto);margin-bottom:12px;"></div>
    <div class="form-group">
      <label for="acta-observaciones">Observaciones (opcional)</label>
      <textarea id="acta-observaciones" rows="2" maxlength="500" placeholder="Ej: acta N° 12, firmada por el tutor"></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalActa()">Cancelar</button>
      <button class="btn-primary-sm" id="btn-confirmar-acta" onclick="confirmarActa()">Marcar realizada</button>
    </div>
  </div>
</div>

<!-- Modal: nuevo mensaje institucional -->
<div class="modal" id="modal-nuevo-msg-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo">Nuevo mensaje a Administración</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalNuevoMensajeDirectivo()" aria-label="Cerrar">&times;</button>
    </div>
    <div class="form-group">
      <label for="nuevo-msg-admin">Destinatario</label>
      <select id="nuevo-msg-admin">
        <?php foreach ($portal['adminsContacto'] as $ad): ?>
          <option value="<?= (int) $ad['id'] ?>"><?= e($ad['apellido'] . ', ' . $ad['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="nuevo-msg-texto">Mensaje</label>
      <textarea id="nuevo-msg-texto" rows="4" maxlength="5000"></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalNuevoMensajeDirectivo()">Cancelar</button>
      <button class="btn-primary-sm" id="btn-nuevo-msg" onclick="enviarNuevoMensajeDirectivo()">Enviar</button>
    </div>
  </div>
</div>

<!-- Modal: asignar preceptor a un reemplazo -->
<div class="modal" id="modal-asignar-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo">Asignar reemplazo</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalAsignar()" aria-label="Cerrar">&times;</button>
    </div>
    <div class="form-group">
      <label for="asignar-preceptor-select">Preceptor disponible</label>
      <select id="asignar-preceptor-select"><option value="">Cargando...</option></select>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalAsignar()">Cancelar</button>
      <button class="btn-primary-sm" id="btn-confirmar-asignar" onclick="confirmarAsignarReemplazo()">Asignar</button>
    </div>
  </div>
</div>

<!-- Modal: corregir un registro (mes cerrado) -->
<div class="modal" id="modal-correccion-overlay" style="display:none;">
  <div class="modal-content" style="max-width:640px;">
    <div class="modal-header">
      <div class="modal-titulo" id="correccion-titulo">Corregir registro</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalDirectivo('modal-correccion-overlay')" aria-label="Cerrar">&times;</button>
    </div>
    <div style="max-height:45vh; overflow-y:auto; margin-bottom:12px;" id="correccion-alumnos"></div>
    <div class="form-group">
      <label for="correccion-motivo">Motivo de la corrección (obligatorio)</label>
      <textarea id="correccion-motivo" rows="3" placeholder="Por ejemplo: la preceptora informó que el alumno estaba presente."></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalDirectivo('modal-correccion-overlay')">Cancelar</button>
      <button class="btn-primary-sm" id="btn-guardar-correccion" onclick="guardarCorreccion()">Guardar corrección</button>
    </div>
  </div>
</div>

<!-- Modal: anular un registro -->
<div class="modal" id="modal-anulacion-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo">Anular registro</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalDirectivo('modal-anulacion-overlay')" aria-label="Cerrar">&times;</button>
    </div>
    <p style="font-size:13px; color:var(--gris-texto); margin:0 0 12px;">El registro deja de contar para las faltas. Queda en la auditoría con el motivo.</p>
    <div class="form-group">
      <label for="anulacion-motivo">Motivo (obligatorio)</label>
      <textarea id="anulacion-motivo" rows="3" placeholder="Por ejemplo: se tomó en el curso equivocado."></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalDirectivo('modal-anulacion-overlay')">Cancelar</button>
      <button class="btn-primary-sm" style="background:var(--rojo)" id="btn-confirmar-anulacion" onclick="confirmarAnulacion()">Anular</button>
    </div>
  </div>
</div>

<!-- Modal: editar perfil -->
<div class="modal" id="modal-perfil-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo">Editar perfil</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalPerfil()" aria-label="Cerrar">&times;</button>
    </div>
    <div class="form-group">
      <label for="perfil-nombre">Nombre</label>
      <input type="text" id="perfil-nombre">
    </div>
    <div class="form-group">
      <label for="perfil-apellido">Apellido</label>
      <input type="text" id="perfil-apellido">
    </div>
    <div class="form-group">
      <label for="perfil-email">Correo electrónico</label>
      <input type="email" id="perfil-email">
    </div>
    <div class="form-group">
      <label for="perfil-telefono">Teléfono de contacto</label>
      <input type="text" id="perfil-telefono">
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalPerfil()">Cancelar</button>
      <button class="btn-primary-sm" id="btn-guardar-perfil" onclick="guardarPerfilDirectivo()">Guardar</button>
    </div>
  </div>
</div>

<!-- Modal: nuevo reemplazo -->
<div class="modal" id="modal-nuevo-reemplazo-overlay" style="display:none;">
  <div class="modal-content">
    <div class="modal-header">
      <div class="modal-titulo">Nuevo reemplazo</div>
      <button type="button" class="modal-close-btn" onclick="cerrarModalNuevoReemplazo()" aria-label="Cerrar">&times;</button>
    </div>
    <div class="form-group">
      <label for="nr-fecha">Fecha</label>
      <input type="date" id="nr-fecha" value="<?= e(date('Y-m-d')) ?>" onchange="onCambioFechaOCursoNuevoReemplazo()">
    </div>
    <div class="form-group">
      <label for="nr-curso">Curso</label>
      <select id="nr-curso" onchange="onCambioFechaOCursoNuevoReemplazo()">
        <option value="">Elegí un curso...</option>
        <?php foreach ($portal['cursosTodos'] as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= e($c['anio']) ?>° <?= e($c['division']) ?>°</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="form-group">
      <label for="nr-materia">Materia / horario agendado ese día</label>
      <select id="nr-materia"><option value="">Elegí primero fecha y curso...</option></select>
    </div>
    <div class="form-group">
      <label for="nr-preceptor">Preceptor titular (ausente)</label>
      <select id="nr-preceptor"><option value="">Elegí primero fecha y curso...</option></select>
    </div>
    <div class="form-group">
      <label for="nr-prioridad">Prioridad</label>
      <select id="nr-prioridad">
        <option value="normal">Normal</option>
        <option value="alta">Alta</option>
        <option value="urgente">Urgente</option>
      </select>
    </div>
    <div class="form-group">
      <label for="nr-motivo">Motivo</label>
      <textarea id="nr-motivo" rows="2" placeholder="Ej: licencia médica, capacitación..."></textarea>
    </div>
    <div class="modal-actions">
      <button class="btn-outline" onclick="cerrarModalNuevoReemplazo()">Cancelar</button>
      <button class="btn-primary-sm" id="btn-crear-reemplazo" onclick="confirmarNuevoReemplazo()">Crear</button>
    </div>
  </div>
</div>

<?php
// Menú lateral y encabezado comunes (los mismos del Administrador). Los
// botones conservan la clase nav__item y data-seccion que usa directivo.js.
$opcionMenu = fn(string $id, string $icono, string $texto, ?array $contador = null) => [
    'icono' => $icono, 'texto' => $texto, 'clase' => 'nav__item', 'clase_activa' => 'nav__item--activo',
    'activo' => $id === 'dashboard', 'contador' => $contador,
    'atributos' => ['data-seccion' => $id, 'onclick' => "mostrarSeccion('$id', this)"],
];
$menu_lateral = [
    $opcionMenu('dashboard', 'panel', 'Panel'),
    $opcionMenu('solicitudes', 'solicitudes', 'Solicitudes', ['id' => 'nav-contador-solicitudes', 'valor' => $portal['pendientesAlumnos'] ?? 0]),
    $opcionMenu('vinculaciones', 'vinculaciones', 'Vinculaciones', ['id' => 'nav-contador-vinculaciones', 'valor' => $portal['pendientesVinculacion'] ?? 0]),
    $opcionMenu('reemplazos', 'reemplazos', 'Reemplazos'),
    $opcionMenu('asistencia', 'asistencia', 'Asistencia'),
    $opcionMenu('correcciones', 'correcciones', 'Correcciones', ['id' => 'nav-contador-correcciones', 'valor' => count($portal['justificacionesFueraDeTermino'])]),
    $opcionMenu('comunicados', 'comunicados', 'Comunicados'),
    $opcionMenu('notificaciones', 'notificaciones', 'Notificaciones', ['id' => 'nav-contador-notificaciones', 'valor' => $portal['notifNoLeidas'] ?? 0]),
    $opcionMenu('mensajes', 'mensajes', 'Mensajes', ['id' => 'nav-contador-mensajes', 'valor' => $portal['msgsNoLeidos'] ?? 0]),
    $opcionMenu('perfil', 'perfil', 'Mi Perfil'),
];
$encabezado_acciones = '<button type="button" class="header-icon-btn" title="Notificaciones" aria-label="Notificaciones" onclick="mostrarSeccion(\'notificaciones\', null)">'
    . icono('notificaciones', 22) . '</button>';
$encabezado_perfil = ['onclick' => "mostrarSeccion('perfil', null)"];
?>
<div class="dashboard-wrapper">
<?php require __DIR__ . '/../layouts/sidebar.php'; ?>
<main class="main-content">
<?php require __DIR__ . '/../layouts/header.php'; ?>
<div class="dashboard-body">

    <!-- ===== DASHBOARD ===== -->
    <section class="seccion seccion--activa" id="seccion-dashboard">
      <div class="page-header">
        <div class="page-title">
          <h1>Buenos días, <?php echo e($nombre); ?></h1>
          <p>Resumen institucional para hoy, <?php echo e($fecha_larga); ?>.</p>
        </div>
      </div>

      <div class="cuadricula-estadisticas cuadricula-estadisticas--6col">
        <div class="stat-card">
          <div class="stat-label">ASISTENCIA</div>
          <div class="stat-value"><?= e($portal['statsGenerales']['asistencia_general']) ?>%</div>
          <div class="barra-progreso"><div class="barra-progreso__relleno" style="width:<?= e($portal['statsGenerales']['asistencia_general']) ?>%; background-color: var(--azul-primario);"></div></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">PRESENTES</div>
          <div class="stat-value"><?= e($portal['presentes']) ?></div>
          <div class="stat-desc">Registros históricos</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">AUSENTES</div>
          <div class="stat-value texto-rojo"><?= e($portal['ausentes']) ?></div>
          <div class="stat-desc">Total inasistencias</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">LLEGADAS TARDE</div>
          <div class="stat-value texto-naranja"><?= e($portal['llegadasTarde']) ?></div>
          <div class="stat-desc">Registradas</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">SOLICITUDES</div>
          <div class="stat-value"><?= e($portal['solicitudesPendientes']) ?></div>
          <div class="stat-desc" style="color: var(--naranja); font-weight: 600;">Pendientes</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">REEMPLAZOS</div>
          <div class="stat-value"><?= e($portal['reemplazosSinAsignar']) ?></div>
          <div class="stat-desc">Por asignar</div>
        </div>
      </div>

      <?php
        // Resumen de "Alumnos con muchas faltas" (reglas §16): cada alumno se
        // cuenta una vez, en el umbral más alto que alcanzó.
        $ordenNivel = ['aviso' => 1, 'acta' => 2, 'maximo' => 3];
        $nivelPorAlumno = [];
        $actasPendientes = 0;
        foreach ($portal['alertas'] as $al) {
            $actual = $nivelPorAlumno[$al['alumno_id']] ?? null;
            if ($actual === null || $ordenNivel[$al['nivel']] > $ordenNivel[$actual]) $nivelPorAlumno[$al['alumno_id']] = $al['nivel'];
            if ($al['nivel'] === 'acta' && !$al['acta']) $actasPendientes++;
        }
        $cuentaNivel = array_count_values($nivelPorAlumno) + ['aviso' => 0, 'acta' => 0, 'maximo' => 0];
        $umbralesAlerta = NotificacionFaltas::umbrales() + ['aviso' => 0, 'acta' => 0, 'maximo' => 0];
        $numeroUmbral = fn($v) => rtrim(rtrim(number_format((float) $v, 2, ',', ''), '0'), ',');
      ?>
      <div class="data-table-container tarjeta-faltas" id="tarjeta-muchas-faltas">
        <div class="table-header tarjeta-encabezado">
          <div class="tarjeta-comun-titulo">Alumnos con muchas faltas</div>
          <button type="button" class="card-action-btn" onclick="verAlumnosConFaltas()">Ver todos</button>
        </div>
        <div class="tarjeta-cuerpo">
          <?php if (empty($nivelPorAlumno)): ?>
            <div class="estado-vacio">Ningún alumno llegó a <?= e($numeroUmbral($umbralesAlerta['aviso'])) ?> faltas en este ciclo lectivo.</div>
          <?php else: ?>
            <p class="tarjeta-faltas__resumen" id="resumen-muchas-faltas">
              <strong><?= count($nivelPorAlumno) ?></strong> <?= count($nivelPorAlumno) === 1 ? 'alumno llegó' : 'alumnos llegaron' ?> a <?= e($numeroUmbral($umbralesAlerta['aviso'])) ?> faltas o más<?= ($cuentaNivel['acta'] + $cuentaNivel['maximo']) > 0 ? ', ' . ($cuentaNivel['acta'] + $cuentaNivel['maximo']) . ' con ' . e($numeroUmbral($umbralesAlerta['acta'])) . ' o más' : '' ?>.
              <span id="resumen-actas-pendientes"><?= $actasPendientes === 0 ? 'Sin actas pendientes.' : ($actasPendientes === 1 ? '1 acta pendiente.' : $actasPendientes . ' actas pendientes.') ?></span>
            </p>
            <div class="tarjeta-faltas__niveles">
              <div class="tarjeta-faltas__nivel"><span class="status-badge pending">Aviso (<?= e($numeroUmbral($umbralesAlerta['aviso'])) ?>)</span><strong><?= (int) $cuentaNivel['aviso'] ?></strong></div>
              <div class="tarjeta-faltas__nivel"><span class="status-badge danger">Acta formal (<?= e($numeroUmbral($umbralesAlerta['acta'])) ?>)</span><strong><?= (int) $cuentaNivel['acta'] ?></strong></div>
              <div class="tarjeta-faltas__nivel"><span class="status-badge danger">Máximo (<?= e($numeroUmbral($umbralesAlerta['maximo'])) ?>)</span><strong><?= (int) $cuentaNivel['maximo'] ?></strong></div>
              <div class="tarjeta-faltas__nivel"><span class="status-badge info">Actas pendientes</span><strong id="contador-actas-pendientes"><?= $actasPendientes ?></strong></div>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div style="height: 20px;"></div>

      <div class="cuadricula-dos-columnas">
        <!-- Grafico -->
        <div class="data-table-container">
          <div class="table-header tarjeta-encabezado">
            <div class="tarjeta-comun-titulo">Asistencia por Curso</div>
            <div class="pestanas">
              <button class="pestana active" onclick="cambiarTurnoGrafico('manana', this)">Mañana</button>
              <button class="pestana" onclick="cambiarTurnoGrafico('tarde', this)">Tarde</button>
            </div>
          </div>
          <div class="tarjeta-cuerpo">
            <canvas id="grafico-asistencia" height="200"></canvas>
          </div>
        </div>

        <!-- Columna derecha -->
        <div style="display: flex; flex-direction: column; gap: 14px;">
          <!-- Accesos rapidos -->
          <div class="data-table-container">
            <div class="table-header tarjeta-encabezado">
              <div class="tarjeta-comun-titulo">Accesos Rapidos</div>
            </div>
            <div class="tarjeta-cuerpo">
              <div class="cuadricula-accesos">
                <div class="acceso-rapido">
                  <svg viewBox="0 0 24 24"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
                  <span class="acceso-rapido__texto">Cerrar Planilla</span>
                </div>
                <div class="acceso-rapido">
                  <svg viewBox="0 0 24 24"><path d="M15.5 14h-.79l-.28-.27C15.41 12.59 16 11.11 16 9.5 16 5.91 13.09 3 9.5 3S3 5.91 3 9.5 5.91 16 9.5 16c1.61 0 3.09-.59 4.23-1.57l.27.28v.79l5 4.99L20.49 19l-4.99-5zm-6 0C7.01 14 5 11.99 5 9.5S7.01 5 9.5 5 14 7.01 14 9.5 11.99 14 9.5 14z"/></svg>
                  <span class="acceso-rapido__texto">Buscar Alumno</span>
                </div>
                <div class="acceso-rapido" style="cursor:pointer" onclick="mostrarSeccion('reemplazos', null); abrirModalNuevoReemplazo();">
                  <svg viewBox="0 0 24 24"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>
                  <span class="acceso-rapido__texto">Nuevo Reemplazo</span>
                </div>
                <div class="acceso-rapido">
                  <svg viewBox="0 0 24 24"><path d="M19 8H5c-1.66 0-3 1.34-3 3v6h4v4h12v-4h4v-6c0-1.66-1.34-3-3-3zm-3 11H8v-5h8v5zm3-7c-.55 0-1-.45-1-1s.45-1 1-1 1 .45 1 1-.45 1-1 1zm-1-9H6v4h12V3z"/></svg>
                  <span class="acceso-rapido__texto">Imprimir Reporte</span>
                </div>
              </div>
            </div>
          </div>

          <!-- Estado del sistema -->
          <div class="tarjeta-sistema">
            <div class="tarjeta-sistema__titulo">Estado del Sistema</div>
            <div class="tarjeta-sistema__fila">
              <span>Sincronizacion Cloud</span>
              <span class="tarjeta-sistema__punto"></span>
            </div>
            <div class="tarjeta-sistema__fila">
              <span>Ultima Carga</span>
              <span><?= $portal['ultimaCarga'] ? e(date('d/m H:i', strtotime($portal['ultimaCarga']))) : '—' ?></span>
            </div>
            <div class="tarjeta-sistema__fila">
              <span>Preceptores Activos</span>
              <span><?= e($portal['preceptoresActivos']) ?> / <?= e($portal['preceptoresTotal']) ?></span>
            </div>
            <div class="tarjeta-sistema__cita">"La educacion tecnica es el pilar de la innovacion nacional."</div>
          </div>
        </div>
      </div>

      <div style="height: 20px;"></div>

      <!-- Avisos recientes -->
      <div class="data-table-container">
        <div class="table-header tarjeta-encabezado">
          <div class="tarjeta-comun-titulo">Avisos Recientes</div>
          <button class="card-action-btn" onclick="mostrarSeccion('notificaciones', null)">Ver todos</button>
        </div>
        <div class="tarjeta-cuerpo" style="padding: 4px 20px 8px;">
          <?php if (empty($portal['avisos'])): ?>
            <div style="padding:16px 0;color:var(--gris-texto);font-size:13px">Sin avisos recientes.</div>
          <?php else: foreach ($portal['avisos'] as $aviso):
              $esUrgente = in_array($aviso['prioridad'], ['urgente', 'alta'], true);
          ?>
            <div class="aviso">
              <div class="aviso__linea <?= $esUrgente ? 'aviso__linea--roja' : 'aviso__linea--azul' ?>"></div>
              <?php if ($esUrgente): ?>
                <svg class="aviso__icono" viewBox="0 0 24 24" fill="#DC3545"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>
              <?php else: ?>
                <svg class="aviso__icono" viewBox="0 0 24 24" fill="#3498DB"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-6h2v6zm0-8h-2V7h2v2z"/></svg>
              <?php endif; ?>
              <div class="aviso__contenido">
                <div class="aviso__titulo"><?= e($aviso['titulo']) ?></div>
                <div class="aviso__descripcion"><?= e($aviso['contenido']) ?></div>
                <div class="aviso__tiempo"><?= e(format_date_short_argentina($aviso['created_at'])) ?></div>
              </div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </section>

    <!-- ===== SOLICITUDES DE ACCESO (ALUMNOS) ===== -->
    <section class="seccion" id="seccion-solicitudes">
      <div class="page-header">
        <div class="page-title">
          <h1>Solicitudes de Acceso</h1>
          <p>Alumnos que se registraron y esperan aprobación. Al aprobar, quedan matriculados en su curso.</p>
        </div>
      </div>

      <div class="cuadricula-solicitudes">
        <div class="stat-card">
          <div class="stat-label">PENDIENTES</div>
          <div class="stat-value"><?= e((string) $portal['pendientesAlumnos']) ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">MOSTRADAS</div>
          <div class="stat-value"><?= e((string) count($portal['solicitudesAlumnos'])) ?></div>
        </div>
      </div>

      <div class="data-table-container">
          <div class="data-table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>NOMBRE</th>
                  <th>DNI</th>
                  <th>CONTACTO</th>
                  <th>DETALLE</th>
                  <th>FECHA</th>
                  <th>ESTADO</th>
                  <th>ACCIONES</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($portal['solicitudesAlumnos'])): ?>
                  <tr><td colspan="7" style="text-align:center;color:var(--gris-texto)">No hay solicitudes de alumnos.</td></tr>
                <?php else: foreach ($portal['solicitudesAlumnos'] as $s): ?>
                <?php
                  $fechaSol = new DateTimeImmutable($s['created_at']);
                  $estadoClase = ['pendiente' => 'pendiente', 'aprobado' => 'completo', 'rechazado' => 'sin-asignar'][$s['estado']] ?? 'pendiente';
                  $estadoLabel = ucfirst($s['estado']);
                ?>
                  <tr id="solicitud-row-<?= (int) $s['id'] ?>">
                    <td><strong><?= e(trim($s['nombre'] . ' ' . $s['apellido'])) ?></strong></td>
                    <td><?= e($s['dni'] ?? '—') ?></td>
                    <td><div><?= e($s['email']) ?></div><div style="font-size:12px; color:var(--gris-texto);"><?= e($s['telefono'] ?? '—') ?></div></td>
                    <td>
                      <?php if ($s['tipo'] === 'alumno'): ?>
                        <span class="status-badge info">Estudiante</span>
                        <div style="font-size:12px;color:var(--gris-texto);margin-top:4px;"><?= e($s['curso_solicitado_label'] ?? 'Sin curso válido') ?></div>
                      <?php else: ?>
                        <span class="status-badge inactive">Padre/Tutor</span>
                        <div style="font-size:12px;color:var(--gris-texto);margin-top:4px;"><?= e(ucfirst($s['relacion'] ?? 'tutor')) ?> de <?= e($s['alumno_nombre'] ?? 'alumno no encontrado') ?></div>
                      <?php endif; ?>
                    </td>
                    <td><?= e(format_date_short_argentina($s['created_at'])) ?></td>
                    <td id="solicitud-estado-<?= (int) $s['id'] ?>"><span class="indicador-estado indicador-estado--<?= e($estadoClase) ?>"><?= e($estadoLabel) ?></span></td>
                    <td id="solicitud-acciones-<?= (int) $s['id'] ?>">
                      <?php if ($s['estado'] === 'pendiente'): ?>
                        <button class="btn-accion btn-accion--aprobar" title="Aprobar" onclick="aprobarSolicitud(<?= (int) $s['id'] ?>, '<?= e($s['tipo']) ?>', <?= (int) $s['curso_solicitado_id'] ?>, <?= e(json_encode(trim($s['nombre'] . ' ' . $s['apellido']), JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)"><svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg></button>
                        <button class="btn-accion btn-accion--rechazar" title="Rechazar" onclick="abrirModalRechazo(<?= (int) $s['id'] ?>)"><svg viewBox="0 0 24 24"><path d="M12 2C6.47 2 2 6.47 2 12s4.47 10 10 10 10-4.47 10-10S17.53 2 12 2zm5 13.59L15.59 17 12 13.41 8.41 17 7 15.59 10.59 12 7 8.41 8.41 7 12 10.59 15.59 7 17 8.41 13.41 12 17 15.59z"/></svg></button>
                      <?php else: ?>
                        <span style="font-size:12px;color:var(--gris-texto)">
                          <?= $s['estado'] === 'aprobado' ? 'Aprobada' : 'Rechazada' ?>
                          <?php if (!empty($s['fecha_revision'])): ?>
                            — <?= e(format_date_short_argentina($s['fecha_revision'])) ?>
                          <?php endif; ?>
                        </span>
                        <?php if (!empty($s['tutor_pendiente_password']) && $s['estado'] === 'aprobado'): ?>
                          <div><button class="btn-outline" style="margin-top:6px;padding:4px 10px;font-size:12px;" onclick="regenerarCodigoTutor(<?= (int) $s['id'] ?>)">Nuevo código</button></div>
                        <?php endif; ?>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
      </div>
    </section>

    <!-- ===== VINCULACIONES DE PADRES/TUTORES ===== -->
    <section class="seccion" id="seccion-vinculaciones">
      <div class="page-header">
        <div class="page-title">
          <h1>Vinculaciones de Padres/Tutores</h1>
          <p>Pedidos de los alumnos para vincular a su padre, madre o tutor. Al aprobar se genera el código de primer acceso.</p>
        </div>
      </div>

      <div class="cuadricula-solicitudes">
        <div class="stat-card">
          <div class="stat-label">PENDIENTES</div>
          <div class="stat-value"><?= e((string) $portal['pendientesVinculacion']) ?></div>
        </div>
        <div class="stat-card">
          <div class="stat-label">MOSTRADAS</div>
          <div class="stat-value"><?= e((string) count($portal['solicitudesVinculacion'])) ?></div>
        </div>
      </div>

      <div class="data-table-container">
          <div class="data-table-scroll">
            <table class="data-table">
              <thead>
                <tr>
                  <th>NOMBRE</th>
                  <th>DNI</th>
                  <th>CONTACTO</th>
                  <th>DETALLE</th>
                  <th>FECHA</th>
                  <th>ESTADO</th>
                  <th>ACCIONES</th>
                </tr>
              </thead>
              <tbody>
                <?php if (empty($portal['solicitudesVinculacion'])): ?>
                  <tr><td colspan="7" style="text-align:center;color:var(--gris-texto)">No hay solicitudes de vinculación.</td></tr>
                <?php else: foreach ($portal['solicitudesVinculacion'] as $s): ?>
                <?php
                  $fechaSol = new DateTimeImmutable($s['created_at']);
                  $estadoClase = ['pendiente' => 'pendiente', 'aprobado' => 'completo', 'rechazado' => 'sin-asignar'][$s['estado']] ?? 'pendiente';
                  $estadoLabel = ucfirst($s['estado']);
                ?>
                  <tr id="solicitud-row-<?= (int) $s['id'] ?>">
                    <td><strong><?= e(trim($s['nombre'] . ' ' . $s['apellido'])) ?></strong></td>
                    <td><?= e($s['dni'] ?? '—') ?></td>
                    <td><div><?= e($s['email']) ?></div><div style="font-size:12px; color:var(--gris-texto);"><?= e($s['telefono'] ?? '—') ?></div></td>
                    <td>
                      <?php if ($s['tipo'] === 'alumno'): ?>
                        <span class="status-badge info">Estudiante</span>
                        <div style="font-size:12px;color:var(--gris-texto);margin-top:4px;"><?= e($s['curso_solicitado_label'] ?? 'Sin curso válido') ?></div>
                      <?php else: ?>
                        <span class="status-badge inactive">Padre/Tutor</span>
                        <div style="font-size:12px;color:var(--gris-texto);margin-top:4px;"><?= e(ucfirst($s['relacion'] ?? 'tutor')) ?> de <?= e($s['alumno_nombre'] ?? 'alumno no encontrado') ?></div>
                      <?php endif; ?>
                    </td>
                    <td><?= e(format_date_short_argentina($s['created_at'])) ?></td>
                    <td id="solicitud-estado-<?= (int) $s['id'] ?>"><span class="indicador-estado indicador-estado--<?= e($estadoClase) ?>"><?= e($estadoLabel) ?></span></td>
                    <td id="solicitud-acciones-<?= (int) $s['id'] ?>">
                      <?php if ($s['estado'] === 'pendiente'): ?>
                        <button class="btn-accion btn-accion--aprobar" title="Aprobar" onclick="aprobarSolicitud(<?= (int) $s['id'] ?>, '<?= e($s['tipo']) ?>', <?= (int) $s['curso_solicitado_id'] ?>, <?= e(json_encode(trim($s['nombre'] . ' ' . $s['apellido']), JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)"><svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm-2 15l-5-5 1.41-1.41L10 14.17l7.59-7.59L19 8l-9 9z"/></svg></button>
                        <button class="btn-accion btn-accion--rechazar" title="Rechazar" onclick="abrirModalRechazo(<?= (int) $s['id'] ?>)"><svg viewBox="0 0 24 24"><path d="M12 2C6.47 2 2 6.47 2 12s4.47 10 10 10 10-4.47 10-10S17.53 2 12 2zm5 13.59L15.59 17 12 13.41 8.41 17 7 15.59 10.59 12 7 8.41 8.41 7 12 10.59 15.59 7 17 8.41 13.41 12 17 15.59z"/></svg></button>
                      <?php else: ?>
                        <span style="font-size:12px;color:var(--gris-texto)">
                          <?= $s['estado'] === 'aprobado' ? 'Aprobada' : 'Rechazada' ?>
                          <?php if (!empty($s['fecha_revision'])): ?>
                            — <?= e(format_date_short_argentina($s['fecha_revision'])) ?>
                          <?php endif; ?>
                        </span>
                        <?php if (!empty($s['tutor_pendiente_password']) && $s['estado'] === 'aprobado'): ?>
                          <div><button class="btn-outline" style="margin-top:6px;padding:4px 10px;font-size:12px;" onclick="regenerarCodigoTutor(<?= (int) $s['id'] ?>)">Nuevo código</button></div>
                        <?php endif; ?>
                      <?php endif; ?>
                    </td>
                  </tr>
                <?php endforeach; endif; ?>
              </tbody>
            </table>
          </div>
      </div>
    </section>

    <!-- ===== ALUMNOS CON MUCHAS FALTAS (se abre desde "Ver todos" del Panel) ===== -->
    <section class="seccion" id="seccion-alertas">
      <div class="page-header">
        <div class="page-title">
          <h1>Alumnos con muchas faltas</h1>
          <p>Alumnos que alcanzaron los umbrales de inasistencias del ciclo lectivo (aviso, acta formal y máximo permitido).</p>
        </div>
        <button type="button" class="btn-outline" onclick="mostrarSeccion('dashboard', null)">Volver al Panel</button>
      </div>

      <div class="data-table-container">
        <div class="filtros-alertas">
          <select id="filtro-alerta-curso" onchange="filtrarAlertas()">
            <option value="">Todos los cursos</option>
            <?php
              $cursosAlertas = [];
              foreach ($portal['alertas'] as $al) if ($al['curso_id']) $cursosAlertas[$al['curso_id']] = $al['curso'];
              asort($cursosAlertas);
              foreach ($cursosAlertas as $cid => $clabel): ?>
              <option value="<?= (int) $cid ?>"><?= e($clabel) ?></option>
            <?php endforeach; ?>
          </select>
          <select id="filtro-alerta-nivel" onchange="filtrarAlertas()">
            <option value="">Todos los umbrales</option>
            <option value="aviso">Aviso de inasistencias</option>
            <option value="acta">Acta formal</option>
            <option value="maximo">Máximo permitido</option>
          </select>
          <label class="filtro-alerta-check"><input type="checkbox" id="filtro-alerta-pendientes" onchange="filtrarAlertas()"> Solo actas pendientes</label>
        </div>
        <div class="data-table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>ALUMNO</th>
                <th>CURSO</th>
                <th>ALERTA</th>
                <th>FALTAS ACTUALES</th>
                <th>FECHA</th>
                <th>ACTA</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($portal['alertas'])): ?>
                <tr><td colspan="6" style="text-align:center;color:var(--gris-texto)">No hay alumnos con alertas de inasistencias en este ciclo.</td></tr>
              <?php else: foreach ($portal['alertas'] as $al):
                  $nivelLabel = ['aviso' => 'Aviso', 'acta' => 'Acta formal', 'maximo' => 'Máximo permitido'][$al['nivel']] ?? $al['nivel'];
                  $nivelClase = ['aviso' => 'pendiente', 'acta' => 'en-proceso', 'maximo' => 'sin-asignar'][$al['nivel']] ?? 'pendiente';
                  $esActa = $al['nivel'] === 'acta';
              ?>
                <tr class="fila-alerta" data-curso="<?= (int) $al['curso_id'] ?>" data-nivel="<?= e($al['nivel']) ?>" data-acta-pendiente="<?= $esActa && !$al['acta'] ? '1' : '0' ?>">
                  <td><strong><?= e($al['alumno']) ?></strong></td>
                  <td><?= e($al['curso']) ?></td>
                  <td><span class="indicador-estado indicador-estado--<?= e($nivelClase) ?>"><?= e($nivelLabel) ?> (<?= e(rtrim(rtrim(number_format($al['umbral'], 2, ',', ''), '0'), ',')) ?>)</span></td>
                  <td><?= e(rtrim(rtrim(number_format($al['faltas'], 2, ',', ''), '0'), ',')) ?></td>
                  <td><?= e(format_date_short_argentina($al['fecha'])) ?></td>
                  <td id="acta-celda-<?= (int) $al['alumno_id'] ?>-<?= e($al['nivel']) ?>">
                    <?php if (!$esActa): ?>
                      <span style="color:var(--gris-texto);font-size:12px;">—</span>
                    <?php elseif ($al['acta']): ?>
                      <span class="indicador-estado indicador-estado--completo">Realizada</span>
                      <div style="font-size:12px;color:var(--gris-texto);margin-top:4px;"><?= e(format_date_short_argentina($al['acta']['realizada_en'])) ?> — <?= e($al['acta']['apellido'] . ', ' . $al['acta']['nombre']) ?><?= $al['acta']['observaciones'] ? ' — ' . e($al['acta']['observaciones']) : '' ?></div>
                    <?php else: ?>
                      <button class="btn-outline" style="padding:4px 10px;font-size:12px;" onclick="abrirModalActa(<?= (int) $al['alumno_id'] ?>, <?= e(json_encode($al['umbral'])) ?>, <?= e(json_encode($al['alumno'], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">Marcar acta realizada</button>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ===== REEMPLAZOS ===== -->
    <section class="seccion" id="seccion-reemplazos">

      <div class="page-header">
        <div class="page-title">
          <h1>Gestion de Reemplazos</h1>
          <p>Supervise y asigne coberturas para las ausencias del personal.</p>
        </div>
        <button class="btn-primary-sm" onclick="abrirModalNuevoReemplazo()">
          <svg viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
          Nuevo Reemplazo
        </button>
      </div>

      <div class="cuadricula-estadisticas cuadricula-estadisticas--4col">
        <div class="stat-card">
          <div class="stat-label">Total Sin Asignar</div>
          <div style="display:flex; align-items:baseline; gap:10px;">
            <div class="stat-value"><?= e($portal['reemplazosSinAsignar']) ?></div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Asignados hoy</div>
          <div style="display:flex; align-items:baseline; gap:10px;">
            <div class="stat-value"><?= e(str_pad((string) $portal['reemplazosAsignadosHoy'], 2, '0', STR_PAD_LEFT)) ?></div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Efectividad Cobertura</div>
          <div style="display:flex; align-items:baseline; gap:10px;">
            <div class="stat-value"><?= e($portal['efectividadCobertura']) ?>%</div>
          </div>
        </div>
        <div class="stat-card">
          <div class="stat-label">Preceptores Disponibles</div>
          <div style="display:flex; align-items:center; justify-content:space-between;">
            <div class="stat-value"><?= e(str_pad((string) $portal['preceptoresDisponibles'], 2, '0', STR_PAD_LEFT)) ?></div>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="var(--gris-texto)"><path d="M17 12h-5v5h5v-5zM16 1v2H8V1H6v2H5c-1.11 0-1.99.9-1.99 2L3 19c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2h-1V1h-2zm3 18H5V8h14v11z"/></svg>
          </div>
        </div>
      </div>

      <div class="data-table-container">
        <div class="table-header barra-filtros">
          <select class="filter-input" id="filtro-reemplazos-turno" onchange="filtrarReemplazosPorTurno(this)">
            <option value="">Turno: Todos</option>
            <option value="mañana">Mañana</option>
            <option value="tarde">Tarde</option>
            <option value="vespertino">Vespertino</option>
          </select>
        </div>

        <div class="data-table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>PRECEPTOR TITULAR</th>
                <th>CURSO / DIV</th>
                <th>TURNO</th>
                <th>FECHA</th>
                <th>MOTIVO</th>
                <th>PRIORIDAD</th>
                <th>ESTADO</th>
                <th>ACCIONES</th>
              </tr>
            </thead>
            <tbody>
              <?php if (empty($portal['reemplazos'])): ?>
                <tr><td colspan="8" style="text-align:center;color:var(--gris-texto)">No hay reemplazos registrados.</td></tr>
              <?php else: foreach ($portal['reemplazos'] as $r):
                  $iniciales = mb_strtoupper(mb_substr($r['titular_nombre'], 0, 1) . mb_substr($r['titular_apellido'], 0, 1));
                  $prioridadClase = ['normal' => 'baja', 'alta' => 'normal', 'urgente' => 'critica'][$r['prioridad']] ?? 'normal';
                  $estadoClase = ['sin_asignar' => 'sin-asignar', 'asignado' => 'asignado', 'realizado' => 'completo', 'cancelado' => 'sin-asignar'][$r['estado']] ?? 'sin-asignar';
                  $estadoLabel = ['sin_asignar' => 'Sin Asignar', 'asignado' => 'Asignado', 'realizado' => 'Realizado', 'cancelado' => 'Cancelado'][$r['estado']] ?? ucfirst($r['estado']);
              ?>
                <tr id="reemplazo-row-<?= (int) $r['id'] ?>" data-turno="<?= e($r['turno']) ?>">
                  <td>
                    <div style="display:flex; align-items:center; gap:10px;">
                      <div class="avatar-iniciales"><?= e($iniciales) ?></div>
                      <span><?= e($r['titular_apellido'] . ', ' . $r['titular_nombre']) ?></span>
                    </div>
                  </td>
                  <td><?= e($r['anio']) ?>° <?= e($r['division']) ?>° <?= $r['especialidad_nombre'] ? '- ' . e($r['especialidad_nombre']) : '' ?></td>
                  <td>
                    <?= e(ucfirst($r['turno'])) ?>
                    <div style="font-size:11px; color:var(--gris-texto);"><?= e($r['materia_nombre'] ?: 'Sin materia puntual') ?></div>
                  </td>
                  <td>
                    <strong><?= e(format_date_short_argentina($r['fecha'])) ?></strong>
                    <?php if (in_array($r['estado'], ['sin_asignar', 'asignado'], true)): ?>
                      <div style="font-size:11px; color:<?= $r['urgenciaMinutos'] < 0 ? 'var(--rojo)' : 'var(--gris-texto)' ?>; font-weight:<?= $r['urgenciaMinutos'] < 0 ? '700' : '400' ?>">
                        <?= e($r['horaClase']) ?> hs — <?= e($r['urgenciaTexto']) ?>
                      </div>
                    <?php endif; ?>
                  </td>
                  <td><?= e($r['motivo'] ?: '—') ?></td>
                  <td><span class="prioridad prioridad--<?= e($prioridadClase) ?>"><?= e(ucfirst($r['prioridad'])) ?></span></td>
                  <td id="reemplazo-estado-<?= (int) $r['id'] ?>"><span class="indicador-estado indicador-estado--<?= e($estadoClase) ?>"><?= e($estadoLabel) ?></span></td>
                  <td id="reemplazo-acciones-<?= (int) $r['id'] ?>">
                    <?php if ($r['estado'] === 'sin_asignar'): ?>
                      <button class="btn-outline" style="padding:6px 12px;font-size:12px"
                        onclick="abrirModalAsignar(<?= (int) $r['id'] ?>)">
                        Asignar
                      </button>
                      <button class="btn-accion btn-accion--rechazar" title="Cancelar reemplazo" onclick="cancelarReemplazo(<?= (int) $r['id'] ?>)">
                        <svg viewBox="0 0 24 24" width="16" height="16"><path d="M12 2C6.47 2 2 6.47 2 12s4.47 10 10 10 10-4.47 10-10S17.53 2 12 2zm5 13.59L15.59 17 12 13.41 8.41 17 7 15.59 10.59 12 7 8.41 8.41 7 12 10.59 15.59 7 17 8.41 13.41 12 17 15.59z"/></svg>
                      </button>
                    <?php elseif ($r['estado'] === 'asignado'): ?>
                      <div style="font-size:12px;color:var(--gris-texto); margin-bottom:6px;">
                        Cubre: <?= e($r['reemplazante_apellido'] . ', ' . $r['reemplazante_nombre']) ?>
                      </div>
                      <button class="btn-outline" style="padding:6px 12px;font-size:12px;margin-right:6px;" title="Marcar como realizado" onclick="marcarRealizadoReemplazo(<?= (int) $r['id'] ?>)">
                        Realizado
                      </button>
                      <button class="btn-accion btn-accion--rechazar" title="Cancelar reemplazo" onclick="cancelarReemplazo(<?= (int) $r['id'] ?>)">
                        <svg viewBox="0 0 24 24" width="16" height="16"><path d="M12 2C6.47 2 2 6.47 2 12s4.47 10 10 10 10-4.47 10-10S17.53 2 12 2zm5 13.59L15.59 17 12 13.41 8.41 17 7 15.59 10.59 12 7 8.41 8.41 7 12 10.59 15.59 7 17 8.41 13.41 12 17 15.59z"/></svg>
                      </button>
                    <?php else: ?>
                      <span style="font-size:12px;color:var(--gris-texto)">—</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>

        <div class="pagination-bar">
          <span class="pagination-summary">Mostrando <?= e(count($portal['reemplazos'])) ?> de <?= e($portal['reemplazosTotal']) ?> reemplazos</span>
        </div>
      </div>
    </section>

    <!-- ===== ASISTENCIA INSTITUCIONAL ===== -->
    <section class="seccion" id="seccion-asistencia">
      <div class="page-header">
        <div class="page-title">
          <h1>Asistencia Institucional</h1>
          <p>Presentismo de toda la escuela por curso y por día.</p>
        </div>
      </div>

      <div class="cuadricula-5col">
        <div class="stat-card">
          <div class="stat-label">PRESENTES</div>
          <div class="stat-value"><?= e($portal['presentes']) ?></div>
          <div class="stat-desc">Total histórico</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">AUSENTES</div>
          <div class="stat-value"><?= e($portal['ausentes']) ?></div>
          <div class="stat-desc">Sin justificar</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">TARDE</div>
          <div class="stat-value"><?= e($portal['llegadasTarde']) ?></div>
          <div class="stat-desc">Ingresos fuera de hora</div>
        </div>
        <div class="stat-card">
          <div class="stat-label">JUSTIFICADOS</div>
          <div class="stat-value"><?= e($portal['justificaciones']) ?></div>
          <div class="stat-desc">Con certificacion</div>
        </div>
        <div class="stat-card accent">
          <div class="stat-label">ASISTENCIA GRAL.</div>
          <div class="stat-value"><?= e($portal['statsGenerales']['asistencia_general']) ?>%</div>
          <div class="barra-progreso"><div class="barra-progreso__relleno" style="width:<?= e($portal['statsGenerales']['asistencia_general']) ?>%;"></div></div>
        </div>
      </div>

      <div class="data-table-container">
        <div class="table-header barra-filtros">
          <select class="filter-input" id="filtro-asistencia-anio">
            <option value="">Todos los Cursos</option>
            <?php foreach (array_unique(array_column($portal['cursosTodos'], 'anio')) as $anioOpt): ?>
              <option value="<?= e($anioOpt) ?>"><?= e($anioOpt) ?>°</option>
            <?php endforeach; ?>
          </select>
          <select class="filter-input" id="filtro-asistencia-division">
            <option value="">Todas las Divisiones</option>
            <?php foreach (array_unique(array_column($portal['cursosTodos'], 'division')) as $divOpt): ?>
              <option value="<?= e($divOpt) ?>"><?= e($divOpt) ?>°</option>
            <?php endforeach; ?>
          </select>
          <input type="date" class="filter-input" id="filtro-asistencia-fecha" style="padding-right: 12px; appearance: auto;">
          <div class="barra-filtros__acciones-derecha">
            <button class="btn-primary-sm" onclick="actualizarAsistenciaInstitucional()">
              <svg viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
              ACTUALIZAR
            </button>
          </div>
        </div>

        <div class="data-table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th>CURSO / DIV</th>
                <th>FECHA &amp; HORA</th>
                <th>PRECEPTOR</th>
                <th>P / A / T / J</th>
                <th>ESTADO</th>
                <th>ACCIONES</th>
              </tr>
            </thead>
            <tbody id="asistencia-institucional-tbody">
              <?php $registrosAsistencia = $portal['registrosAsistencia']; require __DIR__ . '/_partial_asistencia_rows.php'; ?>
            </tbody>
          </table>
        </div>

        <div class="pagination-bar">
          <span class="pagination-summary">Mostrando <?= e(count($portal['registrosAsistencia'])) ?> registros recientes</span>
        </div>
      </div>
    
      <div class="data-table-container tarjeta-asistencia-cursos" id="tarjeta-asistencia-cursos">
        <div class="tarjeta-asistencia-cursos__cabecera">
          <h3>Asistencia por curso</h3>
          <p>Ciclo lectivo <?= e((string) Matricula::cicloLectivoActual()) ?>, hasta hoy. Asistencia = (días con clase − faltas) / días con clase, sumando los alumnos del curso.</p>
        </div>
        <?php if (empty($portal['asistenciaCursos'])): ?>
          <div class="estado-vacio">Todavía no hay tomas de asistencia en este ciclo lectivo.</div>
        <?php else: ?>
          <div class="data-table-scroll">
            <table class="data-table" id="tabla-asistencia-cursos">
              <thead><tr><th>CURSO</th><th>ESPECIALIDAD</th><th>DÍAS CON CLASE</th><th>ALUMNOS</th><th>FALTAS</th><th>ASISTENCIA</th></tr></thead>
              <tbody>
                <?php foreach ($portal['asistenciaCursos'] as $ac): ?>
                  <tr data-curso="<?= (int) $ac['curso_id'] ?>">
                    <td><strong><?= e($ac['division'] . '°') ?></strong></td>
                    <td><?= e($ac['especialidad'] ?? '—') ?></td>
                    <td><?= e((string) $ac['dias_con_clase']) ?></td>
                    <td><?= e((string) $ac['alumnos']) ?></td>
                    <td><?= e(formato_numero($ac['faltas'])) ?></td>
                    <td class="<?= $ac['porcentaje'] < 75 ? 'texto-rojo' : '' ?>"><strong><?= e(formato_numero($ac['porcentaje'], 1)) ?>%</strong></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="data-table-container" style="margin-top:20px; padding:16px 20px;">
        <div style="font-weight:700; margin-bottom:6px;">Turnos sin toma de asistencia (últimos 30 días)</div>
        <div style="font-size:12px; color:var(--gris-texto); margin-bottom:10px;">Bloques (turno principal o contraturno) con clases según el horario pero sin asistencia tomada. Se muestran como "Sin toma", no como presentes ni como 0 faltas.</div>
        <?php if (empty($portal['bloquesSinToma'])): ?>
          <div style="font-size:13px; color:var(--gris-texto);">No hay turnos sin toma.</div>
        <?php else: ?>
          <div class="data-table-scroll">
            <table class="data-table">
              <thead><tr><th>CURSO</th><th>FECHA</th><th>TURNO</th><th>ALUMNOS</th><th>ESTADO</th></tr></thead>
              <tbody>
                <?php foreach ($portal['bloquesSinToma'] as $b): ?>
                  <tr>
                    <td><?= e($b['anio'] . '° ' . $b['division'] . '°') ?></td>
                    <td><?= e(format_date_short_argentina($b['fecha'])) ?></td>
                    <td><?= e(ucfirst($b['turno'])) ?></td>
                    <td><?= e((string) $b['alumnos']) ?></td>
                    <td><span class="indicador-estado indicador-estado--sin-asignar">Sin toma</span></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- ===== CORRECCIONES (meses cerrados y justificaciones fuera de término) ===== -->
    <section class="seccion" id="seccion-correcciones">
      <div class="page-header">
        <div class="page-title">
          <h1>Correcciones de asistencia</h1>
          <p>La Dirección corrige los registros de meses cerrados, anula registros mal tomados y resuelve las justificaciones fuera de término. Todo queda en la auditoría.</p>
        </div>
      </div>

      <div class="data-table-container" style="padding:16px 20px; margin-bottom:20px;" id="bandeja-justificaciones-fuera-termino">
        <div style="font-weight:700; margin-bottom:4px;">Justificaciones fuera de término</div>
        <div style="font-size:12px; color:var(--gris-texto); margin-bottom:12px;">Quedaron pendientes cuando se cerró el mes de la ausencia: el preceptor ya no puede resolverlas. Al aprobar, la ausencia pasa a "justificado".</div>
        <?php if (empty($portal['justificacionesFueraDeTermino'])): ?>
          <div style="font-size:13px; color:var(--gris-texto);" id="justificaciones-ft-vacio">No hay justificaciones fuera de término.</div>
        <?php else: ?>
          <div class="data-table-scroll">
            <table class="data-table">
              <thead><tr><th>FECHA</th><th>ALUMNO</th><th>CURSO / MATERIA</th><th>MOTIVO</th><th>ENVIADA POR</th><th>ACCIONES</th></tr></thead>
              <tbody>
                <?php $tiposJust = ['medica' => 'Médica', 'personal' => 'Personal', 'academica' => 'Académica', 'otro' => 'Otro'];
                foreach ($portal['justificacionesFueraDeTermino'] as $j): ?>
                  <tr id="justificacion-ft-<?= (int) $j['id'] ?>">
                    <td><?= e(date('d/m/Y', strtotime($j['fecha']))) ?></td>
                    <td><?= e($j['alumno_apellido'] . ', ' . $j['alumno_nombre']) ?></td>
                    <td><?= e($j['anio'] . '° ' . $j['division'] . '° – ' . $j['materia_nombre']) ?></td>
                    <td><?= e($tiposJust[$j['tipo']] ?? (string) $j['tipo']) ?>: <?= e($j['motivo']) ?></td>
                    <td><?= e($j['enviado_apellido'] . ', ' . $j['enviado_nombre']) ?></td>
                    <td class="acciones-justificacion-ft" style="white-space:nowrap;">
                      <button class="btn-primary-sm" style="padding:6px 12px;" onclick="resolverJustificacionFT(<?= (int) $j['id'] ?>, 'aprobar')">Aprobar</button>
                      <button class="btn-outline" style="padding:6px 12px;" onclick="resolverJustificacionFT(<?= (int) $j['id'] ?>, 'rechazar')">Rechazar</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="data-table-container">
        <div style="padding:16px 20px 0;">
          <div style="font-weight:700; margin-bottom:4px;">Registros de asistencia</div>
          <div style="font-size:12px; color:var(--gris-texto);">Elegí el curso y, si querés, la fecha. Los registros de meses abiertos los corrige el preceptor; acá se corrigen los de meses cerrados. Se puede anular cualquier registro.</div>
        </div>
        <div class="table-header barra-filtros">
          <select class="filter-input" id="correcciones-curso">
            <option value="">Elegí un curso</option>
            <?php foreach ($portal['cursosTodos'] as $c): ?>
              <option value="<?= (int) $c['id'] ?>"><?= e($c['anio'] . '° ' . $c['division'] . '°') ?></option>
            <?php endforeach; ?>
          </select>
          <input type="date" class="filter-input" id="correcciones-fecha" style="padding-right: 12px; appearance: auto;">
          <div class="barra-filtros__acciones-derecha">
            <button class="btn-primary-sm" id="btn-buscar-correcciones" onclick="buscarRegistrosCorreccion()">BUSCAR</button>
          </div>
        </div>
        <div class="data-table-scroll">
          <table class="data-table">
            <thead><tr><th>FECHA</th><th>MATERIA</th><th>PRECEPTOR</th><th>ESTADO</th><th>ACCIONES</th></tr></thead>
            <tbody id="correcciones-tbody">
              <tr><td colspan="5" style="text-align:center;color:var(--gris-texto)">Elegí un curso para ver sus registros.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ===== COMUNICADOS (los publica el Directivo) ===== -->
    <section class="seccion" id="seccion-comunicados">
      <div class="page-header">
        <div class="page-title">
          <h1>Comunicados</h1>
          <p>Avisos institucionales para la comunidad: los ven los roles que elijas mientras estén activos y vigentes.</p>
        </div>
        <button type="button" class="btn-primary-sm" onclick="abrirModalComunicado(null)">Nuevo comunicado</button>
      </div>

      <div class="stats-grid comunicados-stats">
        <div class="stat-card"><div class="stat-label">Total</div><div class="stat-value" id="com-total">0</div></div>
        <div class="stat-card"><div class="stat-label">Activos y vigentes</div><div class="stat-value texto-verde" id="com-activos">0</div></div>
        <div class="stat-card"><div class="stat-label">Inactivos, vencidos o programados</div><div class="stat-value texto-gris" id="com-inactivos">0</div></div>
      </div>

      <div class="data-table-container">
        <div class="filtros-comunicados">
          <select id="filtro-com-estado" class="filter-input" onchange="renderComunicados()" aria-label="Estado">
            <option value="">Todos los estados</option>
            <option value="activo">Activos</option>
            <option value="inactivo">Inactivos</option>
            <option value="vencido">Vencidos</option>
            <option value="programado">Programados</option>
          </select>
          <select id="filtro-com-prioridad" class="filter-input" onchange="renderComunicados()" aria-label="Prioridad">
            <option value="">Todas las prioridades</option>
            <option value="normal">Normal</option>
            <option value="alta">Alta</option>
            <option value="urgente">Urgente</option>
          </select>
          <input type="text" id="filtro-com-texto" class="filter-input filtros-comunicados__buscar" placeholder="Buscar por título o mensaje" oninput="renderComunicados()">
        </div>
        <div class="data-table-scroll">
          <table class="data-table">
            <thead>
              <tr>
                <th class="th-tabla">Comunicado</th>
                <th class="th-tabla">Destinatarios</th>
                <th class="th-tabla">Prioridad</th>
                <th class="th-tabla">Vigencia</th>
                <th class="th-tabla">Estado</th>
                <th class="th-tabla al-derecha">Acciones</th>
              </tr>
            </thead>
            <tbody id="tabla-comunicados"></tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ===== NOTIFICACIONES ===== -->
    <section class="seccion" id="seccion-notificaciones">
      <div class="page-header">
        <div class="page-title">
          <h1>Notificaciones</h1>
          <p>Avisos del sistema para la Dirección.</p>
        </div>
      </div>

      <div class="data-table-container">
        <div class="tabs-notificaciones">
          <button class="tab-notif tab-notif--activo">Todas <span class="tab-notif__conteo"><?= e(count($portal['notificaciones'])) ?></span></button>
        </div>

        <div class="lista-notificaciones">
          <?php if (empty($portal['notificaciones'])): ?>
            <div style="padding:20px;color:var(--gris-texto);text-align:center;">Sin notificaciones.</div>
          <?php else: foreach ($portal['notificaciones'] as $n):
              $leida = (bool) $n['leida'];
              $tipoInfo = [
                'alerta' => ['clase' => 'sistema', 'label' => 'Alerta', 'icono' => 'rojo'],
                'aviso' => ['clase' => 'asistencia', 'label' => 'Aviso', 'icono' => 'gris'],
                'recordatorio' => ['clase' => 'reemplazo', 'label' => 'Recordatorio', 'icono' => 'gris'],
              ][$n['tipo']] ?? ['clase' => 'sistema', 'label' => ucfirst($n['tipo']), 'icono' => 'gris'];
          ?>
            <div class="item-notificacion" <?= $leida ? 'style="background-color: #fafafa;"' : 'style="cursor:pointer"' ?> <?= $leida ? '' : 'onclick="marcarNotificacionLeida(' . (int) $n['id'] . ', this)"' ?>>
              <div class="item-notificacion__punto-lectura <?= $leida ? 'item-notificacion__punto-lectura--leida' : 'item-notificacion__punto-lectura--no-leida' ?>"></div>
              <div class="item-notificacion__icono-contenedor item-notificacion__icono-contenedor--<?= $tipoInfo['icono'] === 'rojo' ? 'rojo-claro' : 'gris' ?>">
                <svg viewBox="0 0 24 24" fill="<?= $tipoInfo['icono'] === 'rojo' ? 'var(--rojo)' : 'var(--gris-texto)' ?>"><path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.64-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.63 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/></svg>
              </div>
              <div class="item-notificacion__cuerpo">
                <div class="item-notificacion__tipo item-notificacion__tipo--<?= e($tipoInfo['clase']) ?>"><?= e($tipoInfo['label']) ?></div>
                <div class="item-notificacion__titulo"><?= e($n['titulo']) ?></div>
                <div class="item-notificacion__descripcion"><?= e($n['contenido']) ?></div>
              </div>
              <div class="item-notificacion__tiempo"><?= e(format_date_short_argentina($n['created_at'])) ?></div>
            </div>
          <?php endforeach; endif; ?>
        </div>
      </div>
    </section>

    <!-- ===== MENSAJES INSTITUCIONALES ===== -->
    <section class="seccion" id="seccion-mensajes">
      <div class="page-header">
        <div class="page-title">
          <h1>Mensajes Institucionales</h1>
          <p>Conversaciones con Administración.</p>
        </div>
      </div>

      <div class="msg-layout" id="bandeja-layout">
        <div class="msg-sidebar">
          <div class="msg-sidebar-header">
            <div class="msg-sidebar-fila">
              <div class="msg-sidebar-title">Bandeja de Entrada</div>
              <?php if (!empty($portal['adminsContacto'])): ?>
                <button type="button" class="btn-primary-sm btn-sm" onclick="abrirModalNuevoMensajeDirectivo()">Nuevo mensaje</button>
              <?php endif; ?>
            </div>
            <input type="text" class="filter-input msg-buscar" placeholder="Buscar conversación..." oninput="filtrarBandejaDirectivo(this.value)">
          </div>
          <div class="msg-lista" id="bandeja-lista"></div>
        </div>
        <div class="msg-panel">
          <div class="msg-no-selection" id="bandeja-vacio">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/></svg>
            Seleccioná una conversación
          </div>
          <div class="msg-chat" id="bandeja-chat" style="display:none;">
            <div class="msg-panel-header">
              <div>
                <div class="msg-panel-from" id="bandeja-cabecera"></div>
                <div class="msg-panel-sub" id="bandeja-subtitulo"></div>
              </div>
              <button type="button" class="btn-outline btn-sm msg-volver" onclick="cerrarChatDirectivo()" aria-label="Volver a la bandeja">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 18l-6-6 6-6"/></svg> Volver
              </button>
            </div>
            <div class="msg-panel-body" id="bandeja-mensajes"></div>
            <div class="msg-input-row">
              <textarea class="msg-input" id="bandeja-texto" rows="2" maxlength="5000" placeholder="Escribí un mensaje..."></textarea>
              <button type="button" class="btn-primary-sm" id="btn-bandeja-enviar" onclick="enviarMensajeDirectivo()" aria-label="Enviar">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
              </button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ===== PERFIL ===== -->
    <section class="seccion" id="seccion-perfil">
      <div class="page-header">
        <div class="page-title">
          <h1>Mi Perfil</h1>
          <p>Tus datos de usuario y el acceso al sistema.</p>
        </div>
      </div>

      <div class="tarjeta-comun">
        <div class="profile-top">
          <div class="profile-avatar">
            <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
          </div>
          <div>
            <div class="profile-name perfil-nombre"><?= e($nombre_completo) ?></div>
            <div class="profile-tags">
              <span class="status-badge info">Directivo Institucional</span>
              <span class="status-badge inactive">DNI: <?= e($dni !== "" ? $dni : "No informado") ?></span>
            </div>
          </div>
        </div>
        <div class="profile-actions">
          <button type="button" class="btn-primary-sm" onclick="abrirModalPerfil()">Editar Perfil</button>
          <form method="POST" action="index.php" class="js-logout-form">
            <input type="hidden" name="action" value="logout">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="btn-danger">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
              Cerrar Sesión
            </button>
          </form>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Correo Electrónico</div>
          <div class="profile-data-val" data-perfil="email"><?= e($email ?: '—') ?></div>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Teléfono de Contacto</div>
          <div class="profile-data-val" data-perfil="telefono"><?= e(($usuario['telefono'] ?? '') !== '' ? $usuario['telefono'] : '—') ?></div>
        </div>
        <div class="profile-data-row">
          <div class="profile-data-label">Último Acceso</div>
          <div class="profile-data-val"><?= !empty($usuario['ultimo_acceso']) ? e(format_date_short_argentina($usuario['ultimo_acceso']) . ', ' . date('H:i', strtotime($usuario['ultimo_acceso']))) : '—' ?></div>
        </div>
      </div>
    </section>

</div>
</main>
</div>



</div>

<script>
  // Datos reales del gráfico de presentismo (Reporte::getPresentismoPorDivision),
  // reemplazan los arrays hardcodeados que tenía directivo.js.
  window.SERVER_DATA = <?php
    $etiquetas = array_map(fn($d) => $d['division'], $portal['graficoManana']);
    $presentesManana = array_map(fn($d) => (int) $d['presentes'], $portal['graficoManana']);
    $ausentesManana = array_map(fn($d) => (int) $d['ausentes'], $portal['graficoManana']);
    $porTarde = [];
    foreach ($portal['graficoTarde'] as $d) $porTarde[$d['division']] = $d;
    $presentesTarde = array_map(fn($div) => (int) ($porTarde[$div]['presentes'] ?? 0), $etiquetas);
    $ausentesTarde = array_map(fn($div) => (int) ($porTarde[$div]['ausentes'] ?? 0), $etiquetas);
    echo json_encode([
      'etiquetas' => $etiquetas,
      'presentesManana' => $presentesManana,
      'ausentesManana' => $ausentesManana,
      'presentesTarde' => $presentesTarde,
      'ausentesTarde' => $ausentesTarde,
      'csrfToken' => csrf_token(),
      'conversaciones' => $portal['conversaciones'],
      'comunicados' => $portal['comunicados'],
      'hoy' => date('Y-m-d'),
      'ultimaNotifId' => !empty($portal['notificaciones']) ? max(array_map(fn($n) => (int) $n['id'], $portal['notificaciones'])) : 0,
      'usuario' => [
        'nombre' => $nombre,
        'apellido' => $apellido,
        'email' => $email,
        'telefono' => $usuario['telefono'] ?? '',
      ],
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
  ?>;
</script>
<script src="../public/assets/js/polling.js?v=3"></script>
<script src="../public/assets/js/directivo.js?v=17"></script>
