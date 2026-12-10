<?php
require_role('admin');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../models/Curso.php';
require_once __DIR__ . '/../../models/Comunicado.php';
require_once __DIR__ . '/../../models/Mensaje.php';
require_once __DIR__ . '/../../models/Reporte.php';
require_once __DIR__ . '/../../models/Notificacion.php';

$db = Database::getConnection();
$usuario_id = $_SESSION['usuario_id'];
$stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
$stmt->execute([$usuario_id]);
$admin_user = $stmt->fetch(PDO::FETCH_ASSOC);

// ------------------------------------------------------------------
// Todas las estadísticas de este panel salen de la BD real. Ninguna
// está hardcodeada — si no hay datos para un valor, se muestra un
// estado vacío honesto en vez de inventar un número.
// ------------------------------------------------------------------
$total_alumnos = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'alumno'")->fetchColumn();
$total_preceptores = (int) $db->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'preceptor'")->fetchColumn();
$cursos_activos = Curso::countByEstado('activo');

// "Hoy" en zona horaria Argentina (no la del servidor). Asistencia e
// inasistencias con el mismo criterio que Reportes (Reporte::asistenciaDelDia:
// faltas de resumen_asistencia_diaria sobre los alumno-días con toma).
$hoyArgentina = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d');
$asistenciaHoy = Reporte::asistenciaDelDia($hoyArgentina);
// Si hoy todavía no se tomó asistencia, se muestra el último día con datos.
$ultimoDiaConDatos = null;
if ($asistenciaHoy === null) {
    $ultimaFecha = Reporte::ultimaFechaConTomas($hoyArgentina);
    $ultimoDiaConDatos = $ultimaFecha ? Reporte::asistenciaDelDia($ultimaFecha) : null;
}
$formatoFaltas = fn(float $f) => rtrim(rtrim(number_format($f, 2, ',', '.'), '0'), ',');

// Mensajería: mismo modelo real que ya usa el módulo de Mensajes.
$conversacionesAdmin = Mensaje::getAllConversations($usuario_id);
$mensajes_pendientes = array_sum(array_column($conversacionesAdmin, 'no_leidos'));
$ultimaConversacion = $conversacionesAdmin[0] ?? null;

// Comunicado global más reciente (activo).
$comunicadosRecientes = Comunicado::vigentesPara(null, 1);
$ultimoComunicado = $comunicadosRecientes[0] ?? null;

// Tendencia: últimas fechas reales con asistencia tomada (hasta 7). No
// se usan "los últimos 7 días de calendario" porque en un día sin
// ninguna asistencia tomada no hay datos que mostrar.
$fechasConDatos = $db->query("SELECT DISTINCT fecha FROM registros_asistencia WHERE estado != 'anulada' ORDER BY fecha DESC LIMIT 7")->fetchAll(PDO::FETCH_COLUMN);
sort($fechasConDatos);
$tendencia_labels = [];
$tendencia_valores = [];
foreach ($fechasConDatos as $fecha) {
    $dia = Reporte::asistenciaDelDia($fecha);
    $tendencia_labels[] = date('d/m', strtotime($fecha));
    $tendencia_valores[] = $dia ? $dia['porcentaje'] : 0;
}

// Ausentismo por curso en el mismo período de la tendencia: todos los
// cursos con tomas (de mayor a menor ausentismo) y, al final, cuántos no
// tuvieron tomas. Mismo cálculo que Reportes.
$ausentismoPorCurso = [];
$cursosSinTomas = 0;
$periodoDesde = $fechasConDatos[0] ?? null;
$periodoHasta = $fechasConDatos ? end($fechasConDatos) : null;
if ($periodoDesde) {
    $ausentismoPorCurso = Reporte::asistenciaPorCurso(['fecha_desde' => $periodoDesde, 'fecha_hasta' => $periodoHasta]);
    usort($ausentismoPorCurso, fn($a, $b) => $b['porcentaje_ausentismo'] <=> $a['porcentaje_ausentismo'] ?: strcmp($a['division'], $b['division']));
    $cursosSinTomas = max(0, (int) $cursos_activos - count($ausentismoPorCurso));
}
$linkReportes = $periodoDesde
    ? 'index.php?page=admin/reportes&periodo=personalizado&fecha_desde=' . urlencode($periodoDesde) . '&fecha_hasta=' . urlencode($periodoHasta)
    : 'index.php?page=admin/reportes';
?>

