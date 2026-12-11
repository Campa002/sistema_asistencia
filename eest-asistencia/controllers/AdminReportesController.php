<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Reporte.php';
require_once __DIR__ . '/../models/Estadisticas.php';
require_once __DIR__ . '/../models/DetalleDia.php';
require_once __DIR__ . '/../models/Matricula.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Admin → Reportes: filtros (todos en la URL), tarjetas con variación
 * contra el período anterior, gráficos, rankings de alumnos y de cursos,
 * detalle de un alumno y exportación a CSV y PDF con los mismos filtros.
 * Los cálculos salen de Estadisticas (sobre el núcleo de Reporte), los
 * mismos que usan los paneles.
 */
class AdminReportesController {
    public const PERIODOS = [
        'hoy' => 'Hoy',
        'semana' => 'Esta semana',
        'mes' => 'Este mes',
        'mes_anterior' => 'Mes anterior',
        'ciclo' => 'Ciclo lectivo',
        'personalizado' => 'Rango',
    ];
    public const POR_PAGINA = 25;

    /** Parámetros de la URL que forman los filtros (además de periodo y fechas). */
    private const CLAVES_FILTRO = ['anio', 'especialidad_id', 'curso_id', 'turno_tipo', 'materia_id', 'preceptor_id', 'alumno_id'];

    // ------------------------------------------------------------------
    // Página
    // ------------------------------------------------------------------

    public static function index(): array {
        require_role('admin');
        $filtros = self::filtrosDesdeRequest();
        $f = self::filtrosDeCalculo($filtros);

        $datos = [
            'filtros' => $filtros,
            'opciones' => self::opcionesDeFiltros(),
            'filtros_legibles' => self::filtrosLegibles($filtros),
            'pdf_disponible' => self::pdfDisponible(),
            'ultima_fecha' => Reporte::ultimaFechaConTomas(),
        ];

        if ($filtros['alumno_id'] !== '') {
            $datos['vista'] = 'alumno';
            $datos['detalle'] = Estadisticas::detalleAlumno((int) $filtros['alumno_id'], $f);
            return $datos;
        }

        $datos['vista'] = 'general';
        $datos += self::tablero($filtros, $f);

        $orden = in_array($filtros['orden'], Estadisticas::ORDENES_ALUMNOS, true) ? $filtros['orden'] : 'faltas';
        $ranking = Estadisticas::rankingAlumnos($f, $orden, $filtros['dir']);
        $total = count($ranking);
        $paginas = max(1, (int) ceil($total / self::POR_PAGINA));
        $pagina = min(max(1, $filtros['pag']), $paginas);
        $datos['ranking_alumnos'] = array_slice($ranking, ($pagina - 1) * self::POR_PAGINA, self::POR_PAGINA);
        $datos['paginacion'] = ['pagina' => $pagina, 'paginas' => $paginas, 'total' => $total,
                                'desde' => $total ? ($pagina - 1) * self::POR_PAGINA + 1 : 0,
                                'hasta' => min($total, $pagina * self::POR_PAGINA)];
        return $datos;
    }

    /** Indicadores, variaciones, gráficos y ranking de cursos (página y exportaciones). */
    private static function tablero(array $filtros, array $f): array {
        $indicadores = Estadisticas::indicadores($f);
        $anterior = Estadisticas::periodoAnterior($filtros['periodo'], $filtros['fecha_desde'], $filtros['fecha_hasta']);
        $indicadoresAnterior = $anterior ? Estadisticas::indicadores(['fecha_desde' => $anterior['desde'], 'fecha_hasta' => $anterior['hasta']] + $f) : null;
        return [
            'indicadores' => $indicadores,
            'periodo_anterior' => $anterior,
            'variaciones' => Estadisticas::variaciones($indicadores, $indicadoresAnterior),
            'graficos' => [
                'evolucion' => Estadisticas::evolucion($f),
                'cursos' => Reporte::asistenciaPorCurso($f),
                'dias_semana' => Estadisticas::faltasPorDiaSemana($f),
                'materias' => Estadisticas::faltasPorMateria($f),
                'turnos' => Estadisticas::principalVsContraturno($f),
                'tramos' => Estadisticas::tramos($f),
            ],
            'ranking_cursos' => Estadisticas::rankingCursos($f),
        ];
    }

    // ------------------------------------------------------------------
    // Pedidos AJAX
    // ------------------------------------------------------------------

    /** GET admin/reportes/autocomplete_alumnos?search=...: alumnos del ciclo que coinciden. */
    public static function autocompleteAlumnos(): void {
        require_role('admin');
        $filtros = [];
        $cursoId = (string) input('curso_id', '');
        if (ctype_digit($cursoId)) $filtros['curso_id'] = $cursoId;
        header('Content-Type: application/json');
        echo json_encode(Reporte::getAlumnosDisponibles($filtros, trim((string) input('search', ''))), JSON_UNESCAPED_UNICODE);
    }

