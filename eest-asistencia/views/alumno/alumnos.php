<?php
require_role('alumno');
require_once __DIR__ . '/../../controllers/AlumnoController.php';

$nombre = $_SESSION['nombre'] ?? 'Usuario';
$apellido = $_SESSION['apellido'] ?? '';
$nombre_completo = trim($nombre . ' ' . $apellido);

$alumnoId = (int) $_SESSION['usuario_id'];
$portal = AlumnoController::portalData($alumnoId);
$usuario = $portal['usuario'];
$curso = $portal['curso'];
$cursoLabel = $curso ? ($curso['anio'] . '° ' . $curso['division'] . '°') : '';
$cursoLabelLarga = $curso ? ($curso['anio'] . '° Año - ' . ($curso['especialidad_nombre'] ?? 'General')) : 'Sin curso asignado';
$notifNoLeidas = (int) $portal['notifNoLeidas'];
// "4° 1ª — Electromecánica · Mañana" (sección Horarios).
$cursoHorario = $curso
    ? $curso['anio'] . '° ' . $curso['division'] . 'ª — ' . ($curso['especialidad_nombre'] ?? 'General') . ' · ' . ucfirst($curso['turno'])
    : '';

// Menú lateral y encabezado comunes (los del Administrador).
$opcionMenu = static function (string $pantalla, string $icono, string $texto, ?array $contador = null): array {
    return [
        'icono' => $icono,
        'texto' => $texto,
        'clase' => 'nav-item',
        'clase_activa' => 'activo',
        'activo' => $pantalla === 'dashboard',
        'atributos' => ['id' => 'nav-' . $pantalla, 'onclick' => "mostrarPantalla('pantalla-" . $pantalla . "')"],
        'contador' => $contador,
    ];
};
$menu_lateral = [
    $opcionMenu('dashboard', 'panel', 'Panel'),
    $opcionMenu('asistencia', 'asistencia', 'Asistencia'),
    $opcionMenu('horarios', 'horarios', 'Horarios'),
    $opcionMenu('notificaciones', 'notificaciones', 'Notificaciones', ['id' => 'nav-notif-count', 'valor' => $notifNoLeidas]),
    $opcionMenu('tutor', 'tutor', 'Padre/Tutor'),
    $opcionMenu('perfil', 'perfil', 'Mi Perfil'),
];
$encabezado_rol = 'Alumno' . ($cursoLabel !== '' ? ' — ' . $cursoLabel : '');
$encabezado_acciones = '<button type="button" class="header-icon-btn" onclick="mostrarPantalla(\'pantalla-notificaciones\')" title="Notificaciones" aria-label="Notificaciones">'
    . icono('notificaciones', 22)
    . '<span class="header-contador" id="notif-badge-count"' . ($notifNoLeidas > 0 ? '' : ' style="display:none"') . '>' . $notifNoLeidas . '</span>'
    . '</button>';
$encabezado_perfil = ['onclick' => "mostrarPantalla('pantalla-perfil')"];

// Insignias del estado de las solicitudes de Padre/Tutor.
$insigniaSolicitud = ['pendiente' => 'pending', 'aprobado' => 'active', 'rechazado' => 'danger'];
?>
<link rel="stylesheet" href="../public/assets/css/alumnos.css?v=12">
<div id="toast-container" class="toast-container"></div>

