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
$sinFiltro = fn(string $clave) => $urlCon([$clave => null, 'pag' => null]);

// Nombre del alumno elegido (para el campo de búsqueda).
$alumnoTexto = '';
if ($filtros['alumno_id'] !== '' && !empty($data['detalle'])) {
    $alumnoTexto = $data['detalle']['alumno']['apellido'] . ', ' . $data['detalle']['alumno']['nombre'];
}

// Campos ocultos con los filtros vigentes (formularios de exportación).
$camposFiltros = function () use ($filtros) {
    $html = '';
    foreach ($filtros as $k => $v) {
        if ($v === '' || $k === 'pag') continue;
        $html .= '<input type="hidden" name="' . e($k) . '" value="' . e((string) $v) . '">';
    }
    return $html;
};

// Encabezado de columna ordenable del ranking de alumnos.
$thOrden = function (string $clave, string $texto, string $clase = '') use ($filtros, $urlCon) {
    $activa = $filtros['orden'] === $clave;
    $dir = $activa ? ($filtros['dir'] === 'asc' ? 'desc' : 'asc') : (in_array($clave, ['alumno', 'curso'], true) ? 'asc' : 'desc');
    $aria = $activa ? ($filtros['dir'] === 'asc' ? 'ascending' : 'descending') : 'none';
    $flecha = $activa ? ($filtros['dir'] === 'asc' ? ' ▲' : ' ▼') : '';
    return '<th class="th-tabla ' . $clase . '" aria-sort="' . $aria . '"><a class="th-orden" href="' . e($urlCon(['orden' => $clave, 'dir' => $dir, 'pag' => null])) . '">'
        . e($texto) . $flecha . '</a></th>';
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
                            <a class="pestana<?= $filtros['periodo'] === $clave ? ' active' : '' ?>" href="<?= e($urlCon(['periodo' => $clave, 'fecha_desde' => null, 'fecha_hasta' => null, 'pag' => null])) ?>"
                               <?= $filtros['periodo'] === $clave ? 'aria-current="true"' : '' ?>><?= e($texto) ?></a>
                        <?php endforeach; ?>
                    </nav>
                    <div class="reportes-rango">
                        <label for="fecha_desde">Desde</label>
                        <input type="date" class="filter-input" id="fecha_desde" name="fecha_desde" value="<?= e($filtros['fecha_desde']) ?>">
                        <label for="fecha_hasta">Hasta</label>
                        <input type="date" class="filter-input" id="fecha_hasta" name="fecha_hasta" value="<?= e($filtros['fecha_hasta']) ?>">
                    </div>
                </div>

                <div class="reportes-campos">
                    <label class="reportes-campo">
                        <span>Año</span>
                        <select name="anio" class="filter-input">
                            <option value="">Todos</option>
                            <?php foreach ($op['anios'] as $a): ?>
                                <option value="<?= e((string) $a) ?>" <?= $filtros['anio'] === (string) $a ? 'selected' : '' ?>><?= e($a . '° año') ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Especialidad</span>
                        <select name="especialidad_id" class="filter-input">
                            <option value="">Todas</option>
                            <?php foreach ($op['especialidades'] as $esp): ?>
                                <option value="<?= e((string) $esp['id']) ?>" <?= $filtros['especialidad_id'] === (string) $esp['id'] ? 'selected' : '' ?>><?= e($esp['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Curso</span>
                        <select name="curso_id" class="filter-input" id="filtro-curso">
                            <option value="">Todos</option>
                            <?php foreach ($op['cursos'] as $c): ?>
                                <option value="<?= e((string) $c['id']) ?>" <?= $filtros['curso_id'] === (string) $c['id'] ? 'selected' : '' ?>>
                                    <?= e($c['anio'] . '° ' . $c['division'] . '° · ' . ($c['especialidad_nombre'] ?? '') . ' · ' . $c['turno']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Turno</span>
                        <select name="turno_tipo" class="filter-input">
                            <option value="">Principal y contraturno</option>
                            <option value="principal" <?= $filtros['turno_tipo'] === 'principal' ? 'selected' : '' ?>>Solo turno principal</option>
                            <option value="contraturno" <?= $filtros['turno_tipo'] === 'contraturno' ? 'selected' : '' ?>>Solo contraturno</option>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Materia</span>
                        <select name="materia_id" class="filter-input">
                            <option value="">Todas</option>
                            <?php foreach ($op['materias'] as $m): ?>
                                <option value="<?= e((string) $m['id']) ?>" <?= $filtros['materia_id'] === (string) $m['id'] ? 'selected' : '' ?>><?= e($m['nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="reportes-campo">
                        <span>Preceptor</span>
                        <select name="preceptor_id" class="filter-input">
                            <option value="">Todos</option>
                            <?php foreach ($op['preceptores'] as $p): ?>
                                <option value="<?= e((string) $p['id']) ?>" <?= $filtros['preceptor_id'] === (string) $p['id'] ? 'selected' : '' ?>><?= e($p['apellido'] . ', ' . $p['nombre']) ?></option>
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
                            $claves = array_values(array_filter(['anio', 'especialidad_id', 'curso_id', 'turno_tipo', 'materia_id', 'preceptor_id', 'alumno_id'], fn($k) => $filtros[$k] !== ''));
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
                            <a href="<?= e($urlCon(['periodo' => 'personalizado', 'fecha_desde' => $data['ultima_fecha'], 'fecha_hasta' => $data['ultima_fecha'], 'pag' => null])) ?>">Ver ese día</a></p>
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
                <?php if ($filtros['materia_id'] !== '' || $filtros['preceptor_id'] !== ''): ?>
                    Con materia o preceptor, se cuentan las faltas de los días en que el alumno tuvo esa clase.
                <?php endif; ?>
            </p>

            <?php if (!$sinDatos): ?>
            <!-- Gráficos (Chart.js local); cada uno tiene su tabla de datos -->
            <div class="reportes-graficos mb-24">
                <?php
                usort($g['cursos'], fn($a, $b) => $b['porcentaje_ausentismo'] <=> $a['porcentaje_ausentismo'] ?: strcmp($a['division'], $b['division']));
                $graficos = [
                    ['id' => 'evolucion', 'titulo' => 'Evolución del % de asistencia', 'ancho' => true,
                     'filas' => array_map(fn($e) => [$e['etiqueta'], $n($e['porcentaje']) . '%', $n($e['faltas'])], $g['evolucion']),
                     'columnas' => ['Período', 'Asistencia', 'Faltas']],
                    ['id' => 'cursos', 'titulo' => 'Ausentismo por curso',
                     'filas' => array_map(fn($c) => [$c['division'] . '° ' . ($c['especialidad'] ?? ''), $n($c['porcentaje_ausentismo']) . '%', $n($c['porcentaje']) . '%', $n($c['faltas'])], $g['cursos']),
                     'columnas' => ['Curso', 'Ausentismo', 'Asistencia', 'Faltas']],
                    ['id' => 'materias', 'titulo' => 'Faltas por materia',
                     'filas' => array_map(fn($m) => [$m['materia'], $n($m['faltas']), (string) $m['clases']], $g['materias']),
                     'columnas' => ['Materia', 'Faltas', 'Clases']],
                    ['id' => 'dias', 'titulo' => 'Faltas por día de la semana',
                     'filas' => array_map(fn($d) => [$d['dia'], $n($d['promedio']), $n($d['faltas']), (string) $d['dias']], $g['dias_semana']),
                     'columnas' => ['Día', 'Promedio por día', 'Faltas', 'Días con clase']],
                    ['id' => 'turnos', 'titulo' => 'Turno principal y contraturno',
                     'filas' => [['Turno principal', $n($g['turnos']['principal']['faltas']), (string) $g['turnos']['principal']['jornadas']],
                                 ['Contraturno', $n($g['turnos']['contraturno']['faltas']), (string) $g['turnos']['contraturno']['jornadas']]],
                     'columnas' => ['Turno', 'Faltas', 'Jornadas con toma']],
                    ['id' => 'tramos', 'titulo' => 'Alumnos por tramo de faltas',
                     'filas' => array_map(fn($t) => [$t['tramo'] . ' faltas', (string) $t['alumnos']], $g['tramos']),
                     'columnas' => ['Tramo', 'Alumnos']],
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

            <!-- Ranking de alumnos -->
            <section class="data-table-container mb-24" id="ranking-alumnos" aria-labelledby="titulo-ranking-alumnos">
                <div class="table-header fila-entre">
                    <h3 class="titulo-oscuro" id="titulo-ranking-alumnos">Ranking de alumnos</h3>
                    <span class="pagination-summary"><?= e($data['paginacion']['desde'] . '–' . $data['paginacion']['hasta'] . ' de ' . $data['paginacion']['total']) ?> alumnos</span>
                </div>
                <div class="data-table-scroll">
                    <table class="data-table tabla-compacta">
                        <thead>
                            <tr>
                                <th class="th-tabla num">#</th>
                                <?= $thOrden('alumno', 'Alumno') ?>
                                <?= $thOrden('curso', 'Curso') ?>
                                <?= $thOrden('dias', 'Días', 'num') ?>
                                <?= $thOrden('presentes', 'Presentes', 'num') ?>
                                <?= $thOrden('faltas', 'Faltas', 'num') ?>
                                <?= $thOrden('porcentaje', 'Asistencia', 'num') ?>
                                <?= $thOrden('justificadas', 'Justificadas', 'num') ?>
                                <?= $thOrden('tardes', 'Tardes', 'num') ?>
                                <?= $thOrden('retiros', 'Retiros', 'num') ?>
                                <th class="th-tabla"><span class="sr-only">Detalle</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['ranking_alumnos'] as $i => $a): ?>
                                <tr>
                                    <td class="num texto-gris"><?= $data['paginacion']['desde'] + $i ?></td>
                                    <td><a class="reportes-link" href="<?= e($urlCon(['alumno_id' => $a['alumno_id'], 'pag' => null])) ?>"><?= e($a['alumno']) ?></a></td>
                                    <td><span class="badge-curso"><?= e($a['curso']) ?></span> <span class="texto-gris"><?= e($a['especialidad'] ?? '') ?></span></td>
                                    <td class="num"><?= e((string) $a['dias']) ?></td>
                                    <td class="num"><?= e((string) $a['presentes']) ?></td>
                                    <td class="num"><strong class="<?= $a['faltas'] >= ($ind['umbrales']['maximo']['umbral'] ?? 28) ? 'texto-rojo' : '' ?>"><?= e($n($a['faltas'])) ?></strong></td>
                                    <td class="num"><?= e($n($a['porcentaje'])) ?>%</td>
                                    <td class="num"><?= e($n($a['justificadas'])) ?></td>
                                    <td class="num"><?= e((string) $a['tardes']) ?></td>
                                    <td class="num"><?= e((string) $a['retiros']) ?></td>
                                    <td><a class="card-action-btn" href="<?= e($urlCon(['alumno_id' => $a['alumno_id'], 'pag' => null])) ?>" aria-label="Ver el detalle de <?= e($a['alumno']) ?>">Ver detalle</a></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php $pg = $data['paginacion']; if ($pg['paginas'] > 1): ?>
                    <nav class="pagination-bar" aria-label="Páginas del ranking">
                        <span class="pagination-summary">Página <?= $pg['pagina'] ?> de <?= $pg['paginas'] ?></span>
                        <div class="pagination">
                            <?php if ($pg['pagina'] > 1): ?><a class="pagination-btn pagination-link" href="<?= e($urlCon(['pag' => $pg['pagina'] - 1])) ?>" aria-label="Página anterior">‹</a><?php endif; ?>
                            <?php
                            $ult = 0;
                            for ($p = 1; $p <= $pg['paginas']; $p++):
                                if ($p !== 1 && $p !== $pg['paginas'] && abs($p - $pg['pagina']) > 2) continue;
                                if ($ult && $p - $ult > 1): ?><span class="pagination-ellipsis">…</span><?php endif;
                                $ult = $p; ?>
                                <a class="pagination-btn pagination-link<?= $p === $pg['pagina'] ? ' active' : '' ?>" href="<?= e($urlCon(['pag' => $p])) ?>" <?= $p === $pg['pagina'] ? 'aria-current="page"' : '' ?>><?= $p ?></a>
                            <?php endfor; ?>
                            <?php if ($pg['pagina'] < $pg['paginas']): ?><a class="pagination-btn pagination-link" href="<?= e($urlCon(['pag' => $pg['pagina'] + 1])) ?>" aria-label="Página siguiente">›</a><?php endif; ?>
                        </div>
                    </nav>
                <?php endif; ?>
            </section>

            <!-- Ranking de cursos (se ordena en el navegador) -->
            <section class="data-table-container mb-24" id="ranking-cursos" aria-labelledby="titulo-ranking-cursos">
                <div class="table-header fila-entre">
                    <h3 class="titulo-oscuro" id="titulo-ranking-cursos">Ranking de cursos</h3>
                    <span class="pagination-summary">De mayor a menor ausentismo · tocá un encabezado para ordenar</span>
                </div>
                <div class="data-table-scroll">
                    <table class="data-table tabla-compacta tabla-ordenable">
                        <thead>
                            <tr>
                                <th class="th-tabla" data-tipo="texto"><button type="button">Curso</button></th>
                                <th class="th-tabla" data-tipo="texto"><button type="button">Turno</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Días</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Alumnos</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Presentes</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Faltas</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Asistencia</button></th>
                                <th class="th-tabla num" data-tipo="numero" aria-sort="descending"><button type="button">Ausentismo ▼</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Tardes</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Retiros</button></th>
                                <th class="th-tabla num" data-tipo="numero"><button type="button">Con <?= e($n($ind['umbrales']['segundo_aviso']['umbral'] ?? 20)) ?>+</button></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($data['ranking_cursos'] as $c): ?>
                                <tr>
                                    <td data-valor="<?= e($c['division']) ?>"><a class="reportes-link" href="<?= e($urlCon(['curso_id' => $c['curso_id'], 'pag' => null])) ?>"><span class="badge-curso"><?= e($c['division'] . '°') ?></span></a> <span class="texto-gris"><?= e($c['especialidad'] ?? '') ?></span></td>
                                    <td><?= e(ucfirst((string) $c['turno'])) ?></td>
                                    <td class="num" data-valor="<?= $c['dias_con_clase'] ?>"><?= $c['dias_con_clase'] ?></td>
                                    <td class="num" data-valor="<?= $c['alumnos'] ?>"><?= $c['alumnos'] ?></td>
                                    <td class="num" data-valor="<?= $c['presentes'] ?>"><?= $c['presentes'] ?></td>
                                    <td class="num" data-valor="<?= $c['faltas'] ?>"><?= e($n($c['faltas'])) ?></td>
                                    <td class="num" data-valor="<?= $c['porcentaje'] ?>"><?= e($n($c['porcentaje'])) ?>%</td>
                                    <td class="num" data-valor="<?= $c['porcentaje_ausentismo'] ?>"><strong><?= e($n($c['porcentaje_ausentismo'])) ?>%</strong></td>
                                    <td class="num" data-valor="<?= $c['tardes'] ?>"><?= $c['tardes'] ?></td>
                                    <td class="num" data-valor="<?= $c['retiros'] ?>"><?= $c['retiros'] ?></td>
                                    <td class="num" data-valor="<?= $c['alumnos_segundo_aviso'] ?>"><?= $c['alumnos_segundo_aviso'] ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </section>
            <?php endif; ?>

            <script>
                window.REPORTES_DATOS = <?= json_encode([
                    'evolucion' => $g['evolucion'],
                    'cursos' => array_map(fn($c) => ['etiqueta' => $c['division'] . '°', 'especialidad' => $c['especialidad'], 'ausentismo' => $c['porcentaje_ausentismo']], $g['cursos']),
                    'materias' => $g['materias'],
                    'dias' => $g['dias_semana'],
                    'turnos' => $g['turnos'],
                    'tramos' => $g['tramos'],
                ], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;
            </script>
<?php endif; ?>
        </div>
    </main>
</div>

<script src="<?= url('assets/vendor/chart/chart.umd.min.js') ?>"></script>
<script src="<?= url('assets/js/detalle-dia.js?v=3') ?>"></script>
<script src="<?= url('assets/js/reportes.js?v=1') ?>"></script>
