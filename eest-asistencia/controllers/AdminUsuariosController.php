<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../models/Matricula.php';
require_once __DIR__ . '/../models/SolicitudPassword.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

class AdminUsuariosController {
    public static function index() {
        require_role('admin');
        $filters = [
            'rol' => input('rol', ''),
            'estado' => input('estado', ''),
            'busqueda' => input('busqueda', '')
        ];
        
        // Nunca mandar al HTML el hash de la contraseña ni los tokens (la
        // vista serializa cada fila a JSON para los modales): solo si tiene
        // contraseña o todavía no la creó.
        $usuarios = array_map(
            fn($u) => ['sin_password' => $u['password_hash'] === null]
                + array_diff_key($u, ['password_hash' => null, 'token_recuperacion' => null, 'token_expiracion' => null, 'intentos_codigo' => null]),
            Usuario::getAll($filters)
        );
        
        // Curso vigente de cada alumno (ciclo lectivo actual), para mostrarlo
        // y poder corregirlo desde el modal de edición (H4).
        $ciclo = Matricula::cicloLectivoActual();
        $db = Database::getConnection();
        $stmtM = $db->prepare("SELECT alumno_id, curso_id FROM alumno_cursos WHERE ciclo_lectivo = ? AND estado = 'activo'");
        $stmtM->execute([$ciclo]);
        $cursoPorAlumno = [];
        foreach ($stmtM->fetchAll(PDO::FETCH_ASSOC) as $m) $cursoPorAlumno[(int) $m['alumno_id']] = (int) $m['curso_id'];
        $cursos = Matricula::cursosActivos();
        $etiquetas = [];
        foreach ($cursos as $c) $etiquetas[(int) $c['id']] = $c['etiqueta'];
        // Pedidos de "¿Olvidaste tu clave?" pendientes: esas filas se ven
        // resaltadas en amarillo, primero, con "Aceptar cambio de contraseña".
        $pendientesPassword = SolicitudPassword::pendientesPorUsuario();
        foreach ($usuarios as &$u) {
            $u['solicitud_password_id'] = $pendientesPassword[(int) $u['id']] ?? null;
            if ($u['rol'] === 'alumno') {
                $u['curso_id'] = $cursoPorAlumno[(int) $u['id']] ?? null;
                $u['curso_label'] = $u['curso_id'] ? ($etiquetas[$u['curso_id']] ?? 'Curso inactivo') : null;
            }
        }
        unset($u);
        usort($usuarios, fn($a, $b) => (int) ($b['solicitud_password_id'] !== null) <=> (int) ($a['solicitud_password_id'] !== null));

        // Llegó desde la notificación: el usuario de esa solicitud.
        $resaltarUsuarioId = null;
        $solicitudResaltada = (int) input('solicitud_password', 0);
        if ($solicitudResaltada > 0) {
            $sol = SolicitudPassword::getById($solicitudResaltada);
            $resaltarUsuarioId = $sol ? (int) $sol['usuario_id'] : null;
        }

        // Alumnos activos para vincular a un Padre/Tutor nuevo.
        $alumnosParaVincular = [];
        foreach ($db->query("SELECT id, nombre, apellido FROM usuarios WHERE rol = 'alumno' AND estado = 'activo' ORDER BY apellido, nombre")->fetchAll(PDO::FETCH_ASSOC) as $a) {
            $cursoId = $cursoPorAlumno[(int) $a['id']] ?? null;
            $alumnosParaVincular[] = [
                'id' => (int) $a['id'],
                'nombre' => $a['apellido'] . ', ' . $a['nombre'],
                'curso' => $cursoId ? ($etiquetas[$cursoId] ?? '') : '',
            ];
        }

        $stats = [
            'total' => Usuario::countAll(),
            'alumnos' => Usuario::countByRol('alumno'),
            'preceptores' => Usuario::countByRol('preceptor'),
            'padres_tutores' => Usuario::countByRol('padre_tutor'),
            'activos' => Usuario::countByEstado('activo')
        ];

        return [
            'usuarios' => $usuarios,
            'stats' => $stats,
            'filters' => $filters,
            'cursos' => $cursos,
            'ciclo' => $ciclo,
            'alumnosParaVincular' => $alumnosParaVincular,
            'resaltarUsuarioId' => $resaltarUsuarioId,
        ];
    }

