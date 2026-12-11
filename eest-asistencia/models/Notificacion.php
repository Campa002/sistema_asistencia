<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Consultas de notificaciones con la misma regla de visibilidad para todos
 * los paneles (hallazgo H11):
 *  - dirigidas a un usuario puntual (usuario_destino_id), o
 *  - por rol (usuario_destino_id NULL y rol_destino incluye el rol o
 *    'todos'), y si tienen curso_id, solo para quien está relacionado con
 *    ese curso (alumno matriculado, tutor de un alumno del curso, preceptor
 *    del curso; directivo y admin ven todas).
 * Siempre: activas y no vencidas.
 *
 * Comunicados (tipo 'comunicado', reglas §16): son UNA fila por comunicado,
 * dirigida por rol. Para Alumno, Padre/Tutor y Preceptor entran en la misma
 * lista y el mismo contador que el resto de las notificaciones; el leído es
 * por usuario (notificaciones_leidas), así que editar un comunicado cambia
 * el texto sin duplicarlo. Vigencia: se muestran desde fecha_inicio (si
 * tiene) y hasta fecha_expiracion; vencidos quedan en el historial de
 * Notificaciones (marcados "Vencido") pero ya no cuentan como no leídos ni
 * aparecen en "Avisos recientes". Desactivados no se ven en ningún lado.
 * El Directivo los publica y el Admin los ve aparte (solo lectura).
 */
class Notificacion {
    /** Roles que reciben los comunicados como notificación. */
    public const ROLES_CON_COMUNICADOS = ['alumno', 'padre_tutor', 'preceptor'];

    /** Filtros de la pantalla de Notificaciones. */
    public const FILTROS = ['todas', 'no_leidas', 'comunicados', 'asistencia', 'cuenta'];

    /** Prefijo de clave_dedup → subtipo (ícono y color en los paneles). */
    public const SUBTIPOS = [
        'faltas' => 'faltas',
        'tarde' => 'tarde',
        'retiro' => 'retiro',
        'justif' => 'justificacion',
        'justif_pend' => 'justificacion',
        'vinc' => 'vinculacion',
        'msg' => 'mensaje',
        'reemplazo' => 'reemplazo',
        'reemplazo_pedido' => 'reemplazo',
        'pwd' => 'password',
    ];
    /** Subtipos del filtro "Asistencia" (el resto que no es comunicado va a "Cuenta"). */
    private const PREFIJOS_ASISTENCIA = ['faltas', 'tarde', 'retiro', 'justif', 'justif_pend'];

    /** Fecha en que el aviso le llega al usuario: publicación (o reactivación) o fecha_inicio. */
    private const SQL_PUBLICADO = "GREATEST(COALESCE(n.publicado_en, n.created_at), COALESCE(TIMESTAMP(n.fecha_inicio), n.created_at))";

    public static function incluyeComunicados(string $rol): bool {
        return in_array($rol, self::ROLES_CON_COMUNICADOS, true);
    }

    /** Expresión SQL con la categoría de filtro (comunicados | asistencia | cuenta). */
    private static function sqlCategoria(): string {
        $prefijos = "'" . implode("','", self::PREFIJOS_ASISTENCIA) . "'";
        return "CASE WHEN n.tipo = 'comunicado' THEN 'comunicados'
                     WHEN n.tipo = 'alerta' OR SUBSTRING_INDEX(n.clave_dedup, ':', 1) IN ($prefijos) THEN 'asistencia'
                     ELSE 'cuenta' END";
    }