<div id="alumno-portal-root">
<div class="dashboard-wrapper">
  <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

  <main class="main-content">
    <?php require __DIR__ . '/../layouts/header.php'; ?>

    <div class="dashboard-body">

      <!-- PANTALLA: PANEL -->
      <div class="pantalla activa" id="pantalla-dashboard">
        <?php
          $advertencia = $portal['advertenciaFaltas'];
          $advertenciaNombre = null;
          $advertenciaId = 'advertencia-faltas';
          if ($advertencia && $advertencia['nivel'] !== 'normal') require __DIR__ . '/../layouts/advertencia_faltas.php';
        ?>
        <div class="page-header">
          <div class="page-title">
            <h1>Hola, <?php echo e($nombre); ?></h1>
            <p><?= e($cursoLabelLarga) ?>. Revisá tu progreso académico hoy.</p>
          </div>
          <div class="date-badge">
            <?= icono('calendario', 18) ?>
            <?= e($portal['fechaHoyLarga']) ?>
          </div>
        </div>

        <div class="cuadricula-dashboard">

          <!-- Asistencia total -->
          <div class="tarjeta-comun tarjeta-asistencia">
            <h3 class="tarjeta-comun-titulo">Asistencia total</h3>
            <?php
              $pctAsist = $portal['porcentajeAsistencia'] ?? 0;
              $circunferencia = 2 * M_PI * 60;
              $dashoffset = round($circunferencia * (1 - min(100, max(0, $pctAsist)) / 100), 1);
            ?>
            <div class="circulo-contenedor">
              <div class="circulo-wrap">
                <svg class="circulo-svg" width="150" height="150" viewBox="0 0 150 150">
                  <circle cx="75" cy="75" r="60" fill="none" stroke="#DEE2E6" stroke-width="12"/>
                  <circle cx="75" cy="75" r="60" fill="none" stroke="#006397" stroke-width="12"
                    stroke-dasharray="<?= e(round($circunferencia, 1)) ?>"
                    stroke-dashoffset="<?= e($dashoffset) ?>"
                    stroke-linecap="round"/>
                </svg>
                <div class="circulo-texto">
                  <span class="circulo-porcentaje" id="inicio-porcentaje"><?= $portal['porcentajeAsistencia'] !== null ? e(formato_numero($portal['porcentajeAsistencia'], 1)) . '%' : '—' ?></span>
                  <span class="circulo-label">Presente</span>
                </div>
              </div>
            </div>
            <div class="resumen-fila" id="resumen-asistencia-inicio">
              <div class="resumen-item">
                <span class="resumen-etiqueta">Días con clase</span>
                <span class="resumen-valor texto-oscuro" data-dato="dias-con-clase"><?= e((string) $portal['diasConClase']) ?></span>
              </div>
              <div class="resumen-item">
                <span class="resumen-etiqueta">Faltas</span>
                <span class="resumen-valor texto-rojo" data-dato="faltas"><?= e(formato_numero($portal['faltasTotales'])) ?></span>
              </div>
              <div class="resumen-item">
                <span class="resumen-etiqueta">Tardes</span>
                <span class="resumen-valor texto-naranja"><?= e($portal['llegadasTarde']) ?></span>
              </div>
              <div class="resumen-item">
                <span class="resumen-etiqueta">Justificadas</span>
                <span class="resumen-valor texto-azul"><?= e($portal['justificados']) ?></span>
              </div>
            </div>
            <?php if ($advertencia && $advertencia['nivel'] === 'normal') require __DIR__ . '/../layouts/advertencia_faltas.php'; ?>
          </div>

          <!-- Avisos recientes -->
          <div class="tarjeta-comun tarjeta-avisos">
            <div class="tarjeta-comun-header">
              <h3 class="tarjeta-comun-titulo">Avisos recientes</h3>
              <button type="button" class="card-action-btn" onclick="mostrarPantalla('pantalla-asistencia')">Ver todos</button>
            </div>
            <?php if (empty($portal['avisos'])): ?>
              <div class="texto-vacio">Sin avisos recientes.</div>
            <?php else: foreach (array_slice($portal['avisos'], 0, 2) as $i => $aviso): ?>
              <div class="aviso-item<?= $i === 1 ? ' aviso-item--verde' : '' ?>">
                <div class="aviso-icono">
                  <?= icono('mensajes', 17) ?>
                </div>
                <div>
                  <div class="aviso-titulo"><?= e($aviso['titulo']) ?></div>
                  <div class="aviso-descripcion"><?= e(mb_substr($aviso['contenido'], 0, 60)) ?><?= mb_strlen($aviso['contenido']) > 60 ? '...' : '' ?></div>
                  <div class="aviso-tiempo"><?= e(format_date_short_argentina($aviso['created_at'])) ?></div>
                </div>
              </div>
            <?php endforeach; endif; ?>
          </div>

          <!-- Notificaciones -->
          <div class="tarjeta-comun tarjeta-notificaciones">
            <div class="tarjeta-comun-header">
              <h3 class="tarjeta-comun-titulo">Notificaciones</h3>
              <button type="button" class="card-action-btn" onclick="mostrarPantalla('pantalla-notificaciones')">Ver todas</button>
            </div>
            <?php if (empty($portal['notificaciones'])): ?>
              <div class="texto-vacio">Sin notificaciones.</div>
            <?php else: foreach (array_slice($portal['notificaciones'], 0, 5) as $n):
                $color = ['alerta' => 'rojo', 'aviso' => 'verde', 'recordatorio' => 'amarillo'][$n['tipo']] ?? 'verde';
            ?>
              <div class="notificacion-item">
                <div class="notificacion-dot <?= e($color) ?>"></div>
                <div>
                  <div class="notificacion-texto"><?= e($n['titulo']) ?></div>
                  <div class="notificacion-tiempo"><?= e(format_date_short_argentina($n['created_at'])) ?></div>
                </div>
              </div>
            <?php endforeach; endif; ?>
          </div>

          <!-- Hoy tenés (acceso corto a Horarios) -->
          <div class="tarjeta-comun tarjeta-horario">
            <div class="tarjeta-comun-header">
              <h3 class="tarjeta-comun-titulo">Hoy tenés</h3>
              <?php if ($portal['horario']): ?>
                <button type="button" class="card-action-btn" onclick="mostrarPantalla('pantalla-horarios')">Ver horario completo →</button>
              <?php endif; ?>
            </div>
            <?php if (!$portal['horario']): ?>
              <div class="texto-vacio">Todavía no tenés un curso asignado.</div>
            <?php elseif (empty($portal['clasesHoy'])): ?>
              <div class="texto-vacio">Hoy no tenés clases.</div>
            <?php else: foreach ($portal['clasesHoy'] as $clase): ?>
              <div class="notificacion-item">
                <div class="notificacion-dot verde"></div>
                <div>
                  <div class="notificacion-texto"><?= e($clase['materia_nombre']) ?></div>
                  <div class="notificacion-tiempo"><?= e(substr($clase['hora_inicio'], 0, 5)) ?>–<?= e(substr($clase['hora_fin'], 0, 5)) ?></div>
                </div>
              </div>
            <?php endforeach; endif; ?>
          </div>

          <!-- Mis faltas por materia (ciclo lectivo vigente) -->
          <div class="tarjeta-comun tarjeta-faltas-materia" id="tarjeta-faltas-materia">
            <div class="tarjeta-comun-header">
              <h3 class="tarjeta-comun-titulo">Mis faltas por materia</h3>
            </div>
            <?php if (empty($portal['faltasPorMateria'])): ?>
              <div class="estado-vacio">Todavía no hay clases con asistencia tomada en este ciclo lectivo.</div>
            <?php else: ?>
              <div class="data-table-container">
                <table class="data-table" id="tabla-faltas-materia">
                  <thead>
                    <tr>
                      <th class="th-tabla th-compacta">Materia</th>
                      <th class="th-tabla th-compacta">Clases</th>
                      <th class="th-tabla th-compacta">Faltas</th>
                      <th class="th-tabla th-compacta">Asistencia</th>
                    </tr>
                  </thead>
                  <tbody>
                    <?php foreach ($portal['faltasPorMateria'] as $fm):
                        $enRiesgo = $fm['porcentaje'] !== null && $fm['porcentaje'] < 75;
                    ?>
                      <tr class="<?= $enRiesgo ? 'fila-materia-riesgo' : '' ?>" data-materia="<?= e($fm['materia']) ?>">
                        <td class="celda"><strong><?= e($fm['materia']) ?></strong></td>
                        <td class="celda"><?= e((string) $fm['clases']) ?></td>
                        <td class="celda"><?= e(formato_numero($fm['faltas'])) ?></td>
                        <td class="celda celda-asistencia"><?= $fm['porcentaje'] !== null ? e(formato_numero($fm['porcentaje'])) . '%' : '—' ?></td>
                      </tr>
                    <?php endforeach; ?>
                  </tbody>
                </table>
              </div>
              <p class="nota-faltas-materia">Cada clase suma según su estado: ausente o justificado 1, retiro anticipado 0,5 y llegada tarde 0,25. En rojo, las materias con menos de 75% de asistencia.</p>
            <?php endif; ?>
          </div>

        </div>
      </div>


      <!-- PANTALLA: HISTORIAL DE ASISTENCIA -->
      <div class="pantalla" id="pantalla-asistencia">
        <div class="page-header">
          <div class="page-title">
            <h1>Historial de Asistencia</h1>
            <p><?= e($cursoLabelLarga) ?></p>
          </div>
        </div>

        <div class="stats-grid">
          <div class="stat-card">
            <div class="stat-label">Asistencia Total</div>
            <div class="stat-value texto-verde" id="historial-porcentaje"><?= $portal['porcentajeAsistencia'] !== null ? e(formato_numero($portal['porcentajeAsistencia'], 1)) . '%' : '—' ?></div>
            <div class="stat-desc">Sobre <?= e((string) $portal['diasConClase']) ?> días con clase</div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Inasistencias</div>
            <div class="stat-value texto-rojo"><?= e(formato_numero($portal['faltasTotales'])) ?></div>
            <?php if ($portal['bloquesSinToma'] > 0): ?>
              <div class="stat-desc"><?= e((string) $portal['bloquesSinToma']) ?> bloque(s) sin toma</div>
            <?php endif; ?>
          </div>
          <div class="stat-card">
            <div class="stat-label">Retiro anticipado</div>
            <div class="stat-value texto-oscuro"><?= e($portal['retiros']) ?></div>
          </div>
          <div class="stat-card">
            <div class="stat-label">Llegadas tarde</div>
            <div class="stat-value texto-naranja"><?= e($portal['llegadasTarde']) ?></div>
          </div>
        </div>

        <div class="fila-historial">
          <!-- Calendario y registros -->
          <div class="columna-historial">
            <div class="tarjeta-comun">
              <div class="calendario-cabecera">
                <div class="calendario-mes tarjeta-comun-titulo" id="calendario-mes-titulo">
                  <?= icono('calendario', 18) ?>
                  Mayo 2026
                </div>
                <div class="calendario-nav">
                  <button type="button" onclick="cambiarMesAlumno(-1)" aria-label="Mes anterior"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15,18 9,12 15,6"/></svg></button>
                  <button type="button" onclick="cambiarMesAlumno(1)" aria-label="Mes siguiente"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9,18 15,12 9,6"/></svg></button>
                </div>
              </div>
              <table class="calendario-grilla">
                <thead>
                  <tr>
                    <th>LU</th><th>MA</th><th>MI</th><th>JU</th><th>VI</th><th>SA</th><th>DO</th>
                  </tr>
                </thead>
                <tbody id="calendario-alumno-body"></tbody>
              </table>
              <div class="calendario-leyenda">
                <div class="leyenda-item"><div class="leyenda-circulo verde"></div> Presente</div>
                <div class="leyenda-item"><div class="leyenda-circulo amarillo"></div> Tarde</div>
                <div class="leyenda-item"><div class="leyenda-circulo rojo"></div> Ausente</div>
                <div class="leyenda-item"><div class="leyenda-circulo azul"></div> Justificado</div>
                <div class="leyenda-item"><div class="leyenda-circulo gris"></div> Sin toma</div>
              </div>
              <p class="calendario-ayuda">Tocá un día para ver cada clase: horario, turno, materia, estado y la falta que sumó.</p>
            </div>

            <!-- Detalle del día elegido en el calendario (alumno/detalle_dia_ajax) -->
            <div class="tarjeta-comun detalle-dia" id="detalle-dia" aria-live="polite">
              <div class="tarjeta-comun-header">
                <h3 class="tarjeta-comun-titulo" id="detalle-dia-titulo">Detalle del día</h3>
                <span class="detalle-dia-falta" id="detalle-dia-falta"></span>
              </div>
              <div id="detalle-dia-cuerpo">
                <div class="texto-vacio">Elegí un día del calendario.</div>
              </div>
            </div>

            <div class="tarjeta-comun">
              <div class="tarjeta-comun-header">
                <h3 class="tarjeta-comun-titulo">Registros recientes</h3>
                <span class="registro-ayuda">Últimos 10 días con clase</span>
              </div>

              <?php if (empty($portal['historialReciente'])): ?>
                <div class="estado-vacio">Todavía no hay registros de asistencia.</div>
              <?php else: ?>
                <div id="registros-recientes">
                <?php foreach ($portal['historialReciente'] as $dia): ?>
                  <div class="registro-dia" data-fecha="<?= e($dia['fecha']) ?>" data-tipo="<?= e($dia['tipo']) ?>" data-resumen="<?= e((string) $dia['resumen']) ?>">
                    <div class="registro-dia__cabecera">
                      <div>
                        <div class="registro-fecha-titulo"><?= e($dia['fecha_texto']) ?></div>
                        <div class="registro-fecha-dia"><?= e($dia['dia_semana']) ?></div>
                      </div>
                      <span class="registro-falta<?= $dia['falta'] > 0 ? ' registro-falta--con-falta' : '' ?>">Falta del día: <?= e($dia['falta_texto']) ?></span>
                    </div>
                    <?php if ($dia['tipo'] !== 'con_clases'): ?>
                      <div class="registro-dia__resumen registro-dia__resumen--sin-toma"><?= e($dia['mensaje']) ?></div>
                    <?php elseif ($dia['resumen_texto'] !== null): ?>
                      <div class="registro-dia__resumen registro-dia__resumen--<?= e($dia['resumen']) ?>"><?= e($dia['resumen_texto']) ?></div>
                    <?php else: ?>
                      <ul class="registro-dia__clases">
                        <?php foreach ($dia['lineas'] as $linea): ?><li><?= e($linea) ?></li><?php endforeach; ?>
                      </ul>
                    <?php endif; ?>
                    <?php foreach ($dia['sin_toma'] as $st): ?>
                      <span class="registro-sin-toma"><?= e($st) ?></span>
                    <?php endforeach; ?>
                  </div>
                <?php endforeach; ?>
                </div>
              <?php endif; ?>
            </div>

            <?php if (!empty($portal['retirosDetalle'])): ?>
            <div class="tarjeta-comun">
              <h3 class="tarjeta-comun-titulo mb-16">Retiros anticipados</h3>
              <?php foreach ($portal['retirosDetalle'] as $ret): ?>
                <div class="retiro-item">
                  <div class="retiro-titulo"><?= e(format_date_short_argentina($ret['fecha'])) ?> — <?= e($ret['materia_nombre']) ?></div>
                  <div class="retiro-detalle"><?= e(RetiroAnticipado::resumen($ret)) ?></div>
                  <?php if (!empty($ret['observaciones'])): ?><div class="retiro-obs">Obs.: <?= e($ret['observaciones']) ?></div><?php endif; ?>
                </div>
              <?php endforeach; ?>
            </div>
            <?php endif; ?>
          </div>

          <!-- Columna lateral: resumen mensual -->
          <div class="columna-historial">
            <div class="tarjeta-comun">
              <h3 class="tarjeta-comun-titulo mb-16">Resumen del ciclo lectivo</h3>
              <div class="dato-fila">
                <span>Días con clase</span>
                <strong class="texto-oscuro" id="historial-dias-con-clase"><?= e((string) $portal['diasConClase']) ?></strong>
              </div>
              <div class="dato-fila">
                <span>Faltas</span>
                <strong class="texto-rojo"><?= e(formato_numero($portal['faltasTotales'])) ?></strong>
              </div>
              <div class="dato-fila">
                <span>Presentes</span>
                <strong class="texto-verde"><?= e((int) $portal['presentes']) ?></strong>
              </div>
              <div class="dato-fila">
                <span>Clases ausente</span>
                <strong class="texto-rojo"><?= e((int) $portal['ausentes']) ?></strong>
              </div>
              <div class="dato-fila">
                <span>Tarde</span>
                <strong class="texto-naranja"><?= e((int) $portal['llegadasTarde']) ?></strong>
              </div>
              <div class="dato-fila">
                <span>Justificados</span>
                <strong class="texto-azul"><?= e((int) $portal['justificados']) ?></strong>
              </div>
            </div>
            <div class="tarjeta-comun">
              <h3 class="tarjeta-comun-titulo">Porcentaje acumulado</h3>
              <div class="progreso">
                <div class="progreso-cabecera">
                  <span>Asistencia</span>
                  <strong class="texto-verde"><?= $portal['porcentajeAsistencia'] !== null ? e(formato_numero($portal['porcentajeAsistencia'], 1)) . '%' : '—' ?></strong>
                </div>
                <div class="progreso-barra"><div class="progreso-relleno progreso-relleno--verde" style="width:<?= e($portal['porcentajeAsistencia'] ?? 0) ?>%"></div></div>
              </div>
              <?php $pctFaltas = $portal['maximoFaltas'] > 0 ? min(100, round($portal['faltasTotales'] / $portal['maximoFaltas'] * 100, 1)) : 0; ?>
              <div class="progreso">
                <div class="progreso-cabecera">
                  <span>Máximo permitido</span>
                  <strong class="texto-rojo"><?= e(formato_numero($portal['maximoFaltas'])) ?> faltas</strong>
                </div>
                <div class="progreso-barra"><div class="progreso-relleno progreso-relleno--rojo" style="width:<?= e($pctFaltas) ?>%"></div></div>
                <div class="progreso-nota"><?= e(formato_numero($portal['faltasTotales'])) ?> / <?= e(formato_numero($portal['maximoFaltas'])) ?> faltas acumuladas</div>
              </div>
            </div>
          </div>
        </div>
      </div>


      <!-- PANTALLA: HORARIOS -->
      <div class="pantalla" id="pantalla-horarios">
        <div class="page-header">
          <div class="page-title">
            <h1>Horarios</h1>
            <p>Tu horario semanal. Cada clase es una toma de asistencia.</p>
          </div>
        </div>

        <?php if (!$portal['horario']): ?>
          <div class="data-table-container estado-vacio" id="horario-sin-curso">
            Todavía no tenés un curso asignado. Cuando el Directivo apruebe tu inscripción vas a ver tu horario acá.
          </div>
        <?php else: ?>
          <div class="data-table-container mb-24">
            <div class="horario-curso">
              <span class="horario-curso-nombre"><?= e($cursoHorario) ?></span>
              <span class="horario-curso-total"><?= e($portal['horario']['total']) ?> clase(s) en la semana</span>
            </div>
          </div>
          <?php if ($portal['horario']['total'] === 0): ?>
            <div class="data-table-container estado-vacio">Tu curso todavía no tiene horario cargado.</div>
          <?php else:
            $horario = $portal['horario'];
            $horario_hoy = $portal['hoyNumero'];
            require __DIR__ . '/../partials/horario_semanal.php';
          endif; ?>
        <?php endif; ?>
      </div>


      <!-- PANTALLA: NOTIFICACIONES -->
      <div class="pantalla" id="pantalla-notificaciones">
        <div class="page-header">
          <div class="page-title">
            <h1>Notificaciones</h1>
            <p>Avisos de la escuela y alertas sobre tu asistencia.</p>
          </div>
        </div>
        <div class="tarjeta-comun">
          <div id="lista-notificaciones-alumno"></div>
        </div>
      </div>


      <!-- PANTALLA: ASIGNAR PADRE/TUTOR -->
      <div class="pantalla" id="pantalla-tutor">
        <div class="page-header">
          <div class="page-title">
            <h1>Asignar Padre/Tutor</h1>
            <p>Cargá los datos de tu padre, madre o tutor. La Dirección revisa la solicitud y, si la aprueba, le entrega un código para que cree su contraseña.</p>
          </div>
        </div>

        <div class="tutor-cuadricula">
          <div class="tarjeta-comun">
            <h3 class="tarjeta-comun-titulo mb-16">Nueva solicitud</h3>
            <form id="form-vincular-tutor" onsubmit="return enviarSolicitudTutor(event)" novalidate>
              <div class="form-grid-2">
                <div class="form-group">
                  <label class="form-label" for="tutor-nombre">Nombre</label>
                  <input class="form-control" type="text" id="tutor-nombre" name="nombre" maxlength="100" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="tutor-apellido">Apellido</label>
                  <input class="form-control" type="text" id="tutor-apellido" name="apellido" maxlength="100" required>
                </div>
              </div>
              <div class="form-grid-2">
                <div class="form-group">
                  <label class="form-label" for="tutor-dni">DNI</label>
                  <input class="form-control" type="text" id="tutor-dni" name="dni" inputmode="numeric" maxlength="10" placeholder="Sin puntos" required>
                </div>
                <div class="form-group">
                  <label class="form-label" for="tutor-relacion">Relación</label>
                  <select class="form-control" id="tutor-relacion" name="relacion" required>
                    <option value="">Elegí...</option>
                    <option value="padre">Padre</option>
                    <option value="madre">Madre</option>
                    <option value="tutor">Tutor/a</option>
                  </select>
                </div>
              </div>
              <div class="form-group mb-16">
                <label class="form-label" for="tutor-email">Correo electrónico</label>
                <input class="form-control" type="email" id="tutor-email" name="email" maxlength="150" required>
              </div>
              <div class="form-group mb-24">
                <label class="form-label" for="tutor-telefono">Teléfono</label>
                <input class="form-control" type="tel" id="tutor-telefono" name="telefono" maxlength="30" required>
              </div>
              <button type="submit" class="btn-primary form-tutor-enviar" id="btn-enviar-tutor">Enviar solicitud</button>
            </form>
          </div>

          <div class="tarjeta-comun">
            <h3 class="tarjeta-comun-titulo mb-16">Mis solicitudes</h3>
            <div id="lista-solicitudes-tutor" class="lista-solicitudes-tutor">
              <?php if (empty($portal['solicitudesTutor'])): ?>
                <div class="solicitud-tutor-vacia estado-vacio">Todavía no enviaste ninguna solicitud.</div>
              <?php else: foreach ($portal['solicitudesTutor'] as $sol): ?>
                <div class="solicitud-tutor">
                  <div class="solicitud-tutor-cabecera">
                    <strong><?= e($sol['nombre']) ?></strong>
                    <span class="status-badge <?= e($insigniaSolicitud[$sol['estado']] ?? 'inactive') ?>"><?= e(['pendiente' => 'Pendiente', 'aprobado' => 'Aprobada', 'rechazado' => 'Rechazada'][$sol['estado']] ?? $sol['estado']) ?></span>
                  </div>
                  <div class="solicitud-tutor-detalle"><?= e(ucfirst($sol['relacion'])) ?> · <?= e($sol['email']) ?> · <?= e(format_date_short_argentina($sol['fecha'])) ?></div>
                  <?php if ($sol['estado'] === 'rechazado' && !empty($sol['motivo_rechazo'])): ?>
                    <div class="solicitud-tutor-motivo">Motivo: <?= e($sol['motivo_rechazo']) ?></div>
                  <?php endif; ?>
                </div>
              <?php endforeach; endif; ?>
            </div>
          </div>
        </div>
      </div>


      <!-- PANTALLA: PERFIL -->
      <div class="pantalla" id="pantalla-perfil">
        <div class="page-header">
          <div class="page-title">
            <h1>Mi Perfil</h1>
            <p>Tus datos personales y los de tu Padre/Tutor.</p>
          </div>
        </div>

        <div class="tarjeta-comun mb-24">
          <div class="profile-top">
            <div class="profile-avatar">
              <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
            </div>
            <div>
              <div class="profile-name"><?php echo e($nombre_completo); ?></div>
              <div class="profile-tags">
                <span class="status-badge info"><?= e($cursoLabel ?: 'Sin curso') ?><?= $curso && $curso['especialidad_nombre'] ? ' ' . e($curso['especialidad_nombre']) : '' ?></span>
                <?php if ($curso): ?><span class="status-badge inactive">Turno <?= e($curso['turno']) ?></span><?php endif; ?>
              </div>
            </div>
          </div>
          <div class="profile-actions">
            <form method="POST" action="index.php" class="js-logout-form">
              <input type="hidden" name="action" value="logout">
              <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
              <button type="submit" class="btn-danger">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
                Cerrar Sesión
              </button>
            </form>
          </div>
        </div>

        <div class="perfil-cuadricula">
          <div class="tarjeta-comun">
            <h3 class="tarjeta-comun-titulo mb-16">Datos del alumno</h3>
            <div class="profile-data-row">
              <div class="profile-data-label">DNI</div>
              <div class="profile-data-val"><?= e($usuario['dni'] ?? 'No informado') ?></div>
            </div>
            <div class="profile-data-row">
              <div class="profile-data-label">Fecha de nacimiento</div>
              <div class="profile-data-val"><?= !empty($usuario['fecha_nacimiento']) ? e(date('d/m/Y', strtotime($usuario['fecha_nacimiento']))) : 'No informado' ?></div>
            </div>
            <div class="profile-data-row">
              <div class="profile-data-label">Curso y división</div>
              <div class="profile-data-val"><?= $curso ? e($curso['anio']) . '° Año - ' . e($curso['division']) . '° Div.' : 'Sin curso asignado' ?></div>
            </div>
            <div class="profile-data-row">
              <div class="profile-data-label">Turno asignado</div>
              <div class="profile-data-val"><?= $curso ? e(ucfirst($curso['turno'])) : 'No informado' ?></div>
            </div>
            <div class="profile-data-row">
              <div class="profile-data-label">Orientación académica</div>
              <div class="profile-data-val"><?= $curso && $curso['especialidad_nombre'] ? e($curso['especialidad_nombre']) : 'No informado' ?></div>
            </div>
          </div>

          <div class="tarjeta-comun">
            <h3 class="tarjeta-comun-titulo mb-16">Datos del tutor</h3>
            <?php if ($portal['tutor']): $tutor = $portal['tutor']; ?>
              <div class="profile-data-row">
                <div class="profile-data-label">Responsable legal (<?= e(ucfirst($tutor['relacion'])) ?>)</div>
                <div class="profile-data-val"><?= e($tutor['nombre'] . ' ' . $tutor['apellido']) ?></div>
              </div>
              <div class="profile-data-row">
                <div class="profile-data-label">Teléfono de contacto</div>
                <div class="profile-data-val"><?= e($tutor['telefono'] ?? 'No informado') ?></div>
              </div>
              <div class="profile-data-row">
                <div class="profile-data-label">Correo electrónico</div>
                <div class="profile-data-val"><?= e($tutor['email']) ?></div>
              </div>
            <?php else: ?>
              <div class="texto-vacio">Sin tutor vinculado todavía.</div>
            <?php endif; ?>
          </div>
        </div>
      </div>

    </div>
  </main>
</div>
</div>

<script>
  // Datos reales inyectados por el servidor (ver AlumnoController::portalData()).
  window.SERVER_DATA = <?php
    echo json_encode([
      'calendario' => $portal['calendario'],
      'csrfToken' => csrf_token(),
      'notificaciones' => array_map(fn($n) => [
        'id' => (int) $n['id'],
        'titulo' => $n['titulo'],
        'contenido' => $n['contenido'],
        'tipo' => $n['tipo'],
        'fecha' => format_date_short_argentina($n['created_at']),
        'leida' => (bool) $n['leida'],
      ], $portal['notificaciones']),
    ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
  ?>;
</script>
<script src="../public/assets/js/toast.js?v=2"></script>
<script src="../public/assets/js/polling.js?v=2"></script>
<script src="../public/assets/js/alumnos.js?v=15"></script>
