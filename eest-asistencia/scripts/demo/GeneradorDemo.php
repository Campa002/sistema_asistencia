<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require_once __DIR__ . '/Aleatorio.php';
require_once __DIR__ . '/CalendarioEscolar.php';
require_once __DIR__ . '/NombresDemo.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../models/Asistencia.php';
require_once __DIR__ . '/../../models/AvisoAutomatico.php';
require_once __DIR__ . '/../../models/CalculadoraFaltas.php';
require_once __DIR__ . '/../../models/CierreMensual.php';
require_once __DIR__ . '/../../models/Comunicado.php';
require_once __DIR__ . '/../../models/ConfiguracionSistema.php';
require_once __DIR__ . '/../../models/Matricula.php';
require_once __DIR__ . '/../../models/Mensaje.php';
require_once __DIR__ . '/../../models/NotificacionFaltas.php';
require_once __DIR__ . '/../../models/Reporte.php';
require_once __DIR__ . '/../../models/RetiroAnticipado.php';

/**
 * Generador de datos demo del ciclo lectivo completo (ver
 * scripts/generar_datos_demo.php para el uso).
 *
 * Simula la escuela día por día con los modelos del sistema: la toma de
 * asistencia (Asistencia::crearToma), el resumen diario
 * (Asistencia::calcularResumenDiario), las alertas
 * (NotificacionFaltas::verificarYNotificar), los retiros
 * (actualizarDetallesPreceptor + RetiroAnticipado), las justificaciones,
 * los cierres de mes (CierreMensual::cerrar), las correcciones de la
 * Dirección (Asistencia::updateRegistro y
 * resolverJustificacionFueraDeTermino), la mensajería (Mensaje) y los
 * comunicados (Comunicado::create). Cada acción se guarda con la fecha y
 * hora simulada (SET timestamp de MySQL), así created_at, updated_at y
 * NOW() quedan en el día en que "pasó".
 */
class GeneradorDemo {
    /** Cuentas que usan la documentación y las pruebas: se conservan tal cual. */
    public const CUENTAS_CONSERVADAS = [
        'admin@eest1.edu.ar', 'directivo@eest1.edu.ar', 'preceptor@eest1.edu.ar',
        'lucas.alumno@eest1.edu.ar', 'carlos.padre@eest1.edu.ar',
        'sofia.pereyra@eest1.edu.ar', 'martin.gomez@eest1.edu.ar', 'paula.rivas@eest1.edu.ar',
        'diego.fernandez@eest1.edu.ar', 'valeria.suarez@eest1.edu.ar', 'laura.directora@eest1.edu.ar',
        'directivo.demo@eest1.edu.ar', 'alumno.demo@alumnos.eest1.edu.ar', 'preceptor.demo@eest1.edu.ar',
        'directivo2.demo@eest1.edu.ar', 'tutor.demo@familias.eest1.edu.ar',
        'alumno.pendiente.demo@alumnos.eest1.edu.ar',
    ];

    public const DOMINIO_ALUMNOS = 'alumnos.eest1.edu.ar';
    public const DOMINIO_FAMILIAS = 'familias.eest1.edu.ar';

    /** Primeros ids de los usuarios generados. */
    private const ID_ALUMNOS = 1000;
    private const ID_TUTORES = 3000;
    private const ID_EXTRA = 4000;

    /** Cursos que toma la cuenta preceptor.demo (los tiene en preceptor_cursos). */
    private const CURSOS_PRECEPTOR_DEMO = [1, 15];

    /**
     * Perfiles de asistencia. dias: rango de días completos de ausencia en
     * todo el ciclo; tarde, parcial (falta a una sola clase) y retiro:
     * probabilidad por día de clase; justifica: probabilidad de que la
     * familia justifique cada ausencia.
     */
    private const PERFILES = [
        'excelente' => ['peso' => 40, 'dias' => [0, 3], 'tarde' => 0.008, 'parcial' => 0.003, 'retiro' => 0.002, 'justifica' => 0.7],
        'normal' => ['peso' => 40, 'dias' => [3, 8], 'tarde' => 0.02, 'parcial' => 0.007, 'retiro' => 0.004, 'justifica' => 0.45],
        'irregular' => ['peso' => 15, 'dias' => [10, 15], 'tarde' => 0.04, 'parcial' => 0.012, 'retiro' => 0.006, 'justifica' => 0.33],
        'riesgo' => ['peso' => 5, 'dias' => [17, 21], 'tarde' => 0.05, 'parcial' => 0.015, 'retiro' => 0.007, 'justifica' => 0.28],
        'maximo' => ['peso' => 0, 'dias' => [31, 34], 'tarde' => 0.05, 'parcial' => 0.015, 'retiro' => 0.007, 'justifica' => 0.25],
    ];

    /** Más faltas en invierno. */
    private const PESO_MES = [3 => 0.8, 4 => 0.9, 5 => 1.0, 6 => 1.5, 7 => 1.6, 8 => 1.1, 9 => 0.9, 10 => 0.9, 11 => 1.0, 12 => 1.1];

    private PDO $db;
    private Aleatorio $r;
    private CalendarioEscolar $cal;
    private int $ciclo;
    private string $hasta;
    private int $porCurso;
    private bool $continuar;
    private string $hashPassword;
    private bool $reglaQuince;

    /** Ids de las cuentas demo que intervienen. */
    private array $u = [];
    /** Días con clase de todo el ciclo y su posición. */
    private array $dias = [];
    private array $posDia = [];
    /** [curso_id => fila] */
    private array $cursos = [];
    /** [curso_id => [dia_semana => [clases]]] */
    private array $horario = [];
    /** [alumno_id => datos] */
    private array $alumnos = [];
    /** [curso_id => [alumno_id, ...]] */
    private array $alumnosPorCurso = [];
    private array $maximos = [];
    private array $cachePlan = [];
    private array $emailsUsados = [];
    private array $dnisUsados = [];
    private string $logTemporal = '';
    private float $inicioReloj;
    private $salida;

    public function __construct(PDO $db, array $calendario, array $opciones, $salida = STDOUT) {
        $this->db = $db;
        $this->cal = new CalendarioEscolar($calendario);
        $this->ciclo = (int) $calendario['ciclo_lectivo'];
        $this->r = new Aleatorio($opciones['semilla']);
        $this->hasta = min($opciones['hasta'], $this->cal->fin());
        $this->porCurso = (int) $opciones['alumnos_por_curso'];
        $this->continuar = (bool) $opciones['continuar'];
        $this->salida = $salida;
        $this->dias = $this->cal->todosLosDias();
        $this->posDia = array_flip($this->dias);
    }

    /**
     * Lee los argumentos de la consola. Devuelve [opciones, null] o
     * [null, 'mensaje de error'].
     */
    public static function leerOpciones(array $argv, string $hoy, string $semilla, int $porCursoDefecto): array {
        $op = [
            'hasta' => (new DateTimeImmutable($hoy))->modify('-1 day')->format('Y-m-d'),
            'alumnos_por_curso' => $porCursoDefecto,
            'continuar' => false,
            'semilla' => $semilla,
        ];
        foreach (array_slice($argv, 1) as $arg) {
            if ($arg === '--continuar') {
                $op['continuar'] = true;
            } elseif (preg_match('/^--hasta=(\d{4}-\d{2}-\d{2})$/', $arg, $m)) {
                $d = DateTimeImmutable::createFromFormat('!Y-m-d', $m[1]);
                if (!$d || $d->format('Y-m-d') !== $m[1]) return [null, "Fecha inválida en $arg."];
                if ($m[1] > $hoy) return [null, 'La fecha --hasta no puede ser posterior a hoy.'];
                $op['hasta'] = $m[1];
            } elseif (preg_match('/^--alumnos-por-curso=(\d+)$/', $arg, $m)) {
                $n = (int) $m[1];
                if ($n < 2 || $n > 40) return [null, 'Usá entre 2 y 40 alumnos por curso.'];
                $op['alumnos_por_curso'] = $n;
            } elseif (preg_match('/^--semilla=(\S+)$/', $arg, $m)) {
                $op['semilla'] = $m[1];
            } elseif ($arg === '--ayuda' || $arg === '-h' || $arg === '--help') {
                return [null, 'ayuda'];
            } else {
                return [null, "Opción desconocida: $arg"];
            }
        }
        return [$op, null];
    }

    // ------------------------------------------------------------------
    // Ejecución
    // ------------------------------------------------------------------

    public function ejecutar(): array {
        $this->inicioReloj = microtime(true);
        $this->silenciarEmails();
        try {
            $this->db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->reglaQuince = ConfiguracionSistema::getValor('regla_15_minutos', '1') === '1';
            $this->hashPassword = $this->hashDeReferencia();
            $this->cargarCuentas();
            $this->cargarCursosYHorario();

            if ($this->continuar) {
                $this->cargarPoblacion();
                $ultima = $this->db->query("SELECT MAX(fecha) FROM registros_asistencia")->fetchColumn();
                if (!$ultima) throw new RuntimeException('No hay datos para continuar: corré el script sin --continuar.');
                $desde = (new DateTimeImmutable($ultima))->modify('+1 day')->format('Y-m-d');
                $this->log("Continuando desde $desde (última toma: $ultima).");
            } else {
                $this->verificarBase();
                $this->limpiar();
                $this->configurar();
                $this->crearPoblacion();
                $ultima = null;
                $desde = $this->cal->inicio();
            }

            $diasNuevos = $this->cal->diasDeClase($desde, $this->hasta);
            $anterior = $ultima ?? (new DateTimeImmutable($this->cal->inicio()))->modify('-1 day')->format('Y-m-d');
            $n = count($diasNuevos);
            foreach ($diasNuevos as $i => $fecha) {
                $this->simularDia($fecha, $anterior);
                $anterior = $fecha;
                if ($i % 10 === 9 || $i === $n - 1) {
                    $this->log(sprintf('  %s  (%d/%d días, %ds)', $fecha, $i + 1, $n, microtime(true) - $this->inicioReloj));
                }
            }

            if (!$this->continuar) {
                $this->crearSolicitudesRecientes();
            }
            $this->reemplazoVigente();
            $this->lecturasComunicados();
            $this->comunicadoDelDia();
            $this->limpiezaFinal();
            return $this->resumen($n);
        } finally {
            $this->db->exec("SET timestamp = DEFAULT");
            $this->restaurarEmails();
        }
    }

    private function log(string $texto): void {
        fwrite($this->salida, $texto . "\n");
    }

    /** Fija la fecha y hora "actual" de MySQL (hora de Argentina). */
    private function reloj(string $fecha, string $hora = '12:00:00'): void {
        if (strlen($hora) === 5) $hora .= ':00';
        $ts = (new DateTimeImmutable("$fecha $hora", new DateTimeZone('America/Argentina/Buenos_Aires')))->getTimestamp();
        $this->db->exec("SET timestamp = $ts");
    }

    /** Hora "HH:MM" más N minutos. */
    private static function sumarMinutos(string $hora, int $min): string {
        $t = CalculadoraFaltas::aMinutos(substr($hora, 0, 5)) + $min;
        return sprintf('%02d:%02d', intdiv($t, 60) % 24, $t % 60);
    }

    /** Los emails de alertas no se envían: sin API configurada solo dejarían un aviso por cada uno. */
    private function silenciarEmails(): void {
        $this->logTemporal = (string) ini_get('error_log');
        ini_set('error_log', stripos(PHP_OS, 'WIN') === 0 ? 'NUL' : '/dev/null');
    }

    private function restaurarEmails(): void {
        ini_set('error_log', $this->logTemporal);
    }

    private function hashDeReferencia(): string {
        // Todas las cuentas demo usan la contraseña "password": se reutiliza
        // el hash de una cuenta demo existente para que dos corridas con la
        // misma semilla den exactamente los mismos datos.
        $stmt = $this->db->prepare("SELECT password_hash FROM usuarios WHERE email = 'directivo.demo@eest1.edu.ar'");
        $stmt->execute();
        $hash = $stmt->fetchColumn();
        if (!$hash || !password_verify('password', $hash)) {
            $hash = '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'; // "password"
        }
        return $hash;
    }

