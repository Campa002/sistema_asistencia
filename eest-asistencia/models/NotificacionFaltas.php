<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/ConfiguracionSistema.php';
require_once __DIR__ . '/EmailService.php';
require_once __DIR__ . '/CalculadoraFaltas.php';
require_once __DIR__ . '/Matricula.php';

/**
 * Servicio de alertas de asistencia (reglas_del_sistema.md §16, hallazgo H11).
 *
 * Matriz (decisión 3.3):
 *  - Cada llegada tarde (o ausente con presente) → tutor(es) vinculado(s).
 *  - 10 faltas (alerta_faltas_aviso) → tutor(es), alumno y preceptores del curso.
 *  - 20 faltas (alerta_faltas_acta)  → los anteriores + Directivo ("acta formal").
 *  - 28 faltas (maximo_faltas)       → los anteriores + Admin.
 *
 * Cada alerta se guarda en `notificaciones` dirigida a cada destinatario
 * (usuario_destino_id) con una clave de deduplicación (clave_dedup), así un
 * umbral se avisa una sola vez por alumno y ciclo lectivo, y una llegada
 * tarde una sola vez por detalle. Los emails son "best effort": si fallan,
 * la alerta interna ya quedó guardada.
 *
 * Se mantiene el nombre de clase y el método verificarYNotificar() porque
 * los llaman la toma de asistencia, la edición del preceptor y la del Admin.
 */
class NotificacionFaltas {

    /**
     * Clave de configuracion_sistema con la fecha y hora desde la que se
     * avisan llegadas tarde. La fija updates.sql al aplicarse (ahora menos
     * 7 días) para que la primera vez no se avise el historial viejo; desde
     * entonces se avisa cada llegada tarde nueva aunque se cargue días
     * después de la clase.
     */
    public const CLAVE_ALERTAS_TARDE_DESDE = 'alertas_tarde_desde';
    private const DIAS_PRIMERA_VEZ = 7;

    public static function verificarYNotificar(int $alumnoId, ?int $creadoPor = null): void {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, nombre, apellido, email, estado FROM usuarios WHERE id = ? AND rol = 'alumno' LIMIT 1");
        $stmt->execute([$alumnoId]);
        $alumno = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$alumno) {
            return;
        }

        $creadoPorFinal = $creadoPor ?: self::obtenerAdminPorDefecto($db);
        if (!$creadoPorFinal) {
            return; // notificaciones.creado_por es NOT NULL
        }

