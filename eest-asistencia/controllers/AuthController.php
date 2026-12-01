<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

class AuthController {

    public static function login(): void {
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            $_SESSION['error'] = 'La página de ingreso venció. Volvé a intentarlo.';
            redirect('index.php?page=login');
        }
        $email    = trim(input('email', ''));
        $password = input('password', '');

        if (empty($email) || empty($password)) {
            $_SESSION['error'] = 'Completá todos los campos.';
            redirect('index.php?page=login');
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            $_SESSION['error'] = 'Email o contraseña incorrectos.';
            redirect('index.php?page=login');
        }

        if (!password_verify($password, $user['password_hash'])) {
            $_SESSION['error'] = 'Email o contraseña incorrectos.';
            redirect('index.php?page=login');
        }

        if ($user['estado'] === 'pendiente') {
            $_SESSION['error'] = 'Tu cuenta está pendiente de aprobación.';
            redirect('index.php?page=login');
        }

        if ($user['estado'] === 'inactivo' || $user['estado'] === 'rechazado') {
            $_SESSION['error'] = 'Tu cuenta no está activa. Contactá al administrador.';
            redirect('index.php?page=login');
        }

        // Login exitoso — guardar sesión
        login_user($user);

        // Personal creado por el Admin con contraseña provisoria: tiene que
        // reemplazarla antes de entrar a su panel (el router lo obliga).
        if ((int)$user['primer_acceso'] === 1) {
            redirect('index.php?page=cambiar_password_inicial');
        }

