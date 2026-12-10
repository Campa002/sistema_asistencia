<?php
/**
 * Punto de entrada principal
 */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/iconos.php';

date_default_timezone_set('America/Argentina/Buenos_Aires');

$page = input('page', 'home');
$GLOBALS['page'] = $page;

// Cerrar sesión solo por POST con token CSRF (AuthController::logout). Un
// GET a logout (enlace, imagen o URL pegada) no cierra la sesión: vuelve al
// panel del usuario, o al login si no hay sesión.
if (!is_post() && ($page === 'logout' || (string) ($_GET['action'] ?? '') === 'logout')) {
    redirect_by_role();
}

// Admin → Asistencia se pasó al Directivo (Correcciones), Admin → Horarios
// al Alumno (cada alumno ve el de su curso) y Admin → Comunicados al
// Directivo: las rutas viejas llevan al panel del usuario.
if (in_array($page, ['admin/asistencias', 'admin/horarios', 'admin/comunicados'], true)) {
    if (is_logged_in() && ($_SESSION['rol'] ?? '') === 'admin') {
        redirect('index.php?page=admin/dashboard');
    }
    redirect_by_role();
}

// Rutas públicas: NO requieren sesión
$public_routes = ['home', 'login', 'crear_password', 'olvide_password', 'unauthorized', 'cambiar_password_inicial'];

// ========================================
// 0. Cambio obligatorio de contraseña provisoria
// ========================================
// Un usuario logueado con primer_acceso = 1 (contraseña provisoria) solo
// puede ver la pantalla de cambio de contraseña o cerrar sesión. Se
// chequea antes que cualquier otra ruta, incluidas las AJAX.
if (debe_cambiar_password()) {
    $accionPost = is_post() ? (string) input('action', '') : '';
    $permitidoSinCambio = $page === 'cambiar_password_inicial'
        || in_array($accionPost, ['logout', 'cambiar_password_inicial'], true);
    if (!$permitidoSinCambio) {
        if (str_ends_with($page, '_ajax')) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['ok' => false, 'error' => 'Tenés que cambiar tu contraseña provisoria antes de continuar.']);
            exit;
        }
        redirect('index.php?page=cambiar_password_inicial');
    }
}

// ========================================
// 1. Manejar acciones de formulario primero
// ========================================
// Handle AJAX requests

// Polling de mensajes y notificaciones (todos los roles, ver models/Polling.php).
if (preg_match('#^(admin|directivo|preceptor|alumno|padre_tutor)/poll_ajax$#', $page, $mPoll) && is_post()) {
    require_once __DIR__ . '/../models/Polling.php';
    Polling::responder($mPoll[1]);
    exit;
}

// Pantalla de Notificaciones (roles que reciben comunicados).
if (preg_match('#^(alumno|padre_tutor|preceptor)/notificaciones_ajax$#', $page, $mNotif)) {
    require_once __DIR__ . '/../models/Notificacion.php';
    Notificacion::listarAjax($mNotif[1]);
    exit;
}

if (preg_match('#^(admin|alumno|directivo|padre_tutor|preceptor)/marcar_todas_leidas_ajax$#', $page, $mTodas) && is_post()) {
    require_once __DIR__ . '/../models/Notificacion.php';
    Notificacion::marcarTodasAjax($mTodas[1]);
    exit;
}

if ($page === 'admin/reportes/autocomplete_alumnos') {
    require_once __DIR__ . '/../controllers/AdminReportesController.php';
    AdminReportesController::autocompleteAlumnos();
    exit;
}

if ($page === 'admin/reportes/detalle_dia') {
    require_once __DIR__ . '/../controllers/AdminReportesController.php';
    AdminReportesController::detalleDia();
    exit;
}

if ($page === 'admin/marcar_notificacion_leida_ajax' && is_post()) {
    require_once __DIR__ . '/../models/Notificacion.php';
    Notificacion::marcarLeidaAjax('admin');
    exit;
}

