<?php
/**
 * Admin → Reportes. Los datos los arma AdminReportesController::index()
 * con Estadisticas (los mismos cálculos que los paneles). Todos los
 * filtros viajan en la URL: un reporte se puede guardar o compartir con
 * el enlace.
 */
require_role('admin');
require_once __DIR__ . '/../../controllers/AdminReportesController.php';

$data = AdminReportesController::index();
$filtros = $data['filtros'];
$op = $data['opciones'];
$R = 'AdminReportesController';
$n = fn($v) => AdminReportesController::num($v);
$urlCon = fn(array $cambios = []) => AdminReportesController::urlConFiltros($filtros, $cambios);
$sinFiltro = fn(string $clave) => $urlCon([$clave => null]);

// Nombre del alumno elegido (para el campo de búsqueda).
$alumnoTexto = '';
if ($filtros['alumno_id'] !== '' && !empty($data['detalle'])) {
    $alumnoTexto = $data['detalle']['alumno']['apellido'] . ', ' . $data['detalle']['alumno']['nombre'];
}

// Campos ocultos con los filtros vigentes (formularios de exportación).
$camposFiltros = function () use ($filtros) {
    $html = '';
    foreach ($filtros as $k => $v) {
        if ($v === '') continue;
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    }
    return $html;
};

?>