        // Redirigir según rol
        redirect_by_role();
    }

    /**
     * Cierra la sesión. Solo por POST (lo garantiza index.php) y con token
     * CSRF válido: si el token no coincide, vuelve al panel sin cerrar
     * nada (evita que otra página cierre la sesión del usuario).
     */
    public static function logout(): void {
        if (is_logged_in() && !verify_csrf_token((string) input('csrf_token', ''))) {
            redirect_by_role();
        }
        logout_user();
        redirect('index.php?page=login');
    }

    /**
     * Registro público del alumno (reglas_del_sistema.md §4): nombre,
     * apellido, email, contraseña y curso (que define año, división, turno y
     * especialidad). No se pide DNI ni datos del Padre/Tutor (eso se carga
     * después desde "Asignar Padre/Tutor"). La cuenta queda pendiente hasta
     * que el Directivo la aprueba.
     */
    public static function registerAlumno(): void {
        require_once __DIR__ . '/../models/Matricula.php';
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            $_SESSION['error'] = 'El formulario venció. Volvé a completarlo.';
            redirect('index.php?page=register_alumno');
        }
        $nombre          = trim((string) input('nombre', ''));
        $apellido        = trim((string) input('apellido', ''));
        $email           = strtolower(trim((string) input('email', '')));
        $password        = (string) input('password', '');
        $password_confirm= (string) input('password_confirm', '');
        $curso_id        = (int) input('curso_id', 0);

        if ($nombre === '' || $apellido === '' || $email === '' || $password === '' || !$curso_id) {
            $_SESSION['error'] = 'Completá todos los campos obligatorios.';
            redirect('index.php?page=register_alumno');
        }

        if (mb_strlen($nombre) > 100 || mb_strlen($apellido) > 100) {
            $_SESSION['error'] = 'El nombre y el apellido pueden tener hasta 100 caracteres.';
            redirect('index.php?page=register_alumno');
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = 'El email no es válido.';
            redirect('index.php?page=register_alumno');
        }

        if (strlen($password) < 8) {
            $_SESSION['error'] = 'La contraseña debe tener al menos 8 caracteres.';
            redirect('index.php?page=register_alumno');
        }

        if ($password !== $password_confirm) {
            $_SESSION['error'] = 'Las contraseñas no coinciden.';
            redirect('index.php?page=register_alumno');
        }

        $db = Database::getConnection();

        if (!Matricula::cursoActivo($curso_id, $db)) {
            $_SESSION['error'] = 'Elegí un curso válido de la lista.';
            redirect('index.php?page=register_alumno');
        }

        // Verificar email único
        $check = $db->prepare("SELECT id FROM usuarios WHERE email = ? LIMIT 1");
        $check->execute([$email]);
        if ($check->fetch()) {
            $_SESSION['error'] = 'Ese email ya está registrado.';
            redirect('index.php?page=register_alumno');
        }

        try {
            $db->beginTransaction();

            $hash = password_hash($password, PASSWORD_DEFAULT);
            $db->prepare("INSERT INTO usuarios (nombre, apellido, email, password_hash, rol, estado, primer_acceso) VALUES (?, ?, ?, ?, 'alumno', 'pendiente', 0)")
               ->execute([$nombre, $apellido, $email, $hash]);
            $uid = (int)$db->lastInsertId();

            // Solicitud de acceso: el curso elegido queda en datos_extra y se
            // usa para matricular al aprobar (el Directivo puede corregirlo).
            $db->prepare("INSERT INTO solicitudes_acceso (usuario_id, tipo, estado, datos_extra) VALUES (?, 'alumno', 'pendiente', ?)")
               ->execute([$uid, json_encode(['curso_id' => $curso_id])]);

            $db->commit();

            $_SESSION['success'] = 'Solicitud enviada. El directivo revisará tu cuenta.';
            redirect('index.php?page=login');

        } catch (Exception $e) {
            $db->rollBack();
            $_SESSION['error'] = 'Error al registrar. Intentá de nuevo.';
            redirect('index.php?page=register_alumno');
        }
    }

    /**
     * Primer acceso del Padre/Tutor (pantalla pública, sin sesión).
     * El tutor no tiene contraseña: la crea acá demostrando que conoce su
     * email, su DNI (cargado por el alumno) y el código de 6 dígitos que
     * generó el Directivo al aprobar la vinculación. Con solo el email no se
     * puede (hallazgo H2). El código se invalida al usarlo y se bloquea tras
     * 5 intentos fallidos (CodigoAcceso::MAX_INTENTOS); además hay un límite
     * por sesión para frenar intentos repetidos desde el mismo navegador.
     */
    public static function primerAcceso(): void {
        require_once __DIR__ . '/../models/CodigoAcceso.php';
        require_once __DIR__ . '/../models/LogActividad.php';

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            $_SESSION['error'] = 'La sesión del formulario venció. Volvé a intentarlo.';
            redirect('index.php?page=primer_acceso');
        }

        $ahora = time();
        $bloqueadoHasta = (int) ($_SESSION['primer_acceso_bloqueo'] ?? 0);
        if ($bloqueadoHasta > $ahora) {
            $minutos = (int) ceil(($bloqueadoHasta - $ahora) / 60);
            $_SESSION['error'] = "Demasiados intentos. Esperá $minutos minuto(s) antes de volver a probar.";
            redirect('index.php?page=primer_acceso');
        }

        $email            = strtolower(trim((string) input('email', '')));
        $dni              = trim((string) input('dni', ''));
        $codigo           = preg_replace('/\D/', '', (string) input('codigo', ''));
        $password         = (string) input('password', '');
        $password_confirm = (string) input('password_confirm', '');

        if ($email === '' || $dni === '' || $codigo === '' || $password === '' || $password_confirm === '') {
            $_SESSION['error'] = 'Completá todos los campos.';
            redirect('index.php?page=primer_acceso');
        }
        if (strlen($codigo) !== 6) {
            $_SESSION['error'] = 'El código tiene 6 dígitos.';
            redirect('index.php?page=primer_acceso');
        }
        if (strlen($password) < 8) {
            $_SESSION['error'] = 'La contraseña debe tener al menos 8 caracteres.';
            redirect('index.php?page=primer_acceso');
        }
        if ($password !== $password_confirm) {
            $_SESSION['error'] = 'Las contraseñas no coinciden.';
            redirect('index.php?page=primer_acceso');
        }

        $resultado = CodigoAcceso::verificar($email, $dni, $codigo);
        if (!$resultado['ok']) {
            $_SESSION['primer_acceso_intentos'] = (int) ($_SESSION['primer_acceso_intentos'] ?? 0) + 1;
            if ($_SESSION['primer_acceso_intentos'] >= 5) {
                $_SESSION['primer_acceso_bloqueo'] = $ahora + 15 * 60;
                $_SESSION['primer_acceso_intentos'] = 0;
            }
            $_SESSION['error'] = $resultado['error'];
            redirect('index.php?page=primer_acceso');
        }

        $user = $resultado['usuario'];
        $db = Database::getConnection();
        $db->beginTransaction();
        try {
            $db->prepare("UPDATE usuarios SET password_hash = ?, primer_acceso = 0, estado = 'activo' WHERE id = ?")
               ->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
            CodigoAcceso::consumir((int) $user['id'], $db);
            $db->commit();
        } catch (Exception $e) {
            $db->rollBack();
            $_SESSION['error'] = 'No se pudo guardar la contraseña. Intentá de nuevo.';
            redirect('index.php?page=primer_acceso');
        }

        unset($_SESSION['primer_acceso_intentos'], $_SESSION['primer_acceso_bloqueo']);
        try {
            LogActividad::registrar((int) $user['id'], 'PRIMER_ACCESO', 'Completó el primer acceso con código y creó su contraseña', 'usuarios', (int) $user['id'], null, null);
        } catch (Exception $e) { /* best effort */ }

        $_SESSION['success'] = 'Contraseña creada. Ya podés iniciar sesión.';
        redirect('index.php?page=login');
    }

    /**
     * Cambio obligatorio de la contraseña provisoria (personal creado por el
     * Admin, primer_acceso = 1). Requiere sesión iniciada: el usuario ya
     * demostró conocer la contraseña provisoria al loguearse.
     */
    public static function cambiarPasswordInicial(): void {
        require_once __DIR__ . '/../models/LogActividad.php';
        if (!is_logged_in()) {
            redirect('index.php?page=login');
        }
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            $_SESSION['error'] = 'La sesión del formulario venció. Volvé a intentarlo.';
            redirect('index.php?page=cambiar_password_inicial');
        }

        $userId   = (int) $_SESSION['usuario_id'];
        $password = (string) input('password', '');
        $confirm  = (string) input('password_confirm', '');

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$user) {
            logout_user();
            redirect('index.php?page=login');
        }

        if (strlen($password) < 8) {
            $_SESSION['error'] = 'La contraseña debe tener al menos 8 caracteres.';
            redirect('index.php?page=cambiar_password_inicial');
        }
        if ($password !== $confirm) {
            $_SESSION['error'] = 'Las contraseñas no coinciden.';
            redirect('index.php?page=cambiar_password_inicial');
        }
        if (password_verify($password, $user['password_hash'])) {
            $_SESSION['error'] = 'La nueva contraseña tiene que ser distinta de la provisoria.';
            redirect('index.php?page=cambiar_password_inicial');
        }

        $db->prepare("UPDATE usuarios SET password_hash = ?, primer_acceso = 0, token_recuperacion = NULL, token_expiracion = NULL, intentos_codigo = 0 WHERE id = ?")
           ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
        $_SESSION['debe_cambiar_password'] = false;

        try {
            LogActividad::registrar($userId, 'CAMBIAR_PASSWORD_INICIAL', 'Reemplazó su contraseña provisoria', 'usuarios', $userId, null, null);
        } catch (Exception $e) { /* best effort */ }

        redirect_by_role();
    }
}
