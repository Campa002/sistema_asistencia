<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Usuario.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../models/Matricula.php';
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
        
        // Nunca mandar al HTML el hash de la contraseña ni el código de
        // primer acceso (la vista serializa cada fila a JSON para los modales).
        $usuarios = array_map(
            fn($u) => array_diff_key($u, ['password_hash' => null, 'token_recuperacion' => null, 'token_expiracion' => null, 'intentos_codigo' => null]),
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
        foreach ($usuarios as &$u) {
            if ($u['rol'] === 'alumno') {
                $u['curso_id'] = $cursoPorAlumno[(int) $u['id']] ?? null;
                $u['curso_label'] = $u['curso_id'] ? ($etiquetas[$u['curso_id']] ?? 'Curso inactivo') : null;
            }
        }
        unset($u);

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
        ];
    }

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
            'nombre' => input('nombre', ''),
            'apellido' => input('apellido', ''),
            'dni' => input('dni', ''),
            'email' => input('email', ''),
            'telefono' => input('telefono', ''),
            'rol' => input('rol', ''),
            'estado' => input('estado', 'activo'),
            'password' => input('password', '')
        ];

        // Validaciones
        $errors = [];

        if (empty($data['nombre'])) $errors[] = 'El nombre es obligatorio';
        if (empty($data['apellido'])) $errors[] = 'El apellido es obligatorio';
        if (empty($data['email'])) $errors[] = 'El email es obligatorio';
        if (empty($data['password'])) $errors[] = 'La contraseña es obligatoria';
        if (empty($data['rol'])) $errors[] = 'El rol es obligatorio';
        if (!in_array($data['rol'], ['admin', 'directivo', 'preceptor'])) {
            $errors[] = 'Rol inválido';
        }

        if (!empty($errors)) {
            flash('errors', $errors);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        try {
            $nuevoId = Usuario::create($data);
            LogActividad::registrar(
                $_SESSION['usuario_id'],
                'CREAR_USUARIO',
                "Creó el usuario \"{$data['apellido']}, {$data['nombre']}\" (rol {$data['rol']})",
                'usuarios',
                (int) $nuevoId,
                null,
                array_diff_key($data, ['password' => null])
            );
            flash('success', 'Usuario creado exitosamente');
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'Duplicate entry')) {
                flash('errors', ['El email ya está registrado']);
            } else {
                flash('errors', ['Error al crear el usuario']);
            }
        }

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
        if (!empty(input('password'))) {
            // Una contraseña puesta por el Admin es provisoria: el usuario
            // la tiene que cambiar en el próximo ingreso.
            $data['password'] = input('password');
            $data['primer_acceso'] = 1;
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
            if (isset($data['password'])) {
                LogActividad::registrar($_SESSION['usuario_id'], 'RESTABLECER_PASSWORD',
                    "Asignó una contraseña provisoria a \"{$anterior['apellido']}, {$anterior['nombre']}\" (ID $id)",
                    'usuarios', (int) $id, null, ['primer_acceso' => 1]);
            }
            $camposSinPassword = array_diff_key($data, ['password' => null, 'primer_acceso' => null]);
            if (!empty($camposSinPassword)) {
                LogActividad::registrar(
                    $_SESSION['usuario_id'],
                    'ACTUALIZAR_USUARIO',
                    "Actualizó el usuario \"{$anterior['apellido']}, {$anterior['nombre']}\" (ID $id)",
                    'usuarios',
                    (int) $id,
                    array_intersect_key($anterior, $camposSinPassword),
                    $camposSinPassword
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
     * Restablece la contraseña de un usuario que la olvidó: genera una
     * provisoria, la muestra una sola vez al Admin y obliga al usuario a
     * cambiarla en el próximo ingreso (primer_acceso = 1).
     */
    public static function restablecerPassword() {
        require_role('admin');
        if (!is_post() || !verify_csrf_token((string) input('csrf_token', ''))) {
            flash('errors', ['Token de seguridad inválido. Recargue la página e intente nuevamente.']);
            redirect('index.php?page=admin/usuarios');
            return;
        }
        $id = (int) input('id', 0);
        $usuario = Usuario::getById($id);
        if (!$usuario) {
            flash('errors', ['Usuario no encontrado']);
            redirect('index.php?page=admin/usuarios');
            return;
        }
        if ($id === (int) $_SESSION['usuario_id']) {
            flash('errors', ['Para cambiar tu propia contraseña usá "Mi perfil".']);
            redirect('index.php?page=admin/usuarios');
            return;
        }

        $provisoria = self::generarPasswordProvisoria();
        $db = Database::getConnection();
        $db->prepare("UPDATE usuarios SET password_hash = ?, primer_acceso = 1, token_recuperacion = NULL, token_expiracion = NULL, intentos_codigo = 0 WHERE id = ?")
           ->execute([password_hash($provisoria, PASSWORD_DEFAULT), $id]);
        LogActividad::registrar($_SESSION['usuario_id'], 'RESTABLECER_PASSWORD',
            "Restableció la contraseña de \"{$usuario['apellido']}, {$usuario['nombre']}\" (ID $id): contraseña provisoria nueva",
            'usuarios', $id, null, ['primer_acceso' => 1]);

        // Se muestra una sola vez (el flash se borra al leerlo).
        flash('password_provisoria', [
            'nombre' => trim($usuario['nombre'] . ' ' . $usuario['apellido']),
            'email' => $usuario['email'],
            'password' => $provisoria,
        ]);
        redirect('index.php?page=admin/usuarios');
    }

    /** Contraseña provisoria legible: 10 caracteres sin letras ni números que se confundan. */
    private static function generarPasswordProvisoria(): string {
        $alfabeto = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $max = strlen($alfabeto) - 1;
        do {
            $clave = '';
            for ($i = 0; $i < 10; $i++) {
                $clave .= $alfabeto[random_int(0, $max)];
            }
        } while (!preg_match('/\d/', $clave) || !preg_match('/[a-z]/', $clave) || !preg_match('/[A-Z]/', $clave));
        return $clave;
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
