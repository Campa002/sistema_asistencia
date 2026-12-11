<?php
/**
 * Tests de las reglas de asistencia (sin base de datos).
 *
 * Uso:   php tests/run.php
 * En XAMPP (Windows):   C:\xampp\php\php.exe tests\run.php
 *
 * Prueba la lógica pura de models/CalculadoraFaltas.php, que es la que usa
 * Asistencia::calcularResumenDiario() para calcular las faltas, las
 * llegadas tarde, la edición de registros (sin cierre mensual) y los umbrales de alertas.
 * Sale con código 0 si todo pasa y 1 si algo falla.
 */

require_once __DIR__ . '/../models/CalculadoraFaltas.php';
require_once __DIR__ . '/../models/RangoFechas.php';
require_once __DIR__ . '/../models/DetalleDia.php';
require_once __DIR__ . '/../models/AsistenciaDelDia.php';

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

echo "\nTurno principal y otro turno (según el horario del día)\n";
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
check('principal + otro turno en un turno → doble turno', true, $r['doble']);
check('ausente solo en el otro turno = 0,5', 0.5, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde', 'vespertino'], [$m1('presente'), $m2('presente'), $t1('ausente'), $t2('ausente'), $v1('ausente')]);
check('principal + otro turno repartido en 2 turnos (3 turnos horarios) → doble turno', true, $r['doble']);
check('el otro turno en tarde + vespertino es un solo bloque', ['principal', 'otro_turno'], array_keys($r['bloques']));
check('el otro turno se guarda en su primer turno horario (tarde)', 'tarde', $r['bloques']['otro_turno']['turno']);
check('ausente en todo el otro turno repartido = 0,5 (no 1)', 0.5, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde', 'vespertino'], [$m1('ausente'), $m2('ausente'), $t1('ausente'), $t2('ausente'), $v1('ausente')]);
check('3 turnos horarios, ausente en todo = 1 (tope del día)', 1.0, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde', 'vespertino'], [$m1('presente'), $m2('presente'), $t1('presente'), $t2('presente'), $v1('ausente')]);
check('otro turno repartido: presente y después ausente = 0,5 de ese bloque', 0.5, $r['total']);

$r = faltaDia('mañana', ['tarde'], [$t1('ausente'), $t2('ausente')]);
check('día solo con otro turno → turno único', false, $r['doble']);
check('día solo con el otro turno, ausente en todo = 1', 1.0, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde'], [$m1('ausente'), $m2('ausente'), $t1('ausente'), $t2('ausente')]);
check('principal + otro turno, ausente en todo = 1', 1.0, $r['total']);

$r = faltaDia('mañana', ['mañana', 'tarde'], [$m1('ausente'), $m2('ausente')]);
check('doble turno sin tomas del otro turno: ausente en principal = 0,5', 0.5, $r['total']);
check('doble turno sin tomas del otro turno: el otro turno suma 0', 0.0, $r['porTurno']['otro_turno']['faltas']);

$r = faltaDia('mañana', [], [$m1('ausente')]);
check('sin horario cargado: los turnos salen de las tomas', false, $r['doble']);

echo "\nBloques sin toma\n";
$r = faltaDia('mañana', ['mañana', 'tarde'], [$m1('presente'), $m2('presente')]);
check('otro turno con clases pero sin tomas → sinToma', true, $r['porTurno']['otro_turno']['sinToma']);
check('el bloque sin toma no suma faltas', 0.0, $r['porTurno']['otro_turno']['faltas']);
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

echo "\nLlegadas tarde (siempre llegada tarde, con su hora)\n";
check('minutosTarde 07:35 → 07:50 = 15', 15, CalculadoraFaltas::minutosTarde('07:35', '07:50'));
check('minutosTarde nunca negativo', 0, CalculadoraFaltas::minutosTarde('07:35', '07:30'));
check('acepta HH:MM:SS', 16, CalculadoraFaltas::minutosTarde('07:35:00', '07:51:00'));
check('hora inválida → null', null, CalculadoraFaltas::aMinutos('25:99'));
check('estados con peso: presente, llegada tarde, retiro, ausente y justificado', ['presente', 'llegada_tarde', 'retirado_anticipado', 'ausente', 'justificado'], array_keys(CalculadoraFaltas::PESOS));
check('llegada tarde en turno único, llegue a la hora que llegue → 0,25', 0.25, f('llegada_tarde'));
check('llegada tarde en doble turno, llegue a la hora que llegue → 0,25 en ese turno', 0.25, dia(['primera_hora' => ['llegada_tarde']], $P));

echo "\nEdición sin cierre mensual y plazo de justificación\n";
// Hoy: 10 de diciembre de 2026. Ningún mes queda bloqueado.
$hoyT = '2026-12-10';
check('preceptor: hoy → editable', true, CalculadoraFaltas::puedeEditarRegistro('preceptor', '2026-12-10', $hoyT));
check('preceptor: mes anterior → editable', true, CalculadoraFaltas::puedeEditarRegistro('preceptor', '2026-11-03', $hoyT));
check('preceptor: marzo (meses atrás) → editable', true, CalculadoraFaltas::puedeEditarRegistro('preceptor', '2026-03-02', $hoyT));
check('preceptor: año anterior → editable', true, CalculadoraFaltas::puedeEditarRegistro('preceptor', '2025-11-20', $hoyT));
check('preceptor: mañana → no editable', false, CalculadoraFaltas::puedeEditarRegistro('preceptor', '2026-12-11', $hoyT));
check('admin: cualquier fecha → editable', true, CalculadoraFaltas::puedeEditarRegistro('admin', '2026-05-04', $hoyT));
check('directivo: nunca edita', false, CalculadoraFaltas::puedeEditarRegistro('directivo', '2026-12-10', $hoyT));
check('plazo: ausencia del mes actual → dentro', true, CalculadoraFaltas::dentroDelPlazoDeJustificacion(2026, 12, 2026, 12));
check('plazo: ausencia del mes anterior → dentro', true, CalculadoraFaltas::dentroDelPlazoDeJustificacion(2026, 11, 2026, 12));
check('plazo: dos meses atrás → fuera de término', false, CalculadoraFaltas::dentroDelPlazoDeJustificacion(2026, 10, 2026, 12));
check('plazo: diciembre visto desde enero → dentro', true, CalculadoraFaltas::dentroDelPlazoDeJustificacion(2026, 12, 2027, 1));
check('plazo: mes futuro → fuera', false, CalculadoraFaltas::dentroDelPlazoDeJustificacion(2027, 1, 2026, 12));
check('nombre del mes', 'octubre', CalculadoraFaltas::nombreMes(10));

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
check('doble turno: principal y otro turno con la falta de cada uno', [['principal', '0,5'], ['otro_turno', '0,5']],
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
check('otro turno sin toma: se marca y lista lo que había', [true, 'Taller', 'Turno tarde: sin toma de asistencia'],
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

echo "\nGenerador de datos demo: azar reproducible\n";
require_once __DIR__ . '/../scripts/demo/Aleatorio.php';
require_once __DIR__ . '/../scripts/demo/CalendarioEscolar.php';
require_once __DIR__ . '/../scripts/demo/NombresDemo.php';
$r1 = new Aleatorio('semilla-test');
$r2 = new Aleatorio('semilla-test');
$r3 = new Aleatorio('otra-semilla');
$serie = fn(Aleatorio $r) => array_map(fn($i) => $r->entero("x|$i", 1, 1000), range(1, 50));
check('misma semilla, mismos valores', $serie($r1), $serie($r2));
check('otra semilla, otros valores', false, $serie($r1) === $serie($r3));
check('el valor no depende del orden en que se pide', $r1->real('b'), (function () { $r = new Aleatorio('semilla-test'); $r->real('a'); return $r->real('b'); })());
$enRango = true;
foreach (range(1, 500) as $i) { $v = $r1->entero("rango|$i", -1, 1); if ($v < -1 || $v > 1) $enRango = false; }
check('entero() respeta el rango', true, $enRango);
$items = array_fill_keys(range(1, 30), 1.0);
$m = $r1->muestraPonderada('muestra', $items, 7);
check('muestraPonderada elige la cantidad pedida, sin repetir', 7, count(array_unique($m)));
check('muestraPonderada es reproducible', $m, $r2->muestraPonderada('muestra', $items, 7));
check('ponderado() con un solo peso positivo', 'b', $r1->ponderado('p', ['a' => 0, 'b' => 5]));

echo "\nGenerador de datos demo: calendario escolar\n";
$cal = new CalendarioEscolar([
    'inicio_clases' => '2026-03-02', 'fin_clases' => '2026-12-22', 'receso_invierno' => ['2026-07-20', '2026-07-31'],
    'feriados' => ['2026-03-24' => ['Memoria', true], '2026-06-15' => ['Güemes', false]],
    'jornadas_institucionales' => ['2026-05-15' => ['Jornada', false]],
]);
check('lunes 2/3: hay clases', true, $cal->hayClases('2026-03-02'));
check('sábado: sin clases', 'Fin de semana', $cal->motivoSinClases('2026-03-07'));
check('feriado: sin clases', 'Memoria', $cal->motivoSinClases('2026-03-24'));
check('receso de invierno: sin clases', 'Receso de invierno', $cal->motivoSinClases('2026-07-22'));
check('jornada institucional: sin clases', false, $cal->hayClases('2026-05-15'));
check('antes del inicio: sin clases', false, $cal->hayClases('2026-02-27'));
check('después del fin: sin clases', false, $cal->hayClases('2026-12-23'));
check('días de clase de la primera semana de marzo', ['2026-03-02', '2026-03-03', '2026-03-04', '2026-03-05', '2026-03-06'], $cal->diasDeClase('2026-03-01', '2026-03-08'));
check('semana del 24/3: 4 días de clase', 4, count($cal->diasDeClase('2026-03-23', '2026-03-27')));
check('fechas a confirmar', ['2026-05-15' => 'Jornada', '2026-06-15' => 'Güemes'], $cal->aConfirmar());

echo "\nGenerador de datos demo: nombres y emails\n";
check('email sin tildes ni ñ', 'ines.nunez@familias.eest1.edu.ar', NombresDemo::email('Inés', 'Núñez', 'familias.eest1.edu.ar'));
check('email con número si se repite', 'mateo.alvarez2@alumnos.eest1.edu.ar', NombresDemo::email('Mateo', 'Álvarez', 'alumnos.eest1.edu.ar', 2));
check('email de nombre compuesto: primer nombre', 'ana.ruiz@alumnos.eest1.edu.ar', NombresDemo::email('Ana Paula', 'Ruiz', 'alumnos.eest1.edu.ar'));
$todos = array_merge(NombresDemo::ALUMNAS, NombresDemo::ALUMNOS, NombresDemo::MADRES, NombresDemo::PADRES, NombresDemo::APELLIDOS);
check('ningún nombre deja caracteres raros en el email', 0, count(array_filter($todos, fn($n) => NombresDemo::paraEmail($n) === '' || !preg_match('/^[a-z]+$/', NombresDemo::paraEmail(str_replace(' ', '', $n))))));
$personal = ['Basarte', 'Triguero', 'Ramirez', 'Muñoz', 'Diaz', 'Rubio', 'Petina', 'Aguilera', 'Ledesma', 'Giorgini', 'Diegues',
             'Conti', 'Olivera', 'Barci', 'Porreca', 'Delgado', 'Morales', 'Pereyra', 'Gómez', 'Rivas', 'Fernández', 'Suárez',
             'Gutiérrez', 'Acosta', 'Sánchez', 'Romero', 'Castillo', 'Ferrari', 'Villalba', 'Medina', 'Ortiz', 'Caballero'];
check('los apellidos del personal y de las cuentas demo no se usan', [], array_values(array_intersect($personal, NombresDemo::APELLIDOS)));
check('combinación de persona conocida detectada', true, NombresDemo::esConocido('Lautaro', 'Martínez'));
check('combinación común no detectada', false, NombresDemo::esConocido('Tomás', 'Quiroga'));

echo "\nGenerador de datos demo: opciones de la consola\n";
require_once __DIR__ . '/../scripts/demo/GeneradorDemo.php';
[$op] = GeneradorDemo::leerOpciones(['x'], '2026-12-04', 's', 11);
check('sin opciones: hasta ayer', ['hasta' => '2026-12-03', 'alumnos_por_curso' => 11, 'continuar' => false, 'semilla' => 's'], $op);
[$op] = GeneradorDemo::leerOpciones(['x', '--hasta=2026-06-30', '--alumnos-por-curso=15', '--continuar'], '2026-12-04', 's', 11);
check('--hasta, --alumnos-por-curso y --continuar', ['hasta' => '2026-06-30', 'alumnos_por_curso' => 15, 'continuar' => true, 'semilla' => 's'], $op);
check('--hasta en el futuro rechazado', null, GeneradorDemo::leerOpciones(['x', '--hasta=2026-12-10'], '2026-12-04', 's', 11)[0]);
check('--hasta inexistente rechazado', null, GeneradorDemo::leerOpciones(['x', '--hasta=2026-02-30'], '2026-12-04', 's', 11)[0]);
check('opción desconocida rechazada', null, GeneradorDemo::leerOpciones(['x', '--borrar-todo'], '2026-12-04', 's', 11)[0]);

echo "\nReportes: período anterior y variaciones\n";
require_once __DIR__ . '/../models/Estadisticas.php';
check('ciclo lectivo: sin período anterior', null, Estadisticas::periodoAnterior('ciclo', '2026-01-01', '2026-12-31'));
check('mes completo: el mes previo completo', ['desde' => '2026-10-01', 'hasta' => '2026-10-31'], Estadisticas::periodoAnterior('mes_anterior', '2026-11-01', '2026-11-30'));
check('marzo contra febrero (28 días)', ['desde' => '2026-02-01', 'hasta' => '2026-02-28'], Estadisticas::periodoAnterior('mes', '2026-03-01', '2026-03-31'));
check('semana cerrada: la semana previa', ['desde' => '2026-11-16', 'hasta' => '2026-11-22'], Estadisticas::periodoAnterior('semana', '2026-11-23', '2026-11-29'));
check('rango libre: los mismos días justo antes', ['desde' => '2026-10-30', 'hasta' => '2026-11-09'], Estadisticas::periodoAnterior('personalizado', '2026-11-10', '2026-11-20'));
$hoyT = new DateTimeImmutable(date('Y-m-d'));
$iniMes = $hoyT->modify('first day of this month');
$antMes = $iniMes->modify('first day of previous month');
$finAnt = $antMes->setDate((int) $antMes->format('Y'), (int) $antMes->format('n'), min((int) $hoyT->format('j'), (int) $antMes->format('t')));
check('mes en curso: el mismo tramo del mes previo',
    ['desde' => $antMes->format('Y-m-d'), 'hasta' => $finAnt->format('Y-m-d')],
    Estadisticas::periodoAnterior('mes', $iniMes->format('Y-m-d'), $iniMes->modify('last day of this month')->format('Y-m-d')));
check('mes en curso que termina hoy: el mismo tramo del mes previo',
    ['desde' => $antMes->format('Y-m-d'), 'hasta' => $finAnt->format('Y-m-d')],
    Estadisticas::periodoAnterior('mes', $iniMes->format('Y-m-d'), $hoyT->format('Y-m-d')));
$ind = fn($dias, $pct, $faltas, $u) => ['dias_con_clase' => $dias, 'porcentaje' => $pct, 'faltas' => $faltas, 'tardes' => 0, 'retiros' => 0,
    'porcentaje_justificadas' => null, 'umbrales' => ['aviso' => ['umbral' => 10.0, 'alumnos' => $u]]];
$var = Estadisticas::variaciones($ind(20, 95.5, 10.5, 3), $ind(18, 96.0, 8.0, 1));
check('variación en puntos del %', -0.5, $var['porcentaje']['diferencia']);
check('variación de faltas', 2.5, $var['faltas']['diferencia']);
check('variación de alumnos por umbral', 2, $var['umbral_aviso']['diferencia']);
check('sin valor (null) no hay variación', false, isset($var['porcentaje_justificadas']));
check('sin período anterior no hay variaciones', [], Estadisticas::variaciones($ind(20, 95.5, 10.5, 3), null));
check('número con coma decimal', '2,5', Estadisticas::num(2.5));
check('número entero sin decimales', '28', Estadisticas::num(28.0));
check('número grande sin punto de miles', '47292', Estadisticas::num(47292.0));

echo "\nNotificaciones: comunicados, subtipos y vigencia\n";
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'localhost';
$_SERVER['SCRIPT_NAME'] = $_SERVER['SCRIPT_NAME'] ?? '/index.php';
require_once __DIR__ . '/../includes/helpers.php';

// ── Reportes: ninguna fecha del período pasa de hoy ──
require_once __DIR__ . '/../controllers/AdminReportesController.php';
$hoyR = (new DateTimeImmutable('today', new DateTimeZone('America/Argentina/Buenos_Aires')))->format('Y-m-d');
foreach (['hoy', 'semana', 'mes', 'mes_anterior', 'ciclo'] as $per) {
    [$dR, $hR] = AdminReportesController::fechasDelPeriodo($per, '', '');
    check("período $per: termina hoy o antes", true, $hR <= $hoyR && $dR <= $hR);
}
check('esta semana, este mes y el ciclo terminan hoy', [$hoyR, $hoyR, $hoyR],
    [AdminReportesController::fechasDelPeriodo('semana', '', '')[1], AdminReportesController::fechasDelPeriodo('mes', '', '')[1], AdminReportesController::fechasDelPeriodo('ciclo', '', '')[1]]);
check('rango con un hasta futuro se corta en hoy', ['2026-01-10', $hoyR], AdminReportesController::fechasDelPeriodo('personalizado', '2026-01-10', '2099-03-01'));
check('rango todo en el futuro queda en hoy', [$hoyR, $hoyR], AdminReportesController::fechasDelPeriodo('personalizado', '2099-01-01', '2099-02-01'));
require_once __DIR__ . '/../models/Notificacion.php';
$hoyN = date('Y-m-d');
$manana = date('Y-m-d', strtotime('+1 day'));
$ayer = date('Y-m-d', strtotime('-1 day'));
$fmtN = fn(string $d) => date('d/m/Y', strtotime($d));
check('vigencia sin fechas: desde la publicación, sin vencimiento', 'Vigente desde el ' . $fmtN($hoyN) . ', sin vencimiento', Notificacion::textoVigencia(null, null, $hoyN));
check('vigencia con inicio y fin', 'Vigente desde el ' . $fmtN($manana) . ' hasta el ' . $fmtN($manana), Notificacion::textoVigencia($manana, $manana, $hoyN));
check('comunicado vencido', 'Venció el ' . $fmtN($ayer), Notificacion::textoVigencia(null, $ayer, $ayer));
check('reciben comunicados: alumno, tutor y preceptor', [true, true, true, false, false],
    array_map([Notificacion::class, 'incluyeComunicados'], ['alumno', 'padre_tutor', 'preceptor', 'directivo', 'admin']));
$filaN = fn(string $tipo, ?string $clave) => ['id' => 1, 'titulo' => 't', 'contenido' => "a\nb", 'tipo' => $tipo, 'prioridad' => 'normal',
    'clave_dedup' => $clave, 'created_at' => '2026-11-30 10:00:00', 'leida' => 0, 'vencido' => 0, 'fecha_inicio' => null, 'fecha_expiracion' => null];
$pp = Notificacion::paraPanel($filaN('comunicado', null));
check('comunicado: categoría, subtipo y autor "Dirección"', ['comunicados', 'comunicado', 'Dirección'], [$pp['categoria'], $pp['subtipo'], $pp['autor']]);
check('el texto se pasa completo (con saltos de línea)', "a\nb", $pp['contenido']);
$casosN = ['faltas:4:2026:10' => ['faltas', 'asistencia'], 'tarde:99' => ['tarde', 'asistencia'], 'retiro:7' => ['retiro', 'asistencia'],
    'justif:12' => ['justificacion', 'asistencia'], 'justif_pend:12' => ['justificacion', 'asistencia'], 'vinc:3' => ['vinculacion', 'cuenta'],
    'msg:8' => ['mensaje', 'cuenta'], 'reemplazo:5' => ['reemplazo', 'cuenta'], 'reemplazo:5:9' => ['reemplazo', 'cuenta'], 'pwd:3' => ['password', 'cuenta']];
foreach ($casosN as $clave => [$subtipo, $categoria]) {
    $p = Notificacion::paraPanel($filaN('aviso', $clave));
    check("clave $clave → $subtipo / $categoria", [$subtipo, $categoria], [$p['subtipo'], $p['categoria']]);
}
check('comunicado vencido: queda leído y marcado como vencido', [true, true],
    [Notificacion::paraPanel(['vencido' => 1] + $filaN('comunicado', null))['leida'], Notificacion::paraPanel(['vencido' => 1] + $filaN('comunicado', null))['vencido']]);
check('alerta sin clave → asistencia', 'asistencia', Notificacion::paraPanel($filaN('alerta', null))['categoria']);
check('aviso sin clave → cuenta', ['aviso', 'cuenta'], [Notificacion::paraPanel($filaN('aviso', null))['subtipo'], Notificacion::paraPanel($filaN('aviso', null))['categoria']]);

echo "\nEstado del día y Asistencia de hoy (DetalleDia::estadoDelDia, AsistenciaDelDia::contar)\n";
check('sin clases con toma → null', null, DetalleDia::estadoDelDia([]));
check('presente en todas → presente', 'presente', DetalleDia::estadoDelDia(['presente', 'presente']));
check('un ausente pesa más que una llegada tarde', 'ausente', DetalleDia::estadoDelDia(['llegada_tarde', 'ausente']));
check('retiro anticipado pesa más que llegada tarde', 'retirado_anticipado', DetalleDia::estadoDelDia(['llegada_tarde', 'retirado_anticipado']));
check('llegada tarde y después presente → llegada tarde', 'llegada_tarde', DetalleDia::estadoDelDia(['llegada_tarde', 'presente']));
check('ausencias justificadas → justificado', 'justificado', DetalleDia::estadoDelDia(['justificado', 'justificado']));
check('justificado y ausente → ausente', 'ausente', DetalleDia::estadoDelDia(['justificado', 'ausente']));
check('mismo color de calendario que antes (tarde)', 'tarde', DetalleDia::COLOR_CALENDARIO[DetalleDia::estadoDelDia(['retirado_anticipado'])]);
$cnt = AsistenciaDelDia::contar(['presente', 'presente', 'ausente', 'justificado', 'llegada_tarde', 'llegada_tarde', 'retirado_anticipado']);
check('Asistencia de hoy: cada alumno cuenta una vez', 7, $cnt['alumnos']);
check('Asistencia de hoy: presentes (con tarde y retiro) / ausentes / tarde / retiros', [5, 2, 2, 1],
    [$cnt['presentes'], $cnt['ausentes'], $cnt['tarde'], $cnt['retiros']]);
check('Asistencia de hoy: ausentes sin justificar y justificados', [1, 1], [$cnt['ausentesSinJustificar'], $cnt['justificados']]);
check('Asistencia de hoy: presentes + ausentes = alumnos', $cnt['alumnos'], $cnt['presentes'] + $cnt['ausentes']);
check('Asistencia de hoy: sin tomas → 0 alumnos', 0, AsistenciaDelDia::contar([])['alumnos']);
$u = ['aviso' => 10.0, 'segundo_aviso' => 20.0, 'maximo' => 28.0];
check('Faltas del ciclo: 9,75 → sin color', '', AsistenciaDelDia::nivelFaltas(9.75, $u));
check('Faltas del ciclo: 10 → amarillo (aviso)', 'aviso', AsistenciaDelDia::nivelFaltas(10.0, $u));
check('Faltas del ciclo: 27,5 → amarillo (aviso)', 'aviso', AsistenciaDelDia::nivelFaltas(27.5, $u));
check('Faltas del ciclo: 28 → rojo (máximo)', 'maximo', AsistenciaDelDia::nivelFaltas(28.0, $u));
check('Faltas del ciclo: sin umbrales → sin color', '', AsistenciaDelDia::nivelFaltas(40.0, []));

echo "\nPresentes = días con clase − faltas:\n";
check('173 días y 7 faltas = 166 presentes', 166, CalculadoraFaltas::presentes(173, 7.0));
check('172 días y 7,25 faltas = 165 presentes (sin decimales)', 165, CalculadoraFaltas::presentes(172, 7.25));
check('las fracciones restan al completar una falta: 7,75 → 165, 8 → 164', [165, 164], [CalculadoraFaltas::presentes(172, 7.75), CalculadoraFaltas::presentes(172, 8.0)]);
check('presentes enteros', true, is_int(CalculadoraFaltas::presentes(172, 7.25)));
check('sin faltas = todos los días', 20, CalculadoraFaltas::presentes(20, 0.0));
check('las faltas nunca dejan presentes negativos', 0, CalculadoraFaltas::presentes(3, 5.0));
check('sin días → 0 presentes', 0, CalculadoraFaltas::presentes(0, 0.0));

echo "\nFecha de la toma del Preceptor:\n";
check('hoy se puede tomar', true, CalculadoraFaltas::fechaTomable('2026-12-11', '2026-12-11', 2026));
check('un día anterior se puede tomar', true, CalculadoraFaltas::fechaTomable('2026-03-02', '2026-12-11', 2026));
check('un día futuro no', false, CalculadoraFaltas::fechaTomable('2026-12-12', '2026-12-11', 2026));
check('otro ciclo lectivo no', false, CalculadoraFaltas::fechaTomable('2025-12-01', '2026-12-11', 2026));
check('fecha inválida no', false, CalculadoraFaltas::fechaTomable('2026-02-30', '2026-12-11', 2026));

echo "\nRetiro anticipado desde el botón RA (RetiroAnticipado)\n";
require_once __DIR__ . '/../models/RetiroAnticipado.php';
$menor = ['hora_retiro' => '11:20', 'motivo' => 'Turno médico', 'es_mayor_edad' => '0', 'adulto_nombre' => 'Ana', 'adulto_apellido' => 'Pérez', 'adulto_dni' => '30.111.222'];
[$dRet, $eRet] = RetiroAnticipado::validar($menor);
check('menor con adulto autorizado → válido (DNI sin puntos)', [null, '30111222', '11:20:00'], [$eRet, $dRet['adulto_dni'] ?? null, $dRet['hora_retiro'] ?? null]);
check('menor sin DNI del adulto → error', true, RetiroAnticipado::validar(['adulto_dni' => ''] + $menor)[1] !== null);
check('sin motivo → error', true, RetiroAnticipado::validar(['motivo' => ''] + $menor)[1] !== null);
[$dMay] = RetiroAnticipado::validar(['es_mayor_edad' => '1'] + $menor);
check('mayor de edad → sin datos del adulto', [1, null, null], [$dMay['es_mayor_edad'], $dMay['adulto_nombre'], $dMay['adulto_dni']]);
check('mismos datos → no cambió', false, RetiroAnticipado::cambio($dRet, $dRet));
check('otro motivo → cambió', true, RetiroAnticipado::cambio($dRet, ['motivo' => 'Otro'] + $dRet));
check('datos para el modal', ['11:20', '0', '30111222', '11:20 — Turno médico (retiró: Ana Pérez, DNI 30111222)'],
    array_values(array_intersect_key(RetiroAnticipado::paraModal($dRet), array_flip(['hora', 'mayor', 'dni', 'resumen']))));

echo "\nArchivo adjunto de una justificación (ArchivoJustificacion)\n";
require_once __DIR__ . '/../models/ArchivoJustificacion.php';
$tmpDir = sys_get_temp_dir() . '/eest_tests_' . bin2hex(random_bytes(4));
mkdir($tmpDir);
$tmpPdf = $tmpDir . '/a.pdf';
file_put_contents($tmpPdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
$tmpPng = $tmpDir . '/a.png';
file_put_contents($tmpPng, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
$tmpJpg = $tmpDir . '/a.jpg';
file_put_contents($tmpJpg, "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9");
$tmpTxt = $tmpDir . '/falso.pdf';
file_put_contents($tmpTxt, "<?php echo 'hola';");
$max = ArchivoJustificacion::MAX_BYTES;
check('PDF válido', ['application/pdf', null], ArchivoJustificacion::validar($tmpPdf, filesize($tmpPdf), UPLOAD_ERR_OK, $max));
check('PNG válido', ['image/png', null], ArchivoJustificacion::validar($tmpPng, filesize($tmpPng), UPLOAD_ERR_OK, $max));
check('JPG válido', ['image/jpeg', null], ArchivoJustificacion::validar($tmpJpg, filesize($tmpJpg), UPLOAD_ERR_OK, $max));
check('texto con extensión .pdf → rechazado por contenido', 'Solo se aceptan archivos PDF, JPG o PNG.', ArchivoJustificacion::validar($tmpTxt, filesize($tmpTxt), UPLOAD_ERR_OK, $max)[1]);
check('sin archivo → error', true, ArchivoJustificacion::validar('', 0, UPLOAD_ERR_NO_FILE, $max)[1] !== null);
check('más grande que el máximo → error con el tamaño', 'El archivo supera el tamaño máximo de 5 MB.', ArchivoJustificacion::validar($tmpPdf, $max + 1, UPLOAD_ERR_OK, $max)[1]);
check('límite de PHP superado → mismo error', 'El archivo supera el tamaño máximo de 2 MB.', ArchivoJustificacion::validar('', 0, UPLOAD_ERR_INI_SIZE, 2 * 1024 * 1024)[1]);
check('bytes de php.ini', [2097152, 524288, PHP_INT_MAX], [ArchivoJustificacion::bytesIni('2M'), ArchivoJustificacion::bytesIni('512K'), ArchivoJustificacion::bytesIni('-1')]);
check('nombre visible sin rutas y con la extensión real', 'certificado medico.pdf', ArchivoJustificacion::nombreVisible('C:\\fotos\\certificado medico.exe', 'pdf'));
check('ruta guardada inválida → null', [null, null], [ArchivoJustificacion::rutaAbsoluta('../config/database.local.php'), ArchivoJustificacion::rutaAbsoluta('justificaciones/../../x.pdf')]);
array_map('unlink', glob($tmpDir . '/*'));
rmdir($tmpDir);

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
