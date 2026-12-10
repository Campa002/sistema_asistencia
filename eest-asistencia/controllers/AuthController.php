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
        $email    = trim((string) input('email', ''));
        $password = (string) input('password', '');

        if ($email === '') {
            $_SESSION['error'] = 'Ingresá tu email.';
            redirect('index.php?page=login');
        }

        $db   = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        // Primer ingreso: la cuenta la creó el Admin sin contraseña. En lugar
        // de un error, se pasa a "Creá tu contraseña" (solo cuentas activas).
        if ($user && $user['password_hash'] === null) {
            if ($user['estado'] === 'activo') {
                self::irACrearPassword($user, 'nueva');
            }
            $_SESSION['error'] = $user['estado'] === 'pendiente'
                ? 'Tu cuenta está pendiente de aprobación.'
                : 'Tu cuenta no está activa. Contactá al administrador.';
            redirect('index.php?page=login');
        }

        // El Admin aceptó su pedido de restablecimiento: elige la nueva.
        if ($user && $user['estado'] === 'activo' && self::tieneRestablecimientoAprobado((int) $user['id'])) {
            self::irACrearPassword($user, 'restablecer');
        }

        if ($password === '') {
            $_SESSION['error'] = 'Completá todos los campos.';
            redirect('index.php?page=login');
        }

        if (!$user || $user['password_hash'] === null || !password_verify($password, $user['password_hash'])) {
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

        // Cuenta con contraseña provisoria (primer_acceso = 1): tiene que
        // reemplazarla antes de entrar a su panel (el router lo obliga).
        if ((int)$user['primer_acceso'] === 1) {
            redirect('index.php?page=cambiar_password_inicial');
        }

        // Redirigir según rol
        redirect_by_role();
    }

    /** Minutos que dura habilitada la pantalla "Creá tu contraseña". */
    private const MINUTOS_CREAR_PASSWORD = 15;

    private static function tieneRestablecimientoAprobado(int $usuarioId): bool {
        require_once __DIR__ . '/../models/SolicitudPassword.php';
        return SolicitudPassword::delUsuario($usuarioId, 'aprobada') !== null;
    }

    /**
     * Habilita la pantalla de contraseña nueva para ese usuario (sin iniciar
     * sesión) y lo lleva ahí. $modo: 'nueva' (cuenta sin contraseña) o
     * 'restablecer' (el Admin aceptó su pedido de "¿Olvidaste tu clave?").
     */
    private static function irACrearPassword(array $user, string $modo): void {
        $_SESSION['crear_password'] = [
            'usuario_id' => (int) $user['id'],
            'modo' => $modo,
            'vence' => time() + self::MINUTOS_CREAR_PASSWORD * 60,
        ];
        redirect('index.php?page=crear_password');
    }

    /**
     * Usuario habilitado para la pantalla "Creá tu contraseña", o null. Se
     * vuelve a chequear en la base: la cuenta tiene que estar activa y
     * seguir sin contraseña (modo 'nueva') o tener una solicitud de
     * restablecimiento aprobada (modo 'restablecer').
     */
    public static function usuarioParaCrearPassword(): ?array {
        $datos = $_SESSION['crear_password'] ?? null;
        if (!is_array($datos) || (int) ($datos['vence'] ?? 0) < time()) {
            unset($_SESSION['crear_password']);
            return null;
        }
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? AND estado = 'activo' LIMIT 1");
        $stmt->execute([(int) $datos['usuario_id']]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        $valido = $user && (
            ($datos['modo'] === 'nueva' && $user['password_hash'] === null)
            || ($datos['modo'] === 'restablecer' && self::tieneRestablecimientoAprobado((int) $user['id']))
        );
        if (!$valido) {
            unset($_SESSION['crear_password']);
            return null;
        }
        $user['modo_password'] = $datos['modo'];
        return $user;
    }

    /**
     * Guarda la contraseña de la pantalla "Creá tu contraseña". Primer
     * ingreso: guarda y entra al sistema. Restablecimiento aprobado: guarda,
     * la solicitud pasa a 'completada' y vuelve al login.
     */
    public static function crearPassword(): void {
        require_once __DIR__ . '/../models/LogActividad.php';
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            $_SESSION['error'] = 'La sesión del formulario venció. Volvé a intentarlo.';
            redirect('index.php?page=crear_password');
        }
        $user = self::usuarioParaCrearPassword();
        if (!$user) {
            $_SESSION['error'] = 'Volvé a ingresar tu email para crear la contraseña.';
            redirect('index.php?page=login');
        }

        $password = (string) input('password', '');
        $confirm  = (string) input('password_confirm', '');
        if (strlen($password) < 8) {
            $_SESSION['error'] = 'La contraseña debe tener al menos 8 caracteres.';
            redirect('index.php?page=crear_password');
        }
        if ($password !== $confirm) {
            $_SESSION['error'] = 'Las contraseñas no coinciden.';
            redirect('index.php?page=crear_password');
        }

        $userId = (int) $user['id'];
        $db = Database::getConnection();

        if ($user['modo_password'] === 'restablecer') {
            require_once __DIR__ . '/../models/SolicitudPassword.php';
            $db->beginTransaction();
            try {
                $db->prepare("UPDATE usuarios SET password_hash = ?, primer_acceso = 0 WHERE id = ?")
                   ->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
                $solicitudId = SolicitudPassword::completar($userId, $db);
                $db->commit();
            } catch (Exception $e) {
                $db->rollBack();
                $_SESSION['error'] = 'No se pudo guardar la contraseña. Intentá de nuevo.';
                redirect('index.php?page=crear_password');
            }
            unset($_SESSION['crear_password']);
            try {
                LogActividad::registrar($userId, 'RESTABLECER_PASSWORD_COMPLETADO', 'Eligió su contraseña nueva (restablecimiento aceptado por el Admin)',
                    'solicitudes_password', $solicitudId, ['estado' => 'aprobada'], ['estado' => 'completada']);
            } catch (Exception $e) { /* best effort */ }
            $_SESSION['success'] = 'Tu contraseña se cambió. Ya podés iniciar sesión con la nueva.';
            redirect('index.php?page=login');
        }

        // La condición del WHERE evita pisar una contraseña creada en otra pestaña.
        $stmt = $db->prepare("UPDATE usuarios SET password_hash = ?, primer_acceso = 0 WHERE id = ? AND password_hash IS NULL");
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $userId]);
        unset($_SESSION['crear_password']);
        if ($stmt->rowCount() === 0) {
            $_SESSION['error'] = 'Tu cuenta ya tiene contraseña. Iniciá sesión con ella.';
            redirect('index.php?page=login');
        }

        try {
            LogActividad::registrar($userId, 'CREAR_PASSWORD', 'Creó su contraseña en el primer ingreso', 'usuarios', $userId, null, null);
        } catch (Exception $e) { /* best effort */ }

        $user['primer_acceso'] = 0;
        login_user($user);
        redirect_by_role();
    }

    /**
     * "¿Olvidaste tu clave?": el usuario pone su email.
     *  - Cuenta activa sin contraseña → "Creá tu contraseña".
     *  - Restablecimiento ya aceptado por el Admin → elige la nueva.
     *  - Si no, se crea la solicitud para el Admin (una sola pendiente por
     *    usuario) y se muestra "Solicitud … enviada al administrador". La
     *    contraseña vieja no se toca hasta que el Admin la acepte.
     * Con un email que no existe o una cuenta no activa se muestra el mismo
     * mensaje, sin crear nada (no revela qué emails están registrados).
     */
    public static function olvidePassword(): void {
        require_once __DIR__ . '/../models/SolicitudPassword.php';
        require_once __DIR__ . '/../models/LogActividad.php';
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            $_SESSION['error'] = 'La página venció. Volvé a intentarlo.';
            redirect('index.php?page=olvide_password');
        }
        $email = trim((string) input('email', ''));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $_SESSION['error'] = 'Ingresá un email válido.';
            redirect('index.php?page=olvide_password');
        }

        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ? LIMIT 1");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && $user['estado'] === 'activo') {
            if ($user['password_hash'] === null) {
                self::irACrearPassword($user, 'nueva');
            }
            if (self::tieneRestablecimientoAprobado((int) $user['id'])) {
                self::irACrearPassword($user, 'restablecer');
            }
            $resultado = SolicitudPassword::crear($user);
            if ($resultado['nueva']) {
                SolicitudPassword::notificarAdmins($user, $resultado['id']);
                try {
                    LogActividad::registrar((int) $user['id'], 'SOLICITAR_RESTABLECER_PASSWORD', 'Pidió restablecer su contraseña ("¿Olvidaste tu clave?")',
                        'solicitudes_password', $resultado['id'], null, ['estado' => 'pendiente']);
                } catch (Exception $e) { /* best effort */ }
            }
        }

        redirect('index.php?page=olvide_password&enviada=1');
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
     * Cambio obligatorio de la contraseña provisoria (cuentas con
     * primer_acceso = 1, como los preceptores cargados en la instalación). Requiere sesión iniciada: el usuario ya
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
