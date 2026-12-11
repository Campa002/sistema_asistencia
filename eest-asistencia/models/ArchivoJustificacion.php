<?php
/**
 * Archivo adjunto de una justificación (certificado médico, constancia,
 * etc.): PDF, JPG o PNG.
 *
 * - Se valida por contenido (finfo), no por la extensión ni por el tipo que
 *   manda el navegador.
 * - Se guarda fuera de public/, en uploads/justificaciones/, con un nombre
 *   aleatorio; el nombre original solo se guarda en la base para mostrarlo.
 * - Se descarga únicamente por index.php?page=justificacion_archivo, que
 *   controla quién puede verlo (ver puedeVer()).
 */
class ArchivoJustificacion {
    /** Tamaño máximo propio de la aplicación (el de PHP puede ser menor). */
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** Tipo real (finfo) → [extensión guardada, valor de archivo_tipo]. */
    public const TIPOS = [
        'application/pdf' => ['pdf', 'pdf'],
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png' => ['png', 'png'],
    ];

    public static function directorio(): string {
        return dirname(__DIR__) . '/uploads/justificaciones';
    }

    /** Bytes de un valor de php.ini como "2M" o "512K". */
    public static function bytesIni(string $valor): int {
        $valor = trim($valor);
        if ($valor === '' || $valor === '-1' || $valor === '0') return PHP_INT_MAX;
        $n = (float) $valor;
        return (int) match (strtolower(substr($valor, -1))) {
            'g' => $n * 1024 * 1024 * 1024,
            'm' => $n * 1024 * 1024,
            'k' => $n * 1024,
            default => $n,
        };
    }

    /** Máximo efectivo: el menor entre el de la aplicación y los de PHP. */
    public static function maxBytes(): int {
        return min(
            self::MAX_BYTES,
            self::bytesIni((string) ini_get('upload_max_filesize')),
            self::bytesIni((string) ini_get('post_max_size'))
        );
    }

    /** "5 MB", "2 MB", "512 KB". */
    public static function tamanioLegible(int $bytes): string {
        if ($bytes >= 1024 * 1024) {
            return rtrim(rtrim(number_format($bytes / (1024 * 1024), 1, ',', ''), '0'), ',') . ' MB';
        }
        return max(1, (int) round($bytes / 1024)) . ' KB';
    }