    private function cargarCuentas(): void {
        $stmt = $this->db->prepare("SELECT id FROM usuarios WHERE email = ?");
        $map = [
            'admin' => 'admin@eest1.edu.ar', 'directivo' => 'directivo@eest1.edu.ar',
            'directora' => 'laura.directora@eest1.edu.ar', 'directivo_demo' => 'directivo.demo@eest1.edu.ar',
            'directivo2' => 'directivo2.demo@eest1.edu.ar', 'preceptor_demo' => 'preceptor.demo@eest1.edu.ar',
            'preceptor' => 'preceptor@eest1.edu.ar', 'sofia' => 'sofia.pereyra@eest1.edu.ar',
            'martin' => 'martin.gomez@eest1.edu.ar', 'paula' => 'paula.rivas@eest1.edu.ar',
            'diego' => 'diego.fernandez@eest1.edu.ar', 'valeria' => 'valeria.suarez@eest1.edu.ar',
            'lucas' => 'lucas.alumno@eest1.edu.ar', 'carlos' => 'carlos.padre@eest1.edu.ar',
        ];
        foreach ($map as $clave => $email) {
            $stmt->execute([$email]);
            $id = $stmt->fetchColumn();
            if (!$id) {
                throw new RuntimeException("Falta la cuenta $email. Importá primero sql/eest_asistencia.sql.");
            }
            $this->u[$clave] = (int) $id;
        }
        $this->u['directivos'] = [$this->u['directivo_demo'], $this->u['directivo'], $this->u['directora'], $this->u['directivo2']];
        $this->u['preceptores_demo'] = [$this->u['preceptor'], $this->u['sofia'], $this->u['martin'], $this->u['paula'], $this->u['diego'], $this->u['valeria']];
    }

