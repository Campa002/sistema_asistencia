<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Curso.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../models/Matricula.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

class AdminCursosController {
    /** Turnos de la escuela (los mismos que acepta la tabla cursos). */
    public const TURNOS = ['mañana' => 'Mañana', 'tarde' => 'Tarde', 'vespertino' => 'Vespertino'];

    /** ¿La especialidad es el Ciclo Básico (1° a 3° año)? */
    public static function esCicloBasico(array $especialidad): bool {
        $nombre = mb_strtolower(trim((string) $especialidad['nombre']));
        return strtr($nombre, ['á' => 'a']) === 'ciclo basico';
    }

    /**
     * Reglas de un curso: año 1° a 7°, turno mañana, tarde o vespertino,
     * de 1° a 3° solo Ciclo Básico y de 4° a 7° nunca Ciclo Básico, y el
     * ciclo lectivo no puede pasar del ciclo en curso.
     */
    private static function erroresDeCurso(array $c): array {
        $errores = [];
        $anio = (int) $c['anio'];
        if ($anio < 1 || $anio > 7) $errores[] = 'El año tiene que ser de 1° a 7°';
        if (!isset(self::TURNOS[$c['turno']])) $errores[] = 'El turno tiene que ser mañana, tarde o vespertino';
        $especialidad = null;
        foreach (Curso::getEspecialidades() as $esp) {
            if ((string) $esp['id'] === (string) $c['especialidad_id']) $especialidad = $esp;
        }
        if (!$especialidad) {
            $errores[] = 'Elegí una especialidad válida';
        } elseif ($anio >= 1 && $anio <= 3 && !self::esCicloBasico($especialidad)) {
            $errores[] = 'De 1° a 3° año la especialidad es Ciclo Básico';
        } elseif ($anio >= 4 && self::esCicloBasico($especialidad)) {
            $errores[] = 'De 4° a 7° año no se puede elegir Ciclo Básico';
        }
        $ciclo = (int) $c['ciclo_lectivo'];
        $maximo = Matricula::cicloLectivoActual();
        if ($ciclo > $maximo) $errores[] = "El ciclo lectivo no puede ser posterior a $maximo";
        elseif ($ciclo < 2000) $errores[] = 'El ciclo lectivo no es válido';
        return $errores;
    }

    public static function index() {
        require_role('admin');
        $filters = [
            'anio' => input('anio', ''),
            'turno' => input('turno', ''),
            'especialidad_id' => input('especialidad_id', ''),
            'estado' => input('estado', ''),
            'busqueda' => input('busqueda', '')
        ];
        
        $cursos = Curso::getAll($filters);
        $especialidades = Curso::getEspecialidades();
        
        $stats = [
            'total' => Curso::countAll(),
            'activos' => Curso::countByEstado('activo'),
            'inactivos' => Curso::countByEstado('inactivo')
        ];

        $cursoSeleccionado = null;
        $alumnosCurso = [];
        $curso_id = input('curso_id', 0);
        if ($curso_id) {
            $cursoSeleccionado = Curso::getById($curso_id);
            if ($cursoSeleccionado) {
                $alumnosCurso = Curso::getAlumnosByCursoId($curso_id, $cursoSeleccionado['ciclo_lectivo']);
            }
        }

        return [
            'cursos' => $cursos,
            'especialidades' => $especialidades,
            'stats' => $stats,
            'filters' => $filters,
            'cursoSeleccionado' => $cursoSeleccionado,
            'alumnosCurso' => $alumnosCurso
        ];
    }

