<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../models/Comunicado.php';
require_once __DIR__ . '/../models/LogActividad.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

/**
 * Comunicados globales: los publica el Directivo desde la sección
 * Comunicados de su panel (crear, editar y activar/desactivar). El resto de
 * los roles solo los ve (Comunicado::vigentesPara).
 *
 * Las respuestas son JSON con la lista actualizada, para que el panel
 * redibuje la tabla sin recargar.
 */
class ComunicadosController {
    public static $rolesNombres = [
        'admin' => 'Administrador',
        'directivo' => 'Directivo',
        'preceptor' => 'Preceptor',
        'alumno' => 'Alumno',
        'padre_tutor' => 'Padre/Tutor',
        'todos' => 'Toda la comunidad',
    ];

    /** Lista para el panel del Directivo (todos, activos e inactivos). */
    public static function listar(): array {
        return array_map([self::class, 'paraPanel'], Comunicado::getAll());
    }

    /** Crea (sin id) o edita (con id) un comunicado. */
    public static function guardarAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        if (!self::csrfValido()) {
            return;
        }
        $directivoId = (int) $_SESSION['usuario_id'];
        $id = (int) input('id', 0);
        $anterior = null;
        if ($id > 0) {
            $anterior = Comunicado::getById($id);
            if (!$anterior) {
                self::error(404, 'Comunicado no encontrado.');
                return;
            }
        }

        [$data, $errores] = self::leerYValidar();
        if (!empty($errores)) {
            self::error(422, implode(' ', $errores));
            return;
        }

        if ($anterior === null) {
            $data['creado_por'] = $directivoId;
            $id = (int) Comunicado::create($data);
            self::log($directivoId, 'CREAR_COMUNICADO', "Creó el comunicado \"{$data['titulo']}\"", $id, null, $data);
            $mensaje = 'Comunicado publicado.';
        } else {
            Comunicado::update($id, $data);
            self::log($directivoId, 'EDITAR_COMUNICADO', "Editó el comunicado \"{$data['titulo']}\" (ID $id)", $id, [
                'titulo' => $anterior['titulo'],
                'contenido' => $anterior['contenido'],
                'prioridad' => $anterior['prioridad'],
                'rol_destino' => $anterior['rol_destino'],
                'fecha_inicio' => $anterior['fecha_inicio'],
                'fecha_expiracion' => $anterior['fecha_expiracion'],
            ], $data);
            $mensaje = 'Comunicado actualizado.';
        }

