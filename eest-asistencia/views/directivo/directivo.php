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
<link rel="stylesheet" href="../public/assets/css/directivo.css?v=2">
<link rel="shortcut icon" href="../public/assets/img/logo.webp" type="image/x-icon">
<div id="directivo-portal-root">

<!-- Notificaciones propias (reemplaza alert()/confirm() del navegador) -->
<div id="toast-container" class="toast-container"></div>

<!-- Overlay para mobile -->
<div class="overlay-sidebar" id="overlay-sidebar" onclick="cerrarSidebar()"></div>

<!-- Modal: motivo de rechazo de una solicitud -->
<div class="modal-overlay-directivo" id="modal-rechazo-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Rechazar solicitud</div>
    <div class="modal-directivo__campo">
      <label for="rechazo-motivo">Motivo del rechazo</label>
      <textarea id="rechazo-motivo" rows="3" placeholder="Explicá brevemente por qué se rechaza..."></textarea>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalRechazo()">Cancelar</button>
      <button class="boton-primario" style="background:var(--rojo)" onclick="confirmarRechazoSolicitud()">Rechazar</button>
    </div>
  </div>
</div>

<!-- Modal: aprobar solicitud (alumno: confirmar/corregir curso) -->
<div class="modal-overlay-directivo" id="modal-aprobar-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo" id="aprobar-titulo">Aprobar solicitud</div>
    <div id="aprobar-texto" style="font-size:14px;color:var(--gris-texto);margin-bottom:12px;"></div>
    <div class="modal-directivo__campo" id="aprobar-campo-curso">
      <label for="aprobar-curso">Curso en el que se matricula</label>
      <select id="aprobar-curso">
        <option value="">Elegí un curso...</option>
        <?php foreach ($portal['cursosActivos'] as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= e($c['etiqueta']) ?></option>
        <?php endforeach; ?>
      </select>
      <div id="aprobar-curso-pedido" style="font-size:12px;color:var(--gris-texto);margin-top:6px;"></div>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalAprobar()">Cancelar</button>
      <button class="boton-primario" id="btn-confirmar-aprobar" onclick="confirmarAprobarSolicitud()">Aprobar</button>
    </div>
  </div>
</div>

<!-- Modal: código de primer acceso del Padre/Tutor (se muestra una sola vez) -->
<div class="modal-overlay-directivo" id="modal-codigo-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Código de primer acceso</div>
    <div style="font-size:14px;color:var(--gris-texto);margin-bottom:10px;">
      Entregale este código al Padre/Tutor (<strong id="codigo-tutor-email"></strong>). Lo usa junto con su email y su DNI en la pantalla <strong>Primer acceso</strong> para crear su contraseña.
    </div>
    <div id="codigo-tutor-valor" style="font-size:34px;font-weight:800;letter-spacing:8px;text-align:center;color:var(--azul-oscuro, #1A2B4C);padding:14px 0;border:2px dashed #dfe3e8;border-radius:10px;margin-bottom:10px;"></div>
    <div id="codigo-tutor-info" style="font-size:12px;color:var(--gris-texto);margin-bottom:6px;"></div>
    <div style="font-size:12px;color:var(--gris-texto);">Por seguridad no se vuelve a mostrar. Si se pierde, generá uno nuevo desde la solicitud aprobada.</div>
    <div class="modal-directivo__acciones">
      <button class="boton-primario" onclick="cerrarModalCodigo()">Listo</button>
    </div>
  </div>
</div>

<!-- Modal: acta de inasistencias realizada -->
<div class="modal-overlay-directivo" id="modal-acta-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Acta de inasistencias</div>
    <div id="acta-texto" style="font-size:14px;color:var(--gris-texto);margin-bottom:12px;"></div>
    <div class="modal-directivo__campo">
      <label for="acta-observaciones">Observaciones (opcional)</label>
      <textarea id="acta-observaciones" rows="2" maxlength="500" placeholder="Ej: acta N° 12, firmada por el tutor"></textarea>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalActa()">Cancelar</button>
      <button class="boton-primario" id="btn-confirmar-acta" onclick="confirmarActa()">Marcar realizada</button>
    </div>
  </div>
</div>

<!-- Modal: nuevo mensaje institucional -->
<div class="modal-overlay-directivo" id="modal-nuevo-msg-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Nuevo mensaje a Administración</div>
    <div class="modal-directivo__campo">
      <label for="nuevo-msg-admin">Destinatario</label>
      <select id="nuevo-msg-admin">
        <?php foreach ($portal['adminsContacto'] as $ad): ?>
          <option value="<?= (int) $ad['id'] ?>"><?= e($ad['apellido'] . ', ' . $ad['nombre']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="modal-directivo__campo">
      <label for="nuevo-msg-texto">Mensaje</label>
      <textarea id="nuevo-msg-texto" rows="4" maxlength="5000"></textarea>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalNuevoMensajeDirectivo()">Cancelar</button>
      <button class="boton-primario" id="btn-nuevo-msg" onclick="enviarNuevoMensajeDirectivo()">Enviar</button>
    </div>
  </div>
</div>

<!-- Modal: asignar preceptor a un reemplazo -->
<div class="modal-overlay-directivo" id="modal-asignar-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Asignar reemplazo</div>
    <div class="modal-directivo__campo">
      <label for="asignar-preceptor-select">Preceptor disponible</label>
      <select id="asignar-preceptor-select"><option value="">Cargando...</option></select>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalAsignar()">Cancelar</button>
      <button class="boton-primario" id="btn-confirmar-asignar" onclick="confirmarAsignarReemplazo()">Asignar</button>
    </div>
  </div>
</div>

<!-- Modal: corregir un registro (mes cerrado) -->
<div class="modal-overlay-directivo" id="modal-correccion-overlay" style="display:none;">
  <div class="modal-directivo" style="max-width:640px;">
    <div class="modal-directivo__titulo" id="correccion-titulo">Corregir registro</div>
    <div style="max-height:45vh; overflow-y:auto; margin-bottom:12px;" id="correccion-alumnos"></div>
    <div class="modal-directivo__campo">
      <label for="correccion-motivo">Motivo de la corrección (obligatorio)</label>
      <textarea id="correccion-motivo" rows="3" placeholder="Por ejemplo: la preceptora informó que el alumno estaba presente."></textarea>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalDirectivo('modal-correccion-overlay')">Cancelar</button>
      <button class="boton-primario" id="btn-guardar-correccion" onclick="guardarCorreccion()">Guardar corrección</button>
    </div>
  </div>
</div>

<!-- Modal: anular un registro -->
<div class="modal-overlay-directivo" id="modal-anulacion-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Anular registro</div>
    <p style="font-size:13px; color:var(--gris-texto); margin:0 0 12px;">El registro deja de contar para las faltas. Queda en la auditoría con el motivo.</p>
    <div class="modal-directivo__campo">
      <label for="anulacion-motivo">Motivo (obligatorio)</label>
      <textarea id="anulacion-motivo" rows="3" placeholder="Por ejemplo: se tomó en el curso equivocado."></textarea>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalDirectivo('modal-anulacion-overlay')">Cancelar</button>
      <button class="boton-primario" style="background:var(--rojo)" id="btn-confirmar-anulacion" onclick="confirmarAnulacion()">Anular</button>
    </div>
  </div>
</div>

<!-- Modal: editar perfil -->
<div class="modal-overlay-directivo" id="modal-perfil-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Editar perfil</div>
    <div class="modal-directivo__campo">
      <label for="perfil-nombre">Nombre</label>
      <input type="text" id="perfil-nombre">
    </div>
    <div class="modal-directivo__campo">
      <label for="perfil-apellido">Apellido</label>
      <input type="text" id="perfil-apellido">
    </div>
    <div class="modal-directivo__campo">
      <label for="perfil-email">Correo electrónico</label>
      <input type="email" id="perfil-email">
    </div>
    <div class="modal-directivo__campo">
      <label for="perfil-telefono">Teléfono de contacto</label>
      <input type="text" id="perfil-telefono">
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalPerfil()">Cancelar</button>
      <button class="boton-primario" id="btn-guardar-perfil" onclick="guardarPerfilDirectivo()">Guardar</button>
    </div>
  </div>
</div>

<!-- Modal: nuevo reemplazo -->
<div class="modal-overlay-directivo" id="modal-nuevo-reemplazo-overlay" style="display:none;">
  <div class="modal-directivo">
    <div class="modal-directivo__titulo">Nuevo reemplazo</div>
    <div class="modal-directivo__campo">
      <label for="nr-fecha">Fecha</label>
      <input type="date" id="nr-fecha" value="<?= e(date('Y-m-d')) ?>" onchange="onCambioFechaOCursoNuevoReemplazo()">
    </div>
    <div class="modal-directivo__campo">
      <label for="nr-curso">Curso</label>
      <select id="nr-curso" onchange="onCambioFechaOCursoNuevoReemplazo()">
        <option value="">Elegí un curso...</option>
        <?php foreach ($portal['cursosTodos'] as $c): ?>
          <option value="<?= (int) $c['id'] ?>"><?= e($c['anio']) ?>° <?= e($c['division']) ?>°</option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="modal-directivo__campo">
      <label for="nr-materia">Materia / horario agendado ese día</label>
      <select id="nr-materia"><option value="">Elegí primero fecha y curso...</option></select>
    </div>
    <div class="modal-directivo__campo">
      <label for="nr-preceptor">Preceptor titular (ausente)</label>
      <select id="nr-preceptor"><option value="">Elegí primero fecha y curso...</option></select>
    </div>
    <div class="modal-directivo__campo">
      <label for="nr-prioridad">Prioridad</label>
      <select id="nr-prioridad">
        <option value="normal">Normal</option>
        <option value="alta">Alta</option>
        <option value="urgente">Urgente</option>
      </select>
    </div>
    <div class="modal-directivo__campo">
      <label for="nr-motivo">Motivo</label>
      <textarea id="nr-motivo" rows="2" placeholder="Ej: licencia médica, capacitación..."></textarea>
    </div>
    <div class="modal-directivo__acciones">
      <button class="boton-secundario" onclick="cerrarModalNuevoReemplazo()">Cancelar</button>
      <button class="boton-primario" id="btn-crear-reemplazo" onclick="confirmarNuevoReemplazo()">Crear</button>
    </div>
  </div>
</div>

<!-- Barra lateral -->
<aside class="barra-lateral" id="barra-lateral">
  <div class="barra-lateral__encabezado">
    <img id="nav-dashboard" onclick="showView('dashboard')" class="b" src="../public/assets/img/logo.webp" alt="">
    <div>
      <div class="barra-lateral__titulo">EEST N°1</div>
      <div class="barra-lateral__subtitulo">Eduardo Ader</div>
    </div>
  </div>

  <nav class="barra-lateral__nav">
    <button class="nav__item nav__item--activo" data-seccion="dashboard" onclick="mostrarSeccion('dashboard', this)">
      <svg viewBox="0 0 24 24"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
      Dashboard
    </button>
    <button class="nav__item" data-seccion="solicitudes" onclick="mostrarSeccion('solicitudes', this)">
      <svg viewBox="0 0 24 24"><path d="M15 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm-9-2V7H4v3H1v2h3v3h2v-3h3v-2H6zm9 4c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
      Solicitudes de Acceso
      <span class="nav__contador" id="nav-contador-solicitudes" style="<?= ($portal['pendientesAlumnos'] ?? 0) > 0 ? '' : 'display:none' ?>"><?= (int) ($portal['pendientesAlumnos'] ?? 0) ?></span>
    </button>
    <button class="nav__item" data-seccion="vinculaciones" onclick="mostrarSeccion('vinculaciones', this)">
      <svg viewBox="0 0 24 24"><path d="M3.9 12c0-1.71 1.39-3.1 3.1-3.1h4V7H7c-2.76 0-5 2.24-5 5s2.24 5 5 5h4v-1.9H7c-1.71 0-3.1-1.39-3.1-3.1zM8 13h8v-2H8v2zm9-6h-4v1.9h4c1.71 0 3.1 1.39 3.1 3.1s-1.39 3.1-3.1 3.1h-4V17h4c2.76 0 5-2.24 5-5s-2.24-5-5-5z"/></svg>
      Vinculaciones
      <span class="nav__contador" id="nav-contador-vinculaciones" style="<?= ($portal['pendientesVinculacion'] ?? 0) > 0 ? '' : 'display:none' ?>"><?= (int) ($portal['pendientesVinculacion'] ?? 0) ?></span>
    </button>
    <button class="nav__item" data-seccion="reemplazos" onclick="mostrarSeccion('reemplazos', this)">
      <svg viewBox="0 0 24 24"><path d="M16 11c1.66 0 2.99-1.34 2.99-3S17.66 5 16 5c-1.66 0-3 1.34-3 3s1.34 3 3 3zm-8 0c1.66 0 2.99-1.34 2.99-3S9.66 5 8 5C6.34 5 5 6.34 5 8s1.34 3 3 3zm0 2c-2.33 0-7 1.17-7 3.5V19h14v-2.5c0-2.33-4.67-3.5-7-3.5zm8 0c-.29 0-.62.02-.97.05 1.16.84 1.97 1.97 1.97 3.45V19h6v-2.5c0-2.33-4.67-3.5-7-3.5z"/></svg>
      Reemplazos
    </button>
    <button class="nav__item" data-seccion="asistencia" onclick="mostrarSeccion('asistencia', this)">
      <svg viewBox="0 0 24 24"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 3c1.93 0 3.5 1.57 3.5 3.5S13.93 13 12 13s-3.5-1.57-3.5-3.5S10.07 6 12 6zm7 13H5v-.23c0-.62.28-1.2.76-1.58C7.47 15.82 9.64 15 12 15s4.53.82 6.24 2.19c.48.38.76.97.76 1.58V19z"/></svg>
      Asistencia Institucional
    </button>
    <button class="nav__item" data-seccion="correcciones" onclick="mostrarSeccion('correcciones', this)">
      <svg viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04a1 1 0 0 0 0-1.41l-2.34-2.34a1 1 0 0 0-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
      Correcciones
      <span class="nav__contador" id="nav-contador-correcciones" style="<?= count($portal['justificacionesFueraDeTermino']) > 0 ? '' : 'display:none' ?>"><?= count($portal['justificacionesFueraDeTermino']) ?></span>
    </button>
    <button class="nav__item" data-seccion="alertas" onclick="mostrarSeccion('alertas', this)">
      <svg viewBox="0 0 24 24"><path d="M1 21h22L12 2 1 21zm12-3h-2v-2h2v2zm0-4h-2v-4h2v4z"/></svg>
      Alertas y Telecomunicados
    </button>
    <button class="nav__item" data-seccion="notificaciones" onclick="mostrarSeccion('notificaciones', this)">
      <svg viewBox="0 0 24 24"><path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.64-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.63 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/></svg>
      Notificaciones
      <span class="nav__contador" id="nav-contador-notificaciones" style="<?= ($portal['notifNoLeidas'] ?? 0) > 0 ? '' : 'display:none' ?>"><?= (int) ($portal['notifNoLeidas'] ?? 0) ?></span>
    </button>
    <button class="nav__item" data-seccion="mensajes" onclick="mostrarSeccion('mensajes', this)">
      <svg viewBox="0 0 24 24"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
      Mensajes Institucionales
      <span class="nav__contador" id="nav-contador-mensajes" style="<?= ($portal['msgsNoLeidos'] ?? 0) > 0 ? '' : 'display:none' ?>"><?= (int) ($portal['msgsNoLeidos'] ?? 0) ?></span>
    </button>
    <button class="nav__item" data-seccion="perfil" onclick="mostrarSeccion('perfil', this)">
      <svg viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
      Perfil
    </button>
  </nav>

  <div class="barra-lateral__cerrar-sesion">
    <form method="POST" action="index.php" class="js-logout-form">
      <input type="hidden" name="action" value="logout">
      <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
      <button type="submit" class="boton-cerrar-sesion">Cerrar sesión</button>
    </form>
  </div>
</aside>

<!-- Contenido principal -->
<div class="contenido-principal">

  <!-- Barra superior -->
  <header class="barra-superior">
    <div style="display:flex; align-items:center; gap:12px;">
      <button class="btn-menu-hamburguesa" onclick="abrirSidebar()">
        <svg viewBox="0 0 24 24"><path d="M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z"/></svg>
      </button>
      <span class="barra-superior__titulo" id="titulo-barra-superior">Sistema de Asistencia</span>
    </div>
    <div class="barra-superior__acciones">
      <button class="barra-superior__icono-btn">
        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M11 18h2v-2h-2v2zm1-16C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 18c-4.41 0-8-3.59-8-8s3.59-8 8-8 8 3.59 8 8-3.59 8-8 8zm0-14c-2.21 0-4 1.79-4 4h2c0-1.1.9-2 2-2s2 .9 2 2c0 2-3 1.75-3 5h2c0-2.25 3-2.5 3-5 0-2.21-1.79-4-4-4z"/></svg>
      </button>
      <button class="barra-superior__icono-btn" onclick="mostrarSeccion('notificaciones', null)">
        <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6v-5c0-3.07-1.64-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.63 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/></svg>
        <span class="insignia-notificacion"></span>
      </button>
      <div class="barra-superior__separador"></div>
      <div class="barra-superior__avatar" onclick="mostrarSeccion('perfil', null)">
        <svg viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
      </div>
    </div>
  </header>

  <!-- Area de contenido -->
  <main class="area-contenido">

    <!-- ===== DASHBOARD ===== -->
    <section class="seccion seccion--activa" id="seccion-dashboard">
      <div style="margin-bottom: 6px;">
        <div style="font-size: 26px; font-weight: 700;">Buenos días, <?php echo e($nombre); ?></div>
        <div style="font-size: 14px; color: var(--gris-texto);">Resumen institucional para hoy, <?php echo e($fecha_larga); ?>.</div>
      </div>

      <div style="height: 20px;"></div>

      <div class="cuadricula-estadisticas cuadricula-estadisticas--6col">
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-azul">
          <div class="tarjeta-estadistica__etiqueta">ASISTENCIA</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['statsGenerales']['asistencia_general']) ?>%</div>
          <div class="barra-progreso"><div class="barra-progreso__relleno" style="width:<?= e($portal['statsGenerales']['asistencia_general']) ?>%; background-color: var(--azul-primario);"></div></div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">PRESENTES</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['presentes']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Registros históricos</div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">AUSENTES</div>
          <div class="tarjeta-estadistica__valor tarjeta-estadistica__valor--rojo"><?= e($portal['ausentes']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Total inasistencias</div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">LLEGADAS TARDE</div>
          <div class="tarjeta-estadistica__valor tarjeta-estadistica__valor--naranja"><?= e($portal['llegadasTarde']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Registradas</div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">SOLICITUDES</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['solicitudesPendientes']) ?></div>
          <div class="tarjeta-estadistica__descripcion" style="color: var(--naranja); font-weight: 600;">Pendientes</div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">REEMPLAZOS</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['reemplazosSinAsignar']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Por asignar</div>
        </div>
      </div>

      <div class="cuadricula-dos-columnas">
        <!-- Grafico -->
        <div class="tarjeta-contenedor">
          <div class="tarjeta-contenedor__encabezado">
            <div class="tarjeta-contenedor__titulo">Asistencia por Curso</div>
            <div class="selector-turno">
              <button class="selector-turno__opcion selector-turno__opcion--activo" onclick="cambiarTurnoGrafico('manana', this)">Manana</button>
              <button class="selector-turno__opcion" onclick="cambiarTurnoGrafico('tarde', this)">Tarde</button>
            </div>
          </div>
          <div class="tarjeta-contenedor__cuerpo">
            <canvas id="grafico-asistencia" height="200"></canvas>
          </div>
        </div>

        <!-- Columna derecha -->
        <div style="display: flex; flex-direction: column; gap: 14px;">
          <!-- Accesos rapidos -->
          <div class="tarjeta-contenedor">
            <div class="tarjeta-contenedor__encabezado">
              <div class="tarjeta-contenedor__titulo">Accesos Rapidos</div>
            </div>
            <div class="tarjeta-contenedor__cuerpo">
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
      <div class="tarjeta-contenedor">
        <div class="tarjeta-contenedor__encabezado">
          <div class="tarjeta-contenedor__titulo">Avisos Recientes</div>
          <button class="enlace-ver-todos" onclick="mostrarSeccion('notificaciones', null)">Ver todos</button>
        </div>
        <div class="tarjeta-contenedor__cuerpo" style="padding: 4px 20px 8px;">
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
      <div class="migaja-pan">Panel / <span>Solicitudes de Acceso</span></div>
      <div class="encabezado-seccion">
        <div>
          <div class="seccion__titulo">Solicitudes de Acceso</div>
          <div class="seccion__subtitulo">Alumnos que se registraron y esperan aprobación. Al aprobar, quedan matriculados en su curso.</div>
        </div>
      </div>

      <div class="cuadricula-solicitudes">
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-azul">
          <div class="tarjeta-estadistica__etiqueta">PENDIENTES</div>
          <div class="tarjeta-estadistica__valor"><?= e((string) $portal['pendientesAlumnos']) ?></div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">MOSTRADAS</div>
          <div class="tarjeta-estadistica__valor"><?= e((string) count($portal['solicitudesAlumnos'])) ?></div>
        </div>
      </div>

      <div class="tarjeta-contenedor">
          <div class="tabla-contenedor">
            <table class="tabla">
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
                        <span class="insignia insignia--azul">Estudiante</span>
                        <div style="font-size:12px;color:var(--gris-texto);margin-top:4px;"><?= e($s['curso_solicitado_label'] ?? 'Sin curso válido') ?></div>
                      <?php else: ?>
                        <span class="insignia insignia--gris">Padre/Tutor</span>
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
                          <div><button class="boton-secundario" style="margin-top:6px;padding:4px 10px;font-size:12px;" onclick="regenerarCodigoTutor(<?= (int) $s['id'] ?>)">Nuevo código</button></div>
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
      <div class="migaja-pan">Panel / <span>Vinculaciones de Padres/Tutores</span></div>
      <div class="encabezado-seccion">
        <div>
          <div class="seccion__titulo">Vinculaciones de Padres/Tutores</div>
          <div class="seccion__subtitulo">Pedidos de los alumnos para vincular a su padre, madre o tutor. Al aprobar se genera el código de primer acceso.</div>
        </div>
      </div>

      <div class="cuadricula-solicitudes">
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-azul">
          <div class="tarjeta-estadistica__etiqueta">PENDIENTES</div>
          <div class="tarjeta-estadistica__valor"><?= e((string) $portal['pendientesVinculacion']) ?></div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">MOSTRADAS</div>
          <div class="tarjeta-estadistica__valor"><?= e((string) count($portal['solicitudesVinculacion'])) ?></div>
        </div>
      </div>

      <div class="tarjeta-contenedor">
          <div class="tabla-contenedor">
            <table class="tabla">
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
                        <span class="insignia insignia--azul">Estudiante</span>
                        <div style="font-size:12px;color:var(--gris-texto);margin-top:4px;"><?= e($s['curso_solicitado_label'] ?? 'Sin curso válido') ?></div>
                      <?php else: ?>
                        <span class="insignia insignia--gris">Padre/Tutor</span>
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
                          <div><button class="boton-secundario" style="margin-top:6px;padding:4px 10px;font-size:12px;" onclick="regenerarCodigoTutor(<?= (int) $s['id'] ?>)">Nuevo código</button></div>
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

    <!-- ===== ALERTAS Y TELECOMUNICADOS ===== -->
    <section class="seccion" id="seccion-alertas">
      <div class="migaja-pan">Panel / <span>Alertas y Telecomunicados</span></div>
      <div class="encabezado-seccion">
        <div>
          <div class="seccion__titulo">Alertas y Telecomunicados</div>
          <div class="seccion__subtitulo">Alumnos que alcanzaron los umbrales de inasistencias del ciclo lectivo (aviso, acta formal y máximo permitido).</div>
        </div>
      </div>

      <div class="tarjeta-contenedor">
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
        <div class="tabla-contenedor">
          <table class="tabla">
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
                      <button class="boton-secundario" style="padding:4px 10px;font-size:12px;" onclick="abrirModalActa(<?= (int) $al['alumno_id'] ?>, <?= e(json_encode($al['umbral'])) ?>, <?= e(json_encode($al['alumno'], JSON_HEX_APOS | JSON_HEX_QUOT)) ?>)">Marcar acta realizada</button>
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
      <div class="migaja-pan">Panel / <span>Reemplazos de Preceptores</span></div>

      <div class="encabezado-seccion">
        <div>
          <div class="seccion__titulo">Gestion de Reemplazos</div>
          <div class="seccion__subtitulo">Supervise y asigne coberturas para las ausencias del personal.</div>
        </div>
        <button class="boton-primario" onclick="abrirModalNuevoReemplazo()">
          <svg viewBox="0 0 24 24"><path d="M19 13h-6v6h-2v-6H5v-2h6V5h2v6h6v2z"/></svg>
          Nuevo Reemplazo
        </button>
      </div>

      <div class="cuadricula-estadisticas cuadricula-estadisticas--4col">
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">Total Sin Asignar</div>
          <div style="display:flex; align-items:baseline; gap:10px;">
            <div class="tarjeta-estadistica__valor"><?= e($portal['reemplazosSinAsignar']) ?></div>
          </div>
        </div>
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-azul">
          <div class="tarjeta-estadistica__etiqueta">Asignados hoy</div>
          <div style="display:flex; align-items:baseline; gap:10px;">
            <div class="tarjeta-estadistica__valor"><?= e(str_pad((string) $portal['reemplazosAsignadosHoy'], 2, '0', STR_PAD_LEFT)) ?></div>
          </div>
        </div>
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-gris">
          <div class="tarjeta-estadistica__etiqueta">Efectividad Cobertura</div>
          <div style="display:flex; align-items:baseline; gap:10px;">
            <div class="tarjeta-estadistica__valor"><?= e($portal['efectividadCobertura']) ?>%</div>
          </div>
        </div>
        <div class="tarjeta-estadistica">
          <div class="tarjeta-estadistica__etiqueta">Preceptores Disponibles</div>
          <div style="display:flex; align-items:center; justify-content:space-between;">
            <div class="tarjeta-estadistica__valor"><?= e(str_pad((string) $portal['preceptoresDisponibles'], 2, '0', STR_PAD_LEFT)) ?></div>
            <svg width="24" height="24" viewBox="0 0 24 24" fill="var(--gris-texto)"><path d="M17 12h-5v5h5v-5zM16 1v2H8V1H6v2H5c-1.11 0-1.99.9-1.99 2L3 19c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2h-1V1h-2zm3 18H5V8h14v11z"/></svg>
          </div>
        </div>
      </div>

      <div class="tarjeta-contenedor">
        <div class="barra-filtros">
          <select class="filtro-select" id="filtro-reemplazos-turno" onchange="filtrarReemplazosPorTurno(this)">
            <option value="">Turno: Todos</option>
            <option value="mañana">Mañana</option>
            <option value="tarde">Tarde</option>
            <option value="vespertino">Vespertino</option>
          </select>
        </div>

        <div class="tabla-contenedor">
          <table class="tabla">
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
                      <button class="boton-secundario" style="padding:6px 12px;font-size:12px"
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
                      <button class="boton-secundario" style="padding:6px 12px;font-size:12px;margin-right:6px;" title="Marcar como realizado" onclick="marcarRealizadoReemplazo(<?= (int) $r['id'] ?>)">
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

        <div class="paginacion">
          <span class="paginacion__texto">Mostrando <?= e(count($portal['reemplazos'])) ?> de <?= e($portal['reemplazosTotal']) ?> reemplazos</span>
        </div>
      </div>
    </section>

    <!-- ===== ASISTENCIA INSTITUCIONAL ===== -->
    <section class="seccion" id="seccion-asistencia">
      <div style="font-size: 16px; font-weight: 700; margin-bottom: 20px;">Asistencia Institucional</div>

      <div class="cuadricula-5col">
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-azul">
          <div class="tarjeta-estadistica__etiqueta">PRESENTES</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['presentes']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Total histórico</div>
        </div>
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-rojo">
          <div class="tarjeta-estadistica__etiqueta">AUSENTES</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['ausentes']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Sin justificar</div>
        </div>
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-gris">
          <div class="tarjeta-estadistica__etiqueta">TARDE</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['llegadasTarde']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Ingresos fuera de hora</div>
        </div>
        <div class="tarjeta-estadistica tarjeta-estadistica--borde-gris">
          <div class="tarjeta-estadistica__etiqueta">JUSTIFICADOS</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['justificaciones']) ?></div>
          <div class="tarjeta-estadistica__descripcion">Con certificacion</div>
        </div>
        <div class="tarjeta-estadistica tarjeta-estadistica--fondo-oscuro">
          <div class="tarjeta-estadistica__etiqueta">ASISTENCIA GRAL.</div>
          <div class="tarjeta-estadistica__valor"><?= e($portal['statsGenerales']['asistencia_general']) ?>%</div>
          <div class="barra-progreso"><div class="barra-progreso__relleno" style="width:<?= e($portal['statsGenerales']['asistencia_general']) ?>%;"></div></div>
        </div>
      </div>

      <div class="tarjeta-contenedor">
        <div class="barra-filtros">
          <select class="filtro-select" id="filtro-asistencia-anio">
            <option value="">Todos los Cursos</option>
            <?php foreach (array_unique(array_column($portal['cursosTodos'], 'anio')) as $anioOpt): ?>
              <option value="<?= e($anioOpt) ?>"><?= e($anioOpt) ?>°</option>
            <?php endforeach; ?>
          </select>
          <select class="filtro-select" id="filtro-asistencia-division">
            <option value="">Todas las Divisiones</option>
            <?php foreach (array_unique(array_column($portal['cursosTodos'], 'division')) as $divOpt): ?>
              <option value="<?= e($divOpt) ?>"><?= e($divOpt) ?>°</option>
            <?php endforeach; ?>
          </select>
          <input type="date" class="filtro-select" id="filtro-asistencia-fecha" style="padding-right: 12px; appearance: auto;">
          <div class="barra-filtros__acciones-derecha">
            <button class="boton-primario" onclick="actualizarAsistenciaInstitucional()">
              <svg viewBox="0 0 24 24"><path d="M17.65 6.35C16.2 4.9 14.21 4 12 4c-4.42 0-7.99 3.58-7.99 8s3.57 8 7.99 8c3.73 0 6.84-2.55 7.73-6h-2.08c-.82 2.33-3.04 4-5.65 4-3.31 0-6-2.69-6-6s2.69-6 6-6c1.66 0 3.14.69 4.22 1.78L13 11h7V4l-2.35 2.35z"/></svg>
              ACTUALIZAR
            </button>
          </div>
        </div>

        <div class="tabla-contenedor">
          <table class="tabla">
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

        <div class="paginacion">
          <span class="paginacion__texto">Mostrando <?= e(count($portal['registrosAsistencia'])) ?> registros recientes</span>
        </div>
      </div>
    
      <div class="tarjeta-contenedor" style="margin-top:20px; padding:16px 20px;">
        <div style="font-weight:700; margin-bottom:6px;">Turnos sin toma de asistencia (últimos 30 días)</div>
        <div style="font-size:12px; color:var(--gris-texto); margin-bottom:10px;">Bloques (turno principal o contraturno) con clases según el horario pero sin asistencia tomada. Se muestran como "Sin toma", no como presentes ni como 0 faltas.</div>
        <?php if (empty($portal['bloquesSinToma'])): ?>
          <div style="font-size:13px; color:var(--gris-texto);">No hay turnos sin toma.</div>
        <?php else: ?>
          <div class="tabla-contenedor">
            <table class="tabla">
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
      <div class="migaja-pan">Panel / <span>Correcciones</span></div>
      <div class="encabezado-seccion">
        <div>
          <div class="seccion__titulo">Correcciones de asistencia</div>
          <div class="seccion__subtitulo">La Dirección corrige los registros de meses cerrados, anula registros mal tomados y resuelve las justificaciones fuera de término. Todo queda en la auditoría.</div>
        </div>
      </div>

      <div class="tarjeta-contenedor" style="padding:16px 20px; margin-bottom:20px;" id="bandeja-justificaciones-fuera-termino">
        <div style="font-weight:700; margin-bottom:4px;">Justificaciones fuera de término</div>
        <div style="font-size:12px; color:var(--gris-texto); margin-bottom:12px;">Quedaron pendientes cuando se cerró el mes de la ausencia: el preceptor ya no puede resolverlas. Al aprobar, la ausencia pasa a "justificado".</div>
        <?php if (empty($portal['justificacionesFueraDeTermino'])): ?>
          <div style="font-size:13px; color:var(--gris-texto);" id="justificaciones-ft-vacio">No hay justificaciones fuera de término.</div>
        <?php else: ?>
          <div class="tabla-contenedor">
            <table class="tabla">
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
                      <button class="boton-primario" style="padding:6px 12px;" onclick="resolverJustificacionFT(<?= (int) $j['id'] ?>, 'aprobar')">Aprobar</button>
                      <button class="boton-secundario" style="padding:6px 12px;" onclick="resolverJustificacionFT(<?= (int) $j['id'] ?>, 'rechazar')">Rechazar</button>
                    </td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
        <?php endif; ?>
      </div>

      <div class="tarjeta-contenedor">
        <div style="padding:16px 20px 0;">
          <div style="font-weight:700; margin-bottom:4px;">Registros de asistencia</div>
          <div style="font-size:12px; color:var(--gris-texto);">Elegí el curso y, si querés, la fecha. Los registros de meses abiertos los corrige el preceptor; acá se corrigen los de meses cerrados. Se puede anular cualquier registro.</div>
        </div>
        <div class="barra-filtros">
          <select class="filtro-select" id="correcciones-curso">
            <option value="">Elegí un curso</option>
            <?php foreach ($portal['cursosTodos'] as $c): ?>
              <option value="<?= (int) $c['id'] ?>"><?= e($c['anio'] . '° ' . $c['division'] . '°') ?></option>
            <?php endforeach; ?>
          </select>
          <input type="date" class="filtro-select" id="correcciones-fecha" style="padding-right: 12px; appearance: auto;">
          <div class="barra-filtros__acciones-derecha">
            <button class="boton-primario" id="btn-buscar-correcciones" onclick="buscarRegistrosCorreccion()">BUSCAR</button>
          </div>
        </div>
        <div class="tabla-contenedor">
          <table class="tabla">
            <thead><tr><th>FECHA</th><th>MATERIA</th><th>PRECEPTOR</th><th>ESTADO</th><th>ACCIONES</th></tr></thead>
            <tbody id="correcciones-tbody">
              <tr><td colspan="5" style="text-align:center;color:var(--gris-texto)">Elegí un curso para ver sus registros.</td></tr>
            </tbody>
          </table>
        </div>
      </div>
    </section>

    <!-- ===== NOTIFICACIONES ===== -->
    <section class="seccion" id="seccion-notificaciones">
      <div style="font-size: 22px; font-weight: 700; margin-bottom: 20px;">Notificaciones</div>

      <div class="tarjeta-contenedor">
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
      <div class="migaja-pan">Panel / <span>Mensajes Institucionales</span></div>
      <div class="encabezado-seccion">
        <div>
          <div class="seccion__titulo">Mensajes Institucionales</div>
          <div class="seccion__subtitulo">Conversaciones con Administración.</div>
        </div>
        <?php if (!empty($portal['adminsContacto'])): ?>
          <button class="boton-primario" onclick="abrirModalNuevoMensajeDirectivo()">Nuevo mensaje</button>
        <?php endif; ?>
      </div>

      <div class="tarjeta-contenedor bandeja-directivo">
        <div class="bandeja-directivo__lista" id="bandeja-lista"></div>
        <div class="bandeja-directivo__chat">
          <div class="bandeja-directivo__vacio" id="bandeja-vacio">Elegí una conversación para leerla.</div>
          <div id="bandeja-chat" style="display:none;">
            <div class="bandeja-directivo__cabecera" id="bandeja-cabecera"></div>
            <div class="bandeja-directivo__mensajes" id="bandeja-mensajes"></div>
            <div class="bandeja-directivo__responder">
              <textarea id="bandeja-texto" rows="2" maxlength="5000" placeholder="Escribí tu respuesta..."></textarea>
              <button class="boton-primario" id="btn-bandeja-enviar" onclick="enviarMensajeDirectivo()">Enviar</button>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- ===== PERFIL ===== -->
    <section class="seccion" id="seccion-perfil">
      <div class="encabezado-perfil">
        <div class="perfil-foto">
          <svg viewBox="0 0 24 24"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
          <button class="perfil-foto__editar">
            <svg viewBox="0 0 24 24"><path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z"/></svg>
          </button>
        </div>
        <div>
          <div class="perfil-nombre"><?= e($nombre_completo) ?></div>
          <div class="perfil-cargo">
            <svg viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4zm0 4c1.4 0 2.8 1.1 2.8 2.5V9c.6 0 1.2.6 1.2 1.2v3.5c0 .7-.6 1.3-1.2 1.3H9.2c-.7 0-1.2-.6-1.2-1.2v-3.5C8 9.6 8.6 9 9.2 9V7.5C9.2 6.1 10.6 5 12 5z"/></svg>
            Cargo: Directivo Institucional
          </div>
        </div>
      </div>

      <div class="cuadricula-perfil">
        <div class="tarjeta-perfil-info">
          <div class="tarjeta-perfil-info__encabezado">
            <svg viewBox="0 0 24 24"><path d="M14 2H6c-1.1 0-1.99.9-1.99 2L4 20c0 1.1.89 2 1.99 2H18c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
            <div class="tarjeta-perfil-info__titulo">Informacion Personal</div>
          </div>
          <div class="tarjeta-perfil-info__cuerpo">
            <div class="cuadricula-datos-perfil">
              <div>
                <div class="dato-perfil__etiqueta">Nombre Completo</div>
                <div class="dato-perfil__valor"><?php echo e($nombre_completo); ?></div>
              </div>
              <div>
                <div class="dato-perfil__etiqueta">Documento (DNI)</div>
                <div class="dato-perfil__valor"><?php echo e($dni !== "" ? $dni : "No informado"); ?></div>
              </div>
              <div>
                <div class="dato-perfil__etiqueta">Correo Electronico</div>
                <div class="dato-perfil__valor"><?= e($email ?: '—') ?></div>
              </div>
              <div>
                <div class="dato-perfil__etiqueta">Telefono de Contacto</div>
                <div class="dato-perfil__valor"><?= e($usuario['telefono'] ?? '—') ?></div>
              </div>
            </div>
            <div class="botones-perfil">
              <button class="btn-editar-perfil" onclick="abrirModalPerfil()">
                <svg viewBox="0 0 24 24"><path d="M19.14,12.94c0.04-0.3,0.06-0.61,0.06-0.94c0-0.32-0.02-0.64-0.07-0.94l2.03-1.58c0.18-0.14,0.23-0.41,0.12-0.61 l-1.92-3.32c-0.12-0.22-0.37-0.29-0.59-0.22l-2.39,0.96c-0.5-0.38-1.03-0.7-1.62-0.94L14.4,2.81c-0.04-0.24-0.24-0.41-0.48-0.41 h-3.84c-0.24,0-0.43,0.17-0.47,0.41L9.25,5.35C8.66,5.59,8.12,5.92,7.63,6.29L5.24,5.33c-0.22-0.08-0.47,0-0.59,0.22L2.74,8.87 C2.62,9.08,2.66,9.34,2.86,9.48l2.03,1.58C4.84,11.36,4.8,11.69,4.8,12s0.02,0.64,0.07,0.94l-2.03,1.58 c-0.18,0.14-0.23,0.41-0.12,0.61l1.92,3.32c0.12,0.22,0.37,0.29,0.59,0.22l2.39-0.96c0.5,0.38,1.03,0.7,1.62,0.94l0.36,2.54 c0.05,0.24,0.24,0.41,0.48,0.41h3.84c0.24,0,0.44-0.17,0.47-0.41l0.36-2.54c0.59-0.24,1.13-0.56,1.62-0.94l2.39,0.96 c0.22,0.08,0.47,0,0.59-0.22l1.92-3.32c0.12-0.22,0.07-0.47-0.12-0.61L19.14,12.94z M12,15.6c-1.98,0-3.6-1.62-3.6-3.6 s1.62-3.6,3.6-3.6s3.6,1.62,3.6,3.6S13.98,15.6,12,15.6z"/></svg>
                Editar Perfil
              </button>
              <form method="POST" action="index.php" class="js-logout-form" style="display:inline;">
              <input type="hidden" name="action" value="logout">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <button type="submit" class="btn-cerrar-sesion-rojo">
                <svg viewBox="0 0 24 24"><path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h8v-2H4V5z"/></svg>
                Cerrar sesión
              </button>
            </form>
            </div>
          </div>
        </div>

        <div>
          <div class="tarjeta-seguridad">
            <div class="tarjeta-seguridad__titulo">
              <svg viewBox="0 0 24 24"><path d="M12 1L3 5v6c0 5.55 3.84 10.74 9 12 5.16-1.26 9-6.45 9-12V5l-9-4z"/></svg>
              Seguridad
            </div>
            <div class="item-seguridad">
              <svg viewBox="0 0 24 24"><path d="M13 3c-4.97 0-9 4.03-9 9H1l3.89 3.89.07.14L9 12H6c0-3.87 3.13-7 7-7s7 3.13 7 7-3.13 7-7 7c-1.93 0-3.68-.79-4.94-2.06l-1.42 1.42C8.27 19.99 10.51 21 13 21c4.97 0 9-4.03 9-9s-4.03-9-9-9zm-1 5v5l4.28 2.54.72-1.21-3.5-2.08V8H12z"/></svg>
              <div>
                <div class="item-seguridad__etiqueta">Ultimo acceso</div>
                <div class="item-seguridad__valor"><?= !empty($usuario['ultimo_acceso']) ? e(format_date_short_argentina($usuario['ultimo_acceso']) . ', ' . date('H:i', strtotime($usuario['ultimo_acceso']))) : '—' ?></div>
              </div>
            </div>
          </div>

          <div class="tarjeta-soporte">
            <div class="tarjeta-soporte__texto">Necesitas ayuda con los permisos de gestion?</div>
            <button class="btn-soporte">
              <svg viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 17h-2v-2h2v2zm2.07-7.75l-.9.92C13.45 12.9 13 13.5 13 15h-2v-.5c0-1.1.45-2.1 1.17-2.83l1.24-1.26c.37-.36.59-.86.59-1.41 0-1.1-.9-2-2-2s-2 .9-2 2H8c0-2.21 1.79-4 4-4s4 1.79 4 4c0 .88-.36 1.68-.93 2.25z"/></svg>
              Soporte Tecnico
            </button>
          </div>
        </div>
      </div>
    </section>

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
<script src="../public/assets/js/polling.js?v=2"></script>
<script src="../public/assets/js/directivo.js?v=12"></script>