if ($page === 'admin/configuracion/descargar_backup') {
    require_once __DIR__ . '/../controllers/AdminGestionTecnicaController.php';
    AdminGestionTecnicaController::descargarBackup();
    exit;
}

if ($page === 'preceptor/enviar_mensaje_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::enviarMensajeAjax();
    exit;
}

if ($page === 'preceptor/marcar_notificacion_leida_ajax' && is_post()) {
    require_once __DIR__ . '/../models/Notificacion.php';
    Notificacion::marcarLeidaAjax('preceptor');
    exit;
}

if ($page === 'alumno/detalle_dia_ajax') {
    require_once __DIR__ . '/../controllers/AlumnoController.php';
    AlumnoController::detalleDiaAjax();
    exit;
}

if ($page === 'alumno/marcar_notificacion_leida_ajax' && is_post()) {
    require_once __DIR__ . '/../models/Notificacion.php';
    Notificacion::marcarLeidaAjax('alumno');
    exit;
}

if ($page === 'preceptor/guardar_asistencia_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::guardarAsistenciaAjax();
    exit;
}

if ($page === 'preceptor/detalle_asistencia_ajax') {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::detalleAsistenciaAjax();
    exit;
}

if ($page === 'preceptor/editar_asistencia_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::editarAsistenciaAjax();
    exit;
}

if ($page === 'preceptor/indicar_ausencia_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::indicarAusenciaAjax();
    exit;
}

if ($page === 'preceptor/aprobar_justificacion_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::aprobarJustificacionAjax();
    exit;
}

if ($page === 'preceptor/rechazar_justificacion_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::rechazarJustificacionAjax();
    exit;
}

if ($page === 'preceptor/registrar_retiro_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PreceptorController.php';
    PreceptorController::registrarRetiroAjax();
    exit;
}

if ($page === 'directivo/aprobar_solicitud_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::aprobarSolicitudAjax();
    exit;
}

if ($page === 'directivo/guardar_comunicado_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/ComunicadosController.php';
    ComunicadosController::guardarAjax();
    exit;
}

if ($page === 'directivo/estado_comunicado_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/ComunicadosController.php';
    ComunicadosController::cambiarEstadoAjax();
    exit;
}

if ($page === 'directivo/marcar_acta_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::marcarActaAjax();
    exit;
}

if ($page === 'directivo/leer_conversacion_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::leerConversacionAjax();
    exit;
}

if ($page === 'directivo/enviar_mensaje_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::enviarMensajeAjax();
    exit;
}

if ($page === 'directivo/rechazar_solicitud_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::rechazarSolicitudAjax();
    exit;
}

if ($page === 'directivo/preceptores_disponibles_ajax') {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::preceptoresDisponiblesAjax();
    exit;
}

if ($page === 'directivo/asignar_reemplazo_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::asignarReemplazoAjax();
    exit;
}

if ($page === 'directivo/marcar_notificacion_leida_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::marcarNotificacionLeidaAjax();
    exit;
}

if ($page === 'directivo/actualizar_perfil_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::actualizarPerfilAjax();
    exit;
}

if ($page === 'directivo/materias_de_curso_fecha_ajax') {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::materiasDeCursoFechaAjax();
    exit;
}

if ($page === 'directivo/crear_reemplazo_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::crearReemplazoAjax();
    exit;
}

if ($page === 'directivo/cancelar_reemplazo_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::cancelarReemplazoAjax();
    exit;
}

if ($page === 'directivo/marcar_realizado_reemplazo_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::marcarRealizadoReemplazoAjax();
    exit;
}

if ($page === 'directivo/correcciones_registros_ajax') {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::correccionesRegistrosAjax();
    exit;
}

if ($page === 'directivo/detalle_correccion_ajax') {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::detalleCorreccionAjax();
    exit;
}

if ($page === 'directivo/corregir_registro_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::corregirRegistroAjax();
    exit;
}

