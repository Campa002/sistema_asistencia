<?php
/**
 * Tests de las reglas de asistencia (sin base de datos).
 *
 * Uso:   php tests/run.php
 * En XAMPP (Windows):   C:\xampp\php\php.exe tests\run.php
 *
 * Prueba la lógica pura de models/CalculadoraFaltas.php, que es la que usa
 * Asistencia::calcularResumenDiario() para calcular las faltas, la regla de
 * 15 minutos, el cierre mensual y los umbrales de alertas.
 * Sale con código 0 si todo pasa y 1 si algo falla.
 */

require_once __DIR__ . '/../models/CalculadoraFaltas.php';
require_once __DIR__ . '/../models/RangoFechas.php';
require_once __DIR__ . '/../models/DetalleDia.php';

$pasados = 0;
$fallados = [];

function check(string $nombre, $esperado, $obtenido): void {
    global $pasados, $fallados;
    $ok = is_float($esperado) || is_float($obtenido)
        ? abs((float) $esperado - (float) $obtenido) < 1e-9
        : $esperado === $obtenido;
    if ($ok) {
        $pasados++;
        echo "  ✔ $nombre\n";
    } else {
        $fallados[] = $nombre;
        echo "  ✘ $nombre — esperado " . var_export($esperado, true) . ", obtenido " . var_export($obtenido, true) . "\n";
    }
}

/** Atajo: falta de un turno con un estado por bloque. */
function turno(?string $primera, ?string $segunda = null, bool $doble = false): array {
    $b = [];
    if ($primera !== null) $b['primera_hora'] = [$primera];
    if ($segunda !== null) $b['segunda_hora'] = [$segunda];
    return CalculadoraFaltas::calcularTurno($b, $doble);
}

function f(?string $primera, ?string $segunda = null, bool $doble = false): float {
    return turno($primera, $segunda, $doble)['faltas'];
}

/** Falta del día en un curso de doble turno: [mañana], [tarde]. */
function dia(array $manana, array $tarde): float {
    return CalculadoraFaltas::calcularDia(['mañana' => $manana, 'tarde' => $tarde], true)['total'];
}

echo "\nTurno único\n";
check('presente = 0', 0.0, f('presente'));
check('llegada tarde = 0,25', 0.25, f('llegada_tarde'));
check('retirado anticipado = 0,5', 0.5, f('retirado_anticipado'));
check('ausente con presente = 1', 1.0, f('ausente_con_presente'));
check('ausente = 1', 1.0, f('ausente'));
check('justificado = 1', 1.0, f('justificado'));
check('justificado marca tiene_justificacion', true, turno('justificado')['justificado']);
check('ausente no marca tiene_justificacion', false, turno('ausente')['justificado']);
check('sin datos = 0', 0.0, CalculadoraFaltas::calcularTurno([], false)['faltas']);
check('presente en ambas horas = 0', 0.0, f('presente', 'presente'));

echo "\nDoble turno\n";
$P = ['primera_hora' => ['presente'], 'segunda_hora' => ['presente']];
$A = ['primera_hora' => ['ausente'], 'segunda_hora' => ['ausente']];
check('presente en ambos turnos = 0', 0.0, dia($P, $P));
check('llegada tarde en un turno = 0,25', 0.25, dia(['primera_hora' => ['llegada_tarde'], 'segunda_hora' => ['presente']], $P));
check('retiro anticipado en un turno = 0,5', 0.5, dia($P, ['primera_hora' => ['presente'], 'segunda_hora' => ['retirado_anticipado']]));
check('ausente en un turno = 0,5', 0.5, dia($A, $P));
check('ausente en ambos turnos = 1', 1.0, dia($A, $A));
check('retiro en el primero + ausente en el segundo = 1', 1.0, dia(['primera_hora' => ['retirado_anticipado']], $A));
check('justificado en un turno suma como ausencia (0,5)', 0.5, dia(['primera_hora' => ['justificado'], 'segunda_hora' => ['justificado']], $P));
check('turno sin datos ese día no suma', 0.5, dia($A, []));