        echo json_encode(['ok' => true, 'mensaje' => $mensaje, 'id' => $id, 'comunicados' => self::listar()]);
    }

    /** Activa o desactiva un comunicado (baja lógica). */
    public static function cambiarEstadoAjax(): void {
        require_role('directivo');
        header('Content-Type: application/json');
        if (!self::csrfValido()) {
            return;
        }
        $directivoId = (int) $_SESSION['usuario_id'];
        $id = (int) input('id', 0);
        $comunicado = $id > 0 ? Comunicado::getById($id) : null;
        if (!$comunicado) {
            self::error(404, 'Comunicado no encontrado.');
            return;
        }

        Comunicado::toggleActivo($id);
        $estabaActivo = (int) $comunicado['activo'] === 1;
        self::log(
            $directivoId,
            $estabaActivo ? 'DESACTIVAR_COMUNICADO' : 'ACTIVAR_COMUNICADO',
            "Comunicado \"{$comunicado['titulo']}\" (ID $id) " . ($estabaActivo ? 'desactivado' : 'activado'),
            $id,
            ['activo' => $estabaActivo ? 1 : 0],
            ['activo' => $estabaActivo ? 0 : 1]
        );

        echo json_encode([
            'ok' => true,
            'mensaje' => $estabaActivo ? 'Comunicado desactivado: ya no se muestra.' : 'Comunicado activado: les vuelve a llegar como no leído.',
            'comunicados' => self::listar(),
        ]);
    }

    /**
     * Lee título/mensaje/prioridad/destinatarios/vencimiento del POST y los
     * valida. Devuelve [datos_listos_para_el_modelo, errores].
     */
    public static function leerYValidar(): array {
        $titulo = trim((string) input('titulo', ''));
        $contenido = trim((string) input('contenido', ''));
        $prioridad = (string) input('prioridad', 'normal');
        $fechaInicio = trim((string) input('fecha_inicio', ''));
        $fechaExpiracion = trim((string) input('fecha_expiracion', ''));
        $rolDestino = self::resolverRolDestino();

        $errores = [];
        if ($titulo === '') {
            $errores[] = 'El título es obligatorio.';
        } elseif (mb_strlen($titulo) > 255) {
            $errores[] = 'El título no puede superar los 255 caracteres.';
        }
        if ($contenido === '') {
            $errores[] = 'El mensaje es obligatorio.';
        } elseif (mb_strlen($contenido) > 5000) {
            $errores[] = 'El mensaje no puede superar los 5000 caracteres.';
        }
        if (!in_array($prioridad, Comunicado::$prioridades_validas, true)) {
            $errores[] = 'La prioridad seleccionada no es válida.';
        }
        if ($rolDestino === '') {
            $errores[] = 'Elegí al menos un destinatario.';
        }
        if ($fechaInicio !== '' && !self::esFechaValida($fechaInicio)) {
            $errores[] = 'La fecha de inicio no es válida.';
        }
        if ($fechaExpiracion !== '') {
            if (!self::esFechaValida($fechaExpiracion)) {
                $errores[] = 'La fecha de vencimiento no es válida.';
            } elseif ($fechaExpiracion < date('Y-m-d')) {
                $errores[] = 'La fecha de vencimiento no puede ser anterior a hoy.';
            } elseif ($fechaInicio !== '' && self::esFechaValida($fechaInicio) && $fechaExpiracion < $fechaInicio) {
                $errores[] = 'La fecha de vencimiento no puede ser anterior a la de inicio.';
            }
        }

        return [[
            'titulo' => $titulo,
            'contenido' => $contenido,
            'prioridad' => $prioridad,
            'rol_destino' => $rolDestino,
            'fecha_inicio' => $fechaInicio,
            'fecha_expiracion' => $fechaExpiracion,
        ], $errores];
    }

    /**
     * Arma el valor de rol_destino (columna SET) a partir de los checkboxes
     * "destinatarios[]". Si se marcó "todos", eso prevalece.
     */
    private static function resolverRolDestino(): string {
        $destinatarios = $_POST['destinatarios'] ?? [];
        if (!is_array($destinatarios)) {
            $destinatarios = [];
        }
        if (in_array('todos', $destinatarios, true)) {
            return 'todos';
        }
        $validos = array_values(array_intersect(Comunicado::$roles_validos, $destinatarios));
        return implode(',', $validos);
    }

    private static function esFechaValida(string $fecha): bool {
        $d = DateTime::createFromFormat('Y-m-d', $fecha);
        return $d !== false && $d->format('Y-m-d') === $fecha;
    }

    /** Datos que usa la tabla del panel (sin columnas internas). */
    private static function paraPanel(array $c): array {
        $roles = $c['rol_destino'] === '' ? [] : explode(',', $c['rol_destino']);
        $vencido = !empty($c['fecha_expiracion']) && $c['fecha_expiracion'] < date('Y-m-d');
        $programado = !empty($c['fecha_inicio']) && $c['fecha_inicio'] > date('Y-m-d');
        return [
            'id' => (int) $c['id'],
            'titulo' => $c['titulo'],
            'contenido' => $c['contenido'],
            'prioridad' => $c['prioridad'],
            'roles' => $roles,
            'destinatarios' => implode(', ', array_map(fn($r) => self::$rolesNombres[$r] ?? $r, $roles)),
            'publicado' => date('Y-m-d', strtotime($c['publicado_en'] ?? $c['created_at'])),
            'desde' => $c['fecha_inicio'] ?: '',
            'vence' => $c['fecha_expiracion'] ?: '',
            'activo' => (int) $c['activo'] === 1,
            'vencido' => $vencido,
            'programado' => $programado,
            'autor' => trim(($c['creador_nombre'] ?? '') . ' ' . ($c['creador_apellido'] ?? '')),
        ];
    }

    private static function csrfValido(): bool {
        if (verify_csrf_token((string) input('csrf_token', ''))) {
            return true;
        }
        self::error(403, 'Token de seguridad inválido. Recargá la página e intentá de nuevo.');
        return false;
    }

    private static function error(int $codigo, string $mensaje): void {
        http_response_code($codigo);
        echo json_encode(['ok' => false, 'error' => $mensaje]);
    }

    private static function log(int $usuarioId, string $accion, string $descripcion, int $id, ?array $antes, ?array $despues): void {
        try {
            LogActividad::registrar($usuarioId, $accion, $descripcion, 'notificaciones', $id, $antes, $despues);
        } catch (Exception $e) { /* el log no debe frenar la operación */ }
    }
}