if ($page === 'directivo/anular_registro_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::anularRegistroAjax();
    exit;
}

if ($page === 'directivo/resolver_justificacion_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::resolverJustificacionAjax();
    exit;
}

if ($page === 'directivo/filtrar_asistencia_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/DirectivoController.php';
    DirectivoController::filtrarAsistenciaAjax();
    exit;
}

if ($page === 'padre_tutor/detalle_dia_ajax') {
    require_once __DIR__ . '/../controllers/PadreTutorController.php';
    PadreTutorController::detalleDiaAjax();
    exit;
}

if ($page === 'padre_tutor/enviar_justificacion_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PadreTutorController.php';
    PadreTutorController::enviarJustificacionAjax();
    exit;
}

if ($page === 'padre_tutor/marcar_notificacion_leida_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PadreTutorController.php';
    PadreTutorController::marcarNotificacionLeidaAjax();
    exit;
}

if ($page === 'padre_tutor/nuevo_mensaje_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PadreTutorController.php';
    PadreTutorController::nuevoMensajeAjax();
    exit;
}

if ($page === 'padre_tutor/enviar_mensaje_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/PadreTutorController.php';
    PadreTutorController::enviarMensajeAjax();
    exit;
}

if ($page === 'alumno/solicitar_vinculacion_ajax' && is_post()) {
    require_once __DIR__ . '/../controllers/AlumnoController.php';
    AlumnoController::solicitarVinculacionAjax();
    exit;
}

if (is_post()) {
    require_once __DIR__ . '/../controllers/AuthController.php';
    require_once __DIR__ . '/../controllers/AdminUsuariosController.php';
    require_once __DIR__ . '/../controllers/AdminCursosController.php';
    require_once __DIR__ . '/../controllers/AdminMensajesController.php';
    require_once __DIR__ . '/../controllers/AdminReportesController.php';
    require_once __DIR__ . '/../controllers/AdminGestionTecnicaController.php';
    require_once __DIR__ . '/../controllers/AdminPerfilController.php';
    require_once __DIR__ . '/../controllers/AdminMateriasController.php';
    $action = input('action', '');

    switch ($action) {
        case 'login':
            AuthController::login();
            break;
        case 'logout':
            AuthController::logout();
            break;
        case 'crear_password':
            AuthController::crearPassword();
            break;
        case 'olvide_password':
            AuthController::olvidePassword();
            break;
        case 'cambiar_password_inicial':
            AuthController::cambiarPasswordInicial();
            break;
        case 'admin_create_usuario':
            AdminUsuariosController::create();
            break;
        case 'admin_update_usuario':
            AdminUsuariosController::update();
            break;
        case 'admin_aceptar_restablecer_password':
            AdminUsuariosController::aceptarRestablecimiento();
            break;
        case 'admin_toggle_estado_usuario':
            AdminUsuariosController::toggleEstado();
            break;
        case 'admin_delete_usuario':
            AdminUsuariosController::delete();
            break;
        case 'admin_create_curso':
            AdminCursosController::create();
            break;
        case 'admin_update_curso':
            AdminCursosController::update();
            break;
        case 'admin_toggle_estado_curso':
            AdminCursosController::toggleEstado();
            break;
        case 'editar_asistencia':
        case 'anular_asistencia':
        case 'aprobar_justificacion':
        case 'rechazar_justificacion':
            // Las correcciones de asistencia ya no son del Administrador: las
            // hace el Directivo (Correcciones), con sus propios endpoints.
            http_response_code(403);
            echo 'Esta acción ya no está disponible: las correcciones de asistencia las hace la Dirección.';
            exit;
        case 'enviar_mensaje':
        case 'nueva_conversacion':
            AdminMensajesController::handlePost();
            break;
        case 'exportar_csv':
        case 'exportar_pdf':
            AdminReportesController::handlePost();
            break;
        case 'admin_create_comunicado':
        case 'admin_update_comunicado':
        case 'admin_toggle_comunicado':
            // Los comunicados los publica el Directivo, desde su panel.
            http_response_code(403);
            echo 'Esta acción ya no está disponible: los comunicados los publica la Dirección.';
            exit;
        case 'admin_actualizar_configuracion':
            AdminGestionTecnicaController::actualizarConfiguracion();
            break;
        case 'admin_recalcular_resumenes':
            AdminGestionTecnicaController::recalcularResumenes();
            break;
        case 'admin_cerrar_mes':
            AdminGestionTecnicaController::cerrarMes();
            break;
        case 'admin_ejecutar_backup':
            AdminGestionTecnicaController::ejecutarBackup();
            break;
        case 'admin_actualizar_perfil':
            AdminPerfilController::actualizarPerfil();
            break;
        case 'admin_cambiar_password':
            AdminPerfilController::cambiarPassword();
            break;
        case 'admin_create_materia':
            AdminMateriasController::create();
            break;
        case 'admin_update_materia':
            AdminMateriasController::update();
            break;
        case 'admin_toggle_estado_materia':
            AdminMateriasController::toggleEstado();
            break;
    }
}