<style>
    .kpi-empty { font-size: 15px; font-weight: 700; color: #071D3A; margin-top: 6px; line-height: 1.3; }
    .kpi-sub { font-size: 12px; color: #6C757D; margin-top: 6px; line-height: 1.35; }
    .ausentismo-lista { max-height: 320px; overflow-y: auto; border: 1px solid #E9ECEF; border-radius: 10px; }
    .ausentismo-fila { display: flex; align-items: center; gap: 12px; padding: 10px 14px; border-bottom: 1px solid #F1F3F5; }
    .ausentismo-fila:last-child { border-bottom: none; }
    .ausentismo-fila .badge-curso { min-width: 140px; }
    .ausentismo-barra { flex: 1; height: 8px; background: #F1F3F5; border-radius: 4px; overflow: hidden; }
    .ausentismo-barra span { display: block; height: 100%; background: #DC3545; border-radius: 4px; }
    .ausentismo-valor { width: 56px; text-align: right; font-weight: 700; color: #071D3A; }
    .ausentismo-sin-tomas { color: #ADB5BD; font-size: 13px; margin: 10px 2px 0; }
    @media (max-width: 600px) { .ausentismo-fila .badge-curso { min-width: 0; } }
</style>
<div class="dashboard-wrapper">
    <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

    <main class="main-content">
        <?php require __DIR__ . '/../layouts/header.php'; ?>

        <div class="dashboard-body">
            <!-- Page Header -->
            <div class="page-header">
                <div class="page-title">
                    <h1>Resumen Institucional</h1>
                    <p>Estado del sistema y asistencia en tiempo real para EEST N°1</p>
                </div>
                <div class="date-badge">
                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                        <line x1="16" y1="2" x2="16" y2="6"/>
                        <line x1="8" y1="2" x2="8" y2="6"/>
                        <line x1="3" y1="10" x2="21" y2="10"/>
                    </svg>
                    <?= e(format_date_long_argentina()) ?>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="kpi-grid">
                <div class="kpi-card">
                    <div class="kpi-label">Total Alumnos</div>
                    <div class="kpi-value"><?= number_format($total_alumnos, 0, ',', '.') ?></div>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Total Preceptores</div>
                    <div class="kpi-value"><?= $total_preceptores ?></div>
                </div>

                <div class="kpi-card" style="border-left: 3px solid #006397;" id="kpi-asistencia-hoy">
                    <div class="kpi-label" style="color: #006397;">Asistencia Hoy</div>
                    <?php if ($asistenciaHoy): ?>
                        <div class="kpi-value"><?= e(str_replace('.', ',', (string) $asistenciaHoy['porcentaje'])) ?>%</div>
                        <div class="kpi-sub"><?= e((string) $asistenciaHoy['alumnos']) ?> alumnos con toma</div>
                    <?php else: ?>
                        <div class="kpi-empty">Todavía no se tomó asistencia hoy</div>
                        <?php if ($ultimoDiaConDatos): ?>
                            <div class="kpi-sub">Último día con datos: <?= e(date('d/m/Y', strtotime($ultimoDiaConDatos['fecha']))) ?> · <?= e(str_replace('.', ',', (string) $ultimoDiaConDatos['porcentaje'])) ?>% de asistencia</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="kpi-card" style="border-left: 3px solid #DC3545;" id="kpi-inasistencias-hoy">
                    <div class="kpi-label" style="color: #DC3545;">Inasistencias Hoy</div>
                    <?php if ($asistenciaHoy): ?>
                        <div class="kpi-value" style="color: #DC3545;"><?= e($formatoFaltas($asistenciaHoy['faltas'])) ?></div>
                        <div class="kpi-sub">faltas (turno principal y contraturno)</div>
                    <?php else: ?>
                        <div class="kpi-empty">Todavía no se tomó asistencia hoy</div>
                        <?php if ($ultimoDiaConDatos): ?>
                            <div class="kpi-sub">Último día con datos: <?= e(date('d/m/Y', strtotime($ultimoDiaConDatos['fecha']))) ?> · <?= e($formatoFaltas($ultimoDiaConDatos['faltas'])) ?> inasistencias</div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="kpi-card">
                    <div class="kpi-label">Cursos Activos</div>
                    <div class="kpi-value"><?= $cursos_activos ?></div>
                </div>

                <div class="kpi-card kpi-card-blue">
                    <div class="kpi-label">Mensajes Pendientes</div>
                    <div class="kpi-value"><?= $mensajes_pendientes ?></div>
                </div>
            </div>

            <!-- Dashboard Grid (Charts + Side Cards) -->
            <div class="dash-row" style="margin-top: 32px;">
                <div class="dash-col-main">
                    <!-- Chart Card -->
                    <div class="dashboard-card">
                        <div class="dashboard-card-header">
                            <h3>Tendencias de Asistencia</h3>
                        </div>
                        <?php if (!empty($tendencia_labels)): ?>
                        <div class="chart-container">
                            <canvas id="attendanceChart"></canvas>
                        </div>
                        <?php else: ?>
                        <p style="color: #6C757D; padding: 24px 0;">Todavía no hay registros de asistencia para graficar una tendencia.</p>
                        <?php endif; ?>

                        <!-- Ausentismo por curso: todos los cursos del período -->
                        <div style="margin-top: 24px;" id="ausentismo-por-curso">
                            <div style="display: flex; justify-content: space-between; align-items: baseline; gap: 12px; flex-wrap: wrap; margin-bottom: 12px;">
                                <h4 style="font-size: 18px; font-weight: 700; color: #071D3A; margin: 0;">Ausentismo por Curso</h4>
                                <a href="<?= e($linkReportes) ?>" class="card-action-btn" style="text-decoration: none;" id="link-ausentismo-reportes">Ver en Reportes</a>
                            </div>
                            <?php if ($periodoDesde): ?>
                                <p style="color: #6C757D; font-size: 13px; margin: 0 0 12px;">Del <?= e(date('d/m/Y', strtotime($periodoDesde))) ?> al <?= e(date('d/m/Y', strtotime($periodoHasta))) ?> (últimos días con tomas), de mayor a menor ausentismo.</p>
                            <?php endif; ?>
                            <?php if (empty($ausentismoPorCurso)): ?>
                                <p style="color: #6C757D;">Sin datos suficientes todavía.</p>
                            <?php else: ?>
                                <div class="ausentismo-lista">
                                    <?php foreach ($ausentismoPorCurso as $curso): ?>
                                        <div class="ausentismo-fila">
                                            <span class="badge-curso"><?= e($curso['division']) ?><?= $curso['especialidad'] ? ' · ' . e($curso['especialidad']) : '' ?></span>
                                            <div class="ausentismo-barra"><span style="width: <?= e((string) min(100, $curso['porcentaje_ausentismo'])) ?>%;"></span></div>
                                            <span class="ausentismo-valor"><?= e(str_replace('.', ',', (string) $curso['porcentaje_ausentismo'])) ?>%</span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                                <?php if ($cursosSinTomas > 0): ?>
                                    <p class="ausentismo-sin-tomas"><?= e((string) $cursosSinTomas) ?> <?= $cursosSinTomas === 1 ? 'curso' : 'cursos' ?> sin tomas en el período</p>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="dash-col-side">
                    <?php
                    // Alertas de inasistencias dirigidas al Admin (umbral de
                    // máximo de faltas, ver NotificacionFaltas).
                    // Solo las no leídas: la que se marca como leída (acá o
                    // en la campana) desaparece. El contador cuenta solo
                    // estas alertas (la campana suma también los pedidos de
                    // contraseña).
                    $alertasAdmin = array_values(array_filter(
                        Notificacion::visiblesPara((int) $usuario_id, 'admin', ['alerta'], 200),
                        fn($a) => !$a['leida']
                    ));
                    $alertasNoLeidas = count($alertasAdmin);
                    $alertasAdmin = array_slice($alertasAdmin, 0, 5);
                    ?>
                    <div class="dashboard-card" id="card-alertas-admin">
                        <div class="dashboard-card-header">
                            <h3>Alertas de inasistencias</h3>
                            <?php if ($alertasNoLeidas > 0): ?>
                                <span class="badge" id="badge-alertas-admin" style="background: #DC3545;"><?= e((string) $alertasNoLeidas) ?> sin leer</span>
                            <?php endif; ?>
                        </div>
                        <p id="alertas-admin-vacio" style="color: #6C757D; padding: 8px 0;<?= $alertasAdmin ? ' display:none;' : '' ?>">No hay alertas sin leer.</p>
                        <?php foreach ($alertasAdmin as $al): ?>
                            <div class="message-item alerta-admin" id="alerta-admin-<?= (int) $al['id'] ?>">
                                <div class="message-content" style="width:100%;">
                                    <div class="message-header"><span class="message-title"><?= e($al['titulo']) ?></span></div>
                                    <p class="message-text"><?= e($al['contenido']) ?></p>
                                    <span class="message-meta"><?= e(format_date($al['created_at'], 'd/m/Y H:i')) ?></span>
                                    <button type="button" class="card-action-btn" style="margin-left:8px;" onclick="marcarAlertaAdmin(<?= (int) $al['id'] ?>, this)">Marcar como leída</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <script>
                    function marcarAlertaAdmin(id, boton) {
                        boton.disabled = true;
                        fetch('index.php?page=admin/marcar_notificacion_leida_ajax', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: new URLSearchParams({ notificacion_id: id, csrf_token: <?= json_encode(csrf_token()) ?> })
                        }).then(function (r) { return r.json(); }).then(function (data) {
                            if (!data.ok) { boton.disabled = false; return; }
                            quitarAlertaAdmin(id);
                            // Campana del header: baja el contador y sale del listado.
                            if (window.NotificacionesAdmin) window.NotificacionesAdmin.leida(id, data.noLeidas);
                        }).catch(function () { boton.disabled = false; });
                    }
                    // Saca una alerta leída de la tarjeta (null = todas) y baja su contador.
                    function quitarAlertaAdmin(id) {
                        var items = id === null
                            ? document.querySelectorAll('.alerta-admin')
                            : [document.getElementById('alerta-admin-' + id)];
                        var badge = document.getElementById('badge-alertas-admin');
                        Array.prototype.forEach.call(items, function (el) {
                            if (!el) return;
                            el.remove();
                            if (badge) {
                                var resto = parseInt(badge.textContent, 10) - 1;
                                if (resto > 0) badge.textContent = resto + ' sin leer'; else { badge.remove(); badge = null; }
                            }
                        });
                        if (id === null && badge) badge.remove();
                        if (!document.querySelector('.alerta-admin')) document.getElementById('alertas-admin-vacio').style.display = '';
                    }
                    </script>

                    <!-- Messages Card -->
                    <div class="dashboard-card">
                        <div class="dashboard-card-header">
                            <h3>Mensajes</h3>
                            <?php if ($mensajes_pendientes > 0): ?>
                                <span class="badge" style="background: #006397;"><?= e($mensajes_pendientes) ?> Nuevos</span>
                            <?php endif; ?>
                        </div>

                        <?php if ($ultimaConversacion): ?>
                        <div class="message-item">
                            <div class="message-avatar">
                                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                    <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                                    <circle cx="12" cy="7" r="4"/>
                                </svg>
                            </div>
                            <div class="message-content">
                                <div class="message-header">
                                    <span class="message-title"><?= $ultimaConversacion['otroParticipante'] ? e($ultimaConversacion['otroParticipante']['apellido'] . ', ' . $ultimaConversacion['otroParticipante']['nombre']) : e($ultimaConversacion['titulo'] ?? 'Conversación') ?></span>
                                </div>
                                <p class="message-text"><?= e($ultimaConversacion['ultimo_mensaje'] ?? 'Sin mensajes todavía') ?></p>
                                <span class="message-meta"><?= e(format_date($ultimaConversacion['ultimo_mensaje_fecha'], 'd/m/Y H:i')) ?></span>
                            </div>
                        </div>
                        <?php else: ?>
                        <p style="color: #6C757D; padding: 8px 0;">No hay conversaciones todavía.</p>
                        <?php endif; ?>

                        <a href="index.php?page=admin/mensajes" class="btn-outline" style="width: 100%; margin-top: 8px; text-align: center; display: block; text-decoration: none; box-sizing: border-box;">Abrir Mensajería</a>
                    </div>

                    <!-- Notices Card -->
                    <div class="dashboard-card">
                        <div class="dashboard-card-header">
                            <h3 style="color: #6C757D; text-transform: uppercase; font-size: 15px; font-weight: 600;">Comunicados Recientes</h3>
                        </div>

                        <?php if ($ultimoComunicado): ?>
                        <div class="notice-card">
                            <div class="notice-header">
                                <div class="notice-icon">
                                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                                        <path d="M16 2v4M8 2v4M3 10h18"/>
                                    </svg>
                                </div>
                            </div>
                            <h4 class="notice-title"><?= e($ultimoComunicado['titulo']) ?></h4>
                            <p class="notice-text"><?= e(mb_strimwidth($ultimoComunicado['contenido'], 0, 160, '…')) ?></p>
                            <p class="notice-meta"><?= e(format_date($ultimoComunicado['created_at'], 'd/m/Y')) ?></p>
                        </div>
                        <?php else: ?>
                        <p style="color: #6C757D; padding: 8px 0;">No hay comunicados vigentes. Los publica la Dirección.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>

<?php if (!empty($tendencia_labels)): ?>
<script src="<?= url('assets/vendor/chart/chart.umd.min.js') ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    // Sin Chart.js (archivo no disponible) el dashboard sigue funcionando sin el gráfico.
    if (typeof Chart === 'undefined') return;
    const ctx = document.getElementById('attendanceChart').getContext('2d');
    new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?= json_encode($tendencia_labels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
            datasets: [{
                label: '% Asistencia',
                data: <?= json_encode($tendencia_valores, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?>,
                borderColor: '#071D3A',
                backgroundColor: 'rgba(7, 29, 58, 0.05)',
                borderWidth: 4,
                fill: true,
                tension: 0.3,
                pointBackgroundColor: '#071D3A',
                pointRadius: 3
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: false,
                    min: 0,
                    max: 100,
                    ticks: {
                        stepSize: 10,
                        color: '#6C757D',
                        font: { weight: '700' }
                    },
                    grid: {
                        color: 'rgba(0,0,0,0.05)',
                        drawBorder: false
                    }
                },
                x: {
                    ticks: {
                        color: '#6C757D',
                        font: { weight: '700', size: 12 }
                    },
                    grid: { display: false }
                }
            }
        }
    });
});
</script>
<?php endif; ?>