    /** Roles que el Admin puede asignar al crear o editar un usuario. */
    public const ROLES = ['admin', 'directivo', 'preceptor', 'alumno', 'padre_tutor'];
    private const RELACIONES = ['padre', 'madre', 'tutor'];

    /**
     * Crea un usuario SIN contraseña: la crea el propio usuario la primera
     * vez que pone su email en el login ("Creá tu contraseña"). Alumno: se
     * matricula en el curso elegido. Padre/Tutor: se vincula (aprobado) con
     * los hijos elegidos.
     */
    public static function create() {
        require_role('admin');

        if (!is_post()) {
            return ['success' => false, 'message' => 'Método no permitido'];
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $data = [
            'nombre' => trim((string) input('nombre', '')),
            'apellido' => trim((string) input('apellido', '')),
            'dni' => trim((string) input('dni', '')),
            'email' => strtolower(trim((string) input('email', ''))),
            'telefono' => trim((string) input('telefono', '')),
            'rol' => (string) input('rol', ''),
            'estado' => input('estado', 'activo') === 'inactivo' ? 'inactivo' : 'activo',
        ];
        $cursoId = (int) input('curso_id', 0);
        $hijos = array_values(array_unique(array_filter(array_map('intval', (array) ($_POST['hijos'] ?? [])))));
        $relacion = (string) input('relacion', 'tutor');

        // Validaciones
        $errors = [];

        if ($data['nombre'] === '') $errors[] = 'El nombre es obligatorio';
        if ($data['apellido'] === '') $errors[] = 'El apellido es obligatorio';
        if ($data['email'] === '') $errors[] = 'El email es obligatorio';
        elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'El email no es válido';
        if (!in_array($data['rol'], self::ROLES, true)) $errors[] = 'Elegí un rol válido';

        // Los alumnos no llevan DNI (usuarios.dni es solo para adultos).
        if ($data['rol'] === 'alumno') {
            $data['dni'] = null;
        } elseif ($data['dni'] === '') {
            $errors[] = 'El DNI es obligatorio';
        }

        $curso = null;
        if ($data['rol'] === 'alumno') {
            $curso = $cursoId > 0 ? Matricula::cursoActivo($cursoId) : null;
            if (!$curso) $errors[] = 'Elegí el curso del alumno';
        }

        $db = Database::getConnection();
        if ($data['rol'] === 'padre_tutor') {
            if (!in_array($relacion, self::RELACIONES, true)) $relacion = 'tutor';
            if ($hijos) {
                $marcas = implode(',', array_fill(0, count($hijos), '?'));
                $stmt = $db->prepare("SELECT COUNT(*) FROM usuarios WHERE id IN ($marcas) AND rol = 'alumno' AND estado = 'activo'");
                $stmt->execute($hijos);
                if ((int) $stmt->fetchColumn() !== count($hijos)) $errors[] = 'Alguno de los hijos elegidos no es un alumno activo';
            }
        } else {
            $hijos = [];
        }

        if (!empty($errors)) {
            flash('errors', $errors);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $adminId = (int) $_SESSION['usuario_id'];
        try {
            $db->beginTransaction();
            $nuevoId = (int) Usuario::create($data);
            if ($curso) {
                Matricula::matricular($db, $nuevoId, (int) $curso['id']);
            }
            foreach ($hijos as $alumnoId) {
                $db->prepare("INSERT INTO vinculaciones (padre_tutor_id, alumno_id, relacion, estado, aprobado_por, fecha_aprobacion)
                              VALUES (?, ?, ?, 'aprobado', ?, NOW())")
                   ->execute([$nuevoId, $alumnoId, $relacion, $adminId]);
            }
            $db->commit();
        } catch (PDOException $e) {
            if ($db->inTransaction()) $db->rollBack();
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                flash('errors', ['El email ya está registrado']);
            } else {
                flash('errors', ['Error al crear el usuario']);
            }
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $detalle = $curso ? ' en ' . Matricula::etiqueta($curso) : ($hijos ? ', vinculado con ' . count($hijos) . ' hijo(s)' : '');
        LogActividad::registrar(
            $adminId,
            'CREAR_USUARIO',
            "Creó el usuario \"{$data['apellido']}, {$data['nombre']}\" (rol {$data['rol']}){$detalle}, sin contraseña",
            'usuarios',
            $nuevoId,
            null,
            $data + ($curso ? ['curso_id' => (int) $curso['id']] : []) + ($hijos ? ['hijos' => $hijos, 'relacion' => $relacion] : [])
        );
        flash('success', 'Usuario creado. La primera vez que ingrese con su email va a crear su contraseña.');
        redirect('index.php?page=admin/usuarios');
    }

    public static function update() {
        require_role('admin');

        if (!is_post()) {
            return ['success' => false, 'message' => 'Método no permitido'];
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $id = input('id', 0);
        if (!$id) {
            flash('errors', ['ID de usuario inválido']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $anterior = Usuario::getById($id);
        if (!$anterior) {
            flash('errors', ['Usuario no encontrado']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $data = [];
        if (!empty(input('nombre'))) $data['nombre'] = input('nombre');
        if (!empty(input('apellido'))) $data['apellido'] = input('apellido');
        if (!empty(input('dni'))) $data['dni'] = input('dni');
        if (!empty(input('email'))) $data['email'] = input('email');
        if (input('telefono') !== '') $data['telefono'] = input('telefono');
        if (!empty(input('rol'))) $data['rol'] = input('rol');
        if (!empty(input('estado'))) $data['estado'] = input('estado');
        if (isset($data['rol']) && !in_array($data['rol'], self::ROLES, true)) {
            flash('errors', ['Rol inválido']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        // Curso del alumno (ciclo lectivo actual). Solo aplica si el usuario
        // es alumno; el curso tiene que existir y estar activo.
        $cursoNuevo = null;
        $cursoIdInput = (int) input('curso_id', 0);
        if ($anterior['rol'] === 'alumno' && ($data['rol'] ?? 'alumno') === 'alumno' && $cursoIdInput > 0) {
            $cursoNuevo = Matricula::cursoActivo($cursoIdInput);
            if (!$cursoNuevo) {
                flash('errors', ['El curso elegido no existe o no está activo']);
                redirect('index.php?page=admin/usuarios');
                return;
            }
        }

        try {
            Usuario::update($id, $data);
            if ($cursoNuevo) {
                $db = Database::getConnection();
                $resultado = Matricula::matricular($db, (int) $id, (int) $cursoNuevo['id']);
                if ($resultado['accion'] !== 'sin_cambios') {
                    LogActividad::registrar(
                        $_SESSION['usuario_id'],
                        'CAMBIAR_CURSO_ALUMNO',
                        "Matriculó a \"{$anterior['apellido']}, {$anterior['nombre']}\" (ID $id) en " . Matricula::etiqueta($cursoNuevo),
                        'alumno_cursos',
                        (int) $id,
                        ['curso_id' => $resultado['curso_anterior']],
                        ['curso_id' => (int) $cursoNuevo['id'], 'ciclo_lectivo' => Matricula::cicloLectivoActual()]
                    );
                }
            }
            if (!empty($data)) {
                LogActividad::registrar(
                    $_SESSION['usuario_id'],
                    'ACTUALIZAR_USUARIO',
                    "Actualizó el usuario \"{$anterior['apellido']}, {$anterior['nombre']}\" (ID $id)",
                    'usuarios',
                    (int) $id,
                    array_intersect_key($anterior, $data),
                    $data
                );
            }
            flash('success', 'Usuario actualizado exitosamente');
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                flash('errors', ['El email ya está registrado']);
            } else {
                flash('errors', ['Error al actualizar el usuario']);
            }
        }

        redirect('index.php?page=admin/usuarios');
    }

    /**
     * "Aceptar cambio de contraseña": aprueba la solicitud de "¿Olvidaste tu
     * clave?". El usuario, al poner su email en el login, elige la nueva.
     * La notificación queda leída para todos los Admin.
     */
    public static function aceptarRestablecimiento() {
        require_role('admin');
        if (!is_post() || !verify_csrf_token((string) input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }
        $solicitudId = (int) input('solicitud_id', 0);
        $solicitud = SolicitudPassword::getById($solicitudId);
        $usuario = $solicitud ? Usuario::getById((int) $solicitud['usuario_id']) : null;
        if (!$solicitud || !$usuario) {
            flash('errors', ['La solicitud no existe.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }
        if (!SolicitudPassword::aprobar($solicitudId, (int) $_SESSION['usuario_id'])) {
            flash('errors', ['Esa solicitud ya fue aceptada.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }
        SolicitudPassword::marcarAvisoLeido($solicitudId);
        LogActividad::registrar($_SESSION['usuario_id'], 'ACEPTAR_RESTABLECER_PASSWORD',
            "Aceptó el cambio de contraseña de \"{$usuario['apellido']}, {$usuario['nombre']}\" (ID {$usuario['id']})",
            'solicitudes_password', $solicitudId, ['estado' => 'pendiente'], ['estado' => 'aprobada']);
        flash('success', "Cambio de contraseña aceptado. {$usuario['nombre']} {$usuario['apellido']} ya puede elegir una contraseña nueva poniendo su email en el inicio de sesión.");
        redirect('index.php?page=admin/usuarios');
    }

    public static function toggleEstado() {
        require_role('admin');

        if (!is_post()) {
            return ['success' => false, 'message' => 'Método no permitido'];
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $id = input('id', 0);
        if (!$id) {
            flash('errors', ['ID de usuario inválido']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $usuario = Usuario::getById($id);
        if (!$usuario) {
            flash('errors', ['Usuario no encontrado']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $nuevoEstado = $usuario['estado'] === 'activo' ? 'inactivo' : 'activo';
        Usuario::update($id, ['estado' => $nuevoEstado]);
        $mensaje = $nuevoEstado === 'activo' ? 'activado' : 'desactivado';
        LogActividad::registrar(
            $_SESSION['usuario_id'],
            $nuevoEstado === 'activo' ? 'ACTIVAR_USUARIO' : 'DESACTIVAR_USUARIO',
            "Usuario \"{$usuario['apellido']}, {$usuario['nombre']}\" (ID $id) $mensaje",
            'usuarios',
            (int) $id,
            ['estado' => $usuario['estado']],
            ['estado' => $nuevoEstado]
        );
        flash('success', "Usuario $mensaje exitosamente");
        redirect('index.php?page=admin/usuarios');
    }

    public static function delete() {
        require_role('admin');

        if (!is_post()) {
            return ['success' => false, 'message' => 'Método no permitido'];
        }
        if (!verify_csrf_token(input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $id = input('id', 0);
        if (!$id) {
            flash('errors', ['ID de usuario inválido']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        if ($id == $_SESSION['usuario_id']) {
            flash('errors', ['No puedes eliminar tu propio usuario']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $usuario = Usuario::getById($id);
        if (!$usuario) {
            flash('errors', ['Usuario no encontrado']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        try {
            Usuario::delete($id);
            LogActividad::registrar(
                $_SESSION['usuario_id'],
                'ELIMINAR_USUARIO',
                "Eliminó el usuario \"{$usuario['apellido']}, {$usuario['nombre']}\" (ID $id, rol {$usuario['rol']})",
                'usuarios',
                (int) $id,
                array_diff_key($usuario, ['password_hash' => null]),
                null
            );
            flash('success', 'Usuario eliminado exitosamente');
        } catch (PDOException $e) {
            flash('errors', ['Error al eliminar el usuario']);
        }

        redirect('index.php?page=admin/usuarios');
    }
}