// ========================================
// 2. Flujo inicial (home o raíz)
// ========================================
if ($page === 'home' || $page === '' || empty($page)) {
    if (is_logged_in()) {
        redirect_by_role();
    } else {
        $page = 'login';
    }
}

// ========================================
// 3. Si usuario está logueado y accede a login o a crear contraseña, redirigir
// ========================================
if (is_logged_in() && in_array($page, ['login', 'crear_password', 'olvide_password'])) {
    redirect_by_role();
}

// "Creá tu contraseña" solo para quien puso en el login el email de una
// cuenta activa que todavía no tiene contraseña.
$usuarioCrearPassword = null;
if ($page === 'crear_password') {
    require_once __DIR__ . '/../controllers/AuthController.php';
    $usuarioCrearPassword = AuthController::usuarioParaCrearPassword();
    if (!$usuarioCrearPassword) {
        redirect('index.php?page=login');
    }
}

// La pantalla de cambio de contraseña provisoria exige sesión, y solo tiene
// sentido mientras el usuario todavía tenga que cambiarla.
if ($page === 'cambiar_password_inicial') {
    if (!is_logged_in()) {
        redirect('index.php?page=login');
    }
    if (!debe_cambiar_password()) {
        redirect_by_role();
    }
}

// ========================================
// 4. Rutas protegidas y permisos
// ========================================
$protected_routes = [
    'admin/dashboard'       => ['admin'],
    'admin/usuarios'        => ['admin'],
    'admin/cursos'          => ['admin'],
    'admin/materias'        => ['admin'],
    'admin/mensajes'        => ['admin'],
    'admin/reportes'        => ['admin'],
    'admin/configuracion'   => ['admin'],

    'directivo/dashboard'   => ['directivo'],
    'directivo/directivo'   => ['directivo'],
    'directivo/solicitudes' => ['directivo'],
    'directivo/vinculaciones'=> ['directivo'],
    'directivo/reemplazos'  => ['directivo'],
    'directivo/asistencias' => ['directivo'],

    'preceptor/dashboard'        => ['preceptor'],
    'preceptor/preceptor'        => ['preceptor'],
    'preceptor/tomar_asistencia' => ['preceptor'],
    'preceptor/historial'        => ['preceptor'],
    'preceptor/justificaciones'  => ['preceptor'],
    'preceptor/retiros'          => ['preceptor'],
    'preceptor/mensajes'         => ['preceptor'],

    'alumno/dashboard'     => ['alumno'],
    'alumno/alumnos'  => ['alumno'],
    'alumno/historial'     => ['alumno'],
    'alumno/asignar_tutor' => ['alumno'],

    'padre_tutor/dashboard'      => ['padre_tutor'],
    'padre_tutor/padre-tutor'    => ['padre_tutor'],
    'padre_tutor/historial'      => ['padre_tutor'],
    'padre_tutor/justificaciones'=> ['padre_tutor'],
    'padre_tutor/mensajes'       => ['padre_tutor'],
];

