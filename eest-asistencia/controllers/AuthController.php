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

    /**
     * Habilita la pantalla de contraseña nueva para ese usuario (sin iniciar
     * sesión) y lo lleva ahí. $modo: 'nueva' (cuenta sin contraseña).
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
     * seguir sin contraseña.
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
        $valido = $user && $datos['modo'] === 'nueva' && $user['password_hash'] === null;
        if (!$valido) {
            unset($_SESSION['crear_password']);
            return null;
        }
        $user['modo_password'] = $datos['modo'];
        return $user;
    }

    /**
     * Guarda la contraseña de la pantalla "Creá tu contraseña". Primer
     * ingreso: guarda y entra al sistema.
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