    /**
     * GET admin/reportes/detalle_dia?alumno_id=N&fecha=AAAA-MM-DD: el día
     * clase por clase del alumno (el mismo detalle que ve en su panel).
     */
    public static function detalleDia(): void {
        require_role('admin');
        header('Content-Type: application/json');
        $alumnoId = (string) input('alumno_id', '');
        $fecha = (string) input('fecha', '');
        if (!ctype_digit($alumnoId) || !DetalleDia::fechaValida($fecha)) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'error' => 'Alumno o fecha inválidos.']);
            return;
        }
        echo json_encode(['ok' => true, 'dia' => DetalleDia::delAlumno((int) $alumnoId, $fecha)], JSON_UNESCAPED_UNICODE);
    }

    // ------------------------------------------------------------------
    // Exportaciones (POST con CSRF)
    // ------------------------------------------------------------------

    public static function handlePost(): void {
        require_role('admin');
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Token de seguridad inválido. Recargue la página e intente nuevamente.';
            exit;
        }
        $accion = input('action', '');
        if ($accion === 'exportar_csv') self::exportarCSV();
        if ($accion === 'exportar_pdf') self::exportarPDF();
        exit;
    }

    private static function exportarCSV(): void {
        $filtros = self::filtrosDesdeRequest();
        $f = self::filtrosDeCalculo($filtros);
        $archivo = 'reporte_asistencia_' . date('Y-m-d_His') . '.csv';
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $archivo . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        $out = fopen('php://output', 'w');
        fwrite($out, "\xEF\xBB\xBF"); // BOM para Excel
        $fila = fn(array $valores) => fputcsv($out, $valores, ';');
        $n = fn($v) => $v === null ? '-' : str_replace('.', ',', (string) $v);

        $fila([self::INSTITUCION]);
        $fila(['Reporte de asistencia']);
        $fila(['Período', self::textoPeriodo($filtros)]);
        $fila(['Filtros', implode(' | ', self::filtrosLegibles($filtros)) ?: 'Ninguno']);
        $fila(['Emitido', date('d/m/Y H:i')]);

        if ($filtros['alumno_id'] !== '') {
            $d = Estadisticas::detalleAlumno((int) $filtros['alumno_id'], $f);
            if ($d) self::csvAlumno($fila, $n, $d);
            fclose($out);
            return;
        }

        $t = self::tablero($filtros, $f);
        $fila([]);
        $fila(['Indicadores', 'Valor', 'Período anterior', 'Variación']);
        foreach (self::filasIndicadores($t['indicadores'], $t['variaciones']) as $r) {
            $fila([$r['texto'], $n($r['valor']), $n($r['anterior']), $n($r['diferencia'])]);
        }
        if ($t['periodo_anterior']) {
            $fila(['Período anterior', self::fecha($t['periodo_anterior']['desde']) . ' al ' . self::fecha($t['periodo_anterior']['hasta'])]);
        }

        $fila([]);
        $fila(['Ranking de alumnos']);
        $fila(['Alumno', 'Curso', 'Especialidad', 'Días con clase', 'Presentes', 'Faltas', 'Asistencia %', 'Faltas justificadas', 'Llegadas tarde', 'Retiros']);
        foreach (Estadisticas::rankingAlumnos($f, $filtros['orden'], $filtros['dir']) as $a) {
            $fila([$a['alumno'], $a['curso'], $a['especialidad'] ?? '-', $a['dias'], $a['presentes'], $n($a['faltas']), $n($a['porcentaje']),
                   $n($a['justificadas']), $a['tardes'], $a['retiros']]);
        }

        $fila([]);
        $fila(['Ranking de cursos']);
        $fila(['Curso', 'Especialidad', 'Turno', 'Días con clase', 'Alumnos', 'Presentes', 'Faltas', 'Asistencia %', 'Ausentismo %', 'Llegadas tarde', 'Retiros', 'Alumnos con ' . self::num(NotificacionFaltas::umbrales()['segundo_aviso'] ?? 20) . '+ faltas']);
        foreach ($t['ranking_cursos'] as $c) {
            $fila([$c['division'] . '°', $c['especialidad'] ?? '-', ucfirst((string) $c['turno']), $c['dias_con_clase'], $c['alumnos'], $c['presentes'],
                   $n($c['faltas']), $n($c['porcentaje']), $n($c['porcentaje_ausentismo']), $c['tardes'], $c['retiros'], $c['alumnos_segundo_aviso']]);
        }

        $g = $t['graficos'];
        $fila([]);
        $fila(['Evolución de la asistencia']);
        $fila(['Período', 'Asistencia %', 'Faltas']);
        foreach ($g['evolucion'] as $e) $fila([$e['etiqueta'], $n($e['porcentaje']), $n($e['faltas'])]);
        $fila([]);
        $fila(['Faltas por día de la semana']);
        $fila(['Día', 'Faltas', 'Días con clase', 'Promedio por día']);
        foreach ($g['dias_semana'] as $d) $fila([$d['dia'], $n($d['faltas']), $d['dias'], $n($d['promedio'])]);
        $fila([]);
        $fila(['Faltas por materia']);
        $fila(['Materia', 'Clases', 'Faltas', 'Asistencia %']);
        foreach ($g['materias'] as $m) $fila([$m['materia'], $m['clases'], $n($m['faltas']), $n($m['porcentaje'])]);
        $fila([]);
        $fila(['Turno principal y contraturno']);
        $fila(['Turno', 'Faltas', 'Jornadas con toma']);
        $fila(['Turno principal', $n($g['turnos']['principal']['faltas']), $g['turnos']['principal']['jornadas']]);
        $fila(['Contraturno', $n($g['turnos']['contraturno']['faltas']), $g['turnos']['contraturno']['jornadas']]);
        $fila([]);
        $fila(['Alumnos por tramo de faltas']);
        $fila(['Tramo', 'Alumnos']);
        foreach ($g['tramos'] as $tr) $fila([$tr['tramo'] . ' faltas', $tr['alumnos']]);
        fclose($out);
    }

    private static function csvAlumno(callable $fila, callable $n, array $d): void {
        $a = $d['alumno'];
        $r = $d['resumen'];
        $fila([]);
        $fila(['Alumno', $a['apellido'] . ', ' . $a['nombre']]);
        $fila(['Curso', $a['anio'] ? $a['anio'] . '° ' . $a['division'] . '° · ' . ($a['especialidad'] ?? '') : '-']);
        $fila([]);
        $fila(['Resumen del período']);
        $fila(['Días con clase', $r['dias']]);
        $fila(['Presentes', $r['presentes']]);
        $fila(['Faltas', $n($r['faltas'])]);
        $fila(['Asistencia %', $n($r['porcentaje'])]);
        $fila(['Faltas justificadas', $n($r['justificadas'])]);
        $fila(['Llegadas tarde', $r['tardes']]);
        $fila(['Retiros anticipados', $r['retiros']]);
        $fila(['Faltas en el ciclo lectivo', $n($r['faltas_ciclo'])]);
        $fila([]);
        $fila(['Faltas por materia']);
        $fila(['Materia', 'Clases', 'Faltas', 'Asistencia %']);
        foreach ($d['faltas_por_materia'] as $m) $fila([$m['materia'], $m['clases'], $n($m['faltas']), $n($m['porcentaje'])]);
        $fila([]);
        $fila(['Justificaciones']);
        $fila(['Fecha', 'Materia', 'Tipo', 'Estado', 'Motivo', 'Enviada por', 'Revisó']);
        foreach ($d['justificaciones'] as $j) {
            $fila([self::fecha($j['fecha']), $j['materia'], self::TIPOS_JUSTIFICACION[$j['tipo']] ?? $j['tipo'], ucfirst($j['estado']), $j['motivo'],
                   trim(($j['enviado_nombre'] ?? '') . ' ' . ($j['enviado_apellido'] ?? '')), trim(($j['revisor_nombre'] ?? '') . ' ' . ($j['revisor_apellido'] ?? '')) ?: '-']);
        }
        $fila([]);
        $fila(['Retiros anticipados']);
        $fila(['Fecha', 'Hora', 'Materia', 'Motivo', 'Retiró']);
        foreach ($d['retiros'] as $re) $fila([self::fecha($re['fecha']), substr((string) $re['hora_retiro'], 0, 5), $re['materia'] ?? '-', $re['motivo'], self::quienRetiro($re)]);
        $fila([]);
        $fila(['Alertas de faltas del ciclo']);
        $fila(['Umbral', 'Aviso']);
        foreach ($d['alertas'] as $al) $fila([self::num($al['umbral']) . ' faltas', self::fecha($al['avisado'])]);
        $fila([]);
        $fila(['Asistencia día por día']);
        $fila(['Fecha', 'Estado']);
        foreach ($d['calendario'] as $fecha => $estado) {
            if (!self::enPeriodo($fecha, $d['periodo'] ?? null)) continue;
            $fila([self::fecha($fecha), self::ESTADOS_CALENDARIO[$estado] ?? $estado]);
        }
    }

    private static function pdfDisponible(): bool {
        return file_exists(__DIR__ . '/../vendor/autoload.php');
    }

    private static function exportarPDF(): void {
        if (!self::pdfDisponible()) {
            http_response_code(501);
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'La generación de PDF no está disponible en este servidor (falta la librería Dompdf en vendor/). Contacte al administrador técnico.';
            return;
        }
        require_once __DIR__ . '/../vendor/autoload.php';
        $filtros = self::filtrosDesdeRequest();
        $f = self::filtrosDeCalculo($filtros);
        if ($filtros['alumno_id'] !== '') {
            $detalle = Estadisticas::detalleAlumno((int) $filtros['alumno_id'], $f);
            $html = self::pdfHtml($filtros, null, [], $detalle);
        } else {
            $html = self::pdfHtml($filtros, self::tablero($filtros, $f), Estadisticas::rankingAlumnos($f, $filtros['orden'], $filtros['dir']), null);
        }

        $options = new \Dompdf\Options();
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $options->set('isHtml5ParserEnabled', true);
        $dompdf = new \Dompdf\Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $canvas = $dompdf->getCanvas();
        $canvas->page_text($canvas->get_width() - 120, $canvas->get_height() - 24, 'Página {PAGE_NUM} de {PAGE_COUNT}', null, 7.5, [0.42, 0.47, 0.53]);
        $canvas->page_text(36, $canvas->get_height() - 24, self::INSTITUCION . ' · Reporte de asistencia', null, 7.5, [0.42, 0.47, 0.53]);
        $dompdf->stream('reporte_asistencia_' . date('Y-m-d_His') . '.pdf', ['Attachment' => true]);
    }

    /** HTML del PDF: encabezado institucional, período, filtros, fecha, tablas y gráficos (barras en HTML). */
    private static function pdfHtml(array $filtros, ?array $t, array $ranking, ?array $detalle): string {
        $h = fn($v) => e((string) $v);
        $html = '<html><head><meta charset="UTF-8"><style>
            @page { margin: 32px 36px 44px; }
            body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #071D3A; }
            .encabezado { border-bottom: 2px solid #071D3A; padding-bottom: 8px; margin-bottom: 10px; }
            .encabezado img { height: 46px; float: left; margin-right: 12px; }
            .escuela { font-size: 13px; font-weight: bold; }
            .sub { color: #6C757D; font-size: 9px; margin-top: 2px; }
            h1 { font-size: 15px; margin: 6px 0 0; }
            h2 { font-size: 11.5px; margin: 16px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #DEE2E6; }
            .meta { background: #F8F9FA; border: 1px solid #E9ECEF; padding: 7px 9px; margin-bottom: 4px; font-size: 8.5px; }
            .meta b { color: #006397; }
            table { width: 100%; border-collapse: collapse; }
            th { background: #071D3A; color: #FFF; text-align: left; padding: 4px 5px; font-size: 7.5px; text-transform: uppercase; }
            td { padding: 3.5px 5px; border-bottom: 1px solid #E9ECEF; font-size: 8.5px; }
            tr:nth-child(even) td { background: #F8F9FA; }
            .num { text-align: right; }
            .kpis td { width: 25%; border: 1px solid #E9ECEF; padding: 6px 7px; vertical-align: top; background: #FFF; }
            .kpi-l { font-size: 7px; text-transform: uppercase; color: #6C757D; font-weight: bold; }
            .kpi-v { font-size: 15px; font-weight: bold; margin-top: 2px; }
            .kpi-d { font-size: 7.5px; color: #6C757D; margin-top: 2px; }
            .barra { background: #F1F3F5; height: 8px; }
            .barra span { display: block; height: 8px; background: #3498DB; }
            .barra.roja span { background: #006397; }
            .dos-col td.col { width: 50%; vertical-align: top; border: none; padding: 0 6px 0 0; background: #FFF; }
            .nota { color: #6C757D; font-size: 7.5px; margin-top: 4px; }
            .vacio { color: #6C757D; padding: 8px 0; }
        </style></head><body>';

        $html .= '<div class="encabezado">' . self::logoPdf()
            . '<div class="escuela">' . $h(self::INSTITUCION) . '</div>'
            . '<div class="sub">Escuela de Educación Secundaria Técnica N°1 · Sistema de Asistencia</div>'
            . '<h1>' . ($detalle ? 'Asistencia de ' . $h($detalle['alumno']['apellido'] . ', ' . $detalle['alumno']['nombre']) : 'Reporte de asistencia') . '</h1>'
            . '<div style="clear: both;"></div></div>';
        $legibles = self::filtrosLegibles($filtros);
        $html .= '<div class="meta"><b>Período:</b> ' . $h(self::textoPeriodo($filtros))
            . ' &nbsp; <b>Filtros:</b> ' . $h($legibles ? implode(' · ', $legibles) : 'Ninguno')
            . ' &nbsp; <b>Emitido:</b> ' . $h(date('d/m/Y H:i')) . '</div>';

        if ($detalle) return $html . self::pdfAlumno($detalle) . '</body></html>';
        if (!$t) return $html . '</body></html>';

        // Indicadores
        $html .= '<h2>Indicadores</h2><table class="kpis"><tr>';
        $i = 0;
        foreach (self::filasIndicadores($t['indicadores'], $t['variaciones']) as $k) {
            if ($i > 0 && $i % 4 === 0) $html .= '</tr><tr>';
            $html .= '<td><div class="kpi-l">' . $h($k['texto']) . '</div><div class="kpi-v">' . $h(self::formatoIndicador($k)) . '</div>'
                . '<div class="kpi-d">' . ($k['diferencia'] !== null ? $h(self::textoVariacion($k)) . ' vs. período anterior' : '&nbsp;') . '</div></td>';
            $i++;
        }
        while ($i % 4 !== 0) { $html .= '<td></td>'; $i++; }
        $html .= '</tr></table>';
        if ($t['periodo_anterior']) {
            $html .= '<div class="nota">Período anterior: ' . $h(self::fecha($t['periodo_anterior']['desde'])) . ' al ' . $h(self::fecha($t['periodo_anterior']['hasta'])) . '.</div>';
        }

        $g = $t['graficos'];
        // Evolución y tramos
        $html .= '<table class="dos-col"><tr><td class="col"><h2>Evolución de la asistencia</h2>' . self::pdfBarras(
            array_map(fn($e) => [$e['etiqueta'], $e['faltas'], self::num($e['porcentaje'] ?? 0) . '% · ' . self::num($e['faltas']) . ' f.'], $g['evolucion']), null, true)
            . '<div class="nota">La barra muestra las faltas de cada período; el texto, el % de asistencia y las faltas.</div></td>'
            . '<td class="col"><h2>Alumnos por tramo de faltas</h2>' . self::pdfBarras(
            array_map(fn($tr) => [$tr['tramo'] . ' faltas', $tr['alumnos'], (string) $tr['alumnos']], $g['tramos']), null, true)
            . '<h2>Turno principal y contraturno</h2>' . self::pdfBarras([
                ['Turno principal', $g['turnos']['principal']['faltas'], self::num($g['turnos']['principal']['faltas']) . ' faltas'],
                ['Contraturno', $g['turnos']['contraturno']['faltas'], self::num($g['turnos']['contraturno']['faltas']) . ' faltas'],
            ], null, true)
            . '<h2>Faltas por día de la semana</h2>' . self::pdfBarras(
            array_map(fn($d) => [$d['dia'], $d['promedio'], self::num($d['promedio']) . ' por día'], $g['dias_semana']), null, true)
            . '</td></tr></table>';

        $html .= '<table class="dos-col"><tr><td class="col"><h2>Ausentismo por curso</h2>' . self::pdfBarras(
            array_map(fn($c) => [$c['division'] . '° ' . ($c['especialidad'] ?? ''), $c['porcentaje_ausentismo'], self::num($c['porcentaje_ausentismo']) . '%'], $t['ranking_cursos']), null, true)
            . '</td><td class="col"><h2>Faltas por materia</h2>' . self::pdfBarras(
            array_map(fn($m) => [$m['materia'], $m['faltas'], self::num($m['faltas'])], $g['materias']), null, true)
            . '</td></tr></table>';

        // Ranking de cursos
        $html .= '<h2>Ranking de cursos (de mayor a menor ausentismo)</h2><table><thead><tr><th>Curso</th><th>Especialidad</th><th>Turno</th>'
            . '<th class="num">Días</th><th class="num">Alumnos</th><th class="num">Presentes</th><th class="num">Faltas</th><th class="num">Asist. %</th><th class="num">Ausent. %</th>'
            . '<th class="num">Tardes</th><th class="num">Retiros</th><th class="num">Con ' . $h(self::num(NotificacionFaltas::umbrales()['segundo_aviso'] ?? 20)) . '+</th></tr></thead><tbody>';
        foreach ($t['ranking_cursos'] as $c) {
            $html .= '<tr><td>' . $h($c['division'] . '°') . '</td><td>' . $h($c['especialidad'] ?? '-') . '</td><td>' . $h(ucfirst((string) $c['turno'])) . '</td>'
                . '<td class="num">' . $c['dias_con_clase'] . '</td><td class="num">' . $c['alumnos'] . '</td><td class="num">' . $c['presentes'] . '</td><td class="num">' . $h(self::num($c['faltas'])) . '</td>'
                . '<td class="num">' . $h(self::num($c['porcentaje'])) . '</td><td class="num">' . $h(self::num($c['porcentaje_ausentismo'])) . '</td>'
                . '<td class="num">' . $c['tardes'] . '</td><td class="num">' . $c['retiros'] . '</td><td class="num">' . $c['alumnos_segundo_aviso'] . '</td></tr>';
        }
        if (!$t['ranking_cursos']) $html .= '<tr><td colspan="12" class="vacio">Sin tomas en el período.</td></tr>';
        $html .= '</tbody></table>';

        // Ranking de alumnos
        $html .= '<h2>Ranking de alumnos</h2><table><thead><tr><th>#</th><th>Alumno</th><th>Curso</th><th class="num">Días</th><th class="num">Pres.</th>'
            . '<th class="num">Faltas</th><th class="num">Asist. %</th><th class="num">Justif.</th><th class="num">Tardes</th><th class="num">Retiros</th></tr></thead><tbody>';
        foreach ($ranking as $pos => $a) {
            $html .= '<tr><td>' . ($pos + 1) . '</td><td>' . $h($a['alumno']) . '</td><td>' . $h($a['curso'] . ' ' . ($a['especialidad'] ?? '')) . '</td>'
                . '<td class="num">' . $a['dias'] . '</td><td class="num">' . $a['presentes'] . '</td><td class="num">' . $h(self::num($a['faltas'])) . '</td><td class="num">' . $h(self::num($a['porcentaje'] ?? 0)) . '</td>'
                . '<td class="num">' . $h(self::num($a['justificadas'])) . '</td><td class="num">' . $a['tardes'] . '</td><td class="num">' . $a['retiros'] . '</td></tr>';
        }
        if (!$ranking) $html .= '<tr><td colspan="10" class="vacio">Sin tomas en el período.</td></tr>';
        return $html . '</tbody></table></body></html>';
    }

    private static function pdfAlumno(array $d): string {
        $h = fn($v) => e((string) $v);
        $a = $d['alumno'];
        $r = $d['resumen'];
        $html = '<div class="meta"><b>Curso:</b> ' . $h($a['anio'] ? $a['anio'] . '° ' . $a['division'] . '° · ' . ($a['especialidad'] ?? '') . ' · turno ' . $a['turno'] : '-')
            . ($a['dni'] ? ' &nbsp; <b>DNI:</b> ' . $h($a['dni']) : '') . ' &nbsp; <b>Email:</b> ' . $h($a['email']) . '</div>';
        $kpis = [
            ['Días con clase', $r['dias']], ['Presentes', $r['presentes']], ['Faltas', self::num($r['faltas'])], ['Asistencia', $r['porcentaje'] !== null ? self::num($r['porcentaje']) . '%' : '-'],
            ['Faltas justificadas', self::num($r['justificadas'])], ['Llegadas tarde', $r['tardes']], ['Retiros', $r['retiros']],
            ['Faltas del ciclo', self::num($r['faltas_ciclo'])],
        ];
        $html .= '<h2>Resumen del período</h2><table class="kpis"><tr>';
        foreach ($kpis as $i => $k) {
            if ($i === 4) $html .= '</tr><tr>';
            $html .= '<td><div class="kpi-l">' . $h($k[0]) . '</div><div class="kpi-v">' . $h($k[1]) . '</div></td>';
        }
        $html .= '</tr></table>';

        $html .= '<h2>Faltas por materia</h2>' . self::pdfBarras(array_map(fn($m) => [$m['materia'], $m['faltas'], self::num($m['faltas']) . ' de ' . $m['clases'] . ' clases'], $d['faltas_por_materia']), null, true);

        $html .= '<h2>Alertas de faltas del ciclo</h2>';
        if ($d['alertas']) {
            $html .= '<table><thead><tr><th>Umbral</th><th>Aviso a la familia</th></tr></thead><tbody>';
            foreach ($d['alertas'] as $al) {
                $html .= '<tr><td>' . $h(self::num($al['umbral'])) . ' faltas</td><td>' . $h(self::fecha($al['avisado'])) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="vacio">No llegó a ningún umbral de alerta.</div>';
        }

        $html .= '<h2>Justificaciones</h2>';
        if ($d['justificaciones']) {
            $html .= '<table><thead><tr><th>Fecha</th><th>Materia</th><th>Tipo</th><th>Estado</th><th>Motivo</th></tr></thead><tbody>';
            foreach ($d['justificaciones'] as $j) {
                $html .= '<tr><td>' . $h(self::fecha($j['fecha'])) . '</td><td>' . $h($j['materia']) . '</td><td>' . $h(self::TIPOS_JUSTIFICACION[$j['tipo']] ?? $j['tipo']) . '</td>'
                    . '<td>' . $h(ucfirst($j['estado'])) . '</td><td>' . $h($j['motivo']) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="vacio">Sin justificaciones en el período.</div>';
        }

        $html .= '<h2>Retiros anticipados</h2>';
        if ($d['retiros']) {
            $html .= '<table><thead><tr><th>Fecha</th><th>Hora</th><th>Materia</th><th>Motivo</th><th>Retiró</th></tr></thead><tbody>';
            foreach ($d['retiros'] as $re) {
                $html .= '<tr><td>' . $h(self::fecha($re['fecha'])) . '</td><td>' . $h(substr((string) $re['hora_retiro'], 0, 5)) . '</td><td>' . $h($re['materia'] ?? '-') . '</td>'
                    . '<td>' . $h($re['motivo']) . '</td><td>' . $h(self::quienRetiro($re)) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="vacio">Sin retiros en el período.</div>';
        }

        // Días con falta del período (el calendario completo no entra en una hoja).
        $dias = array_filter($d['calendario'], fn($estado, $fecha) => $estado !== 'presente' && self::enPeriodo($fecha, $d['periodo'] ?? null), ARRAY_FILTER_USE_BOTH);
        $html .= '<h2>Días con ausencia, llegada tarde o sin toma</h2>';
        if ($dias) {
            $html .= '<table><thead><tr><th>Fecha</th><th>Estado del día</th></tr></thead><tbody>';
            foreach (array_reverse($dias, true) as $fecha => $estado) {
                $html .= '<tr><td>' . $h(self::fecha($fecha)) . '</td><td>' . $h(self::ESTADOS_CALENDARIO[$estado] ?? $estado) . '</td></tr>';
            }
            $html .= '</tbody></table>';
        } else {
            $html .= '<div class="vacio">Asistió a todas las clases del período.</div>';
        }
        return $html;
    }

    /**
     * Barras horizontales en HTML (Dompdf no ejecuta JavaScript).
     * $filas: [[etiqueta, valor, texto]]; $max null = el mayor valor.
     * La escala siempre empieza en 0.
     */
    private static function pdfBarras(array $filas, ?float $max, bool $roja = false): string {
        if (!$filas) return '<div class="vacio">Sin datos en el período.</div>';
        $max = $max ?? max(array_map(fn($f) => (float) $f[1], $filas));
        $html = '<table>';
        foreach ($filas as [$etiqueta, $valor, $texto]) {
            $ancho = $max > 0 ? max(0, min(100, (float) $valor / $max * 100)) : 0;
            $html .= '<tr><td style="width: 34%;">' . e((string) $etiqueta) . '</td><td style="width: 44%;"><div class="barra' . ($roja ? ' roja' : '') . '">'
                . '<span style="width: ' . round($ancho, 1) . '%;"></span></div></td><td class="num" style="width: 22%;">' . e((string) $texto) . '</td></tr>';
        }
        return $html . '</table>';
    }

    /** Logo de la escuela como PNG embebido (Dompdf no lee WebP en todos los servidores). */
    private static function logoPdf(): string {
        $ruta = __DIR__ . '/../public/assets/img/logo.webp';
        if (!is_file($ruta) || !function_exists('imagecreatefromwebp')) return '';
        $img = @imagecreatefromwebp($ruta);
        if (!$img) return '';
        imagesavealpha($img, true);
        ob_start();
        imagepng($img);
        $png = ob_get_clean();
        imagedestroy($img);
        return '<img src="data:image/png;base64,' . base64_encode($png) . '" alt="">';
    }

    // ------------------------------------------------------------------
    // Filtros
    // ------------------------------------------------------------------

    public const INSTITUCION = 'EEST N°1 "Eduardo Ader"';

    /**
     * Filtros de la URL (GET) o del formulario de exportación (POST),
     * validados: período, fechas resueltas, filtros y orden del ranking.
     */
    public static function filtrosDesdeRequest(): array {
        $periodo = (string) input('periodo', 'ciclo');
        if (!isset(self::PERIODOS[$periodo])) $periodo = 'ciclo';
        [$desde, $hasta] = self::fechasDelPeriodo($periodo, (string) input('fecha_desde', ''), (string) input('fecha_hasta', ''));
        if ($periodo === 'personalizado' && ($desde === '' || $hasta === '')) {
            $periodo = 'ciclo';
            [$desde, $hasta] = self::fechasDelPeriodo('ciclo', '', '');
        }

        $filtros = ['periodo' => $periodo, 'fecha_desde' => $desde, 'fecha_hasta' => $hasta];
        foreach (self::CLAVES_FILTRO as $k) {
            $v = trim((string) input($k, ''));
            $filtros[$k] = ($k === 'turno_tipo') ? (in_array($v, ['principal', 'contraturno'], true) ? $v : '') : (ctype_digit($v) ? $v : '');
        }
        $filtros['orden'] = in_array(input('orden', ''), Estadisticas::ORDENES_ALUMNOS, true) ? (string) input('orden') : 'faltas';
        $filtros['dir'] = input('dir', '') === 'asc' ? 'asc' : (input('dir', '') === 'desc' ? 'desc' : ($filtros['orden'] === 'alumno' || $filtros['orden'] === 'curso' ? 'asc' : 'desc'));
        $filtros['pag'] = max(1, (int) input('pag', 1));
        return $filtros;
    }

    /** Fechas de cada período rápido; "personalizado" usa las fechas cargadas (válidas y en orden). */
    public static function fechasDelPeriodo(string $periodo, string $desde, string $hasta): array {
        $hoy = new DateTimeImmutable('today', new DateTimeZone('America/Argentina/Buenos_Aires'));
        switch ($periodo) {
            case 'hoy':
                return [$hoy->format('Y-m-d'), $hoy->format('Y-m-d')];
            case 'semana':
                return [$hoy->modify('monday this week')->format('Y-m-d'), $hoy->modify('sunday this week')->format('Y-m-d')];
            case 'mes':
                return [$hoy->modify('first day of this month')->format('Y-m-d'), $hoy->modify('last day of this month')->format('Y-m-d')];
            case 'mes_anterior':
                $ini = $hoy->modify('first day of previous month');
                return [$ini->format('Y-m-d'), $ini->modify('last day of this month')->format('Y-m-d')];
            case 'personalizado':
                $valida = fn($f) => DetalleDia::fechaValida($f) ? $f : '';
                $desde = $valida($desde);
                $hasta = $valida($hasta);
                if ($desde !== '' && $hasta !== '' && $desde > $hasta) [$desde, $hasta] = [$hasta, $desde];
                return [$desde, $hasta];
            default:
                $ciclo = Matricula::cicloLectivoActual();
                return ["$ciclo-01-01", "$ciclo-12-31"];
        }
    }

    /** Filtros en el formato de Reporte/Estadisticas (sin período, orden ni página). */
    public static function filtrosDeCalculo(array $filtros): array {
        $f = ['fecha_desde' => $filtros['fecha_desde'], 'fecha_hasta' => $filtros['fecha_hasta']];
        foreach (self::CLAVES_FILTRO as $k) {
            if ($filtros[$k] !== '') $f[$k] = $filtros[$k];
        }
        return $f;
    }

    /** Parámetros de la URL para los filtros, con cambios ($cambios con null quita la clave). */
    public static function urlConFiltros(array $filtros, array $cambios = []): string {
        $params = ['page' => 'admin/reportes', 'periodo' => $filtros['periodo']];
        if ($filtros['periodo'] === 'personalizado') {
            $params['fecha_desde'] = $filtros['fecha_desde'];
            $params['fecha_hasta'] = $filtros['fecha_hasta'];
        }
        foreach (self::CLAVES_FILTRO as $k) {
            if ($filtros[$k] !== '') $params[$k] = $filtros[$k];
        }
        if ($filtros['orden'] !== 'faltas') $params['orden'] = $filtros['orden'];
        if (isset($cambios['orden']) || $filtros['orden'] !== 'faltas') $params['dir'] = $filtros['dir'];
        if ($filtros['pag'] > 1) $params['pag'] = $filtros['pag'];
        foreach ($cambios as $k => $v) {
            if ($v === null) unset($params[$k]); else $params[$k] = $v;
        }
        return 'index.php?' . http_build_query($params);
    }

    private static function opcionesDeFiltros(): array {
        return [
            'anios' => Reporte::getAniosDisponibles(),
            'especialidades' => Reporte::getEspecialidades(),
            'cursos' => Reporte::getCursos(),
            'materias' => Reporte::getMaterias(),
            'preceptores' => Reporte::getPreceptores(),
        ];
    }

    /** "Ciclo lectivo 2026 (01/01/2026 al 31/12/2026)" */
    public static function textoPeriodo(array $filtros): string {
        $rango = self::fecha($filtros['fecha_desde']) . ($filtros['fecha_hasta'] !== $filtros['fecha_desde'] ? ' al ' . self::fecha($filtros['fecha_hasta']) : '');
        if ($filtros['periodo'] === 'ciclo') return 'Ciclo lectivo ' . substr($filtros['fecha_desde'], 0, 4) . ' (' . $rango . ')';
        if ($filtros['periodo'] === 'personalizado') return $rango;
        return self::PERIODOS[$filtros['periodo']] . ' (' . $rango . ')';
    }

    /** Filtros aplicados, con nombres en lugar de ids. */
    public static function filtrosLegibles(array $filtros): array {
        $l = [];
        if ($filtros['anio'] !== '') $l[] = 'Año: ' . $filtros['anio'] . '°';
        $buscar = function (array $lista, string $id, callable $texto) {
            foreach ($lista as $x) if ((string) $x['id'] === $id) return $texto($x);
            return null;
        };
        if ($filtros['especialidad_id'] !== '') $l[] = 'Especialidad: ' . ($buscar(Reporte::getEspecialidades(), $filtros['especialidad_id'], fn($x) => $x['nombre']) ?? '-');
        if ($filtros['curso_id'] !== '') $l[] = 'Curso: ' . ($buscar(Reporte::getCursos(), $filtros['curso_id'], fn($x) => $x['anio'] . '° ' . $x['division'] . '° ' . ($x['especialidad_nombre'] ?? '')) ?? '-');
        if ($filtros['turno_tipo'] !== '') $l[] = $filtros['turno_tipo'] === 'principal' ? 'Solo turno principal' : 'Solo contraturno';
        if ($filtros['materia_id'] !== '') $l[] = 'Materia: ' . ($buscar(Reporte::getMaterias(), $filtros['materia_id'], fn($x) => $x['nombre']) ?? '-');
        if ($filtros['preceptor_id'] !== '') $l[] = 'Preceptor: ' . ($buscar(Reporte::getPreceptores(), $filtros['preceptor_id'], fn($x) => $x['apellido'] . ', ' . $x['nombre']) ?? '-');
        if ($filtros['alumno_id'] !== '') {
            $stmt = Database::getConnection()->prepare("SELECT nombre, apellido FROM usuarios WHERE id = ? AND rol = 'alumno'");
            $stmt->execute([(int) $filtros['alumno_id']]);
            $a = $stmt->fetch(PDO::FETCH_ASSOC);
            $l[] = 'Alumno: ' . ($a ? $a['apellido'] . ', ' . $a['nombre'] : '-');
        }
        return $l;
    }

    // ------------------------------------------------------------------
    // Textos
    // ------------------------------------------------------------------

    public const TIPOS_JUSTIFICACION = ['medica' => 'Médica', 'personal' => 'Personal', 'academica' => 'Académica', 'otro' => 'Otro'];
    public const ESTADOS_CALENDARIO = ['presente' => 'Presente', 'tarde' => 'Llegada tarde', 'ausente' => 'Ausente', 'justificado' => 'Justificado', 'sin-toma' => 'Sin toma'];

    /**
     * Tarjetas en orden, con valor, valor anterior y diferencia.
     * tipo: entero | decimal | porcentaje; mejor: 'sube' | 'baja' (para el color de la variación).
     */
    public static function filasIndicadores(array $ind, array $var): array {
        $u = $ind['umbrales'];
        $filas = [
            ['clave' => 'dias_con_clase', 'texto' => 'Días con clase', 'valor' => $ind['dias_con_clase'], 'tipo' => 'entero', 'mejor' => null],
            ['clave' => 'presentes', 'texto' => 'Presentes', 'valor' => $ind['presentes'], 'tipo' => 'entero', 'mejor' => null],
            ['clave' => 'porcentaje', 'texto' => 'Asistencia', 'valor' => $ind['porcentaje'], 'tipo' => 'porcentaje', 'mejor' => 'sube'],
            ['clave' => 'faltas', 'texto' => 'Faltas', 'valor' => $ind['faltas'], 'tipo' => 'decimal', 'mejor' => 'baja'],
            ['clave' => 'tardes', 'texto' => 'Llegadas tarde', 'valor' => $ind['tardes'], 'tipo' => 'entero', 'mejor' => 'baja'],
            ['clave' => 'retiros', 'texto' => 'Retiros anticipados', 'valor' => $ind['retiros'], 'tipo' => 'entero', 'mejor' => 'baja'],
            ['clave' => 'porcentaje_justificadas', 'texto' => 'Faltas justificadas', 'valor' => $ind['porcentaje_justificadas'], 'tipo' => 'porcentaje', 'mejor' => null],
        ];
        foreach ($u as $nivel => $x) {
            $filas[] = ['clave' => 'umbral_' . $nivel, 'texto' => 'Alumnos con ' . self::num($x['umbral']) . '+ faltas', 'valor' => $x['alumnos'], 'tipo' => 'entero', 'mejor' => 'baja'];
        }
        foreach ($filas as &$f) {
            $f['anterior'] = $var[$f['clave']]['anterior'] ?? null;
            $f['diferencia'] = $var[$f['clave']]['diferencia'] ?? null;
        }
        return $filas;
    }

    public static function formatoIndicador(array $k): string {
        if ($k['valor'] === null) return '-';
        return self::num($k['valor']) . ($k['tipo'] === 'porcentaje' ? '%' : '');
    }

    /** "+2,5 puntos", "−3", "sin cambios" */
    public static function textoVariacion(array $k): string {
        $d = (float) $k['diferencia'];
        if (abs($d) < 0.005) return 'Sin cambios';
        $txt = ($d > 0 ? '+' : '−') . self::num(abs($d));
        return $k['tipo'] === 'porcentaje' ? $txt . ' puntos' : $txt;
    }

    /** 'mejora' | 'empeora' | '' según el sentido de la variación. */
    public static function sentidoVariacion(array $k): string {
        if ($k['diferencia'] === null || !$k['mejor'] || abs((float) $k['diferencia']) < 0.005) return '';
        $sube = $k['diferencia'] > 0;
        return ($sube === ($k['mejor'] === 'sube')) ? 'mejora' : 'empeora';
    }

    public static function num($n): string {
        return $n === null ? '-' : Estadisticas::num((float) $n);
    }

    public static function fecha(?string $f): string {
        return $f ? date('d/m/Y', strtotime($f)) : '-';
    }

    public static function quienRetiro(array $r): string {
        if ((int) ($r['es_mayor_edad'] ?? 0) === 1) return 'Se retiró solo (mayor de edad)';
        $nombre = trim(($r['adulto_nombre'] ?? '') . ' ' . ($r['adulto_apellido'] ?? ''));
        return $nombre !== '' ? $nombre . (!empty($r['adulto_dni']) ? ' (DNI ' . $r['adulto_dni'] . ')' : '') : '-';
    }

    private static function enPeriodo(string $fecha, ?array $periodo): bool {
        if (!$periodo) return true;
        return $fecha >= $periodo['desde'] && $fecha <= $periodo['hasta'];
    }
}