<div class="dashboard-wrapper">
    <?php require __DIR__ . '/../layouts/sidebar.php'; ?>

    <main class="main-content">
        <?php require __DIR__ . '/../layouts/header.php'; ?>

        <div class="dashboard-body reportes" id="reportes-root">
            <div class="page-header mb-24">
                <div class="page-title">
                    <h1>Reportes de asistencia</h1>
                    <p><?= e($R::textoPeriodo($filtros)) ?></p>
                </div>
                <div class="reportes-exportar">
                    <form method="POST" action="index.php?page=admin/reportes">
                        <input type="hidden" name="action" value="exportar_csv">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <?= $camposFiltros() ?>
                        <button type="submit" class="btn-outline" id="btn-exportar-csv">Exportar CSV</button>
                    </form>
                    <?php if ($data['pdf_disponible']): ?>
                    <form method="POST" action="index.php?page=admin/reportes">
                        <input type="hidden" name="action" value="exportar_pdf">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <?= $camposFiltros() ?>
                        <button type="submit" class="btn-primary-sm" id="btn-exportar-pdf">Exportar PDF</button>
                    </form>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Filtros: todos van en la URL -->
            <form method="GET" action="index.php" class="dashboard-card mb-24 reportes-filtros" id="form-filtros">
                <input type="hidden" name="page" value="admin/reportes">
                <input type="hidden" name="periodo" id="campo-periodo" value="<?= e($filtros['periodo']) ?>">

                <div class="reportes-periodos">
                    <span class="filtro-etiqueta">Período</span>
                    <nav class="pestanas" aria-label="Período">
                        <?php foreach ($R::PERIODOS as $clave => $texto): if ($clave === 'personalizado') continue; ?>
                            <a class="pestana<?= $filtros['periodo'] === $clave ? ' active' : '' ?>" href="<?= e($urlCon(['periodo' => $clave, 'fecha_desde' => null, 'fecha_hasta' => null])) ?>"
                               <?= $filtros['periodo'] === $clave ? 'aria-current="true"' : '' ?>><?= e($texto) ?></a>
                        <?php endforeach; ?>
                    </nav>
                    <div class="reportes-rango">
                        <label for="fecha_desde">Desde</label>
                        <input type="date" class="filter-input" id="fecha_desde" name="fecha_desde" value="<?= e($filtros['fecha_desde']) ?>" max="<?= e(date('Y-m-d')) ?>">
                        <label for="fecha_hasta">Hasta</label>
                        <input type="date" class="filter-input" id="fecha_hasta" name="fecha_hasta" value="<?= e($filtros['fecha_hasta']) ?>" max="<?= e(date('Y-m-d')) ?>">
                    </div>
                </div>

                <div class="reportes-campos">
                    <label class="reportes-campo">
                        <span>Año</span>
                        <select name="anio" class="filter-input" id="filtro-anio">
                            <option value="">Todos</option>
                            <?php foreach ($op['anios'] as $a): ?>
                                <option value="<?= e((string) $a) ?>" <?= $filtros['anio'] === (string) $a ? 'selected' : '' ?>><?= e($a . '° año') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Especialidad</span>
                        <select name="especialidad_id" class="filter-input" id="filtro-especialidad">
                            <option value="">Todas</option>
                            <?php foreach ($op['especialidades'] as $esp): ?>
                                <option value="<?= e((string) $esp['id']) ?>" data-basico="<?= Curso::esCicloBasico($esp) ? '1' : '0' ?>" <?= $filtros['especialidad_id'] === (string) $esp['id'] ? 'selected' : '' ?>><?= e($esp['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Curso</span>
                        <select name="curso_id" class="filter-input" id="filtro-curso">
                            <option value="">Todos</option>
                            <?php foreach ($op['cursos'] as $c): ?>
                                <option value="<?= e((string) $c['id']) ?>" data-anio="<?= (int) $c['anio'] ?>" data-especialidad="<?= e((string) $c['especialidad_id']) ?>" <?= $filtros['curso_id'] === (string) $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['anio'] . '° ' . $c['division'] . '° · ' . ($c['especialidad_nombre'] ?? '') . ' · ' . $c['turno']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Materia</span>
                        <select name="materia_id" class="filter-input" id="filtro-materia">
                            <option value="">Todas</option>
                            <?php foreach ($op['materias'] as $m):
                                // Año y especialidad de la materia (de 4° en adelante, sin especialidad = ambas).
                                $anioM = (int) ($m['anio_correspondiente'] ?? 0);
                                $espM = $m['especialidad_nombre'] ?? ($anioM >= 4 ? 'Ambas especialidades' : null);
                                $extra = trim(($anioM ? $anioM . '°' : '') . ($espM ? ($anioM ? ' · ' : '') . $espM : ''));
                            ?>
                                <option value="<?= e((string) $m['id']) ?>" data-anio="<?= $anioM ?: '' ?>" data-especialidad="<?= e((string) ($m['especialidad_id'] ?? '')) ?>" <?= $filtros['materia_id'] === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nombre'] . ($extra !== '' ? ' — ' . $extra : '')) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <div class="reportes-campo reportes-campo--alumno">
                        <label for="buscar-alumno">Alumno</label>
                        <input type="hidden" name="alumno_id" id="alumno_id" value="<?= e($filtros['alumno_id']) ?>">
                        <input type="search" class="filter-input" id="buscar-alumno" autocomplete="off" placeholder="Apellido, nombre o DNI"
                               value="<?= e($alumnoTexto) ?>" role="combobox" aria-expanded="false" aria-controls="sugerencias-alumno" aria-autocomplete="list">
                        <ul class="reportes-sugerencias" id="sugerencias-alumno" role="listbox" hidden></ul>
                    </div>
                </div>

                <div class="reportes-acciones">
                    <?php if ($data['filtros_legibles']): ?>
                        <div class="reportes-chips" aria-label="Filtros aplicados">
                            <?php
                            $claves = array_values(array_filter(['anio', 'especialidad_id', 'curso_id', 'materia_id', 'alumno_id'], fn($k) => $filtros[$k] !== ''));
                            foreach ($data['filtros_legibles'] as $i => $texto): ?>
                                <a class="reportes-chip" href="<?= e($sinFiltro($claves[$i])) ?>" title="Quitar este filtro"><?= e($texto) ?> <span aria-hidden="true">×</span></a>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                    <a class="btn-outline" href="index.php?page=admin/reportes&amp;periodo=<?= e($filtros['periodo'] === 'personalizado' ? 'ciclo' : $filtros['periodo']) ?>">Limpiar filtros</a>
                    <button type="submit" class="btn-primary-sm" id="btn-aplicar-filtros">Aplicar filtros</button>
                </div>
            </form>

<?php if ($data['vista'] === 'alumno'): ?>
            <?php require __DIR__ . '/../partials/reportes_alumno.php'; ?>
<?php else:
    $ind = $data['indicadores'];
    $g = $data['graficos'];
    $sinDatos = $ind['alumnos'] === 0;
?>
            <?php if ($sinDatos): ?>
                <div class="dashboard-card mb-24 estado-vacio reportes-vacio" id="reportes-sin-datos">
                    <strong>No hay tomas de asistencia en este período con estos filtros.</strong>
                    <?php if ($data['ultima_fecha']): ?>
                        <p>El último día con tomas es el <?= e($R::fecha($data['ultima_fecha'])) ?>.
                            <a href="<?= e($urlCon(['periodo' => 'personalizado', 'fecha_desde' => $data['ultima_fecha'], 'fecha_hasta' => $data['ultima_fecha']])) ?>">Ver ese día</a></p>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <!-- Indicadores -->
            <section class="kpi-grid reportes-kpis mb-24" aria-label="Indicadores del período" id="reportes-indicadores">
                <?php foreach ($R::filasIndicadores($ind, $data['variaciones']) as $k): $sentido = $R::sentidoVariacion($k); ?>
                    <div class="kpi-card" data-indicador="<?= e($k['clave']) ?>">
                        <div class="kpi-label"><?= e($k['texto']) ?></div>
                        <div class="kpi-value"><?= e($R::formatoIndicador($k)) ?></div>
                        <?php if ($k['diferencia'] !== null): ?>
                            <div class="kpi-variacion <?= e($sentido) ?>" title="Período anterior: <?= e($R::formatoIndicador(['valor' => $k['anterior']] + $k)) ?>">
                                <?= e($R::textoVariacion($k)) ?> <span>vs. anterior (<?= e($R::formatoIndicador(['valor' => $k['anterior']] + $k)) ?>)</span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </section>
            <p class="reportes-nota mb-24">
                <?php if ($data['periodo_anterior']): ?>
                    Comparado con <?= e($R::fecha($data['periodo_anterior']['desde'])) ?><?= $data['periodo_anterior']['hasta'] !== $data['periodo_anterior']['desde'] ? ' al ' . e($R::fecha($data['periodo_anterior']['hasta'])) : '' ?>.
                <?php else: ?>
                    El ciclo lectivo completo no tiene un período anterior para comparar.
                <?php endif; ?>
                Las faltas y los alumnos por umbral cuentan solo las faltas dentro del período.
                <?php if ($filtros['materia_id'] !== ''): ?>
                    Con una materia, se cuentan las faltas de los días en que el alumno tuvo esa clase.
                <?php endif; ?>
            </p>

            <?php if (!$sinDatos): ?>
            <!-- Gráficos (Chart.js local); cada uno tiene su tabla de datos -->
            <div class="reportes-graficos mb-24">
                <?php
                $graficos = [
                    ['id' => 'evolucion', 'titulo' => 'Evolución del % de asistencia', 'ancho' => true,
                     'filas' => array_map(fn($e) => [$e['etiqueta'], $n($e['porcentaje']) . '%', $n($e['faltas'])], $g['evolucion']),
                     'columnas' => ['Período', 'Asistencia', 'Faltas']],
                    ['id' => 'dias', 'titulo' => 'Faltas por día de la semana', 'ancho' => true,
                     'filas' => array_map(fn($d) => [$d['dia'], $n($d['promedio']), $n($d['faltas']), (string) $d['dias']], $g['dias_semana']),
                     'columnas' => ['Día', 'Promedio por día', 'Faltas', 'Días con clase']],
                    ['id' => 'cursos', 'titulo' => 'Ausentismo por curso',
                     'filas' => array_map(fn($c) => [$c['division'] . '° ' . ($c['especialidad'] ?? ''), $n($c['porcentaje_ausentismo']) . '%', $n($c['porcentaje']) . '%', $n($c['faltas'])], $g['cursos']),
                     'columnas' => ['Curso', 'Ausentismo', 'Asistencia', 'Faltas']],
                    ['id' => 'materias', 'titulo' => 'Faltas por materia',
                     'filas' => array_map(fn($m) => [$m['materia'], $n($m['faltas']), (string) $m['clases']], $g['materias']),
                     'columnas' => ['Materia', 'Faltas', 'Clases']],
                ];
                foreach ($graficos as $gr): ?>
                    <figure class="dashboard-card reportes-grafico<?= !empty($gr['ancho']) ? ' reportes-grafico--ancho' : '' ?>" id="grafico-<?= e($gr['id']) ?>">
                        <figcaption><h3><?= e($gr['titulo']) ?></h3></figcaption>
                        <div class="reportes-lienzo reportes-lienzo--<?= e($gr['id']) ?>">
                            <canvas id="chart-<?= e($gr['id']) ?>" role="img" aria-label="<?= e($gr['titulo']) ?>. Los datos están en la tabla de abajo."></canvas>
                        </div>
                        <details class="reportes-datos">
                            <summary>Ver datos</summary>
                            <div class="data-table-scroll">
                                <table class="data-table tabla-compacta">
                                    <thead><tr><?php foreach ($gr['columnas'] as $col): ?><th scope="col"><?= e($col) ?></th><?php endforeach; ?></tr></thead>
                                    <tbody>
                                        <?php foreach ($gr['filas'] as $fila): ?>
                                            <tr><?php foreach ($fila as $i => $celda): ?><<?= $i === 0 ? 'th scope="row"' : 'td' ?>><?= e($celda) ?></<?= $i === 0 ? 'th' : 'td' ?>><?php endforeach; ?></tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </details>
                    </figure>
                <?php endforeach; ?>
            </div>

            <?php endif; ?>

            <script>
                window.REPORTES_DATOS = <?= json_encode([
                    'evolucion' => $g['evolucion'],
                    'cursos' => array_map(fn($c) => ['etiqueta' => $c['division'] . '°', 'especialidad' => $c['especialidad'], 'ausentismo' => $c['porcentaje_ausentismo']], $g['cursos']),
                    'materias' => $g['materias'],
                    'dias' => $g['dias_semana'],
                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
            </script>
<?php endif; ?>
        </div>
    </main>
</div>

<script src="<?= url('assets/vendor/chart/chart.umd.min.js') ?>"></script>
<script src="<?= url('assets/js/detalle-dia.js?v=4') ?>"></script>
<script src="<?= url('assets/js/reportes.js?v=4') ?>"></script>