        self::avisarLlegadasTarde($db, $alumno, $creadoPorFinal);
        self::avisarUmbrales($db, $alumno, $creadoPorFinal);
    }

    /** Faltas del alumno en el ciclo lectivo (año calendario del ciclo). */
    public static function faltasDelCiclo(int $alumnoId, ?int $ciclo = null): float {
        require_once __DIR__ . '/Reporte.php';
        return Reporte::getFaltasTotalAlumno($alumnoId, $ciclo);
    }

    /**
     * faltasDelCiclo() de varios alumnos en una sola consulta:
     * [alumno_id => faltas] (misma suma de resumen_asistencia_diaria).
     */
    public static function faltasDelCicloDeAlumnos(array $alumnoIds, ?int $ciclo = null): array {
        require_once __DIR__ . '/Reporte.php';
        return Reporte::faltasTotalesAlumnos($alumnoIds, $ciclo);
    }

    /** [umbral => etiqueta] según configuración. */
    public static function umbrales(): array {
        $u = [];
        $aviso = (float) ConfiguracionSistema::getValor('alerta_faltas_aviso', 10);
        $acta = (float) ConfiguracionSistema::getValor('alerta_faltas_acta', 20);
        $maximo = (float) ConfiguracionSistema::getValor('maximo_faltas', 28);
        if ($aviso > 0) $u['aviso'] = $aviso;
        if ($acta > 0) $u['acta'] = $acta;
        if ($maximo > 0) $u['maximo'] = $maximo;
        return $u;
    }

    /**
     * Advertencia del máximo de faltas (§16) para el panel del Alumno y el
     * del Padre/Tutor: el máximo es maximo_faltas y se destaca desde el
     * umbral del acta (alerta_faltas_acta). Null si el máximo está en 0.
     */
    public static function advertencia(float $faltas): ?array {
        $u = self::umbrales();
        return CalculadoraFaltas::advertenciaFaltas($faltas, $u['maximo'] ?? 0.0, $u['acta'] ?? 0.0);
    }

    private static function avisarUmbrales(PDO $db, array $alumno, int $creadoPor): void {
        $umbrales = self::umbrales();
        if (!$umbrales) return;

        $ciclo = Matricula::cicloLectivoActual();
        $alumnoId = (int) $alumno['id'];
        $faltas = self::faltasDelCiclo($alumnoId, $ciclo);

        // Umbrales ya avisados en este ciclo (por cualquier destinatario).
        $stmt = $db->prepare("SELECT DISTINCT clave_dedup FROM notificaciones WHERE alumno_id = ? AND clave_dedup LIKE ?");
        $stmt->execute([$alumnoId, "faltas:$alumnoId:$ciclo:%"]);
        $yaAvisados = [];
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $clave) {
            $yaAvisados[] = (float) substr($clave, strrpos($clave, ':') + 1);
        }

        $pendientes = CalculadoraFaltas::umbralesPendientes($faltas, array_values($umbrales), $yaAvisados);
        foreach ($pendientes as $umbral) {
            $nivel = array_search($umbral, $umbrales, false) ?: 'aviso';
            $destinatarios = self::destinatariosUmbral($db, $alumnoId, $nivel, $ciclo);
            $nombre = trim($alumno['apellido'] . ', ' . $alumno['nombre'], ', ');
            [$titulo, $texto, $prioridad] = match ($nivel) {
                'acta' => ["Alerta de inasistencias para acta formal: $nombre",
                           "$nombre alcanzó " . self::num($umbral) . " faltas en el ciclo $ciclo (total: " . self::num($faltas) . "). Corresponde labrar el acta formal de inasistencias.",
                           'alta'],
                'maximo' => ["Máximo de faltas alcanzado: $nombre",
                             "$nombre alcanzó el máximo permitido de " . self::num($umbral) . " faltas en el ciclo $ciclo (total: " . self::num($faltas) . "). Para seguir cursando como alumno regular hay que pedir una extensión a los directivos.",
                             'urgente'],
                default => ["Aviso de inasistencias: $nombre",
                            "$nombre lleva " . self::num($faltas) . " faltas en el ciclo $ciclo (se alcanzó el aviso de " . self::num($umbral) . ").",
                            'normal'],
            };
            $clave = "faltas:$alumnoId:$ciclo:" . self::num($umbral);
            foreach ($destinatarios as $dest) {
                if (self::insertar($db, $creadoPor, (int) $dest['id'], $dest['rol'], $alumnoId, $clave, $titulo, $texto, $prioridad)) {
                    self::email($dest, $titulo, $texto);
                }
            }
        }
    }

    /**
     * Destinatarios de un umbral. aviso: tutores + alumno + preceptores del
     * curso; acta: + directivos; maximo: + admins. Solo usuarios activos.
     */
    private static function destinatariosUmbral(PDO $db, int $alumnoId, string $nivel, int $ciclo): array {
        $lista = [];
        $agregar = function (array $filas) use (&$lista) {
            foreach ($filas as $f) $lista[(int) $f['id']] = $f;
        };

        $stmt = $db->prepare("SELECT u.id, u.rol, u.nombre, u.apellido, u.email FROM vinculaciones v
                              JOIN usuarios u ON u.id = v.padre_tutor_id
                              WHERE v.alumno_id = ? AND v.estado = 'aprobado' AND u.estado = 'activo'");
        $stmt->execute([$alumnoId]);
        $agregar($stmt->fetchAll(PDO::FETCH_ASSOC));

        $stmt = $db->prepare("SELECT id, rol, nombre, apellido, email FROM usuarios WHERE id = ? AND estado = 'activo'");
        $stmt->execute([$alumnoId]);
        $agregar($stmt->fetchAll(PDO::FETCH_ASSOC));

        $stmt = $db->prepare("SELECT DISTINCT u.id, u.rol, u.nombre, u.apellido, u.email
                              FROM alumno_cursos ac
                              JOIN preceptor_cursos pc ON pc.curso_id = ac.curso_id AND pc.activo = 1
                              JOIN usuarios u ON u.id = pc.preceptor_id AND u.estado = 'activo'
                              WHERE ac.alumno_id = ? AND ac.ciclo_lectivo = ?");
        $stmt->execute([$alumnoId, $ciclo]);
        $agregar($stmt->fetchAll(PDO::FETCH_ASSOC));

        if ($nivel === 'acta' || $nivel === 'maximo') {
            $agregar($db->query("SELECT id, rol, nombre, apellido, email FROM usuarios WHERE rol = 'directivo' AND estado = 'activo'")->fetchAll(PDO::FETCH_ASSOC));
        }
        if ($nivel === 'maximo') {
            $agregar($db->query("SELECT id, rol, nombre, apellido, email FROM usuarios WHERE rol = 'admin' AND estado = 'activo'")->fetchAll(PDO::FETCH_ASSOC));
        }
        return array_values($lista);
    }

    /**
     * Desde cuándo se avisan llegadas tarde (Y-m-d H:i:s). Si la clave no
     * existe (base sin updates.sql), la crea con ahora menos 7 días, el
     * mismo criterio que usa updates.sql.
     */
    public static function alertasTardeDesde(PDO $db): string {
        $stmt = $db->prepare("SELECT valor FROM configuracion_sistema WHERE clave = ? LIMIT 1");
        $stmt->execute([self::CLAVE_ALERTAS_TARDE_DESDE]);
        $valor = trim((string) $stmt->fetchColumn());
        if (preg_match('/^\d{4}-\d{2}-\d{2}( \d{2}:\d{2}(:\d{2})?)?$/', $valor)) {
            return strlen($valor) === 10 ? "$valor 00:00:00" : $valor;
        }
        $desde = date('Y-m-d H:i:s', strtotime('-' . self::DIAS_PRIMERA_VEZ . ' days'));
        $db->prepare("INSERT INTO configuracion_sistema (clave, valor, descripcion, tipo) VALUES (?, ?, ?, 'texto')
                      ON DUPLICATE KEY UPDATE valor = VALUES(valor)")
           ->execute([self::CLAVE_ALERTAS_TARDE_DESDE, $desde, 'Desde cuándo se avisan llegadas tarde (uso interno)']);
        ConfiguracionSistema::limpiarCache();
        return $desde;
    }

    /**
     * Aviso al tutor por cada llegada tarde (o ausente con presente), una
     * vez por detalle. Se avisan las cargadas o modificadas desde
     * alertas_tarde_desde, sin importar la fecha de la clase, y las de
     * clases desde esa fecha.
     */
    private static function avisarLlegadasTarde(PDO $db, array $alumno, int $creadoPor): void {
        $alumnoId = (int) $alumno['id'];
        $stmt = $db->prepare("SELECT da.id, da.estado, da.hora_llegada, da.minutos_tarde, reg.fecha, m.nombre AS materia
                              FROM detalles_asistencia da
                              JOIN registros_asistencia reg ON reg.id = da.registro_id
                              JOIN materias m ON m.id = reg.materia_id
                              WHERE da.alumno_id = ? AND da.estado IN ('llegada_tarde', 'ausente_con_presente')
                                AND reg.estado != 'anulada'
                                AND (da.updated_at >= ? OR reg.fecha >= ?)");
        $desde = self::alertasTardeDesde($db);
        $stmt->execute([$alumnoId, $desde, substr($desde, 0, 10)]);
        $tardes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!$tardes) return;

        $stmtT = $db->prepare("SELECT u.id, u.rol, u.nombre, u.apellido, u.email FROM vinculaciones v
                               JOIN usuarios u ON u.id = v.padre_tutor_id
                               WHERE v.alumno_id = ? AND v.estado = 'aprobado' AND u.estado = 'activo'");
        $stmtT->execute([$alumnoId]);
        $tutores = $stmtT->fetchAll(PDO::FETCH_ASSOC);
        if (!$tutores) return;

        $nombre = trim($alumno['nombre'] . ' ' . $alumno['apellido']);
        foreach ($tardes as $t) {
            $fecha = date('d/m/Y', strtotime($t['fecha']));
            $hora = $t['hora_llegada'] ? ' a las ' . substr($t['hora_llegada'], 0, 5) : '';
            $min = $t['minutos_tarde'] !== null ? ' (' . (int) $t['minutos_tarde'] . ' min tarde)' : '';
            if ($t['estado'] === 'ausente_con_presente') {
                $titulo = "Llegada tarde (más de 15 min): $nombre";
                $texto = "$nombre llegó$hora$min a {$t['materia']} el $fecha. Superó el margen de 15 minutos: queda como ausente con presente.";
            } else {
                $titulo = "Llegada tarde: $nombre";
                $texto = "$nombre llegó tarde$hora$min a {$t['materia']} el $fecha.";
            }
            foreach ($tutores as $tutor) {
                self::insertar($db, $creadoPor, (int) $tutor['id'], 'padre_tutor', $alumnoId, 'tarde:' . (int) $t['id'], $titulo, $texto, 'normal');
            }
        }
    }

    /**
     * Inserta la notificación si no existe la misma clave para ese
     * destinatario. Devuelve true si la insertó.
     */
    private static function insertar(PDO $db, int $creadoPor, int $destinoId, string $rolDestino, int $alumnoId, string $clave, string $titulo, string $texto, string $prioridad): bool {
        $rolDestino = in_array($rolDestino, ['admin', 'directivo', 'preceptor', 'alumno', 'padre_tutor'], true) ? $rolDestino : 'todos';
        $stmt = $db->prepare("INSERT IGNORE INTO notificaciones
            (institucion_id, creado_por, titulo, contenido, tipo, prioridad, rol_destino, usuario_destino_id, alumno_id, clave_dedup, activo)
            VALUES (1, ?, ?, ?, 'alerta', ?, ?, ?, ?, ?, 1)");
        $stmt->execute([$creadoPor, mb_substr($titulo, 0, 255), $texto, $prioridad, $rolDestino, $destinoId, $alumnoId, $clave]);
        return $stmt->rowCount() > 0;
    }

    private static function email(array $dest, string $asunto, string $texto): void {
        if (empty($dest['email'])) return;
        try {
            EmailService::enviar($dest['email'], trim($dest['nombre'] . ' ' . $dest['apellido']), $asunto,
                '<p>' . htmlspecialchars($texto, ENT_QUOTES, 'UTF-8') . '</p><p>Sistema de Asistencia — EEST N°1</p>');
        } catch (Throwable $e) {
            // Best effort.
        }
    }

    private static function obtenerAdminPorDefecto(PDO $db): ?int {
        $stmt = $db->query("SELECT id FROM usuarios WHERE rol = 'admin' AND estado = 'activo' ORDER BY id LIMIT 1");
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ? (int) $row['id'] : null;
    }

    private static function num(float $n): string {
        return $n == floor($n) ? (string) (int) $n : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    }
}