    /**
     * Valida un archivo subido. Devuelve [mime, null] si sirve o
     * [null, mensaje de error] si no.
     */
    public static function validar(string $rutaTemporal, int $tamanio, int $error, int $maximo): array {
        $maxTexto = self::tamanioLegible($maximo);
        if ($error === UPLOAD_ERR_NO_FILE) {
            return [null, 'Adjuntá el archivo de la justificación (PDF, JPG o PNG).'];
        }
        if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || $tamanio > $maximo) {
            return [null, "El archivo supera el tamaño máximo de $maxTexto."];
        }
        if ($error !== UPLOAD_ERR_OK || $rutaTemporal === '' || !is_file($rutaTemporal)) {
            return [null, 'No se pudo recibir el archivo. Probá de nuevo.'];
        }
        if ($tamanio <= 0) {
            return [null, 'El archivo está vacío.'];
        }
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($rutaTemporal) ?: '';
        if (!isset(self::TIPOS[$mime])) {
            return [null, 'Solo se aceptan archivos PDF, JPG o PNG.'];
        }
        return [$mime, null];
    }

    /**
     * Valida y guarda el archivo de $_FILES[$campo]. Devuelve
     * ['ok' => true, 'path', 'nombre', 'tipo'] o ['ok' => false, 'error'].
     */
    public static function guardarSubido(string $campo): array {
        $f = $_FILES[$campo] ?? null;
        // Un POST más grande que post_max_size llega sin $_FILES ni $_POST.
        if (!is_array($f) || is_array($f['name'] ?? null)) {
            $f = ['tmp_name' => '', 'size' => 0, 'error' => UPLOAD_ERR_NO_FILE, 'name' => ''];
        }
        $maximo = self::maxBytes();
        [$mime, $error] = self::validar((string) $f['tmp_name'], (int) $f['size'], (int) $f['error'], $maximo);
        if ($error !== null) return ['ok' => false, 'error' => $error];
        if (!is_uploaded_file((string) $f['tmp_name'])) {
            return ['ok' => false, 'error' => 'No se pudo recibir el archivo. Probá de nuevo.'];
        }

        $dir = self::directorio();
        if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
            error_log('ArchivoJustificacion: no se pudo crear ' . $dir);
            return ['ok' => false, 'error' => 'No se pudo guardar el archivo. Avisale a la escuela.'];
        }
        [$extension, $tipo] = self::TIPOS[$mime];
        $nombreGuardado = bin2hex(random_bytes(16)) . '.' . $extension;
        if (!move_uploaded_file((string) $f['tmp_name'], $dir . '/' . $nombreGuardado)) {
            error_log('ArchivoJustificacion: no se pudo mover el archivo a ' . $dir);
            return ['ok' => false, 'error' => 'No se pudo guardar el archivo. Avisale a la escuela.'];
        }
        @chmod($dir . '/' . $nombreGuardado, 0640);

        return [
            'ok' => true,
            'path' => 'justificaciones/' . $nombreGuardado,
            'nombre' => self::nombreVisible((string) $f['name'], $extension),
            'tipo' => $tipo,
        ];
    }

    /** Nombre original sin rutas ni caracteres de control, con la extensión real. */
    public static function nombreVisible(string $original, string $extension): string {
        $base = pathinfo(str_replace('\\', '/', $original), PATHINFO_FILENAME);
        $base = trim(preg_replace('/[\x00-\x1F\x7F"\/\\\\<>:|?*]+/u', '', $base) ?? '');
        if ($base === '') $base = 'justificacion';
        return mb_substr($base, 0, 120) . '.' . $extension;
    }

    /** Ruta absoluta de un archivo_path guardado, o null si no es válido. */
    public static function rutaAbsoluta(?string $archivoPath): ?string {
        if (!$archivoPath || !preg_match('#^justificaciones/[a-f0-9]{32}\.(pdf|jpg|png)$#', $archivoPath)) {
            return null;
        }
        $ruta = dirname(__DIR__) . '/uploads/' . $archivoPath;
        return is_file($ruta) ? $ruta : null;
    }

    /** Borra el archivo guardado (si la justificación no se pudo registrar). */
    public static function borrar(?string $archivoPath): void {
        $ruta = self::rutaAbsoluta($archivoPath);
        if ($ruta) @unlink($ruta);
    }

    /** URL de descarga de una justificación con archivo, o null. */
    public static function url(array $justificacion): ?string {
        return !empty($justificacion['archivo_path'])
            ? 'index.php?page=justificacion_archivo&id=' . (int) $justificacion['id']
            : null;
    }

    /**
     * Quién puede ver el archivo: Admin y Directivo; el Preceptor del curso
     * de esa clase; el tutor vinculado (aprobado) que la envió o cualquier
     * tutor vinculado y aprobado del alumno; y el propio alumno.
     */
    public static function puedeVer(PDO $db, int $usuarioId, string $rol, array $j): bool {
        switch ($rol) {
            case 'admin':
            case 'directivo':
                return true;
            case 'alumno':
                return (int) $j['alumno_id'] === $usuarioId;
            case 'padre_tutor':
                if ((int) $j['enviado_por'] === $usuarioId) return true;
                $stmt = $db->prepare("SELECT 1 FROM vinculaciones WHERE padre_tutor_id = ? AND alumno_id = ? AND estado = 'aprobado' LIMIT 1");
                $stmt->execute([$usuarioId, (int) $j['alumno_id']]);
                return (bool) $stmt->fetchColumn();
            case 'preceptor':
                $stmt = $db->prepare("SELECT 1
                                      FROM detalles_asistencia da
                                      JOIN registros_asistencia reg ON reg.id = da.registro_id
                                      JOIN preceptor_cursos pc ON pc.curso_id = reg.curso_id AND pc.preceptor_id = ? AND pc.activo = 1
                                      WHERE da.id = ? LIMIT 1");
                $stmt->execute([$usuarioId, (int) $j['detalle_id']]);
                return (bool) $stmt->fetchColumn();
        }
        return false;
    }

    /** GET justificacion_archivo&id=N: envía el archivo si el usuario puede verlo. */
    public static function descargar(): void {
        require_auth();
        $id = (int) input('id', 0);
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT id, alumno_id, detalle_id, enviado_por, archivo_path, archivo_nombre, archivo_tipo FROM justificaciones WHERE id = ?");
        $stmt->execute([$id]);
        $j = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$j || !self::puedeVer($db, (int) $_SESSION['usuario_id'], (string) $_SESSION['rol'], $j)) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Archivo no encontrado.';
            return;
        }
        $ruta = self::rutaAbsoluta($j['archivo_path']);
        if (!$ruta) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Archivo no encontrado.';
            return;
        }

        $mime = array_search($j['archivo_tipo'], array_map(fn($t) => $t[1], self::TIPOS), true) ?: 'application/octet-stream';
        $nombre = (string) ($j['archivo_nombre'] ?: basename($ruta));
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $nombre);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . filesize($ruta));
        header('Content-Disposition: inline; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($nombre));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        readfile($ruta);
    }
}