echo "\nCasos especiales dentro de un turno\n";
check('1ra ausente + 2da presente = 1 (turno único)', 1.0, f('ausente', 'presente'));
check('1ra presente + 2da ausente = 0,5 (turno único)', 0.5, f('presente', 'ausente'));
check('1ra presente + 2da ausente = 0,5 (doble turno, tope 0,5)', 0.5, f('presente', 'ausente', true));
check('dos llegadas tarde en el mismo turno = 0,25 (decisión 4)', 0.25, f('llegada_tarde', 'llegada_tarde'));
check('dos materias tarde en el mismo bloque = 0,25', 0.25, CalculadoraFaltas::calcularTurno(['primera_hora' => ['llegada_tarde', 'llegada_tarde']], false)['faltas']);
check('tarde + retiro en el mismo turno = 0,75', 0.75, f('llegada_tarde', 'retirado_anticipado'));

echo "\nCaso N19 (tarde en 1ra + ausente en 2da)\n";
check('turno único: tarde 1ra + ausente 2da = 0,75', 0.75, f('llegada_tarde', 'ausente'));
check('doble turno: tarde 1ra + ausente 2da = 0,5 (tope del bloque)', 0.5, f('llegada_tarde', 'ausente', true));
check('retiro 1ra + ausente 2da = 1 (turno único)', 1.0, f('retirado_anticipado', 'ausente'));

echo "\nTurno principal y contraturno (según el horario del día)\n";
/** Registro de prueba: [turno, bloque, hora de inicio, estado]. */
function reg(string $turno, string $bloque, string $hora, string $estado): array {
    return ['turno' => $turno, 'bloque_horario' => $bloque, 'hora_inicio' => $hora, 'estado' => $estado];
}
/** Falta del día armando los bloques igual que Asistencia::calcularResumenDiario. */
function faltaDia(string $principal, array $turnosHorario, array $registros): array {
    $a = CalculadoraFaltas::armarBloquesDia($principal, $turnosHorario, $registros);
    $d = CalculadoraFaltas::calcularDia(array_map(fn($b) => $b['estados'], $a['bloques']), $a['doble']);
    return ['doble' => $a['doble'], 'total' => $d['total'], 'bloques' => $a['bloques'], 'porTurno' => $d['porTurno']];
}
$m1 = fn($e) => reg('mañana', 'primera_hora', '07:35:00', $e);
$m2 = fn($e) => reg('mañana', 'segunda_hora', '09:55:00', $e);
$t1 = fn($e) => reg('tarde', 'primera_hora', '12:55:00', $e);
$t2 = fn($e) => reg('tarde', 'segunda_hora', '15:15:00', $e);
$v1 = fn($e) => reg('vespertino', 'primera_hora', '17:35:00', $e);