    private function cargarCursosYHorario(): void {
        $cursos = $this->db->query("SELECT c.*, e.nombre AS especialidad FROM cursos c
                                    LEFT JOIN especialidades e ON e.id = c.especialidad_id
                                    WHERE c.estado = 'activo' ORDER BY c.anio, c.division, c.id")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($cursos as $c) {
            $c['turno_principal'] = Asistencia::turnoPrincipalCurso((int) $c['id'], $c);
            $c['nombre'] = $c['anio'] . '° ' . $c['division'] . 'ª';
            $this->cursos[(int) $c['id']] = $c;
        }
        $stmt = $this->db->prepare("SELECT * FROM asignaciones_materias WHERE ciclo_lectivo = ? AND activo = 1
                                    ORDER BY curso_id, dia_semana, hora_inicio, id");
        $stmt->execute([$this->ciclo]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
            if (!isset($this->cursos[(int) $a['curso_id']])) continue;
            $a['turno'] = CalculadoraFaltas::turnoDeClase($a['modulo_horario'], $a['hora_inicio']);
            $this->horario[(int) $a['curso_id']][(int) $a['dia_semana']][] = $a;
        }
    }

    // ------------------------------------------------------------------
    // Limpieza y población
    // ------------------------------------------------------------------

    /** No se corre sobre una base con alumnos reales. */
    private function verificarBase(): void {
        $stmt = $this->db->query("SELECT COUNT(*) FROM usuarios WHERE rol IN ('alumno', 'padre_tutor')
                                    AND email NOT LIKE '%@" . self::DOMINIO_ALUMNOS . "'
                                    AND email NOT LIKE '%@" . self::DOMINIO_FAMILIAS . "'
                                    AND email NOT LIKE '%@eest1.edu.ar'");
        if ((int) $stmt->fetchColumn() > 0) {
            throw new RuntimeException('La base tiene alumnos o familias con emails que no son de la demo: '
                . 'parece una base con datos reales. El generador no se corre sobre esa base.');
        }
    }

    /**
     * Borra los datos demo con sql/limpiar_demo.sql y vuelve a cargar las
     * cuentas demo que se conservan (con los mismos ids, emails y nombres).
     */
    private function limpiar(): void {
        $this->log('Limpiando los datos demo anteriores (sql/limpiar_demo.sql)...');
        $emails = self::CUENTAS_CONSERVADAS;
        $in = implode(',', array_fill(0, count($emails), '?'));
        $stmt = $this->db->prepare("SELECT * FROM usuarios WHERE email IN ($in) ORDER BY id");
        $stmt->execute($emails);
        $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_map(fn($u) => (int) $u['id'], $usuarios);
        $inIds = implode(',', $ids);
        $resguardo = [
            'usuarios' => $usuarios,
            'preceptor_cursos' => $this->db->query("SELECT * FROM preceptor_cursos WHERE preceptor_id IN ($inIds) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
            'alumno_cursos' => $this->db->query("SELECT * FROM alumno_cursos WHERE alumno_id IN ($inIds) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
            'vinculaciones' => $this->db->query("SELECT * FROM vinculaciones WHERE padre_tutor_id IN ($inIds) AND alumno_id IN ($inIds) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
            'solicitudes_acceso' => $this->db->query("SELECT * FROM solicitudes_acceso WHERE usuario_id IN ($inIds) ORDER BY id")->fetchAll(PDO::FETCH_ASSOC),
        ];

        $sql = (string) file_get_contents(__DIR__ . '/../../sql/limpiar_demo.sql');
        $sql = preg_replace('/^\s*--.*$/m', '', $sql);
        foreach (preg_split('/;\s*$/m', $sql) as $sentencia) {
            $sentencia = trim($sentencia);
            if ($sentencia === '') continue;
            if (stripos($sentencia, 'SELECT') === 0) {
                $this->db->query($sentencia)->fetchAll();
            } else {
                $this->db->exec($sentencia);
            }
        }

        foreach ($resguardo as $tabla => $filas) {
            foreach ($filas as $fila) {
                $cols = array_keys($fila);
                $sqlIns = "INSERT INTO $tabla (`" . implode('`, `', $cols) . "`) VALUES (" . implode(', ', array_fill(0, count($cols), '?')) . ")"
                    . " ON DUPLICATE KEY UPDATE " . implode(', ', array_map(fn($c) => "`$c` = VALUES(`$c`)", $cols));
                $this->db->prepare($sqlIns)->execute(array_values($fila));
            }
        }

        foreach (['notificaciones', 'notificaciones_leidas', 'mensajes', 'conversaciones', 'conversacion_participantes',
                  'justificaciones', 'retiros_anticipados', 'historial_cambios_asistencia', 'auditoria_asistencias',
                  'detalles_asistencia', 'registros_asistencia', 'resumen_asistencia_diaria', 'actas_inasistencia',
                  'reemplazos_preceptores', 'cierres_mensuales', 'vinculaciones', 'solicitudes_acceso', 'alumno_cursos',
                  'log_actividad', 'backups_registro', 'preceptor_cursos'] as $tabla) {
            $this->db->exec("ALTER TABLE $tabla AUTO_INCREMENT = 1");
        }
    }

    private function configurar(): void {
        $this->reloj((new DateTimeImmutable($this->cal->inicio()))->modify('-10 days')->format('Y-m-d'), '08:00');
        // Las llegadas tarde se avisan desde dos semanas antes del final de
        // los datos (como hace updates.sql la primera vez): así no se llena
        // la bandeja de los tutores con todo el año.
        $desde = (new DateTimeImmutable($this->hasta))->modify('-13 days')->format('Y-m-d') . ' 00:00:00';
        $this->db->prepare("UPDATE configuracion_sistema SET valor = ? WHERE clave = ?")
            ->execute([$desde, NotificacionFaltas::CLAVE_ALERTAS_TARDE_DESDE]);
        $this->db->prepare("UPDATE configuracion_sistema SET valor = ? WHERE clave = 'ciclo_lectivo_actual'")
            ->execute([(string) $this->ciclo]);
        ConfiguracionSistema::limpiarCache();
    }

    /** Alumnos, tutores, matrículas y vinculaciones (antes del inicio de clases). */
    private function crearPoblacion(): void {
        $this->log('Creando alumnos y familias...');
        foreach ($this->db->query("SELECT email, dni FROM usuarios")->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $this->emailsUsados[$f['email']] = true;
            if ($f['dni']) $this->dnisUsados[$f['dni']] = true;
        }

        $idAlumno = self::ID_ALUMNOS;
        $idTutor = self::ID_TUTORES;
        $familiasAbiertas = []; // familias con un solo hijo, para algún hermano en otro curso
        $fechaAlta = (new DateTimeImmutable($this->cal->inicio()))->modify('-9 days');
        $paso = 0;

        foreach ($this->cursos as $cursoId => $curso) {
            $cantidad = max(2, $this->porCurso + $this->r->entero("cantidad|$cursoId", -1, 1));
            $this->alumnosPorCurso[$cursoId] = [];
            if ($cursoId === 1) {
                // Lucas Morales (lucas.alumno@) ya está matriculado en 4° 1ª.
                $this->alumnosPorCurso[$cursoId][] = $this->u['lucas'];
                $cantidad--;
            }
            for ($i = 0; $i < $cantidad; $i++) {
                $clave = "alumno|$cursoId|$i";
                $this->reloj($fechaAlta->modify('+' . intdiv($paso, 60) . ' days')->format('Y-m-d'), sprintf('%02d:%02d', 9 + intdiv($paso % 60, 10), ($paso % 10) * 5));
                $paso++;

                $familia = null;
                if ($familiasAbiertas && $this->r->si("hermano|$clave", 0.08)) {
                    $candidatas = array_values(array_filter($familiasAbiertas, fn($f) => $f['anio'] !== (int) $curso['anio']));
                    if ($candidatas) {
                        $familia = $this->r->elegir("hermano-cual|$clave", $candidatas);
                        unset($familiasAbiertas[$familia['tutor_id']]);
                    }
                }
                $esMujer = $this->r->si("genero|$clave", 0.4);
                do {
                    $nombre = $this->r->elegir("nombre|$clave|" . ($intento ?? 0), $esMujer ? NombresDemo::ALUMNAS : NombresDemo::ALUMNOS);
                    $apellido = $familia['apellido'] ?? $this->r->elegir("apellido|$clave|" . ($intento ?? 0), NombresDemo::APELLIDOS);
                    $intento = ($intento ?? 0) + 1;
                } while (NombresDemo::esConocido($nombre, $apellido) && $intento < 20);
                unset($intento);

                $anioNac = 2014 - (int) $curso['anio'] - ($this->r->si("repite|$clave", 0.12) ? 1 : 0);
                $nacimiento = sprintf('%04d-%02d-%02d', $anioNac, $this->r->entero("mes|$clave", 1, 12), $this->r->entero("dia|$clave", 1, 28));
                $email = $this->emailLibre($nombre, $apellido, self::DOMINIO_ALUMNOS);
                $this->db->prepare("INSERT INTO usuarios (id, nombre, apellido, dni, email, password_hash, rol, estado, fecha_nacimiento, primer_acceso)
                                    VALUES (?, ?, ?, NULL, ?, ?, 'alumno', 'activo', ?, 0)")
                    ->execute([$idAlumno, $nombre, $apellido, $email, $this->hashPassword, $nacimiento]);
                Matricula::matricular($this->db, $idAlumno, $cursoId, $this->ciclo);

                if ($familia === null) {
                    $familia = $this->crearTutor($idTutor++, $apellido, $clave);
                    $familia['anio'] = (int) $curso['anio'];
                    $familiasAbiertas[$familia['tutor_id']] = $familia;
                }
                $this->db->prepare("INSERT INTO vinculaciones (padre_tutor_id, alumno_id, relacion, estado, aprobado_por, fecha_aprobacion)
                                    VALUES (?, ?, ?, 'aprobado', ?, NOW())")
                    ->execute([$familia['tutor_id'], $idAlumno, $familia['relacion'], $this->u['directivo']]);
                $this->alumnosPorCurso[$cursoId][] = $idAlumno;
                $idAlumno++;
            }
        }
        $this->cargarPoblacion();
    }

    private function crearTutor(int $id, string $apellidoHijo, string $clave): array {
        $relacion = $this->r->ponderado("relacion|$clave", ['madre' => 58, 'padre' => 36, 'tutor' => 4, 'otro' => 2]);
        $esMujer = $relacion === 'madre' || ($relacion !== 'padre' && $this->r->si("tutora|$clave", 0.6));
        $nombre = $this->r->elegir("nombre-tutor|$clave", $esMujer ? NombresDemo::MADRES : NombresDemo::PADRES);
        $apellido = $relacion === 'padre' ? $apellidoHijo : $this->r->elegir("apellido-tutor|$clave", NombresDemo::APELLIDOS);
        $anioNac = $this->r->entero("nac-tutor|$clave", 1972, 1990);
        $dni = $this->dniLibre($anioNac, "dni-tutor|$clave");
        $email = $this->emailLibre($nombre, $apellido, self::DOMINIO_FAMILIAS);
        $this->db->prepare("INSERT INTO usuarios (id, nombre, apellido, dni, email, password_hash, rol, estado, primer_acceso)
                            VALUES (?, ?, ?, ?, ?, ?, 'padre_tutor', 'activo', 0)")
            ->execute([$id, $nombre, $apellido, $dni, $email, $this->hashPassword]);
        return ['tutor_id' => $id, 'apellido' => $apellidoHijo, 'relacion' => $relacion];
    }

    private function emailLibre(string $nombre, string $apellido, string $dominio): string {
        for ($n = 1; ; $n++) {
            $email = NombresDemo::email($nombre, $apellido, $dominio, $n);
            if (!isset($this->emailsUsados[$email])) {
                $this->emailsUsados[$email] = true;
                return $email;
            }
        }
    }

    /** DNI ficticio acorde al año de nacimiento (sin repetir). */
    private function dniLibre(int $anioNac, string $clave): string {
        $base = 16000000 + ($anioNac - 1965) * 780000;
        for ($i = 0; ; $i++) {
            $dni = (string) max(5000000, $base + $this->r->entero("$clave|$i", 0, 700000));
            if (!isset($this->dnisUsados[$dni])) {
                $this->dnisUsados[$dni] = true;
                return $dni;
            }
        }
    }

    /** Lee de la base los alumnos de la demo, sus cursos y tutores. */
    private function cargarPoblacion(): void {
        $stmt = $this->db->prepare("SELECT u.id, u.nombre, u.apellido, u.fecha_nacimiento, ac.curso_id
                                    FROM alumno_cursos ac JOIN usuarios u ON u.id = ac.alumno_id
                                    WHERE ac.ciclo_lectivo = ? AND ac.estado = 'activo' AND u.estado = 'activo'
                                    ORDER BY ac.curso_id, u.id");
        $stmt->execute([$this->ciclo]);
        $this->alumnos = [];
        $this->alumnosPorCurso = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $a['id'] = (int) $a['id'];
            $a['curso_id'] = (int) $a['curso_id'];
            $a['tutor'] = null;
            $this->alumnos[$a['id']] = $a;
            $this->alumnosPorCurso[$a['curso_id']][] = $a['id'];
        }
        $tutores = $this->db->query("SELECT v.alumno_id, v.relacion, u.id, u.nombre, u.apellido, u.dni FROM vinculaciones v
                                     JOIN usuarios u ON u.id = v.padre_tutor_id AND u.estado = 'activo'
                                     WHERE v.estado = 'aprobado' ORDER BY v.id")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($tutores as $t) {
            $aid = (int) $t['alumno_id'];
            if (isset($this->alumnos[$aid]) && $this->alumnos[$aid]['tutor'] === null) {
                $t['id'] = (int) $t['id'];
                $this->alumnos[$aid]['tutor'] = $t;
            }
        }

        // Tres alumnos llegan al máximo de faltas (en cursos distintos).
        $orden = [];
        foreach ($this->alumnos as $id => $a) {
            if ($id >= self::ID_ALUMNOS) $orden[$id] = $this->r->real("maximo|$id");
        }
        asort($orden);
        $this->maximos = [];
        $cursosUsados = [];
        foreach (array_keys($orden) as $id) {
            $c = $this->alumnos[$id]['curso_id'];
            if (isset($cursosUsados[$c])) continue;
            $this->maximos[$id] = true;
            $cursosUsados[$c] = true;
            if (count($this->maximos) === 3) break;
        }
    }

    private function perfil(int $alumnoId): string {
        if ($alumnoId === $this->u['lucas']) return 'normal';
        if (isset($this->maximos[$alumnoId])) return 'maximo';
        $pesos = [];
        foreach (self::PERFILES as $p => $d) if ($d['peso'] > 0) $pesos[$p] = $d['peso'];
        return $this->r->ponderado("perfil|$alumnoId", $pesos);
    }

    /**
     * Días en que el alumno falta todo el día, para todo el ciclo. Las
     * ausencias vienen en tandas de 1 a 3 días y son más en invierno y los
     * lunes y viernes. No depende de hasta dónde se generen los datos.
     */
    private function planAusencias(int $alumnoId): array {
        if (isset($this->cachePlan[$alumnoId])) return $this->cachePlan[$alumnoId];
        $perfil = self::PERFILES[$this->perfil($alumnoId)];
        $objetivo = $this->r->entero("cantidad-ausencias|$alumnoId", $perfil['dias'][0], $perfil['dias'][1]);
        $pesos = [];
        foreach ($this->dias as $f) {
            $dow = (int) date('N', strtotime($f));
            $pesos[$f] = self::PESO_MES[(int) substr($f, 5, 2)] * (in_array($dow, [1, 5], true) ? 1.2 : 1.0);
        }
        $plan = [];
        $inicios = $this->r->muestraPonderada("ausencias|$alumnoId", $pesos, (int) ceil($objetivo / 1.35));
        foreach ($inicios as $f) {
            if (count($plan) >= $objetivo) break;
            $largo = $this->r->ponderado("tanda|$alumnoId|$f", [1 => 72, 2 => 20, 3 => 8]);
            $pos = $this->posDia[$f];
            for ($k = 0; $k < $largo && count($plan) < $objetivo; $k++) {
                if (isset($this->dias[$pos + $k])) $plan[$this->dias[$pos + $k]] = true;
            }
        }
        return $this->cachePlan[$alumnoId] = $plan;
    }

    /** Día de clase N lugares después (o antes, con N negativo) de $fecha. */
    private function diaHabil(string $fecha, int $n): ?string {
        if (isset($this->posDia[$fecha])) {
            return $this->dias[$this->posDia[$fecha] + $n] ?? null;
        }
        // Fecha sin clases: el día 1 es el primer día de clase posterior y
        // el día 0 el último anterior.
        $i = count($this->dias);
        foreach ($this->dias as $k => $d) {
            if ($d > $fecha) { $i = $k; break; }
        }
        return $this->dias[$n > 0 ? $i + $n - 1 : $i - 1 + $n] ?? null;
    }

    // ------------------------------------------------------------------
    // Un día de clases
    // ------------------------------------------------------------------

    private function simularDia(string $fecha, string $anterior): void {
        // Tareas que abren su propia transacción (cierre, correcciones).
        $this->cierreDelDia($fecha);
        $this->correccionesDireccion($fecha);
        $this->justificacionesFueraDeTermino($fecha);

        $this->db->beginTransaction();
        try {
            $this->comunicados($fecha, $anterior);
            $this->reemplazosProgramados($fecha, $anterior);
            foreach (array_keys($this->cursos) as $cursoId) {
                $this->tomasDelCurso($cursoId, $fecha);
            }
            $this->resolverJustificaciones($fecha);
            $this->enviarJustificaciones($fecha);
            $this->actas($fecha);
            $this->mensajes($fecha);
            $this->lecturas($fecha);
            $this->cerrarReemplazos($fecha);
            $this->db->commit();
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw new RuntimeException("Error simulando el $fecha: " . $e->getMessage(), 0, $e);
        }
    }

    /** Preceptor que toma la clase: reemplazante asignado, preceptor.demo en sus cursos o el del horario. */
    private function preceptorDeClase(int $cursoId, array $clase, string $fecha): int {
        $stmt = $this->db->prepare("SELECT preceptor_reemplazante_id FROM reemplazos_preceptores
                                    WHERE curso_id = ? AND materia_id = ? AND fecha = ? AND estado IN ('asignado', 'realizado')
                                      AND preceptor_reemplazante_id IS NOT NULL LIMIT 1");
        $stmt->execute([$cursoId, $clase['materia_id'], $fecha]);
        $reemplazante = $stmt->fetchColumn();
        if ($reemplazante) return (int) $reemplazante;
        if (in_array($cursoId, self::CURSOS_PRECEPTOR_DEMO, true)) return $this->u['preceptor_demo'];
        return (int) $clase['preceptor_id'];
    }

    /** Preceptor que atiende al curso (justificaciones, mensajes). */
    private function preceptorDelCurso(int $cursoId): int {
        if (in_array($cursoId, self::CURSOS_PRECEPTOR_DEMO, true)) return $this->u['preceptor_demo'];
        $stmt = $this->db->prepare("SELECT preceptor_id FROM preceptor_cursos WHERE curso_id = ? AND activo = 1 ORDER BY es_titular DESC, id LIMIT 1");
        $stmt->execute([$cursoId]);
        return (int) ($stmt->fetchColumn() ?: $this->u['preceptor_demo']);
    }

    /** Qué le pasa al alumno ese día. */
    private function eventoDelDia(int $alumnoId, string $fecha, int $clases): array {
        if (isset($this->planAusencias($alumnoId)[$fecha])) return ['tipo' => 'ausente'];
        $p = self::PERFILES[$this->perfil($alumnoId)];
        $mes = (int) substr($fecha, 5, 2);
        $pTarde = $p['tarde'] * (in_array($mes, [6, 7, 8], true) ? 1.4 : 1.0);
        $x = $this->r->real("evento|$alumnoId|$fecha");
        if ($x < $pTarde) {
            $min = $this->r->si("tarde-largo|$alumnoId|$fecha", 0.78)
                ? $this->r->entero("tarde-min|$alumnoId|$fecha", 3, 15)
                : $this->r->entero("tarde-min|$alumnoId|$fecha", 16, 45);
            return ['tipo' => 'tarde', 'minutos' => $min];
        }
        $x -= $pTarde;
        if ($x < $p['parcial'] && $clases >= 2) {
            return ['tipo' => 'parcial', 'clase' => $this->r->entero("parcial-clase|$alumnoId|$fecha", 0, $clases - 1)];
        }
        $x -= $p['parcial'];
        if ($x < $p['retiro'] && $clases >= 2) return ['tipo' => 'retiro'];
        return ['tipo' => 'presente'];
    }

    private function tomasDelCurso(int $cursoId, string $fecha): void {
        $dow = (int) date('N', strtotime($fecha));
        $clases = $this->horario[$cursoId][$dow] ?? [];
        $alumnos = $this->alumnosPorCurso[$cursoId] ?? [];
        if (!$clases || !$alumnos) return;

        $eventos = [];
        foreach ($alumnos as $aid) $eventos[$aid] = $this->eventoDelDia($aid, $fecha, count($clases));

        $registros = [];
        $ultimaHora = '08:00';
        foreach ($clases as $k => $clase) {
            if ($this->r->si("sin-toma|$cursoId|$fecha|$k", 0.004)) continue;
            $estados = [];
            foreach ($alumnos as $aid) {
                $ev = $eventos[$aid];
                $e = ['estado' => 'presente', 'hora_llegada' => null, 'minutos_tarde' => null];
                if ($ev['tipo'] === 'ausente') {
                    $e['estado'] = 'ausente';
                } elseif ($ev['tipo'] === 'parcial' && $ev['clase'] === $k) {
                    $e['estado'] = 'ausente';
                } elseif ($ev['tipo'] === 'tarde' && $k === 0) {
                    $e['estado'] = CalculadoraFaltas::estadoPorLlegada($ev['minutos'], $this->reglaQuince);
                    $e['hora_llegada'] = self::sumarMinutos($clase['hora_inicio'], $ev['minutos']) . ':00';
                    $e['minutos_tarde'] = $ev['minutos'];
                }
                $estados[$aid] = $e;
            }
            $preceptor = $this->preceptorDeClase($cursoId, $clase, $fecha);
            $hora = self::sumarMinutos($clase['hora_inicio'], $this->r->entero("hora-toma|$cursoId|$fecha|$k", 2, 14));
            $this->reloj($fecha, $hora);
            $registroId = Asistencia::crearToma($cursoId, (int) $clase['materia_id'], $preceptor, $fecha, $clase['turno'],
                $clase['modulo_horario'], substr($clase['hora_inicio'], 0, 5), substr($clase['hora_fin'], 0, 5),
                $this->ciclo, $estados, false);
            $registros[$k] = ['id' => $registroId, 'clase' => $clase, 'preceptor' => $preceptor];
            $ultimaHora = max($ultimaHora, $hora);
        }
        if (!$registros) return;

        // Retiros anticipados durante la última clase del día.
        $ultimaK = max(array_keys($registros));
        foreach ($alumnos as $aid) {
            if ($eventos[$aid]['tipo'] !== 'retiro' || $ultimaK === 0) continue;
            $this->retiro($aid, $fecha, $registros[$ultimaK]);
        }

        $this->reloj($fecha, $ultimaHora);
        Asistencia::calcularResumenDiario($cursoId, $fecha);
        foreach ($alumnos as $aid) {
            if ($eventos[$aid]['tipo'] !== 'presente') {
                NotificacionFaltas::verificarYNotificar($aid, $registros[array_key_first($registros)]['preceptor']);
            }
        }
    }

    private const MOTIVOS_RETIRO = [
        'Turno médico', 'Turno con el odontólogo', 'Se sintió mal (dolor de cabeza)', 'Dolor de panza, avisó la familia',
        'Trámite familiar', 'Control médico programado', 'Viaje familiar', 'Estudio médico (análisis)',
        'Fiebre: se llamó a la familia', 'Turno para el DNI',
    ];

    private function retiro(int $alumnoId, string $fecha, array $reg): void {
        $alumno = $this->alumnos[$alumnoId];
        $clave = "retiro|$alumnoId|$fecha";
        $inicio = substr($reg['clase']['hora_inicio'], 0, 5);
        $duracion = CalculadoraFaltas::aMinutos(substr($reg['clase']['hora_fin'], 0, 5)) - CalculadoraFaltas::aMinutos($inicio);
        $hora = self::sumarMinutos($inicio, $this->r->entero("$clave|hora", 15, max(20, $duracion - 15)));
        $mayor = RetiroAnticipado::esMayorDeEdad($alumno['fecha_nacimiento'], $fecha) === true;
        $entrada = [
            'hora_retiro' => $hora,
            'motivo' => $this->r->elegir("$clave|motivo", self::MOTIVOS_RETIRO),
            'es_mayor_edad' => $mayor ? '1' : '0',
        ];
        if (!$mayor) {
            $tutor = $alumno['tutor'];
            if ($tutor && $this->r->si("$clave|tutor", 0.7)) {
                $entrada += ['adulto_nombre' => $tutor['nombre'], 'adulto_apellido' => $tutor['apellido'], 'adulto_dni' => $tutor['dni']];
                if ($this->r->si("$clave|obs", 0.3)) $entrada['observaciones'] = 'La familia avisó por mensaje antes de venir.';
            } else {
                $parentesco = $this->r->elegir("$clave|parentesco", NombresDemo::PARENTESCOS);
                $mujer = in_array($parentesco, ['abuela', 'tía', 'hermana mayor'], true);
                $joven = str_starts_with($parentesco, 'herman');
                $entrada += [
                    'adulto_nombre' => $this->r->elegir("$clave|nombre", $mujer ? NombresDemo::MADRES : NombresDemo::PADRES),
                    'adulto_apellido' => $parentesco === 'abuelo' || $joven ? $alumno['apellido'] : $this->r->elegir("$clave|apellido", NombresDemo::APELLIDOS),
                    'adulto_dni' => $this->dniLibre($joven ? $this->r->entero("$clave|nac", 1998, 2006) : $this->r->entero("$clave|nac", 1950, 1985), "$clave|dni"),
                    'observaciones' => 'Retira ' . ($mujer ? 'la' : 'el') . " $parentesco, " . ($mujer ? 'autorizada' : 'autorizado') . ' por la familia en la ficha.',
                ];
            }
        }
        [$datos, $error] = RetiroAnticipado::validar($entrada);
        if ($error !== null) throw new RuntimeException("Retiro inválido: $error");

        $this->reloj($fecha, $hora);
        $res = Asistencia::actualizarDetallesPreceptor($reg['id'],
            [$alumnoId => ['estado' => 'retirado_anticipado', 'hora_retiro' => $datos['hora_retiro']]],
            $reg['preceptor'], 'Retiro anticipado: ' . $datos['motivo']);
        if (!$res['ok']) throw new RuntimeException('No se pudo registrar el retiro.');
        $retiroId = RetiroAnticipado::crear($this->db, (int) $res['detalles'][$alumnoId], $alumnoId, $reg['id'], $fecha, $datos, $reg['preceptor']);
        AvisoAutomatico::retiro($retiroId, $reg['preceptor']);
    }

    // ------------------------------------------------------------------
    // Justificaciones
    // ------------------------------------------------------------------

    private const MOTIVOS_JUSTIFICACION = [
        'medica' => [
            'Tuvo fiebre y la pediatra indicó reposo. Adjunto el certificado.',
            'Gripe: el médico indicó dos días de reposo.',
            'Angina, estuvo con antibiótico y reposo.',
            'Turno con el traumatólogo por un esguince en el tobillo.',
            'Gastroenteritis, el médico de guardia indicó reposo.',
            'Control con el oftalmólogo, no llegaba a la escuela.',
        ],
        'personal' => [
            'Falleció un familiar y viajamos al interior.',
            'Problema familiar, no pudo asistir.',
            'Se quedó cuidando a su hermano menor que estaba enfermo.',
            'Mudanza de la familia ese día.',
        ],
        'academica' => [
            'Participó de las Olimpíadas de Matemática representando a la escuela.',
            'Rindió el examen internacional de inglés.',
            'Viajó con el club a un torneo provincial.',
        ],
        'otro' => [
            'Paro de colectivos: no tuvo cómo llegar a la escuela.',
            'Se inundó la calle por la tormenta y no pudimos salir.',
            'Corte de luz y agua en el barrio desde la noche anterior.',
        ],
    ];

    private const COMENTARIOS_RECHAZO = [
        'El certificado no corresponde a la fecha de la inasistencia.',
        'Falta el certificado médico. Pueden volver a enviarla con el certificado.',
        'El motivo informado no está contemplado como inasistencia justificada en el reglamento.',
        'La firma del certificado no se lee. Por favor acerquen el original a preceptoría.',
    ];

    private function diaDeEnvio(int $alumnoId, string $dia): ?string {
        return $this->diaHabil($dia, $this->r->ponderado("envio|$alumnoId|$dia", [0 => 30, 1 => 35, 2 => 20, 3 => 10, 4 => 5]));
    }

    private function diaDeResolucion(int $alumnoId, string $dia): ?string {
        $envio = $this->diaDeEnvio($alumnoId, $dia);
        return $envio ? $this->diaHabil($envio, $this->r->entero("resuelve|$alumnoId|$dia", 1, 5)) : null;
    }

    /** ¿El preceptor (o la familia) todavía puede tocar ese día? Mes actual o anterior y sin cierre. */
    private static function editableEn(string $diaRegistro, string $hoy): bool {
        [$a, $m] = array_map('intval', explode('-', substr($diaRegistro, 0, 7)));
        [$ah, $mh] = array_map('intval', explode('-', substr($hoy, 0, 7)));
        return CalculadoraFaltas::mesEditablePorPreceptor($a, $m, $ah, $mh, CierreMensual::estaCerrado($a, $m));
    }

    /** La familia envía justificaciones (a la noche) de ausencias de días anteriores o del mismo día. */
    private function enviarJustificaciones(string $fecha): void {
        $pos = $this->posDia[$fecha];
        $stmtDet = $this->db->prepare("SELECT da.id FROM detalles_asistencia da
                                       JOIN registros_asistencia reg ON reg.id = da.registro_id
                                       WHERE da.alumno_id = ? AND reg.fecha = ? AND da.estado = 'ausente' AND reg.estado != 'anulada'
                                       ORDER BY reg.hora_inicio, da.id");
        $stmtDup = $this->db->prepare("SELECT id FROM justificaciones WHERE detalle_id = ? AND estado IN ('pendiente', 'aprobada') LIMIT 1");
        $stmtIns = $this->db->prepare("INSERT INTO justificaciones (alumno_id, detalle_id, enviado_por, tipo, motivo, estado) VALUES (?, ?, ?, ?, ?, 'pendiente')");
        foreach ($this->alumnos as $aid => $alumno) {
            if (!$alumno['tutor']) continue;
            $p = self::PERFILES[$this->perfil($aid)];
            for ($k = 0; $k <= 4 && $pos - $k >= 0; $k++) {
                $dia = $this->dias[$pos - $k];
                if (!isset($this->planAusencias($aid)[$dia])) continue;
                if (!$this->r->si("justifica|$aid|$dia", $p['justifica'])) continue;
                if ($this->diaDeEnvio($aid, $dia) !== $fecha) continue;
                if (!self::editableEn($dia, $fecha)) continue;
                $stmtDet->execute([$aid, $dia]);
                $detalles = $stmtDet->fetchAll(PDO::FETCH_COLUMN);
                if (!$detalles) continue;
                $tipo = $this->r->ponderado("tipo-just|$aid|$dia", ['medica' => 62, 'personal' => 20, 'otro' => 10, 'academica' => 8]);
                $motivo = $this->r->elegir("motivo-just|$aid|$dia", self::MOTIVOS_JUSTIFICACION[$tipo]);
                $this->reloj($fecha, sprintf('%02d:%02d', $this->r->entero("hora-just|$aid|$dia", 18, 22), $this->r->entero("min-just|$aid|$dia", 0, 59)));
                $ultima = 0;
                foreach ($detalles as $detalleId) {
                    $stmtDup->execute([$detalleId]);
                    if ($stmtDup->fetchColumn()) continue;
                    $stmtIns->execute([$aid, $detalleId, $alumno['tutor']['id'], $tipo, $motivo]);
                    $ultima = (int) $this->db->lastInsertId();
                }
                // Un aviso por alumno y día a los preceptores del curso.
                if ($ultima) AvisoAutomatico::justificacionPendiente($ultima, $alumno['tutor']['id']);
            }
        }
    }

    /** El preceptor revisa las justificaciones pendientes de su curso (mes abierto). */
    private function resolverJustificaciones(string $fecha): void {
        $stmt = $this->db->prepare("SELECT j.id, j.alumno_id, da.registro_id, reg.fecha, reg.curso_id
                                    FROM justificaciones j
                                    JOIN detalles_asistencia da ON da.id = j.detalle_id
                                    JOIN registros_asistencia reg ON reg.id = da.registro_id
                                    WHERE j.estado = 'pendiente' AND reg.fecha >= ? AND reg.estado != 'anulada'
                                    ORDER BY reg.fecha, j.alumno_id, j.id");
        $stmt->execute([(new DateTimeImmutable($fecha))->modify('-70 days')->format('Y-m-d')]);
        $grupos = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $j) {
            $grupos[$j['alumno_id'] . '|' . $j['fecha']][] = $j;
        }
        foreach ($grupos as $lista) {
            $aid = (int) $lista[0]['alumno_id'];
            $dia = $lista[0]['fecha'];
            $decision = $this->r->ponderado("decision-just|$aid|$dia", ['aprobar' => 76, 'rechazar' => 19, 'olvidar' => 5]);
            if ($decision === 'olvidar') continue;
            $resuelve = $this->diaDeResolucion($aid, $dia);
            if ($resuelve === null || $resuelve > $fecha) continue;
            if (!self::editableEn($dia, $fecha)) continue; // queda para la Dirección
            $preceptor = $this->preceptorDelCurso((int) $lista[0]['curso_id']);
            $this->reloj($fecha, sprintf('%02d:%02d', $this->r->entero("hora-res|$aid|$dia", 9, 15), $this->r->entero("min-res|$aid|$dia", 0, 59)));
            foreach ($lista as $j) {
                if ($decision === 'aprobar') {
                    $comentario = $this->r->si("coment-ok|{$j['id']}", 0.3) ? 'Certificado recibido.' : null;
                    $this->db->prepare("UPDATE justificaciones SET estado = 'aprobada', revisado_por = ?, fecha_revision = NOW(), comentario_revisor = ? WHERE id = ?")
                        ->execute([$preceptor, $comentario, $j['id']]);
                    $res = Asistencia::actualizarDetallesPreceptor((int) $j['registro_id'], [$aid => 'justificado'], $preceptor, "Justificación #{$j['id']} aprobada.");
                    if (!$res['ok']) throw new RuntimeException('No se pudo aprobar la justificación.');
                } else {
                    $this->db->prepare("UPDATE justificaciones SET estado = 'rechazada', revisado_por = ?, fecha_revision = NOW(), comentario_revisor = ? WHERE id = ?")
                        ->execute([$preceptor, $this->r->elegir("coment-no|$aid|$dia", self::COMENTARIOS_RECHAZO), $j['id']]);
                }
            }
            AvisoAutomatico::justificacionResuelta((int) $lista[0]['id'], $preceptor);
            if ($decision === 'aprobar') NotificacionFaltas::verificarYNotificar($aid, $preceptor);
        }
    }

    /** La Dirección resuelve parte de las justificaciones que quedaron pendientes en meses cerrados. */
    private function justificacionesFueraDeTermino(string $fecha): void {
        $pendientes = $this->db->query("SELECT j.id, j.alumno_id, reg.fecha FROM justificaciones j
                                        JOIN detalles_asistencia da ON da.id = j.detalle_id
                                        JOIN registros_asistencia reg ON reg.id = da.registro_id
                                        WHERE j.estado = 'pendiente' AND reg.cierre_mensual_id IS NOT NULL AND reg.estado != 'anulada'
                                        ORDER BY reg.fecha, j.alumno_id, j.id")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pendientes as $j) {
            $aid = (int) $j['alumno_id'];
            $dia = $j['fecha'];
            if (!$this->r->si("ft|$aid|$dia", 0.75)) continue;
            $mes = (int) substr($dia, 5, 2);
            $cierre = $this->diaDeCierre($mes);
            $resuelve = $cierre ? $this->diaHabil($cierre, $this->r->entero("ft-dia|$aid|$dia", 3, 15)) : null;
            if ($resuelve === null || $resuelve > $fecha) continue;
            $aprobar = $this->r->si("ft-ok|$aid|$dia", 0.8);
            $this->reloj($fecha, sprintf('12:%02d', $this->r->entero("ft-min|{$j['id']}", 0, 59)));
            $r = Asistencia::resolverJustificacionFueraDeTermino((int) $j['id'], $aprobar, $this->u['directivo_demo'],
                $aprobar ? 'Se aprueba fuera de término: el certificado se presentó en secretaría.' : 'Se presentó después del cierre del mes y sin certificado.');
            if (!$r['ok']) throw new RuntimeException('Fuera de término: ' . ($r['error'] ?? ''));
        }
    }

    // ------------------------------------------------------------------
    // Cierres, correcciones y actas
    // ------------------------------------------------------------------

    /** El Admin cierra cada mes (marzo a octubre) el tercer día de clases del mes siguiente. */
    private function diaDeCierre(int $mes): ?string {
        if ($mes < 3 || $mes > 10) return null;
        $desde = sprintf('%04d-%02d-01', $this->ciclo, $mes + 1);
        $hasta = (new DateTimeImmutable($desde))->format('Y-m-t');
        return $this->cal->diasDeClase($desde, $hasta)[2] ?? null;
    }

    private function cierreDelDia(string $fecha): void {
        foreach (range(3, 10) as $mes) {
            if ($this->diaDeCierre($mes) !== $fecha || CierreMensual::estaCerrado($this->ciclo, $mes)) continue;
            $this->reloj($fecha, '10:' . sprintf('%02d', $this->r->entero("cierre-min|$mes", 5, 50)));
            $nombre = mb_strtolower(CierreMensual::nombreMes($mes));
            $r = CierreMensual::cerrar($this->ciclo, $mes, "Cierre de $nombre: tomas completas y justificaciones del mes revisadas por los preceptores.", $this->u['admin']);
            if (!$r['ok']) throw new RuntimeException('Cierre: ' . $r['error']);
        }
    }

    private const CORRECCIONES = [
        ['ausente', 'presente', 'El alumno estuvo presente: rindió la evaluación integradora ese día (consta en el acta del docente).'],
        ['ausente', 'presente', 'Error de carga: estaba en la salida educativa autorizada por la Dirección.'],
        ['ausente', 'justificado', 'Certificado médico presentado en secretaría después del cierre del mes.'],
        ['presente', 'ausente', 'Error de carga: el alumno no asistió ese día (lo confirmó el docente de la materia).'],
        ['llegada_tarde', 'presente', 'La llegada tarde fue por la demora del transporte escolar: se corrige a presente.'],
    ];

    /** Fechas en que la Dirección corrige registros de meses cerrados. */
    private const FECHAS_CORRECCIONES = ['2026-04-15', '2026-05-13', '2026-06-10', '2026-07-08', '2026-08-12',
                                         '2026-09-09', '2026-10-14', '2026-11-12', '2026-11-18', '2026-11-25'];

    private function correccionesDireccion(string $fecha): void {
        if (!in_array($fecha, self::FECHAS_CORRECCIONES, true)) return;
        for ($n = 0; $n < 2; $n++) {
            [$de, $a, $motivo] = $this->r->elegir("correccion|$fecha|$n", self::CORRECCIONES);
            $stmt = $this->db->prepare("SELECT da.registro_id, da.alumno_id FROM detalles_asistencia da
                                        JOIN registros_asistencia reg ON reg.id = da.registro_id
                                        WHERE reg.cierre_mensual_id IS NOT NULL AND reg.estado IN ('cerrada', 'modificada')
                                          AND da.estado = ? AND reg.fecha >= ?
                                          AND NOT EXISTS (SELECT 1 FROM justificaciones j WHERE j.detalle_id = da.id)
                                        ORDER BY da.id");
            $stmt->execute([$de, (new DateTimeImmutable($fecha))->modify('-75 days')->format('Y-m-d')]);
            $candidatos = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!$candidatos) continue;
            $c = $this->r->elegir("correccion-cual|$fecha|$n", $candidatos);
            $this->reloj($fecha, sprintf('11:%02d', 10 + 20 * $n));
            $directivo = $this->r->elegir("correccion-quien|$fecha|$n", [$this->u['directivo_demo'], $this->u['directora']]);
            if (!Asistencia::updateRegistro((int) $c['registro_id'], ['alumnos' => [(int) $c['alumno_id'] => $a]], $directivo, $motivo)) {
                throw new RuntimeException('No se pudo guardar la corrección.');
            }
        }
    }

    private const OBSERVACIONES_ACTA = [
        'Se citó a la familia y se firmó el acta en Dirección.',
        'Asistió la madre. Se acordó un seguimiento semanal con preceptoría.',
        'Asistió el padre. Se informó el régimen de asistencia y se firmó el acta.',
        'Se firmó el acta con el tutor. El alumno se compromete a regularizar la asistencia.',
        null,
    ];

    private function actas(string $fecha): void {
        $stmt = $this->db->prepare("SELECT n.alumno_id, MIN(n.created_at) AS creada FROM notificaciones n
                                    WHERE n.clave_dedup LIKE ? AND n.alumno_id IS NOT NULL
                                      AND NOT EXISTS (SELECT 1 FROM actas_inasistencia a WHERE a.alumno_id = n.alumno_id AND a.ciclo_lectivo = ?)
                                    GROUP BY n.alumno_id ORDER BY n.alumno_id");
        $umbral = (float) ConfiguracionSistema::getValor('alerta_faltas_acta', 20);
        $stmt->execute(['faltas:%:' . $this->ciclo . ':' . (int) $umbral, $this->ciclo]);
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $f) {
            $aid = (int) $f['alumno_id'];
            if (!$this->r->si("acta|$aid", 0.65)) continue;
            $dia = $this->diaHabil(substr($f['creada'], 0, 10), $this->r->entero("acta-dia|$aid", 2, 8));
            if ($dia === null || $dia > $fecha) continue;
            $this->reloj($fecha, sprintf('11:%02d', $this->r->entero("acta-min|$aid", 0, 59)));
            $this->db->prepare("INSERT INTO actas_inasistencia (alumno_id, ciclo_lectivo, umbral, realizada_por, observaciones) VALUES (?, ?, ?, ?, ?)")
                ->execute([$aid, $this->ciclo, $umbral, $this->r->elegir("acta-quien|$aid", [$this->u['directivo_demo'], $this->u['directora']]),
                           $this->r->elegir("acta-obs|$aid", self::OBSERVACIONES_ACTA)]);
        }
    }

    // ------------------------------------------------------------------
    // Comunicados y reemplazos
    // ------------------------------------------------------------------

    /** [fecha, título, texto, prioridad, destinatarios, vence] */
    private const COMUNICADOS = [
        ['2026-03-02', 'Bienvenida al ciclo lectivo 2026', 'Les damos la bienvenida a un nuevo ciclo lectivo. Recuerden revisar el horario de cada curso en el sistema y mantener actualizados los datos de contacto.', 'normal', 'todos', '2026-03-20'],
        ['2026-03-16', 'Horarios de contraturno', 'Desde esta semana empiezan las clases de taller en contraturno. Los horarios de cada curso están publicados en el sistema.', 'alta', 'alumno,padre_tutor', '2026-03-31'],
        ['2026-04-20', 'Reunión de familias de 1° año', 'El jueves 30 de abril a las 18 h es la reunión de familias de 1° año en el SUM de la escuela.', 'normal', 'padre_tutor', '2026-04-30'],
        ['2026-05-11', 'Jornada institucional: viernes 15 de mayo sin clases', 'El viernes 15 de mayo no hay clases por jornada institucional docente.', 'alta', 'todos', '2026-05-15'],
        ['2026-06-08', 'Campaña de vacunación antigripal', 'El hospital zonal vacuna en la escuela el 16 y 17 de junio. Las familias que quieran sumarse tienen que firmar la autorización.', 'normal', 'alumno,padre_tutor', '2026-06-17'],
        ['2026-07-06', 'Receso de invierno', 'El receso de invierno es del 20 al 31 de julio. Las clases vuelven el lunes 3 de agosto.', 'normal', 'todos', '2026-08-03'],
        ['2026-08-24', 'Feria de ciencias y proyectos técnicos', 'La feria de ciencias es el 17 de septiembre. Cada curso presenta un proyecto del taller.', 'normal', 'todos', '2026-09-17'],
        ['2026-09-28', 'Inscripción a mesas de examen', 'Hasta el 9 de octubre está abierta la inscripción a las mesas de examen de materias previas, en preceptoría.', 'alta', 'alumno,padre_tutor', '2026-10-09'],
        ['2026-10-26', 'Cierre de octubre y justificaciones', 'Recordamos que las justificaciones de octubre se cargan antes del cierre del mes. Después las resuelve la Dirección.', 'normal', 'preceptor', '2026-11-06'],
        ['2026-11-16', 'Entrega de boletines del tercer trimestre', 'La entrega de boletines del tercer trimestre es el viernes 18 de diciembre en el horario de cada turno.', 'normal', 'alumno,padre_tutor', '2026-12-18'],
        ['2026-11-30', 'Acto de colación de 7° año', 'El acto de colación de 7° año es el martes 22 de diciembre a las 18 h. Las familias están invitadas.', 'alta', 'todos', '2026-12-22'],
        ['2026-12-01', 'Asistencia de diciembre', 'Las tomas de asistencia de diciembre se cargan hasta el último día de clases. Revisen las justificaciones pendientes de noviembre.', 'normal', 'preceptor,directivo', null],
    ];

    private function comunicados(string $fecha, string $anterior): void {
        foreach (self::COMUNICADOS as $i => [$dia, $titulo, $texto, $prioridad, $destino, $vence]) {
            if ($dia <= $anterior || $dia > $fecha) continue;
            $this->reloj($dia, sprintf('08:%02d', 10 + $i));
            Comunicado::create([
                'creado_por' => $this->r->elegir("comunicado|$i", [$this->u['directivo_demo'], $this->u['directora'], $this->u['directivo']]),
                'titulo' => $titulo, 'contenido' => $texto, 'prioridad' => $prioridad,
                'rol_destino' => $destino, 'fecha_expiracion' => $vence ?? '',
            ]);
        }
    }

    /** [fecha, curso, reemplazante, motivo, cancelado] — titular: preceptor.demo. */
    private function reemplazosFijos(): array {
        return [
            ['2026-04-14', 1, $this->u['martin'], 'Capacitación docente en el distrito', false],
            ['2026-05-20', 15, $this->u['paula'], 'Trámite personal', false],
            ['2026-06-24', 1, $this->u['diego'], 'Licencia por enfermedad', false],
            ['2026-08-19', 15, $this->u['sofia'], 'Capacitación docente en el distrito', true],
            ['2026-09-23', 1, $this->u['valeria'], 'Mesa examinadora en otra escuela', false],
            ['2026-10-28', 15, $this->u['preceptor'], 'Licencia por examen', false],
            ['2026-11-19', 1, $this->u['paula'], 'Trámite personal', false],
        ];
    }

    /** El titular pide el reemplazo 3 días de clase antes y la Dirección lo asigna el día anterior. */
    private function reemplazosProgramados(string $fecha, string $anterior): void {
        foreach ($this->reemplazosFijos() as $i => [$dia, $cursoId, $reemplazante, $motivo, $cancelado]) {
            if (!$this->cal->hayClases($dia)) continue;
            $pedido = $this->diaHabil($dia, -3);
            $asigna = $this->diaHabil($dia, -1);
            if ($pedido > $anterior && $pedido <= $fecha) {
                $this->crearPedidoReemplazo($cursoId, $dia, $pedido, $motivo, 'normal');
            }
            if ($asigna > $anterior && $asigna <= $fecha) {
                $this->reloj($asigna, '09:15');
                if ($cancelado) {
                    $this->db->prepare("UPDATE reemplazos_preceptores SET estado = 'cancelado', notas = ? WHERE fecha = ? AND curso_id = ? AND estado = 'sin_asignar'")
                        ->execute(['Se suspendió la capacitación: el preceptor titular toma sus cursos.', $dia, $cursoId]);
                } else {
                    $this->db->prepare("UPDATE reemplazos_preceptores SET preceptor_reemplazante_id = ?, estado = 'asignado', asignado_por = ?, notas = ?
                                        WHERE fecha = ? AND curso_id = ? AND estado = 'sin_asignar'")
                        ->execute([$reemplazante, $this->u['directivo_demo'], 'Cubre todas las clases del turno.', $dia, $cursoId]);
                    $this->avisarReemplazo($cursoId, $dia);
                }
            }
        }
    }

    /** Aviso al reemplazante (uno por curso y día, AvisoAutomatico lo agrupa). */
    private function avisarReemplazo(int $cursoId, string $dia): void {
        $stmt = $this->db->prepare("SELECT id FROM reemplazos_preceptores WHERE fecha = ? AND curso_id = ? AND estado = 'asignado' ORDER BY id LIMIT 1");
        $stmt->execute([$dia, $cursoId]);
        $id = (int) $stmt->fetchColumn();
        if ($id) AvisoAutomatico::reemplazo($id, $this->u['directivo_demo']);
    }

    /** Un pedido por cada clase del turno principal del curso ese día (como lo genera el Preceptor). */
    private function crearPedidoReemplazo(int $cursoId, string $dia, string $pedido, string $motivo, string $prioridad): void {
        $this->reloj($pedido, '18:30');
        $curso = $this->cursos[$cursoId];
        $dow = (int) date('N', strtotime($dia));
        $stmt = $this->db->prepare("INSERT INTO reemplazos_preceptores (preceptor_titular_id, curso_id, materia_id, fecha, turno, motivo, prioridad, estado)
                                    VALUES (?, ?, ?, ?, ?, ?, ?, 'sin_asignar')");
        foreach ($this->horario[$cursoId][$dow] ?? [] as $clase) {
            if ($clase['turno'] !== $curso['turno_principal']) continue;
            $stmt->execute([$this->u['preceptor_demo'], $cursoId, $clase['materia_id'], $dia, $clase['turno'], $motivo, $prioridad]);
        }
    }

    /** Al terminar el día, los reemplazos asignados de ese día quedan realizados. */
    private function cerrarReemplazos(string $fecha): void {
        $this->reloj($fecha, '17:30');
        $this->db->prepare("UPDATE reemplazos_preceptores SET estado = 'realizado' WHERE fecha = ? AND estado = 'asignado'")->execute([$fecha]);
        // Un pedido que nadie asignó a tiempo se cancela.
        $this->db->prepare("UPDATE reemplazos_preceptores SET estado = 'cancelado', notas = 'No se asignó a tiempo: tomó la asistencia la preceptoría del turno.'
                            WHERE fecha = ? AND estado = 'sin_asignar'")->execute([$fecha]);
    }

    /** Un reemplazo vigente (próximo día de clases) y un pedido sin asignar, si no hay ninguno a futuro. */
    private function reemplazoVigente(): void {
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM reemplazos_preceptores WHERE fecha > ? AND estado IN ('asignado', 'sin_asignar')");
        $stmt->execute([$this->hasta]);
        if ((int) $stmt->fetchColumn() > 0) return;
        $proximo = $this->diaHabil($this->hasta, 1);
        $ayer = $this->diaHabil($proximo ?? $this->hasta, -1);
        if ($proximo === null || $ayer === null) return;
        $this->crearPedidoReemplazo(15, $proximo, $this->diaHabil($proximo, -2) ?? $ayer, 'Licencia por enfermedad', 'alta');
        $this->reloj($ayer, '16:40');
        $this->db->prepare("UPDATE reemplazos_preceptores SET preceptor_reemplazante_id = ?, estado = 'asignado', asignado_por = ?, notas = ?
                            WHERE fecha = ? AND curso_id = 15 AND estado = 'sin_asignar'")
            ->execute([$this->u['sofia'], $this->u['directivo_demo'], 'Cubre todas las clases del turno.', $proximo]);
        $this->avisarReemplazo(15, $proximo);
        $siguiente = $this->diaHabil($proximo, 2);
        if ($siguiente) $this->crearPedidoReemplazo(1, $siguiente, $ayer, 'Turno médico', 'urgente');
    }

    // ------------------------------------------------------------------
    // Mensajes y lecturas
    // ------------------------------------------------------------------

    private function enviar(int $conv, int $remitente, string $fecha, string $hora, string $texto): void {
        $this->reloj($fecha, $hora);
        Mensaje::enviarMensaje($conv, $remitente, $texto);
        Mensaje::marcarComoLeido($conv, $remitente);
    }

    private static function num(float $n): string {
        return $n == floor($n) ? (string) (int) $n : str_replace('.', ',', rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.'));
    }

    private function mensajes(string $fecha): void {
        // Familias con tutor aprobado: las de los cursos de preceptor.demo
        // escriben más seguido (es la cuenta que se usa para mostrar).
        $demo = [];
        $resto = [];
        foreach ($this->alumnosPorCurso as $c => $ids) {
            foreach ($ids as $aid) {
                if (!$this->alumnos[$aid]['tutor']) continue;
                if (in_array($c, self::CURSOS_PRECEPTOR_DEMO, true)) $demo[] = $aid; else $resto[] = $aid;
            }
        }
        for ($k = 0; $k < 2; $k++) {
            if (!$this->r->si("hilo-tp|$fecha|$k", 0.2)) continue;
            $lista = $this->r->si("hilo-tp-demo|$fecha|$k", 0.4) && $demo ? $demo : $resto;
            if (!$lista) continue;
            $aid = $this->r->elegir("hilo-tp-alumno|$fecha|$k", $lista);
            $this->hiloTutorPreceptor($aid, $this->preceptorDelCurso($this->alumnos[$aid]['curso_id']), $fecha, $k);
        }
        if ($this->r->si("hilo-ad|$fecha", 0.045)) $this->hiloAdminDirectivo($fecha);
        if ($this->r->si("hilo-ap|$fecha", 0.045)) $this->hiloAdminPreceptor($fecha);
    }

    private function hiloTutorPreceptor(int $aid, int $pre, string $fecha, int $k): void {
        $alumno = $this->alumnos[$aid];
        $tutor = $alumno['tutor']['id'];
        $n = explode(' ', $alumno['nombre'])[0];
        $conv = (int) Mensaje::crearConversacion([$tutor, $pre]);
        $clave = "tp|$fecha|$k";

        if (isset($this->planAusencias($aid)[$fecha])) {
            $this->enviar($conv, $pre, $fecha, '09:20', "Hola, buen día. $n hoy no vino a la escuela, ¿está todo bien?");
            $causa = $this->r->elegir("$clave|causa", ['Amaneció con fiebre', 'Se levantó con dolor de panza', 'Tuvo un turno médico temprano', 'Se levantó con mucha tos']);
            $this->enviar($conv, $tutor, $fecha, sprintf('10:%02d', $this->r->entero("$clave|m", 5, 55)), "Hola, sí, gracias por preguntar. $causa. Después mando la justificación.");
            $this->enviar($conv, $pre, $fecha, '11:05', 'Perfecto, gracias por avisar. ¡Que se mejore!');
            return;
        }

        $faltas = Reporte::getFaltasTotalAlumno($aid, $this->ciclo);
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM detalles_asistencia da JOIN registros_asistencia reg ON reg.id = da.registro_id
                                    WHERE da.alumno_id = ? AND da.estado IN ('llegada_tarde', 'ausente_con_presente') AND reg.fecha BETWEEN ? AND ?");
        $stmt->execute([$aid, $this->diaHabil($fecha, -10) ?? $fecha, $fecha]);
        $tardes = (int) $stmt->fetchColumn();
        $stmt = $this->db->prepare("SELECT MIN(reg.fecha) FROM justificaciones j JOIN detalles_asistencia da ON da.id = j.detalle_id
                                    JOIN registros_asistencia reg ON reg.id = da.registro_id WHERE j.alumno_id = ? AND j.estado = 'pendiente'");
        $stmt->execute([$aid]);
        $pendiente = $stmt->fetchColumn();

        $opciones = ['faltas', 'horario', 'retiro', 'reunion'];
        if ($tardes >= 2) $opciones = ['tardes', 'tardes', 'faltas'];
        if ($pendiente) $opciones[] = 'justificacion';
        $tema = $this->r->elegir("$clave|tema", $opciones);

        switch ($tema) {
            case 'tardes':
                $this->enviar($conv, $pre, $fecha, '10:30', "Hola, ¿cómo estás? Te escribo porque $n viene llegando tarde a primera hora. ¿Pasa algo?");
                $this->enviar($conv, $tutor, $fecha, '13:10', 'Hola, sí, perdón. Estamos complicados con el colectivo a la mañana. Vamos a salir más temprano.');
                $this->enviar($conv, $pre, $fecha, '13:40', 'Dale, gracias. Cualquier cosa avisame.');
                break;
            case 'justificacion':
                $f = date('d/m', strtotime($pendiente));
                $this->enviar($conv, $tutor, $fecha, '18:40', "Hola, mandé la justificación del $f por el sistema. ¿La pudieron ver?");
                $this->enviar($conv, $pre, $fecha, '19:25', 'Hola, sí, ya me llegó. La reviso en estos días.');
                break;
            case 'horario':
                $siguiente = $this->diaHabil($fecha, 1) ?? $fecha;
                $clases = $this->horario[$alumno['curso_id']][(int) date('N', strtotime($siguiente))] ?? [];
                $fin = $clases ? substr(max(array_column($clases, 'hora_fin')), 0, 5) : null;
                $this->enviar($conv, $tutor, $fecha, '20:05', 'Hola, buenas noches. ¿El próximo día de clases a qué hora salen?');
                $this->enviar($conv, $pre, $fecha, '20:50', $fin ? "Hola. Según el horario, terminan a las $fin." : 'Hola. Ese día no tienen clases.');
                $this->enviar($conv, $tutor, $fecha, '20:55', '¡Gracias!');
                break;
            case 'retiro':
                $this->enviar($conv, $tutor, $fecha, '08:05', "Buen día. Si algún día no llego, ¿puede retirar a $n la abuela? Ya está anotada en la ficha.");
                $this->enviar($conv, $pre, $fecha, '08:40', 'Buen día. Sí, que traiga el DNI y queda registrado en el retiro.');
                break;
            case 'reunion':
                $this->enviar($conv, $pre, $fecha, '11:00', "Hola, te recuerdo que el jueves a las 18 h es la reunión de familias de {$this->cursos[$alumno['curso_id']]['nombre']}, en el SUM.");
                $this->enviar($conv, $tutor, $fecha, '12:35', 'Gracias, ahí vamos a estar.');
                break;
            default: // faltas
                $this->enviar($conv, $tutor, $fecha, '19:30', "Hola, buenas tardes. ¿Me podés decir cuántas faltas lleva $n? Quiero estar al tanto.");
                $this->enviar($conv, $pre, $fecha, '20:10', 'Hola. Lleva ' . self::num($faltas) . ' faltas en lo que va del año. En el sistema las ves día por día, en Registro.');
                $this->enviar($conv, $tutor, $fecha, '20:15', 'Genial, gracias.');
        }
    }

    private function hiloAdminDirectivo(string $fecha): void {
        $admin = $this->u['admin'];
        $dir = $this->r->elegir("ad|$fecha|quien", $this->u['directivos']);
        $conv = (int) Mensaje::crearConversacion([$admin, $dir]);
        $mesAnterior = mb_strtolower(CierreMensual::nombreMes((int) date('n', strtotime("$fecha first day of last month"))));
        $temas = (int) substr($fecha, 5, 2) >= 4 ? ['cierre', 'pendientes', 'backup', 'usuarios'] : ['pendientes', 'backup', 'usuarios'];
        $tema = $this->r->elegir("ad|$fecha|tema", $temas);
        switch ($tema) {
            case 'cierre':
                $this->enviar($conv, $dir, $fecha, '09:10', "Hola, ¿cuándo cerramos $mesAnterior? Quiero revisar antes las justificaciones pendientes.");
                $this->enviar($conv, $admin, $fecha, '10:00', 'Hola. Lo cierro en los primeros días del mes. Si después aparece algo, lo corrigen desde Correcciones.');
                break;
            case 'pendientes':
                $this->enviar($conv, $dir, $fecha, '11:15', '¿Podés revisar si quedaron tomas sin cargar la semana pasada? Quiero ver bien el ausentismo por curso.');
                $this->enviar($conv, $admin, $fecha, '12:05', 'Ya lo revisé. Faltaba un módulo sin toma; ya le avisé al preceptor.');
                $this->enviar($conv, $dir, $fecha, '12:20', 'Gracias.');
                break;
            case 'backup':
                $this->enviar($conv, $admin, $fecha, '17:30', 'Aviso que esta tarde hago la copia de seguridad del sistema. Puede andar un poco más lento un rato.');
                $this->enviar($conv, $dir, $fecha, '17:45', 'Ok, gracias por avisar.');
                break;
            default:
                $this->enviar($conv, $dir, $fecha, '09:30', 'Aprobé las solicitudes de las familias nuevas. ¿Les llega el código de acceso?');
                $this->enviar($conv, $admin, $fecha, '10:20', 'Sí, les llega por email. Si alguno no lo recibe, le reseteo la contraseña desde Usuarios.');
        }
    }

    private function hiloAdminPreceptor(string $fecha): void {
        $admin = $this->u['admin'];
        $pre = $this->r->elegir("ap|$fecha|quien", array_merge([$this->u['preceptor_demo'], $this->u['preceptor_demo']], $this->u['preceptores_demo']));
        $conv = (int) Mensaje::crearConversacion([$admin, $pre]);
        $tema = $this->r->elegir("ap|$fecha|tema", ['clave', 'mes_cerrado', 'alumno_nuevo']);
        switch ($tema) {
            case 'clave':
                $this->enviar($conv, $pre, $fecha, '08:20', 'Hola, buen día. No me acuerdo la contraseña, ¿me la podés resetear?');
                $this->enviar($conv, $admin, $fecha, '08:45', 'Listo, ya está. Al entrar te va a pedir una nueva.');
                $this->enviar($conv, $pre, $fecha, '09:05', '¡Gracias! Ya pude entrar.');
                break;
            case 'mes_cerrado':
                $this->enviar($conv, $pre, $fecha, '10:05', 'Buen día. Me equivoqué en una toma del mes pasado y ya no la puedo editar. ¿Qué hago?');
                $this->enviar($conv, $admin, $fecha, '10:40', 'Buen día. Como el mes está cerrado, la corrige la Dirección desde Correcciones. Pasales el detalle.');
                break;
            default:
                $this->enviar($conv, $pre, $fecha, '14:20', 'Hola, en la toma no me aparece un alumno que empezó esta semana. ¿Lo pueden matricular?');
                $this->enviar($conv, $admin, $fecha, '15:00', 'Hola. Lo tiene que aprobar la Dirección desde Solicitudes; ya les avisé.');
        }
    }

    /** Lecturas de mensajes y de alertas, con una demora que depende de cada persona. */
    private function lecturas(string $fecha): void {
        $finDia = (new DateTimeImmutable("$fecha 23:59:59"))->format('Y-m-d H:i:s');
        // Mensajes: el destinatario abre la conversación horas o días después.
        $pend = $this->db->query("SELECT cp.conversacion_id, cp.usuario_id, MIN(m.id) AS mensaje_id, MIN(m.created_at) AS desde
                                  FROM conversacion_participantes cp
                                  JOIN mensajes m ON m.conversacion_id = cp.conversacion_id AND m.remitente_id != cp.usuario_id
                                       AND (cp.ultimo_leido IS NULL OR m.created_at > cp.ultimo_leido)
                                  GROUP BY cp.id ORDER BY cp.id")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($pend as $p) {
            $horas = $this->r->ponderado("leer|{$p['mensaje_id']}|{$p['usuario_id']}", [1 => 35, 3 => 25, 9 => 20, 22 => 12, 50 => 8]);
            $leido = (new DateTimeImmutable($p['desde']))->modify("+$horas hours +" . $this->r->entero("leer-min|{$p['mensaje_id']}", 0, 50) . ' minutes');
            if ($leido->format('Y-m-d H:i:s') > $finDia) continue;
            $this->reloj($leido->format('Y-m-d'), $leido->format('H:i:s'));
            Mensaje::marcarComoLeido((int) $p['conversacion_id'], (int) $p['usuario_id']);
        }

        // Alertas y avisos (los de mensajes se leen al abrir el chat): algunos no se leen nunca.
        $stmt = $this->db->prepare("SELECT n.id, n.usuario_destino_id, n.rol_destino, n.created_at FROM notificaciones n
                                    WHERE n.tipo IN ('alerta', 'aviso') AND n.usuario_destino_id IS NOT NULL AND n.created_at >= ?
                                      AND n.clave_dedup NOT LIKE 'msg:%'
                                      AND NOT EXISTS (SELECT 1 FROM notificaciones_leidas nl WHERE nl.notificacion_id = n.id AND nl.usuario_id = n.usuario_destino_id)
                                    ORDER BY n.id");
        $stmt->execute([(new DateTimeImmutable($fecha))->modify('-12 days')->format('Y-m-d')]);
        $ins = $this->db->prepare("INSERT IGNORE INTO notificaciones_leidas (notificacion_id, usuario_id, leida_en) VALUES (?, ?, ?)");
        $nunca = ['alumno' => 0.4, 'padre_tutor' => 0.15, 'preceptor' => 0.3, 'directivo' => 0.1, 'admin' => 0.1];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $n) {
            if ($this->r->si("alerta-nunca|{$n['id']}", $nunca[$n['rol_destino']] ?? 0.2)) continue;
            $horas = $this->r->ponderado("alerta-leer|{$n['id']}", [1 => 30, 4 => 25, 12 => 20, 30 => 15, 72 => 10]);
            $leida = (new DateTimeImmutable($n['created_at']))->modify("+$horas hours")->format('Y-m-d H:i:s');
            if ($leida > $finDia) continue;
            $ins->execute([$n['id'], $n['usuario_destino_id'], $leida]);
        }
    }

    /**
     * Cada destinatario lee los comunicados horas o días después de
     * publicados; algunos no los abren nunca. Las cuentas demo (Lucas,
     * Carlos y los preceptores de prueba) leyeron los de hace más de 10
     * días y tienen sin leer los más nuevos.
     */
    private function lecturasComunicados(): void {
        $finDia = "{$this->hasta} 23:59:59";
        $limiteDemo = (new DateTimeImmutable($this->hasta))->modify('-10 days')->format('Y-m-d 00:00:00');
        $demo = [$this->u['lucas'], $this->u['carlos'], $this->u['preceptor_demo'], $this->u['preceptor']];
        $comunicados = $this->db->query("SELECT id, rol_destino, COALESCE(publicado_en, created_at) AS publicado FROM notificaciones
                                         WHERE tipo = 'comunicado' AND activo = 1 ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        $usuarios = $this->db->query("SELECT id, rol FROM usuarios WHERE estado = 'activo' AND rol IN ('alumno', 'padre_tutor', 'preceptor')")->fetchAll(PDO::FETCH_ASSOC);
        $ins = $this->db->prepare("INSERT IGNORE INTO notificaciones_leidas (notificacion_id, usuario_id, leida_en) VALUES (?, ?, ?)");
        $lee = ['alumno' => 0.55, 'padre_tutor' => 0.7, 'preceptor' => 0.85];
        $this->db->beginTransaction();
        foreach ($comunicados as $c) {
            $roles = explode(',', $c['rol_destino']);
            foreach ($usuarios as $u) {
                if (!in_array('todos', $roles, true) && !in_array($u['rol'], $roles, true)) continue;
                $uid = (int) $u['id'];
                if (in_array($uid, $demo, true)) {
                    if ($c['publicado'] >= $limiteDemo) continue;
                } elseif (!$this->r->si("com-lee|{$c['id']}|$uid", $lee[$u['rol']])) {
                    continue;
                }
                $horas = $this->r->ponderado("com-horas|{$c['id']}|$uid", [2 => 35, 8 => 25, 20 => 20, 48 => 12, 96 => 8]);
                $leida = (new DateTimeImmutable($c['publicado']))->modify("+$horas hours")->format('Y-m-d H:i:s');
                if ($leida > $finDia) continue;
                $ins->execute([$c['id'], $uid, $leida]);
            }
        }
        $this->db->commit();
    }

    /**
     * Comunicado publicado el último día de la demo para alumnos y familias,
     * que todavía nadie leyó (para mostrar cómo llega como notificación).
     */
    private function comunicadoDelDia(): void {
        $titulo = 'Credencial escolar obligatoria';
        $stmt = $this->db->prepare("SELECT COUNT(*) FROM notificaciones WHERE tipo = 'comunicado' AND titulo = ?");
        $stmt->execute([$titulo]);
        if ((int) $stmt->fetchColumn() > 0) return;
        $this->reloj($this->hasta, '07:45');
        Comunicado::create([
            'creado_por' => $this->u['directivo_demo'],
            'titulo' => $titulo,
            'contenido' => "Desde el lunes, para entrar a la escuela hay que mostrar la credencial escolar en la puerta.\n\n"
                . "Quien no la tenga o la haya perdido, que pase por Preceptoría en el recreo para tramitarla: lleva 2 días hábiles.\n\n"
                . "Las familias pueden consultar dudas por Mensajes con el preceptor del curso.",
            'prioridad' => 'alta',
            'rol_destino' => 'alumno,padre_tutor',
            'fecha_expiracion' => (new DateTimeImmutable($this->hasta))->modify('+14 days')->format('Y-m-d'),
        ]);
    }

    // ------------------------------------------------------------------
    // Solicitudes recientes y final
    // ------------------------------------------------------------------

    /** Cuentas que esperan aprobación (de los últimos días) y algunas rechazadas. */
    private function crearSolicitudesRecientes(): void {
        $id = self::ID_EXTRA;
        $cursos = array_keys($this->cursos);
        // Alumnos que se registraron en los últimos días.
        for ($i = 0; $i < 3; $i++) {
            $clave = "pendiente|$i";
            $dia = $this->diaHabil($this->hasta, -$this->r->entero("$clave|dia", 0, 6)) ?? $this->hasta;
            $this->reloj($dia, sprintf('%02d:%02d', $this->r->entero("$clave|h", 17, 22), $this->r->entero("$clave|m", 0, 59)));
            $mujer = $this->r->si("$clave|g", 0.4);
            $nombre = $this->r->elegir("$clave|n", $mujer ? NombresDemo::ALUMNAS : NombresDemo::ALUMNOS);
            $apellido = $this->r->elegir("$clave|a", NombresDemo::APELLIDOS);
            $this->db->prepare("INSERT INTO usuarios (id, nombre, apellido, email, password_hash, rol, estado, primer_acceso)
                                VALUES (?, ?, ?, ?, ?, 'alumno', 'pendiente', 0)")
                ->execute([$id, $nombre, $apellido, $this->emailLibre($nombre, $apellido, self::DOMINIO_ALUMNOS), $this->hashPassword]);
            $this->db->prepare("INSERT INTO solicitudes_acceso (usuario_id, tipo, estado, datos_extra) VALUES (?, 'alumno', 'pendiente', ?)")
                ->execute([$id, json_encode(['curso_id' => $this->r->elegir("$clave|c", $cursos)])]);
            $id++;
        }
        // Alumnos rechazados (cuenta duplicada o fuera de la nómina).
        $motivos = ['Ya tiene una cuenta activa con otro email.', 'No figura en la nómina de inscriptos del curso indicado.'];
        foreach (['2026-04-08', '2026-08-26'] as $i => $dia) {
            if ($dia > $this->hasta) continue;
            $clave = "rechazado|$i";
            $this->reloj($dia, '19:40');
            $nombre = $this->r->elegir("$clave|n", NombresDemo::ALUMNOS);
            $apellido = $this->r->elegir("$clave|a", NombresDemo::APELLIDOS);
            $this->db->prepare("INSERT INTO usuarios (id, nombre, apellido, email, password_hash, rol, estado, primer_acceso)
                                VALUES (?, ?, ?, ?, ?, 'alumno', 'rechazado', 0)")
                ->execute([$id, $nombre, $apellido, $this->emailLibre($nombre, $apellido, self::DOMINIO_ALUMNOS), $this->hashPassword]);
            $this->db->prepare("INSERT INTO solicitudes_acceso (usuario_id, tipo, estado, datos_extra) VALUES (?, 'alumno', 'pendiente', ?)")
                ->execute([$id, json_encode(['curso_id' => $this->r->elegir("$clave|c", $cursos)])]);
            $sol = (int) $this->db->lastInsertId();
            $this->reloj($this->diaHabil($dia, 2) ?? $dia, '10:15');
            $this->db->prepare("UPDATE solicitudes_acceso SET estado = 'rechazado', revisado_por = ?, fecha_revision = NOW(), motivo_rechazo = ? WHERE id = ?")
                ->execute([$this->u['directivo_demo'], $motivos[$i], $sol]);
            $id++;
        }
        // Segundo adulto que pide vincularse: pendientes recientes y algunos rechazados.
        $candidatos = array_values(array_filter(array_keys($this->alumnos), fn($a) => $a >= self::ID_ALUMNOS && $this->alumnos[$a]['tutor']));
        foreach (['pendiente', 'pendiente', 'pendiente', 'pendiente', 'rechazado', 'rechazado'] as $i => $estado) {
            $clave = "vinc|$i";
            $aid = $this->r->elegir("$clave|alumno", $candidatos);
            $alumno = $this->alumnos[$aid];
            $relacion = $alumno['tutor']['relacion'] === 'padre' ? 'madre' : 'padre';
            $mujer = $relacion === 'madre';
            $nombre = $this->r->elegir("$clave|n", $mujer ? NombresDemo::MADRES : NombresDemo::PADRES);
            $apellido = $relacion === 'padre' ? $alumno['apellido'] : $this->r->elegir("$clave|a", NombresDemo::APELLIDOS);
            $dni = $this->dniLibre($this->r->entero("$clave|nac", 1972, 1990), "$clave|dni");
            $email = $this->emailLibre($nombre, $apellido, self::DOMINIO_FAMILIAS);
            $dia = $estado === 'pendiente'
                ? ($this->diaHabil($this->hasta, -$this->r->entero("$clave|dia", 0, 8)) ?? $this->hasta)
                : ($i === 4 ? '2026-05-18' : '2026-09-14');
            if ($dia > $this->hasta) continue;
            $this->reloj($dia, sprintf('%02d:%02d', $this->r->entero("$clave|h", 14, 21), $this->r->entero("$clave|m", 0, 59)));
            $this->db->prepare("INSERT INTO usuarios (id, nombre, apellido, dni, email, password_hash, rol, estado, primer_acceso)
                                VALUES (?, ?, ?, ?, ?, ?, 'padre_tutor', 'pendiente', 1)")
                ->execute([$id, $nombre, $apellido, $dni, $email, $this->hashPassword]);
            $this->db->prepare("INSERT INTO vinculaciones (padre_tutor_id, alumno_id, relacion, estado) VALUES (?, ?, ?, 'pendiente')")
                ->execute([$id, $aid, $relacion]);
            $datos = ['alumno_id' => $aid, 'relacion' => $relacion, 'nombre' => $nombre, 'apellido' => $apellido,
                      'dni' => $dni, 'email' => $email, 'telefono' => null, 'tutor_existente' => false];
            $this->db->prepare("INSERT INTO solicitudes_acceso (usuario_id, tipo, estado, datos_extra) VALUES (?, 'vinculacion_padre', 'pendiente', ?)")
                ->execute([$id, json_encode($datos, JSON_UNESCAPED_UNICODE)]);
            $sol = (int) $this->db->lastInsertId();
            if ($estado === 'rechazado') {
                $this->reloj($this->diaHabil($dia, 2) ?? $dia, '11:30');
                $this->db->prepare("UPDATE solicitudes_acceso SET estado = 'rechazado', revisado_por = ?, fecha_revision = NOW(), motivo_rechazo = ? WHERE id = ?")
                    ->execute([$this->u['directivo_demo'], 'Los datos del adulto no coinciden con la ficha de inscripción del alumno.', $sol]);
                $this->db->prepare("UPDATE vinculaciones SET estado = 'rechazado' WHERE padre_tutor_id = ?")->execute([$id]);
                $this->db->prepare("UPDATE usuarios SET estado = 'rechazado' WHERE id = ?")->execute([$id]);
                AvisoAutomatico::vinculacion($sol, $aid, $id, false, 'Los datos del adulto no coinciden con la ficha de inscripción del alumno.', $this->u['directivo_demo']);
            }
            $id++;
        }
    }

    private function limpiezaFinal(): void {
        $this->db->exec("SET timestamp = DEFAULT");
        // El log de actividad y el registro de backups de la demo quedan vacíos.
        $this->db->exec("DELETE FROM log_actividad");
        $this->db->exec("DELETE FROM backups_registro");
        $this->db->exec("ALTER TABLE log_actividad AUTO_INCREMENT = 1");
        $this->db->exec("ALTER TABLE backups_registro AUTO_INCREMENT = 1");
    }

    // ------------------------------------------------------------------
    // Resumen
    // ------------------------------------------------------------------

    private function contar(string $sql, array $p = []): float {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($p);
        return (float) $stmt->fetchColumn();
    }

    /** Tablas con datos de la demo (para la huella y el tamaño). */
    public const TABLAS_DEMO = ['usuarios', 'alumno_cursos', 'vinculaciones', 'solicitudes_acceso', 'preceptor_cursos',
        'registros_asistencia', 'detalles_asistencia', 'resumen_asistencia_diaria', 'auditoria_asistencias',
        'historial_cambios_asistencia', 'justificaciones', 'retiros_anticipados', 'actas_inasistencia', 'cierres_mensuales',
        'notificaciones', 'notificaciones_leidas', 'conversaciones', 'conversacion_participantes', 'mensajes',
        'reemplazos_preceptores', 'configuracion_sistema', 'log_actividad', 'backups_registro'];

    private function resumen(int $diasNuevos): array {
        $c = $this->ciclo;
        $faltasPorAlumno = $this->db->query("SELECT ac.alumno_id, COALESCE(SUM(r.faltas_total), 0) AS f FROM alumno_cursos ac
                                             LEFT JOIN resumen_asistencia_diaria r ON r.alumno_id = ac.alumno_id AND YEAR(r.fecha) = $c
                                             WHERE ac.ciclo_lectivo = $c GROUP BY ac.alumno_id")->fetchAll(PDO::FETCH_KEY_PAIR);
        $tramo = fn($min) => count(array_filter($faltasPorAlumno, fn($f) => (float) $f >= $min));
        $ausencias = $this->contar("SELECT COUNT(*) FROM (SELECT DISTINCT da.alumno_id, reg.fecha FROM detalles_asistencia da
                                    JOIN registros_asistencia reg ON reg.id = da.registro_id WHERE da.estado IN ('ausente', 'justificado')) x");
        $justificadas = $this->contar("SELECT COUNT(*) FROM (SELECT DISTINCT j.alumno_id, reg.fecha FROM justificaciones j
                                       JOIN detalles_asistencia da ON da.id = j.detalle_id JOIN registros_asistencia reg ON reg.id = da.registro_id) x");

        // Tamaño aproximado del SQL: largo de cada fila como texto.
        $bytes = 0;
        foreach (self::TABLAS_DEMO as $t) {
            $cols = $this->db->query("SELECT GROUP_CONCAT(CONCAT('COALESCE(`', COLUMN_NAME, '`, ''NULL'')') SEPARATOR ',') FROM information_schema.COLUMNS
                                      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = '$t'")->fetchColumn();
            $bytes += (int) $this->contar("SELECT COALESCE(SUM(LENGTH(CONCAT_WS(',', $cols)) + 12), 0) FROM `$t`");
        }

        $huella = [];
        foreach (self::TABLAS_DEMO as $t) {
            $fila = $this->db->query("CHECKSUM TABLE `$t`")->fetch(PDO::FETCH_NUM);
            $huella[] = $t . ':' . $fila[1];
        }

        return [
            'dias_generados' => $diasNuevos,
            'hasta' => $this->hasta,
            'alumnos' => (int) $this->contar("SELECT COUNT(*) FROM alumno_cursos WHERE ciclo_lectivo = ? AND estado = 'activo'", [$c]),
            'cursos_con_alumnos' => (int) $this->contar("SELECT COUNT(DISTINCT curso_id) FROM alumno_cursos WHERE ciclo_lectivo = ?", [$c]),
            'tutores' => (int) $this->contar("SELECT COUNT(DISTINCT padre_tutor_id) FROM vinculaciones WHERE estado = 'aprobado'"),
            'tutores_con_2_hijos' => (int) $this->contar("SELECT COUNT(*) FROM (SELECT padre_tutor_id FROM vinculaciones WHERE estado = 'aprobado' GROUP BY padre_tutor_id HAVING COUNT(*) >= 2) x"),
            'vinculaciones_pendientes' => (int) $this->contar("SELECT COUNT(*) FROM vinculaciones WHERE estado = 'pendiente'"),
            'vinculaciones_rechazadas' => (int) $this->contar("SELECT COUNT(*) FROM vinculaciones WHERE estado = 'rechazado'"),
            'solicitudes_pendientes' => (int) $this->contar("SELECT COUNT(*) FROM solicitudes_acceso WHERE estado = 'pendiente'"),
            'dias_con_clase' => (int) $this->contar("SELECT COUNT(DISTINCT fecha) FROM registros_asistencia WHERE estado != 'anulada'"),
            'primer_dia' => $this->db->query("SELECT MIN(fecha) FROM registros_asistencia")->fetchColumn(),
            'ultimo_dia' => $this->db->query("SELECT MAX(fecha) FROM registros_asistencia")->fetchColumn(),
            'registros' => (int) $this->contar("SELECT COUNT(*) FROM registros_asistencia"),
            'detalles' => (int) $this->contar("SELECT COUNT(*) FROM detalles_asistencia"),
            'resumenes' => (int) $this->contar("SELECT COUNT(*) FROM resumen_asistencia_diaria"),
            'bloques_sin_toma' => (int) $this->contar("SELECT COUNT(*) FROM (SELECT DISTINCT curso_id, fecha, turno FROM resumen_asistencia_diaria WHERE sin_toma = 1) x"),
            'faltas' => round($this->contar("SELECT COALESCE(SUM(faltas_total), 0) FROM resumen_asistencia_diaria"), 2),
            'dias_de_ausencia' => (int) $ausencias,
            'dias_justificados' => (int) $justificadas,
            'alumnos_10' => $tramo(10), 'alumnos_20' => $tramo(20), 'alumnos_28' => $tramo(28),
            'max_faltas' => $faltasPorAlumno ? max(array_map('floatval', $faltasPorAlumno)) : 0,
            'tardes' => (int) $this->contar("SELECT COUNT(*) FROM detalles_asistencia WHERE estado = 'llegada_tarde'"),
            'ausente_con_presente' => (int) $this->contar("SELECT COUNT(*) FROM detalles_asistencia WHERE estado = 'ausente_con_presente'"),
            'retiros' => (int) $this->contar("SELECT COUNT(*) FROM retiros_anticipados"),
            'justificaciones' => $this->db->query("SELECT estado, COUNT(*) FROM justificaciones GROUP BY estado ORDER BY estado")->fetchAll(PDO::FETCH_KEY_PAIR),
            'justificaciones_mes_cerrado' => count(Asistencia::justificacionesPendientesMesCerrado(1000)),
            'alertas' => (int) $this->contar("SELECT COUNT(*) FROM notificaciones WHERE tipo = 'alerta'"),
            'actas' => (int) $this->contar("SELECT COUNT(*) FROM actas_inasistencia"),
            'cierres' => $this->db->query("SELECT mes FROM cierres_mensuales WHERE anio = $c ORDER BY mes")->fetchAll(PDO::FETCH_COLUMN),
            'correcciones' => (int) $this->contar("SELECT COUNT(*) FROM registros_asistencia WHERE estado = 'modificada'"),
            'conversaciones' => (int) $this->contar("SELECT COUNT(*) FROM conversaciones"),
            'mensajes' => (int) $this->contar("SELECT COUNT(*) FROM mensajes"),
            'comunicados' => (int) $this->contar("SELECT COUNT(*) FROM notificaciones WHERE tipo = 'comunicado'"),
            'comunicados_vigentes' => count(Comunicado::vigentesPara(null)),
            'reemplazos' => $this->db->query("SELECT estado, COUNT(*) FROM reemplazos_preceptores GROUP BY estado ORDER BY estado")->fetchAll(PDO::FETCH_KEY_PAIR),
            'log_actividad' => (int) $this->contar("SELECT COUNT(*) FROM log_actividad"),
            'emails_fuera_de_dominio' => (int) $this->contar("SELECT COUNT(*) FROM usuarios WHERE email NOT LIKE '%@eest1.edu.ar'
                                                               AND email NOT LIKE '%@" . self::DOMINIO_ALUMNOS . "' AND email NOT LIKE '%@" . self::DOMINIO_FAMILIAS . "'"),
            'tamano_estimado_mb' => round($bytes / 1048576, 1),
            'huella' => substr(md5(implode('|', $huella)), 0, 12),
            'a_confirmar' => $this->cal->aConfirmar(),
            'segundos' => (int) round(microtime(true) - $this->inicioReloj),
        ];
    }
}