    public static function create() {
        require_role('admin');

        if (!is_post()) {
            return ['success' => false, 'message' => 'Método no permitido'];
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/cursos');
            return;
        }

        $data = [
            'anio' => input('anio', ''),
            'division' => input('division', ''),
            'turno' => input('turno', ''),
            'especialidad_id' => input('especialidad_id', ''),
            'aula' => input('aula', ''),
            'ciclo_lectivo' => input('ciclo_lectivo', date('Y')),
            'estado' => input('estado', 'activo')
        ];

        // Validaciones
        $errors = [];
        if (empty($data['anio'])) $errors[] = 'El año es obligatorio';
        if (empty($data['division'])) $errors[] = 'La división es obligatoria';
        if (empty($data['turno'])) $errors[] = 'El turno es obligatorio';
        if (empty($data['especialidad_id'])) $errors[] = 'La especialidad es obligatoria';
        if (empty($data['ciclo_lectivo'])) $errors[] = 'El ciclo lectivo es obligatorio';
        if (empty($errors)) $errors = self::erroresDeCurso($data);

        if (!empty($errors)) {
            flash('errors', $errors);
            redirect('index.php?page=admin/cursos');
            return;
        }

        try {
            $nuevoId = Curso::create($data);
            LogActividad::registrar(
                $_SESSION['usuario_id'],
                'CREAR_CURSO',
                "Creó el curso {$data['anio']}° \"{$data['division']}\" (turno {$data['turno']})",
                'cursos',
                (int) $nuevoId,
                null,
                $data
            );
            flash('success', 'Curso creado exitosamente');
        } catch (PDOException $e) {
            flash('errors', ['Error al crear el curso']);
        }

        redirect('index.php?page=admin/cursos');
    }

    public static function update() {
        require_role('admin');

        if (!is_post()) {
            return ['success' => false, 'message' => 'Método no permitido'];
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/cursos');
            return;
        }

        $id = input('id', 0);
        if (!$id) {
            flash('errors', ['ID de curso inválido']);
            redirect('index.php?page=admin/cursos');
            return;
        }

        $anterior = Curso::getById($id);
        if (!$anterior) {
            flash('errors', ['Curso no encontrado']);
            redirect('index.php?page=admin/cursos');
            return;
        }

        $data = [];
        if (!empty(input('anio'))) $data['anio'] = input('anio');
        if (!empty(input('division'))) $data['division'] = input('division');
        if (!empty(input('turno'))) $data['turno'] = input('turno');
        if (!empty(input('especialidad_id'))) $data['especialidad_id'] = input('especialidad_id');
        if (input('aula') !== '') $data['aula'] = input('aula');
        if (!empty(input('ciclo_lectivo'))) $data['ciclo_lectivo'] = input('ciclo_lectivo');
        if (!empty(input('estado'))) $data['estado'] = input('estado');

        $errors = self::erroresDeCurso($data + $anterior);
        if ($errors) {
            flash('errors', $errors);
            redirect('index.php?page=admin/cursos');
            return;
        }

        try {
            Curso::update($id, $data);
            if (!empty($data)) {
                LogActividad::registrar(
                    $_SESSION['usuario_id'],
                    'ACTUALIZAR_CURSO',
                    "Actualizó el curso {$anterior['anio']}° \"{$anterior['division']}\" (ID $id)",
                    'cursos',
                    (int) $id,
                    array_intersect_key($anterior, $data),
                    $data
                );
            }
            flash('success', 'Curso actualizado exitosamente');
        } catch (PDOException $e) {
            flash('errors', ['Error al actualizar el curso']);
        }

        redirect('index.php?page=admin/cursos');
    }

    public static function toggleEstado() {
        require_role('admin');

        if (!is_post()) {
            return ['success' => false, 'message' => 'Método no permitido'];
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/cursos');
            return;
        }

        $id = input('id', 0);
        if (!$id) {
            flash('errors', ['ID de curso inválido']);
            redirect('index.php?page=admin/cursos');
            return;
        }

        $curso = Curso::getById($id);
        if (!$curso) {
            flash('errors', ['Curso no encontrado']);
            redirect('index.php?page=admin/cursos');
            return;
        }

        if ($curso['estado'] === 'activo') {
            $nuevoEstado = 'inactivo';
        } else {
            $nuevoEstado = 'activo';
        }
        Curso::update($id, ['estado' => $nuevoEstado]);
        LogActividad::registrar(
            $_SESSION['usuario_id'],
            $nuevoEstado === 'activo' ? 'ACTIVAR_CURSO' : 'DESACTIVAR_CURSO',
            "Curso {$curso['anio']}° \"{$curso['division']}\" (ID $id) pasó a estado $nuevoEstado",
            'cursos',
            (int) $id,
            ['estado' => $curso['estado']],
            ['estado' => $nuevoEstado]
        );

        if ($nuevoEstado === 'activo') {
            flash('success', 'Curso activado exitosamente');
        } else {
            flash('success', 'Curso desactivado exitosamente');
        }

        redirect('index.php?page=admin/cursos');
    }
}
