<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Código de primer acceso del Padre/Tutor (reglas_del_sistema.md §4:
 * "el Directivo aprueba la vinculación y el Padre/Tutor crea su contraseña
 * en una pantalla de Primer acceso").
 *
 * - El código tiene 6 dígitos y se genera cuando el Directivo aprueba la
 *   vinculación (o cuando lo regenera).
 * - Nunca se guarda en texto plano: se guarda su hash (password_hash) en
 *   usuarios.token_recuperacion y el vencimiento en usuarios.token_expiracion.
 * - Para usarlo hay que conocer email + DNI + código. Con solo el email no
 *   alcanza (ver hallazgo H2).
 * - Después de MAX_INTENTOS fallidos el código se invalida.
 */
class CodigoAcceso {
    public const DIAS_VIGENCIA = 7;
    public const MAX_INTENTOS = 5;

    /**
     * Genera un código nuevo para el usuario, lo guarda hasheado y devuelve
     * el código en texto plano (solo para mostrarlo/enviarlo una vez).
     */
    public static function generar(int $usuarioId, ?PDO $db = null): string {
        $db = $db ?: Database::getConnection();
        $codigo = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $vence = (new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires')))
            ->modify('+' . self::DIAS_VIGENCIA . ' days')
            ->format('Y-m-d H:i:s');
        $db->prepare("UPDATE usuarios SET token_recuperacion = ?, token_expiracion = ?, intentos_codigo = 0 WHERE id = ?")
           ->execute([password_hash($codigo, PASSWORD_DEFAULT), $vence, $usuarioId]);
        return $codigo;
    }

    /**
     * Valida email + DNI + código. Devuelve ['ok' => true, 'usuario' => [...]]
     * o ['ok' => false, 'error' => '...']. Cada fallo con un usuario existente
     * suma un intento; al llegar al máximo el código queda invalidado.
     * Los mensajes de error son genéricos a propósito: no revelan si el email
     * existe o no.
     */
    public static function verificar(string $email, string $dni, string $codigo): array {
        $generico = 'Los datos no coinciden o el código no es válido. Revisá el email, el DNI y el código que te entregó la escuela.';
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT * FROM usuarios WHERE email = ? AND rol = 'padre_tutor' AND primer_acceso = 1 LIMIT 1");
        $stmt->execute([$email]);
        $usuario = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$usuario) {
            return ['ok' => false, 'error' => $generico];
        }

        if (empty($usuario['token_recuperacion']) || empty($usuario['token_expiracion'])) {
            return ['ok' => false, 'error' => 'Todavía no tenés un código de acceso vigente. Pedile uno nuevo a la Dirección de la escuela.'];
        }

        if ((int) ($usuario['intentos_codigo'] ?? 0) >= self::MAX_INTENTOS) {
            return ['ok' => false, 'error' => 'El código quedó bloqueado por demasiados intentos. Pedile uno nuevo a la Dirección de la escuela.'];
        }

        $ahora = new DateTimeImmutable('now', new DateTimeZone('America/Argentina/Buenos_Aires'));
        $vence = new DateTimeImmutable($usuario['token_expiracion'], new DateTimeZone('America/Argentina/Buenos_Aires'));
        if ($ahora > $vence) {
            return ['ok' => false, 'error' => 'El código venció. Pedile uno nuevo a la Dirección de la escuela.'];
        }

        $dniGuardado = preg_replace('/\D/', '', (string) ($usuario['dni'] ?? ''));
        $dniIngresado = preg_replace('/\D/', '', $dni);
        $dniOk = $dniGuardado !== '' && hash_equals($dniGuardado, $dniIngresado);
        $codigoOk = password_verify($codigo, $usuario['token_recuperacion']);

        if (!$dniOk || !$codigoOk) {
            $db->prepare("UPDATE usuarios SET intentos_codigo = intentos_codigo + 1 WHERE id = ?")->execute([$usuario['id']]);
            $restantes = self::MAX_INTENTOS - ((int) $usuario['intentos_codigo'] + 1);
            if ($restantes <= 0) {
                $db->prepare("UPDATE usuarios SET token_recuperacion = NULL, token_expiracion = NULL WHERE id = ?")->execute([$usuario['id']]);
                return ['ok' => false, 'error' => 'El código quedó bloqueado por demasiados intentos. Pedile uno nuevo a la Dirección de la escuela.'];
            }
            return ['ok' => false, 'error' => $generico];
        }

        return ['ok' => true, 'usuario' => $usuario];
    }

    /** Invalida el código después de usarlo. */
    public static function consumir(int $usuarioId, ?PDO $db = null): void {
        $db = $db ?: Database::getConnection();
        $db->prepare("UPDATE usuarios SET token_recuperacion = NULL, token_expiracion = NULL, intentos_codigo = 0 WHERE id = ?")
           ->execute([$usuarioId]);
    }

    /** Email "best effort" con el código (solo si Resend está configurado). */
    public static function enviarPorEmail(array $tutor, string $codigo, string $alumnoNombre): bool {
        require_once __DIR__ . '/EmailService.php';
        require_once __DIR__ . '/../includes/helpers.php';
        $url = url('index.php?page=primer_acceso');
        $html = '<p>Hola ' . e($tutor['nombre']) . ',</p>'
            . '<p>La Dirección de la EEST N°1 aprobó tu vinculación con <strong>' . e($alumnoNombre) . '</strong>.</p>'
            . '<p>Para crear tu contraseña ingresá a <a href="' . e($url) . '">' . e($url) . '</a> con tu email, tu DNI y este código:</p>'
            . '<p style="font-size:24px;font-weight:bold;letter-spacing:4px;">' . e($codigo) . '</p>'
            . '<p>El código vence en ' . self::DIAS_VIGENCIA . ' días y se puede usar una sola vez.</p>';
        try {
            $r = EmailService::enviar($tutor['email'], trim($tutor['nombre'] . ' ' . $tutor['apellido']), 'Tu código de primer acceso — EEST N°1', $html);
            return !empty($r['exito']);
        } catch (Throwable $e) {
            return false;
        }
    }
}