$r = faltaDia('mañana', ['mañana'], [$m1('ausente'), $m2('ausente')]);
check('día solo con turno principal → turno único', false, $r['doble']);
check('día solo principal, ausente en todo = 1', 1.0, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde'], [$m1('presente'), $m2('presente'), $t1('ausente'), $t2('ausente')]);
check('principal + contraturno en un turno → doble turno', true, $r['doble']);
check('ausente solo en contraturno = 0,5', 0.5, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde', 'vespertino'], [$m1('presente'), $m2('presente'), $t1('ausente'), $t2('ausente'), $v1('ausente')]);
check('principal + contraturno repartido en 2 turnos (3 turnos horarios) → doble turno', true, $r['doble']);
check('el contraturno en tarde + vespertino es un solo bloque', ['principal', 'contraturno'], array_keys($r['bloques']));
check('el contraturno se guarda en su primer turno horario (tarde)', 'tarde', $r['bloques']['contraturno']['turno']);
check('ausente en todo el contraturno repartido = 0,5 (no 1)', 0.5, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde', 'vespertino'], [$m1('ausente'), $m2('ausente'), $t1('ausente'), $t2('ausente'), $v1('ausente')]);
check('3 turnos horarios, ausente en todo = 1 (tope del día)', 1.0, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde', 'vespertino'], [$m1('presente'), $m2('presente'), $t1('presente'), $t2('presente'), $v1('ausente')]);
check('contraturno repartido: presente y después ausente = 0,5 de ese bloque', 0.5, $r['total']);

$r = faltaDia('mañana', ['tarde'], [$t1('ausente'), $t2('ausente')]);
check('día solo con contraturno → turno único', false, $r['doble']);
check('día solo contraturno, ausente en todo = 1', 1.0, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde'], [$m1('ausente'), $m2('ausente'), $t1('ausente'), $t2('ausente')]);
check('principal + contraturno, ausente en todo = 1', 1.0, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde'], [$m1('ausente'), $m2('ausente')]);
check('doble turno sin tomas del contraturno: ausente en principal = 0,5', 0.5, $r['total']);
check('doble turno sin tomas del contraturno: el contraturno suma 0', 0.0, $r['porTurno']['contraturno']['faltas']);

$r = faltaDia('mañana', [], [$m1('ausente')]);
check('sin horario cargado: los turnos salen de las tomas', false, $r['doble']);

echo "\nBloques sin toma\n";
$r = faltaDia('mañana', ['mañana', 'tarde'], [$m1('presente'), $m2('presente')]);
check('contraturno con clases pero sin tomas → sinToma', true, $r['porTurno']['contraturno']['sinToma']);
check('el bloque sin toma no suma faltas', 0.0, $r['porTurno']['contraturno']['faltas']);
check('el bloque con tomas no es sinToma', false, $r['porTurno']['principal']['sinToma']);
check('un bloque presente no se confunde con sin toma', false, CalculadoraFaltas::calcularTurno(['primera_hora' => ['presente']], false)['sinToma']);
check('bloque vacío → sinToma', true, CalculadoraFaltas::calcularTurno([], true)['sinToma']);

check('turnoDeClase usa modulo_horario', 'tarde', CalculadoraFaltas::turnoDeClase('Tarde', '07:35:00'));
check('turnoDeClase deduce por la hora si el módulo no es un turno', 'vespertino', CalculadoraFaltas::turnoDeClase('1ra Hora', '19:45:00'));

echo "\nTope: nunca más de 1 falta por día\n";
$estados = array_keys(CalculadoraFaltas::PESOS);
$combinaciones = 0;
$maxTurnoUnico = 0.0;
$maxDobleTurno = 0.0;
$fueraDeRango = 0;
foreach ($estados as $a) {
    foreach ($estados as $b) {
        $u = f($a, $b);
        $maxTurnoUnico = max($maxTurnoUnico, $u);
        foreach ($estados as $c) {
            foreach ($estados as $d) {
                $combinaciones++;
                $t = dia(['primera_hora' => [$a], 'segunda_hora' => [$b]], ['primera_hora' => [$c], 'segunda_hora' => [$d]]);
                $maxDobleTurno = max($maxDobleTurno, $t);
                if ($t < 0 || $t > 1.0) $fueraDeRango++;
            }
        }
        if ($u < 0 || $u > 1.0) $fueraDeRango++;
    }
}
check("ninguna de las $combinaciones combinaciones supera 1", 0, $fueraDeRango);
check('máximo turno único = 1', 1.0, $maxTurnoUnico);
check('máximo doble turno = 1', 1.0, $maxDobleTurno);
check('calcularDia topea en 1 aunque haya tres turnos con datos', 1.0,
    CalculadoraFaltas::calcularDia(['mañana' => $A, 'tarde' => $A, 'vespertino' => $A], true)['total']);

echo "\nRegla de 15 minutos\n";
check('minutosTarde 07:35 → 07:50 = 15', 15, CalculadoraFaltas::minutosTarde('07:35', '07:50'));
check('minutosTarde nunca negativo', 0, CalculadoraFaltas::minutosTarde('07:35', '07:30'));
check('acepta HH:MM:SS', 16, CalculadoraFaltas::minutosTarde('07:35:00', '07:51:00'));
check('hora inválida → null', null, CalculadoraFaltas::aMinutos('25:99'));
foreach ([0 => 'llegada_tarde', 15 => 'llegada_tarde', 16 => 'ausente_con_presente', 60 => 'ausente_con_presente'] as $min => $esperado) {
    check("$min min → $esperado", $esperado, CalculadoraFaltas::estadoPorLlegada($min, true));
}
foreach ([0 => 0.25, 15 => 0.25, 16 => 1.0, 60 => 1.0] as $min => $esperado) {
    $estado = CalculadoraFaltas::estadoPorLlegada($min, true);
    check("turno único, $min min → " . str_replace('.', ',', (string) $esperado), $esperado, f($estado));
}
foreach ([0 => 0.25, 15 => 0.25, 16 => 0.5, 60 => 0.5] as $min => $esperado) {
    $estado = CalculadoraFaltas::estadoPorLlegada($min, true);
    check("doble turno, $min min → " . str_replace('.', ',', (string) $esperado) . ' en ese turno', $esperado, dia(['primera_hora' => [$estado]], $P));
}
check('regla desactivada: 60 min sigue siendo llegada tarde', 'llegada_tarde', CalculadoraFaltas::estadoPorLlegada(60, false));

echo "\nCierre mensual\n";
// Hoy: diciembre 2026.
check('preceptor: mes actual abierto → editable', true, CalculadoraFaltas::puedeEditarRegistro('preceptor', 2026, 12, 2026, 12, false));
check('preceptor: mes anterior sin cerrar → editable', true, CalculadoraFaltas::puedeEditarRegistro('preceptor', 2026, 11, 2026, 12, false));
check('preceptor: mes anterior cerrado → no editable', false, CalculadoraFaltas::puedeEditarRegistro('preceptor', 2026, 11, 2026, 12, true));
check('preceptor: mes actual cerrado → no editable', false, CalculadoraFaltas::puedeEditarRegistro('preceptor', 2026, 12, 2026, 12, true));
check('preceptor: dos meses atrás sin cerrar → no editable', false, CalculadoraFaltas::puedeEditarRegistro('preceptor', 2026, 10, 2026, 12, false));
check('preceptor: diciembre visto desde enero → editable', true, CalculadoraFaltas::puedeEditarRegistro('preceptor', 2026, 12, 2027, 1, false));
check('preceptor: mes futuro → no editable', false, CalculadoraFaltas::puedeEditarRegistro('preceptor', 2027, 1, 2026, 12, false));
check('admin: mes cerrado → editable', true, CalculadoraFaltas::puedeEditarRegistro('admin', 2026, 5, 2026, 12, true));
check('directivo: nunca edita', false, CalculadoraFaltas::puedeEditarRegistro('directivo', 2026, 12, 2026, 12, false));

echo "\nAlertas 10 / 20 / 28\n";
$umbrales = [10, 20, 28];
$avisados = [];
$disparos = [];
foreach ([3, 9.75, 10, 10.5, 15, 19.75, 20.25, 27, 28, 29, 35] as $faltas) {
    foreach (CalculadoraFaltas::umbralesPendientes((float) $faltas, $umbrales, $avisados) as $u) {
        $disparos[] = $u;
        $avisados[] = $u;
    }
}
check('cada umbral se dispara una sola vez, en orden', [10.0, 20.0, 28.0], $disparos);
check('salto de 9 a 21 dispara 10 y 20 juntos', [10.0, 20.0], CalculadoraFaltas::umbralesPendientes(21, $umbrales, []));
check('con 20 ya avisado, 25 no dispara nada', [], CalculadoraFaltas::umbralesPendientes(25, $umbrales, [10, 20]));
check('9,75 faltas no dispara', [], CalculadoraFaltas::umbralesPendientes(9.75, $umbrales, []));
check('umbral 0 (desactivado) se ignora', [10.0], CalculadoraFaltas::umbralesPendientes(12, [0, 10], []));

echo "\nMis faltas por materia\n";
$clases = [
    ['materia' => 'Física', 'estado' => 'ausente'],
    ['materia' => 'Física', 'estado' => 'presente'],
    ['materia' => 'Física', 'estado' => 'presente'],
    ['materia' => 'Física', 'estado' => 'presente'],
    ['materia' => 'Química', 'estado' => 'justificado'],
    ['materia' => 'Química', 'estado' => 'retirado_anticipado'],
    ['materia' => 'Inglés', 'estado' => 'llegada_tarde'],
    ['materia' => 'Inglés', 'estado' => 'presente'],
    ['materia' => 'Taller', 'estado' => 'presente'],
];
$porMateria = CalculadoraFaltas::resumenPorMateria($clases);
check('ordenadas de más a menos faltas', ['Química', 'Física', 'Inglés', 'Taller'], array_column($porMateria, 'materia'));
check('clases por materia', [2, 4, 2, 1], array_column($porMateria, 'clases'));
check('faltas con los pesos del sistema (justificado 1 + retiro 0,5)', 1.5, $porMateria[0]['faltas']);
check('tarde suma 0,25', 0.25, $porMateria[2]['faltas']);
check('asistencia por materia: Física 3 de 4 = 75%', 75.0, $porMateria[1]['porcentaje']);
check('asistencia por materia: Química 25%', 25.0, $porMateria[0]['porcentaje']);
check('sin clases → lista vacía', [], CalculadoraFaltas::resumenPorMateria([]));
check('a igual faltas, primero la de menor asistencia', ['B', 'A'], array_column(CalculadoraFaltas::resumenPorMateria([
    ['materia' => 'A', 'estado' => 'ausente'], ['materia' => 'A', 'estado' => 'presente'],
    ['materia' => 'B', 'estado' => 'ausente'],
]), 'materia'));

echo "\nDías con clase\n";
check('sin registros → 0', 0, CalculadoraFaltas::contarDiasConClase([], '2026-06-30'));
check('un día con tomas en mañana y tarde cuenta una vez', 2, CalculadoraFaltas::contarDiasConClase(['2026-05-25', '2026-05-25', '2026-05-26'], '2026-06-30'));
check('no cuenta días posteriores a hoy', 1, CalculadoraFaltas::contarDiasConClase(['2026-06-30', '2026-07-01'], '2026-06-30'));
check('acepta fechas con hora', 1, CalculadoraFaltas::contarDiasConClase(['2026-05-25 00:00:00', '2026-05-25'], '2026-06-30'));

echo "\nPorcentaje de asistencia\n";
check('sin días con clase → null', null, CalculadoraFaltas::porcentajeAsistencia(0, 0));
check('20 días, 2 faltas → 90%', 90.0, CalculadoraFaltas::porcentajeAsistencia(20, 2));
check('un decimal: 3 días, 1 falta → 66,7%', 66.7, CalculadoraFaltas::porcentajeAsistencia(3, 1));
check('nunca negativo', 0.0, CalculadoraFaltas::porcentajeAsistencia(2, 5));
check('faltas fraccionarias: 8 días, 1,75 faltas → 78,1%', 78.1, CalculadoraFaltas::porcentajeAsistencia(8, 1.75));
check('alumno: (13 días con clase − 1,75 faltas) / 13 = 86,5%', 86.5, CalculadoraFaltas::porcentajeAsistencia(13, 1.75));
check('curso: 11 días × 3 alumnos, 5,75 faltas → 82,6%', 82.6, CalculadoraFaltas::porcentajeCurso(11, 3, 5.75));
check('curso = promedio de sus alumnos con los mismos días', CalculadoraFaltas::porcentajeAsistencia(20, 3),
    CalculadoraFaltas::porcentajeCurso(10, 2, 1 + 2));
check('curso sin días con clase → null', null, CalculadoraFaltas::porcentajeCurso(0, 5, 0));

echo "\nAdvertencia del máximo de faltas\n";
$adv = CalculadoraFaltas::advertenciaFaltas(4, 28, 20);
check('pocas faltas: nivel normal, le quedan 24', ['normal', 24.0], [$adv['nivel'], $adv['restan']]);
check('19,75 faltas sigue en nivel normal', 'normal', CalculadoraFaltas::advertenciaFaltas(19.75, 28, 20)['nivel']);
check('20 faltas: se destaca', ['alto', 8.0], [CalculadoraFaltas::advertenciaFaltas(20, 28, 20)['nivel'], CalculadoraFaltas::advertenciaFaltas(20, 28, 20)['restan']]);
check('restan con fracción: 26,25 → 1,75', 1.75, CalculadoraFaltas::advertenciaFaltas(26.25, 28, 20)['restan']);
check('28 faltas: llegó al máximo', ['maximo', 0.0], [CalculadoraFaltas::advertenciaFaltas(28, 28, 20)['nivel'], CalculadoraFaltas::advertenciaFaltas(28, 28, 20)['restan']]);
check('más del máximo: nunca restan negativas', 0.0, CalculadoraFaltas::advertenciaFaltas(30.5, 28, 20)['restan']);
check('el máximo sale de la configuración (otro valor)', 'maximo', CalculadoraFaltas::advertenciaFaltas(15, 15, 10)['nivel']);
check('máximo desactivado (0): sin advertencia', null, CalculadoraFaltas::advertenciaFaltas(5, 0, 20));

echo "\nDetalle del día (calendario y registros recientes)\n";
$cl = fn($turno, $horario, $materia, $estado, $llegada = null, $retiro = null) =>
    ['turno' => $turno, 'horario' => $horario, 'materia' => $materia, 'estado' => $estado, 'hora_llegada' => $llegada, 'hora_retiro' => $retiro];
$hoyT = '2026-06-30';
$d = DetalleDia::armar('2026-06-01', $hoyT, true, 'mañana', [
    $cl('mañana', '09:55–11:55', 'Inglés', 'presente'),
    $cl('mañana', '07:35–09:35', 'Física', 'ausente'),
], [['turno' => 'mañana', 'faltas' => 1.0, 'sin_toma' => false]]);
check('día con una falta: solo esa clase en la lista', ['07:35–09:35 · Mañana · Física · Ausente'], $d['lineas']);
check('día con una falta: falta del día', '1', $d['falta_texto']);
check('día con una falta: clases ordenadas por horario', ['Física', 'Inglés'], array_column($d['bloques'][0]['clases'], 'materia'));
check('lunes 1 de junio', ['Lunes', '1 de junio'], [$d['dia_semana'], $d['fecha_texto']]);
$d = DetalleDia::armar('2026-06-02', $hoyT, true, 'mañana', [
    $cl('mañana', '07:35–09:35', 'Física', 'ausente'), $cl('tarde', '12:55–14:55', 'Taller', 'ausente'),
], [['turno' => 'mañana', 'faltas' => 0.5, 'sin_toma' => false], ['turno' => 'tarde', 'faltas' => 0.5, 'sin_toma' => false]]);
check('ausente en todo: un solo texto', ['ausente_todas', 'Ausente en todos los horarios', []], [$d['resumen'], $d['resumen_texto'], $d['lineas']]);
check('doble turno: principal y contraturno con la falta de cada uno', [['principal', '0,5'], ['contraturno', '0,5']],
    array_map(fn($b) => [$b['clave'], $b['falta_texto']], $d['bloques']));
$d = DetalleDia::armar('2026-06-03', $hoyT, true, 'mañana', [$cl('mañana', '07:35–09:35', 'Física', 'presente'), $cl('mañana', '09:55–11:55', 'AEA', 'presente')],
    [['turno' => 'mañana', 'faltas' => 0.0, 'sin_toma' => false]]);
check('presente en todo', ['presente_todas', 'Presente en todas las clases'], [$d['resumen'], $d['resumen_texto']]);
check('llegada tarde: "Llegó tarde 07:52 · Mañana · AEA"', 'Llegó tarde 07:52 · Mañana · AEA',
    DetalleDia::lineaClase(['turno' => 'mañana', 'horario' => '07:35–09:35', 'materia' => 'AEA', 'estado' => 'llegada_tarde', 'estado_texto' => DetalleDia::etiquetaEstado('llegada_tarde', '07:52:00')]));
check('retiro con hora', 'Se retiró 11:20', DetalleDia::etiquetaEstado('retirado_anticipado', null, '11:20:00'));
check('justificado', 'Ausente justificado', DetalleDia::etiquetaEstado('justificado'));
$d = DetalleDia::armar('2026-06-06', $hoyT, false, 'mañana', [], []);
check('curso sin tomas ese día → "No hubo clase este día"', ['sin_clase', 'No hubo clase este día'], [$d['tipo'], $d['mensaje']]);
$d = DetalleDia::armar('2026-06-04', $hoyT, true, 'mañana', [], [], [['turno' => 'mañana', 'horario' => '07:35–09:35', 'materia' => 'Física']]);
check('el curso tuvo toma pero el alumno no figura → "Sin toma de asistencia"', ['sin_toma', 'Sin toma de asistencia', 'Física'], [$d['tipo'], $d['mensaje'], $d['previstas'][0]['materia'] ?? null]);
$d = DetalleDia::armar('2026-06-05', $hoyT, true, 'mañana', [$cl('mañana', '07:35–09:35', 'Física', 'presente')],
    [['turno' => 'mañana', 'faltas' => 0.0, 'sin_toma' => false], ['turno' => 'tarde', 'faltas' => 0.0, 'sin_toma' => true]],
    [['turno' => 'tarde', 'horario' => '12:55–14:55', 'materia' => 'Taller']]);
check('contraturno sin toma: se marca y lista lo que había', [true, 'Taller', 'Contraturno · Tarde: sin toma de asistencia'],
    [$d['bloques'][1]['sin_toma'], $d['bloques'][1]['clases'][0]['materia'], $d['sin_toma'][0]]);
check('día futuro', 'futuro', DetalleDia::armar('2026-07-01', $hoyT, false, 'mañana', [], [])['tipo']);
check('fecha válida', true, DetalleDia::fechaValida('2026-02-28'));
check('fecha inexistente (30/02) rechazada', false, DetalleDia::fechaValida('2026-02-30'));
check('formato inválido rechazado', false, DetalleDia::fechaValida('01/06/2026'));
check('inyección rechazada', false, DetalleDia::fechaValida("2026-06-01' OR 1=1"));

echo "\nRecálculo de resúmenes: rango de fechas\n";
check('rango válido', [true, null], RangoFechas::validar('2026-03-01', '2026-06-30'));
check('fecha inexistente (31/02) rechazada', false, RangoFechas::validar('2026-02-31', '2026-03-01')[0]);
check('formato inválido rechazado', false, RangoFechas::validar('01/03/2026', '2026-03-31')[0]);
check('desde posterior a hasta rechazado', false, RangoFechas::validar('2026-06-30', '2026-03-01')[0]);
check('un solo día es válido', true, RangoFechas::validar('2026-05-10', '2026-05-10')[0]);
check('rango de 401 días supera el máximo de 400', false, RangoFechas::validar('2026-01-01', '2027-02-05', 400)[0]);
check('rango de 400 días entra en el máximo', true, RangoFechas::validar('2026-01-01', '2027-02-04', 400)[0]);
check('dias() cuenta los dos extremos', 365, RangoFechas::dias('2026-01-01', '2026-12-31'));
check('script sin argumentos: todo el ciclo lectivo', ['desde' => '2026-01-01', 'hasta' => '2026-12-31', 'curso' => null, 'simular' => false],
    RangoFechas::desdeArgumentos(['recalcular_resumenes.php'], 2026));
check('script con --desde, --hasta, --curso y --simular', ['desde' => '2026-03-01', 'hasta' => '2026-03-31', 'curso' => 7, 'simular' => true],
    RangoFechas::desdeArgumentos(['x', '--desde=2026-03-01', '--hasta=2026-03-31', '--curso=7', '--simular'], 2026));

$total = $pasados + count($fallados);
echo "\n" . str_repeat('─', 50) . "\n";
echo "Resultado: $pasados/$total tests pasados";
if ($fallados) {
    echo ", " . count($fallados) . " fallados:\n";
    foreach ($fallados as $n) echo "  - $n\n";
    exit(1);
}
echo ". Todo OK.\n";
exit(0);