    /**
     * Cursos con los que el usuario está relacionado en el ciclo actual,
     * o null si ve todos (admin/directivo).
     */
    private static function cursosDelUsuario(PDO $db, int $usuarioId, string $rol): ?array {
        require_once __DIR__ . '/Matricula.php';
        $ciclo = Matricula::cicloLectivoActual();
        switch ($rol) {
            case 'alumno':
                $stmt = $db->prepare("SELECT curso_id FROM alumno_cursos WHERE alumno_id = ? AND ciclo_lectivo = ?");
                $stmt->execute([$usuarioId, $ciclo]);
                break;
            case 'padre_tutor':
                $stmt = $db->prepare("SELECT ac.curso_id FROM vinculaciones v
                                      JOIN alumno_cursos ac ON ac.alumno_id = v.alumno_id AND ac.ciclo_lectivo = ?
                                      WHERE v.padre_tutor_id = ? AND v.estado = 'aprobado'");
                $stmt->execute([$ciclo, $usuarioId]);
                break;
            case 'preceptor':
                $stmt = $db->prepare("SELECT curso_id FROM preceptor_cursos WHERE preceptor_id = ? AND activo = 1");
                $stmt->execute([$usuarioId]);
                break;
            default:
                return null;
        }
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /** Alumnos vinculados (aprobados) de un tutor. */
    private static function alumnosDelTutor(PDO $db, int $tutorId): array {
        $stmt = $db->prepare("SELECT alumno_id FROM vinculaciones WHERE padre_tutor_id = ? AND estado = 'aprobado'");
        $stmt->execute([$tutorId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Arma el WHERE de visibilidad. Devuelve [sql, params].
     */
    private static function filtroVisibilidad(PDO $db, int $usuarioId, string $rol, bool $conVencidos = false): array {
        $params = [$usuarioId, $rol];
        // Comunicados: desde fecha_inicio; los vencidos solo en el historial.
        $vigencia = "(n.fecha_expiracion IS NULL OR n.fecha_expiracion >= CURDATE())";
        $sql = "n.activo = 1
                AND (
                    (n.tipo <> 'comunicado' AND $vigencia)
                    OR (n.tipo = 'comunicado' AND (n.fecha_inicio IS NULL OR n.fecha_inicio <= CURDATE())"
                    . ($conVencidos ? '' : " AND $vigencia") . ")
                )
                AND (
                    n.usuario_destino_id = ?
                    OR (
                        n.usuario_destino_id IS NULL
                        AND (FIND_IN_SET(?, n.rol_destino) > 0 OR FIND_IN_SET('todos', n.rol_destino) > 0)";

        $cursos = self::cursosDelUsuario($db, $usuarioId, $rol);
        if ($cursos !== null) {
            if ($cursos) {
                $sql .= " AND (n.curso_id IS NULL OR n.curso_id IN (" . implode(',', array_fill(0, count($cursos), '?')) . "))";
                array_push($params, ...$cursos);
            } else {
                $sql .= " AND n.curso_id IS NULL";
            }
        }

        // Un tutor solo ve avisos por rol de sus alumnos vinculados.
        if ($rol === 'padre_tutor') {
            $alumnos = self::alumnosDelTutor($db, $usuarioId);
            if ($alumnos) {
                $sql .= " AND (n.alumno_id IS NULL OR n.alumno_id IN (" . implode(',', array_fill(0, count($alumnos), '?')) . "))";
                array_push($params, ...$alumnos);
            } else {
                $sql .= " AND n.alumno_id IS NULL";
            }
        }

        $sql .= "))";
        return [$sql, $params];
    }

    /**
     * Tipos que entran por defecto en la lista y el contador de un rol: todos
     * menos los comunicados, salvo para los roles que los reciben.
     */
    private static function filtroTiposPorDefecto(string $rol): string {
        return self::incluyeComunicados($rol) ? '1 = 1' : "n.tipo <> 'comunicado'";
    }

    /**
     * Notificaciones visibles para el usuario (más nuevas primero), con
     * 'leida' (0/1), 'vencido' (0/1), 'publicado' y 'categoria'. $tipos:
     * filtra por tipo; null = las del rol (con comunicados para Alumno,
     * Padre/Tutor y Preceptor, incluidos los vencidos como historial).
     * $alumnoId: solo las referidas a ese alumno o sin alumno (vista de un
     * tutor con varios hijos). $desdeId: solo las de id mayor (polling).
     */
    public static function visiblesPara(int $usuarioId, string $rol, ?array $tipos = null, int $limite = 30, ?int $alumnoId = null, int $desdeId = 0): array {
        $where = '';
        $params = [];
        if ($tipos !== null) {
            $tipos = array_values($tipos);
            $where .= " AND n.tipo IN (" . implode(',', array_fill(0, count($tipos), '?')) . ")";
            array_push($params, ...$tipos);
        }
        if ($alumnoId !== null) {
            $where .= " AND (n.alumno_id IS NULL OR n.alumno_id = ?)";
            $params[] = $alumnoId;
        }
        if ($desdeId > 0) {
            $where .= " AND n.id > ?";
            $params[] = $desdeId;
        }
        return self::consultar($usuarioId, $rol, $tipos === null, $where, $params, $limite);
    }

    /**
     * Página de la pantalla de Notificaciones con un filtro de FILTROS.
     * Devuelve [filas, hayMas].
     */
    public static function listar(int $usuarioId, string $rol, string $filtro = 'todas', int $offset = 0, int $limite = 20): array {
        $where = '';
        switch ($filtro) {
            case 'no_leidas':
                $where = " AND nl.id IS NULL AND NOT (n.tipo = 'comunicado' AND n.fecha_expiracion IS NOT NULL AND n.fecha_expiracion < CURDATE())";
                break;
            case 'comunicados':
            case 'asistencia':
            case 'cuenta':
                $where = " AND (" . self::sqlCategoria() . ") = '" . $filtro . "'";
                break;
        }
        $filas = self::consultar($usuarioId, $rol, true, $where, [], $limite + 1, $offset);
        $hayMas = count($filas) > $limite;
        return [array_slice($filas, 0, $limite), $hayMas];
    }

    /**
     * Comunicados vigentes hoy para el usuario (tarjeta "Avisos recientes"),
     * más nuevos primero, con 'leida'.
     */
    public static function avisosVigentes(int $usuarioId, string $rol, int $limite = 3): array {
        if (!self::incluyeComunicados($rol)) {
            return [];
        }
        return self::consultar($usuarioId, $rol, false, " AND n.tipo = 'comunicado'", [], $limite);
    }

    /** Ids de los comunicados que el usuario puede ver hoy (incluidos los vencidos del historial). */
    public static function idsComunicadosVisibles(int $usuarioId, string $rol): array {
        if (!self::incluyeComunicados($rol)) {
            return [];
        }
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol, true);
        $stmt = $db->prepare("SELECT n.id FROM notificaciones n WHERE $where AND n.tipo = 'comunicado'");
        $stmt->execute($params);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Consulta común. $porDefecto: aplicar los tipos por defecto del rol
     * (con comunicados, vencidos incluidos, para los roles que los reciben).
     */
    private static function consultar(int $usuarioId, string $rol, bool $porDefecto, string $whereExtra, array $paramsExtra, int $limite, int $offset = 0): array {
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol, $porDefecto && self::incluyeComunicados($rol));
        if ($porDefecto) {
            $where .= ' AND ' . self::filtroTiposPorDefecto($rol);
        }
        $stmt = $db->prepare("SELECT n.*, (nl.id IS NOT NULL) AS leida,
                                     (n.fecha_expiracion IS NOT NULL AND n.fecha_expiracion < CURDATE()) AS vencido,
                                     " . self::SQL_PUBLICADO . " AS publicado,
                                     " . self::sqlCategoria() . " AS categoria
                              FROM notificaciones n
                              LEFT JOIN notificaciones_leidas nl ON nl.notificacion_id = n.id AND nl.usuario_id = ?
                              WHERE $where $whereExtra
                              ORDER BY publicado DESC, n.id DESC
                              LIMIT " . max(1, min(201, $limite)) . " OFFSET " . max(0, $offset));
        $stmt->execute([$usuarioId, ...$params, ...$paramsExtra]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Cantidad de notificaciones visibles no leídas: las del rol, con los
     * comunicados vigentes para Alumno, Padre/Tutor y Preceptor (los
     * vencidos no cuentan).
     */
    public static function contarNoLeidas(int $usuarioId, string $rol): int {
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol);
        $stmt = $db->prepare("SELECT COUNT(*) FROM notificaciones n
                              LEFT JOIN notificaciones_leidas nl ON nl.notificacion_id = n.id AND nl.usuario_id = ?
                              WHERE $where AND " . self::filtroTiposPorDefecto($rol) . " AND nl.id IS NULL");
        $stmt->execute([$usuarioId, ...$params]);
        return (int) $stmt->fetchColumn();
    }

    /** Marca como leídas todas las notificaciones visibles del usuario. Devuelve cuántas marcó. */
    public static function marcarTodasLeidas(int $usuarioId, string $rol): int {
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol, true);
        $stmt = $db->prepare("INSERT IGNORE INTO notificaciones_leidas (notificacion_id, usuario_id)
                              SELECT n.id, ? FROM notificaciones n
                              WHERE $where AND " . self::filtroTiposPorDefecto($rol));
        $stmt->execute([$usuarioId, ...$params]);
        return $stmt->rowCount();
    }

    /**
     * Datos de una notificación para los paneles (JS): texto completo,
     * subtipo (ícono y color), categoría de filtro y, en los comunicados,
     * quién lo publica y la vigencia.
     */
    public static function paraPanel(array $n): array {
        $prefijo = strstr((string) ($n['clave_dedup'] ?? ''), ':', true) ?: '';
        $esComunicado = $n['tipo'] === 'comunicado';
        $subtipo = $esComunicado ? 'comunicado' : (self::SUBTIPOS[$prefijo] ?? ($n['tipo'] === 'alerta' ? 'faltas' : 'aviso'));
        $publicado = $n['publicado'] ?? ($n['publicado_en'] ?? $n['created_at']);
        $dato = [
            'id' => (int) $n['id'],
            'titulo' => $n['titulo'],
            'contenido' => $n['contenido'],
            'tipo' => $n['tipo'],
            'subtipo' => $subtipo,
            'categoria' => $n['categoria'] ?? ($esComunicado ? 'comunicados' : (in_array($prefijo, self::PREFIJOS_ASISTENCIA, true) || $n['tipo'] === 'alerta' ? 'asistencia' : 'cuenta')),
            'prioridad' => $n['prioridad'],
            'fecha' => format_date_short_argentina($publicado),
            'fechaHora' => date('d/m/Y H:i', strtotime($publicado)),
            'orden' => strtotime($publicado),
            // Un comunicado vencido queda en el historial como leído (no suma al contador).
            'leida' => (bool) ($n['leida'] ?? false) || (bool) ($n['vencido'] ?? false),
            'vencido' => (bool) ($n['vencido'] ?? false),
        ];
        // Pedido de restablecimiento de contraseña: lleva a Usuarios con ese
        // usuario resaltado (Admin).
        if ($prefijo === 'pwd') {
            $dato['enlace'] = 'index.php?page=admin/usuarios&solicitud_password=' . (int) substr((string) $n['clave_dedup'], 4);
        }
        if ($esComunicado) {
            $dato['autor'] = 'Dirección';
            $dato['vigencia'] = self::textoVigencia($n['fecha_inicio'] ?? null, $n['fecha_expiracion'] ?? null, date('Y-m-d', strtotime($publicado)));
        }
        return $dato;
    }

    /** "Vigente desde el 04/12/2026 hasta el 20/12/2026", "… sin vencimiento" o "Venció el …". */
    public static function textoVigencia(?string $inicio, ?string $fin, string $publicado): string {
        $f = fn(string $d) => date('d/m/Y', strtotime($d));
        $desde = $inicio ?: $publicado;
        if ($fin && $fin < date('Y-m-d')) {
            return 'Venció el ' . $f($fin);
        }
        return 'Vigente desde el ' . $f($desde) . ($fin ? ' hasta el ' . $f($fin) : ', sin vencimiento');
    }

    /** true si el usuario puede ver esa notificación (para marcarla como leída). */
    public static function esVisiblePara(int $notificacionId, int $usuarioId, string $rol): bool {
        $db = Database::getConnection();
        [$where, $params] = self::filtroVisibilidad($db, $usuarioId, $rol, true);
        $stmt = $db->prepare("SELECT 1 FROM notificaciones n WHERE n.id = ? AND $where AND " . self::filtroTiposPorDefecto($rol) . " LIMIT 1");
        $stmt->execute([$notificacionId, ...$params]);
        return (bool) $stmt->fetchColumn();
    }

    /**
     * Endpoint común "marcar como leída": valida CSRF, que la notificación
     * sea visible para el usuario logueado y guarda en notificaciones_leidas.
     */
    public static function marcarLeidaAjax(string $rol): void {
        require_role($rol);
        header('Content-Type: application/json');
        $userId = (int) $_SESSION['usuario_id'];

        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }

        $notifId = (int) input('notificacion_id', 0);
        if (!$notifId || !self::esVisiblePara($notifId, $userId, $rol)) {
            http_response_code(404);
            echo json_encode(['ok' => false, 'error' => 'Notificación no encontrada.']);
            return;
        }

        Database::getConnection()
            ->prepare("INSERT IGNORE INTO notificaciones_leidas (notificacion_id, usuario_id) VALUES (?, ?)")
            ->execute([$notifId, $userId]);

        echo json_encode(['ok' => true, 'noLeidas' => self::contarNoLeidas($userId, $rol)]);
    }

    /**
     * GET {rol}/notificaciones_ajax?filtro=…&offset=N: una página de la
     * pantalla de Notificaciones (20 por vez, "Ver más").
     */
    public static function listarAjax(string $rol): void {
        require_role($rol);
        header('Content-Type: application/json');
        header('Cache-Control: no-store');
        $userId = (int) $_SESSION['usuario_id'];
        $filtro = (string) input('filtro', 'todas');
        if (!in_array($filtro, self::FILTROS, true)) {
            $filtro = 'todas';
        }
        $offset = max(0, (int) input('offset', 0));
        [$filas, $hayMas] = self::listar($userId, $rol, $filtro, $offset);
        echo json_encode([
            'ok' => true,
            'filtro' => $filtro,
            'items' => array_map([self::class, 'paraPanel'], $filas),
            'hayMas' => $hayMas,
            'noLeidas' => self::contarNoLeidas($userId, $rol),
        ], JSON_UNESCAPED_UNICODE);
    }

    /** POST {rol}/marcar_todas_leidas_ajax: marca todas como leídas. */
    public static function marcarTodasAjax(string $rol): void {
        require_role($rol);
        header('Content-Type: application/json');
        if (!verify_csrf_token((string) input('csrf_token', ''))) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Token de seguridad inválido.']);
            return;
        }
        $userId = (int) $_SESSION['usuario_id'];
        $marcadas = self::marcarTodasLeidas($userId, $rol);
        echo json_encode(['ok' => true, 'marcadas' => $marcadas, 'noLeidas' => self::contarNoLeidas($userId, $rol)]);
    }

    /**
     * Estado para el polling de los roles que reciben comunicados: las
     * últimas notificaciones (con el texto actual, por si se editó un
     * comunicado), los ids de comunicados visibles (para sacar los que el
     * Directivo desactivó) y los avisos vigentes de la tarjeta del inicio.
     */
    public static function estadoParaPolling(int $usuarioId, string $rol): array {
        [$recientes] = self::listar($usuarioId, $rol, 'todas', 0, 20);
        return [
            'recientes' => array_map([self::class, 'paraPanel'], $recientes),
            'comunicadosIds' => self::idsComunicadosVisibles($usuarioId, $rol),
            'avisos' => array_map([self::class, 'paraPanel'], self::avisosVigentes($usuarioId, $rol, 3)),
        ];
    }
}