if (isset($protected_routes[$page])) {
    if (!is_logged_in()) {
        redirect('index.php?page=login');
    }
    $required_roles = $protected_routes[$page];
    if (!has_any_role($required_roles)) {
        redirect('index.php?page=unauthorized');
    }
}

// ========================================
// 4b. Modo mantenimiento (chequeo centralizado)
// ========================================
// Bloquea a TODOS los roles no-admin en TODO el sistema mientras
// `mantenimiento_modo` esté activo. El admin siempre puede seguir
// trabajando. No es un redirect (evita loops): se renderiza acá mismo
// la página de mantenimiento y se corta la ejecución.
require_once __DIR__ . '/../models/ConfiguracionSistema.php';
$rutas_permitidas_en_mantenimiento = ['login', 'crear_password', 'olvide_password', 'unauthorized'];
$mantenimiento_activo = ConfiguracionSistema::getValor('mantenimiento_modo', '0') === '1';
$es_admin_logueado = is_logged_in() && has_role('admin');

if ($mantenimiento_activo && !$es_admin_logueado && !in_array($page, $rutas_permitidas_en_mantenimiento, true)) {
    http_response_code(503);
    require __DIR__ . '/../views/errors/mantenimiento.php';
    exit;
}

// ========================================
// 5. Cargar la vista correspondiente
// ========================================
ob_start();
$view_found = false;

if (in_array($page, $public_routes)) {
    switch ($page) {
        case 'home':
        case 'login':
            require __DIR__ . '/../views/auth/login.php';
            $view_found = true;
            break;
        case 'crear_password':
            require __DIR__ . '/../views/auth/crear_password.php';
            $view_found = true;
            break;
        case 'olvide_password':
            require __DIR__ . '/../views/auth/olvide_password.php';
            $view_found = true;
            break;
        case 'cambiar_password_inicial':
            require __DIR__ . '/../views/auth/cambiar_password_inicial.php';
            $view_found = true;
            break;
        case 'unauthorized':
            if (!is_logged_in()) {
                redirect('index.php?page=login');
            }
            require __DIR__ . '/../views/errors/unauthorized.php';
            $view_found = true;
            break;
    }
} else {
    // Denegación por defecto (H18): solo se cargan vistas de las carpetas
    // de rol, con sesión iniciada y el rol que coincide con la carpeta,
    // aunque la ruta no figure en $protected_routes. Los nombres se validan
    // (sin "..", barras invertidas ni rutas de más de dos partes) y las
    // vistas parciales (las que empiezan con "_") no se pueden pedir por URL.
    $roles_con_vistas = ['admin', 'directivo', 'preceptor', 'alumno', 'padre_tutor'];
    $parts = explode('/', (string) $page);
    $role  = $parts[0] ?? '';
    $view  = $parts[1] ?? 'dashboard';

    $ruta_valida = count($parts) <= 2
        && in_array($role, $roles_con_vistas, true)
        && preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $view) === 1;

    if ($ruta_valida) {
        if (!is_logged_in()) {
            redirect('index.php?page=login');
        }
        if (!has_role($role)) {
            redirect('index.php?page=unauthorized');
        }
        $view_path = __DIR__ . "/../views/{$role}/{$view}.php";
        if (is_file($view_path)) {
            require $view_path;
            $view_found = true;
        }
    }
}

if (!$view_found) {
    require __DIR__ . '/../views/errors/404.php';
}

$content = ob_get_clean();

$is_auth_error_view = in_array($page, ['login', 'crear_password', 'olvide_password', 'cambiar_password_inicial', 'unauthorized']) || !$view_found;
if (!$is_auth_error_view) {
    require __DIR__ . '/../views/layouts/main.php';
} else {
    echo $content;
}