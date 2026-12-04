<?php
/**
 * Admin → Reportes → detalle de un alumno, dentro del período filtrado:
 * resumen, calendario del ciclo con el detalle de cada día (el mismo
 * componente del panel del Alumno), faltas por materia, justificaciones,
 * retiros y alertas. Lo incluye views/admin/reportes.php con $data,
 * $filtros, $urlCon y $n ya definidos.
 */
if (!isset($data['vista']) || $data['vista'] !== 'alumno') {
    http_response_code(404);
    exit;
}
$R = 'AdminReportesController';
$d = $data['detalle'];
?>
<?php if (!$d): ?>
    <div class="dashboard-card estado-vacio" id="reportes-alumno-inexistente">
        <strong>No se encontró el alumno.</strong>
        <p><a href="<?= e($urlCon(['alumno_id' => null])) ?>">Volver al reporte general</a></p>
    </div>
<?php else:
    $a = $d['alumno'];
    $r = $d['resumen'];
    $umbrales = NotificacionFaltas::umbrales();
    $maximo = (float) ($umbrales['maximo'] ?? 28);
?>
    <div class="reportes-alumno" id="reportes-alumno" data-alumno-id="<?= e((string) $a['id']) ?>">
        <a class="card-action-btn reportes-volver" href="<?= e($urlCon(['alumno_id' => null])) ?>">‹ Volver al reporte general</a>

        <div class="dashboard-card mb-24 reportes-alumno-cabecera">
            <div>
                <h2 class="titulo-oscuro"><?= e($a['apellido'] . ', ' . $a['nombre']) ?></h2>
                <p class="texto-gris">
                    <?php if ($a['anio']): ?>
                        <span class="badge-curso"><?= e($a['anio'] . '° ' . $a['division'] . '°') ?></span>
                        <?= e(($a['especialidad'] ?? '') . ' · turno ' . $a['turno']) ?> ·
                    <?php endif; ?>
                    <?= e($a['email']) ?><?= $a['dni'] ? ' · DNI ' . e($a['dni']) : '' ?>
                </p>
            </div>
            <div class="reportes-faltas-ciclo<?= $r['faltas_ciclo'] >= $maximo ? ' texto-rojo' : '' ?>">
                <span><?= e($n($r['faltas_ciclo'])) ?></span> faltas en el ciclo lectivo
                <?php if ($r['faltas_ciclo'] >= $maximo): ?><small>Llegó al máximo de <?= e($n($maximo)) ?>: necesita extensión.</small><?php endif; ?>
            </div>
        </div>

        <section class="kpi-grid reportes-kpis mb-24" aria-label="Resumen del alumno en el período">
            <?php foreach ([
                ['Días con clase', (string) $r['dias']],
                ['Faltas', $n($r['faltas'])],
                ['Asistencia', $r['porcentaje'] !== null ? $n($r['porcentaje']) . '%' : '-'],
                ['Faltas justificadas', $n($r['justificadas'])],
                ['Llegadas tarde', (string) $r['tardes']],
                ['Retiros anticipados', (string) $r['retiros']],
            ] as [$texto, $valor]): ?>
                <div class="kpi-card"><div class="kpi-label"><?= e($texto) ?></div><div class="kpi-value"><?= e($valor) ?></div></div>
            <?php endforeach; ?>
        </section>

        <div class="reportes-alumno-grilla mb-24">
            <div class="dashboard-card">
                <div class="calendario-cabecera">
                    <h3 class="calendario-mes" id="calendario-reportes-titulo"></h3>
                    <div class="calendario-nav">
                        <button type="button" id="calendario-anterior" aria-label="Mes anterior"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15,18 9,12 15,6"/></svg></button>
                        <button type="button" id="calendario-siguiente" aria-label="Mes siguiente"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9,18 15,12 9,6"/></svg></button>
                    </div>
                </div>
                <table class="calendario-grilla">
                    <thead><tr><th>LU</th><th>MA</th><th>MI</th><th>JU</th><th>VI</th><th>SA</th><th>DO</th></tr></thead>
                    <tbody id="calendario-reportes-body"></tbody>
                </table>
                <div class="calendario-leyenda">
                    <div class="leyenda-item"><div class="leyenda-circulo verde"></div> Presente</div>
                    <div class="leyenda-item"><div class="leyenda-circulo amarillo"></div> Tarde</div>
                    <div class="leyenda-item"><div class="leyenda-circulo rojo"></div> Ausente</div>
                    <div class="leyenda-item"><div class="leyenda-circulo azul"></div> Justificado</div>
                    <div class="leyenda-item"><div class="leyenda-circulo gris"></div> Sin toma</div>
                </div>
                <p class="calendario-ayuda">Elegí un día para ver cada clase: horario, turno, materia, estado y la falta que sumó.</p>
            </div>

            <div class="dashboard-card detalle-dia" id="detalle-dia" aria-live="polite">
                <div class="dashboard-card-header">
                    <h3 id="detalle-dia-titulo">Detalle del día</h3>
                    <span class="detalle-dia-falta" id="detalle-dia-falta"></span>
                </div>
                <div id="detalle-dia-cuerpo"><div class="texto-gris">Elegí un día del calendario.</div></div>
            </div>
        </div>

        <div class="reportes-alumno-grilla mb-24">
            <section class="data-table-container" aria-labelledby="titulo-materias-alumno">
                <div class="table-header"><h3 class="titulo-oscuro" id="titulo-materias-alumno">Faltas por materia</h3></div>
                <?php if ($d['faltas_por_materia']): ?>
                <div class="data-table-scroll">
                    <table class="data-table tabla-compacta" id="tabla-materias-alumno">
                        <thead><tr><th class="th-tabla">Materia</th><th class="th-tabla num">Clases</th><th class="th-tabla num">Faltas</th><th class="th-tabla num">Asistencia</th></tr></thead>
                        <tbody>
                            <?php foreach ($d['faltas_por_materia'] as $m): ?>
                                <tr><td><?= e($m['materia']) ?></td><td class="num"><?= e((string) $m['clases']) ?></td><td class="num"><strong><?= e($n($m['faltas'])) ?></strong></td><td class="num"><?= e($n($m['porcentaje'])) ?>%</td></tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="reportes-vacio-tabla">Sin clases con toma en el período.</p>
                <?php endif; ?>
            </section>

            <section class="data-table-container" aria-labelledby="titulo-alertas-alumno">
                <div class="table-header"><h3 class="titulo-oscuro" id="titulo-alertas-alumno">Alertas de faltas del ciclo</h3></div>
                <?php if ($d['alertas']): ?>
                <div class="data-table-scroll">
                    <table class="data-table tabla-compacta" id="tabla-alertas-alumno">
                        <thead><tr><th class="th-tabla">Umbral</th><th class="th-tabla">Aviso a la familia</th><th class="th-tabla">Acta</th></tr></thead>
                        <tbody>
                            <?php foreach ($d['alertas'] as $al): ?>
                                <tr>
                                    <td><span class="status-badge <?= $al['nivel'] === 'aviso' ? 'pending' : 'danger' ?>"><?= e($n($al['umbral'])) ?> faltas</span></td>
                                    <td><?= e($al['avisado'] ? $R::fecha($al['avisado']) : '-') ?></td>
                                    <td><?= e($R::textoActa($al['acta'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                    <p class="reportes-vacio-tabla">No llegó a ningún umbral de alerta (<?= e(implode(', ', array_map(fn($u) => $n($u), $umbrales))) ?> faltas).</p>
                <?php endif; ?>
            </section>
        </div>

        <section class="data-table-container mb-24" aria-labelledby="titulo-justificaciones-alumno">
            <div class="table-header"><h3 class="titulo-oscuro" id="titulo-justificaciones-alumno">Justificaciones del período</h3></div>
            <?php if ($d['justificaciones']): ?>
            <div class="data-table-scroll">
                <table class="data-table tabla-compacta" id="tabla-justificaciones-alumno">
                    <thead><tr><th class="th-tabla">Fecha</th><th class="th-tabla">Materia</th><th class="th-tabla">Tipo</th><th class="th-tabla">Motivo</th><th class="th-tabla">Enviada por</th><th class="th-tabla">Estado</th></tr></thead>
                    <tbody>
                        <?php foreach ($d['justificaciones'] as $j):
                            $badge = ['aprobada' => 'active', 'rechazada' => 'danger', 'pendiente' => 'pending'][$j['estado']] ?? 'inactive'; ?>
                            <tr>
                                <td><?= e($R::fecha($j['fecha'])) ?></td>
                                <td><?= e($j['materia']) ?></td>
                                <td><?= e($R::TIPOS_JUSTIFICACION[$j['tipo']] ?? $j['tipo']) ?></td>
                                <td><?= e($j['motivo']) ?></td>
                                <td><?= e(trim(($j['enviado_nombre'] ?? '') . ' ' . ($j['enviado_apellido'] ?? '')) ?: '-') ?></td>
                                <td><span class="status-badge <?= $badge ?>"><?= e(ucfirst($j['estado'])) ?></span></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="reportes-vacio-tabla">Sin justificaciones en el período.</p>
            <?php endif; ?>
        </section>

        <section class="data-table-container mb-24" aria-labelledby="titulo-retiros-alumno">
            <div class="table-header"><h3 class="titulo-oscuro" id="titulo-retiros-alumno">Retiros anticipados del período</h3></div>
            <?php if ($d['retiros']): ?>
            <div class="data-table-scroll">
                <table class="data-table tabla-compacta" id="tabla-retiros-alumno">
                    <thead><tr><th class="th-tabla">Fecha</th><th class="th-tabla">Hora</th><th class="th-tabla">Materia</th><th class="th-tabla">Motivo</th><th class="th-tabla">Retiró</th></tr></thead>
                    <tbody>
                        <?php foreach ($d['retiros'] as $re): ?>
                            <tr>
                                <td><?= e($R::fecha($re['fecha'])) ?></td>
                                <td><?= e(substr((string) $re['hora_retiro'], 0, 5)) ?></td>
                                <td><?= e($re['materia'] ?? '-') ?></td>
                                <td><?= e($re['motivo']) ?></td>
                                <td><?= e($R::quienRetiro($re)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
                <p class="reportes-vacio-tabla">Sin retiros en el período.</p>
            <?php endif; ?>
        </section>
    </div>

    <script>
        window.REPORTES_ALUMNO = <?= json_encode(['id' => (int) $a['id'], 'calendario' => $d['calendario']], JSON_HEX_TAG | JSON_HEX_AMP) ?>;
    </script>
<?php endif; ?>
