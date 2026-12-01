<?php
/**
 * Gestión de sesiones y autenticación
 */
require_once __DIR__ . '/../config/constants.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

function is_logged_in(): bool {
    return !empty($_SESSION['usuario_id']) && isset($_SESSION['rol']);
}

function get_auth_user(): ?array {
    if (!is_logged_in()) return null;
    $db = Database::getConnection();
    $stmt = $db->prepare("SELECT * FROM usuarios WHERE id = ? LIMIT 1");
    $stmt->execute([$_SESSION['usuario_id']]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

function has_role(string $role): bool {
    return isset($_SESSION['rol']) && $_SESSION['rol'] === $role;
}

function has_any_role(array $roles): bool {
    return isset($_SESSION['rol']) && in_array($_SESSION['rol'], $roles, true);
}

/**
 * true si la petición es de un endpoint AJAX (page termina en _ajax o el
 * navegador la marcó con X-Requested-With). Para esas peticiones los
 * errores de sesión/permisos se responden en JSON con 401/403 en lugar de
 * redirigir a una página HTML.
 */
function es_peticion_ajax(): bool {
    $page = (string) ($GLOBALS['page'] ?? ($_GET['page'] ?? ''));
    return str_ends_with($page, '_ajax') || !empty($_SERVER['HTTP_X_REQUESTED_WITH']);
}

function responder_json_y_salir(int $codigo, string $error): void {
    http_response_code($codigo);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => $error]);
    exit;
}

function require_auth(): void {
    if (!is_logged_in()) {
        if (es_peticion_ajax()) {
            responder_json_y_salir(401, 'Tu sesión venció. Volvé a iniciar sesión.');
        }
        redirect('index.php?page=login');
    }
}

function require_role(string $role): void {
    require_auth();
    if (!has_role($role)) {
        if (es_peticion_ajax()) {
            responder_json_y_salir(403, 'No tenés permiso para esta acción.');
        }
        redirect('index.php?page=unauthorized');
    }
}

function require_any_role(array $roles): void {
    require_auth();
    if (!has_any_role($roles)) {
        if (es_peticion_ajax()) {
            responder_json_y_salir(403, 'No tenés permiso para esta acción.');
        }
        redirect('index.php?page=unauthorized');
    }
}

function login_user(array $user): void {
    // Nuevo id de sesión al iniciar sesión (evita fijación de sesión, N2).
    // El comentario anterior decía que en XAMPP "puede destruir la sesión":
    // con session_regenerate_id(true) los datos de $_SESSION se conservan y
    // solo se descarta el id viejo. Probado con el servidor de PHP; si en
    // algún XAMPP diera problemas, ver docs/AUDITORIA_FINAL.md.
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    // Token CSRF nuevo para la sesión autenticada.
    unset($_SESSION['csrf_token']);
    $_SESSION['usuario_id'] = (int)$user['id'];
    $_SESSION['nombre']     = $user['nombre'];
    $_SESSION['apellido']   = $user['apellido'];
    $_SESSION['email']      = $user['email'];
    $_SESSION['rol']        = $user['rol'];
    $_SESSION['logged_in']  = true;
    // Usuarios creados por el Admin con contraseña provisoria
    // (primer_acceso = 1): el router los obliga a pasar por
    // index.php?page=cambiar_password_inicial antes de ver cualquier panel.
    $_SESSION['debe_cambiar_password'] = ((int) ($user['primer_acceso'] ?? 0) === 1);

    try {
        $db = Database::getConnection();
        $db->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?")
           ->execute([$user['id']]);
    } catch (Exception $e) { }
}

/**
 * true si el usuario logueado todavía tiene que reemplazar su contraseña
 * provisoria. Si la sesión es anterior a este control (no tiene la marca),
 * se consulta una sola vez a la base y se guarda en la sesión.
 */
function debe_cambiar_password(): bool {
    if (!is_logged_in()) return false;
    if (!isset($_SESSION['debe_cambiar_password'])) {
        $user = get_auth_user();
        $_SESSION['debe_cambiar_password'] = $user ? ((int) $user['primer_acceso'] === 1) : false;
    }
    return (bool) $_SESSION['debe_cambiar_password'];
}

function logout_user(): void {
    session_unset();
    session_destroy();
}

function redirect_by_role(): void {
    if (!is_logged_in()) {
        redirect('index.php?page=login');
        return;
    }
    $routes = [
        'admin'      => 'index.php?page=admin/dashboard',
        'directivo'  => 'index.php?page=directivo/directivo',
        'preceptor'  => 'index.php?page=preceptor/preceptor',
        'alumno'     => 'index.php?page=alumno/alumnos',
        'padre_tutor'=> 'index.php?page=padre_tutor/padre-tutor',
    ];
    $rol = $_SESSION['rol'] ?? '';
    redirect($routes[$rol] ?? 'index.php?page=login');
}