<?php
require_once __DIR__ . '/ConfiguracionSistema.php';

/**
 * Ubicación de mysqldump (o mariadb-dump) en Windows y Linux. La usan el
 * backup de Gestión Técnica y scripts/generar_sql_completo.php.
 */
class Mysqldump {
    /**
     * Busca el ejecutable, en este orden:
     *  1. El parámetro mysqldump_path de Gestión Técnica, si apunta a un archivo.
     *  2. Rutas típicas de XAMPP (Windows y Linux) y de paquetes Linux.
     *  3. Las carpetas del PATH del sistema (equivalente a which/where, sin
     *     depender de shell_exec, que suele estar deshabilitado en hostings).
     */
    public static function localizar(): ?string {
        $configurado = '';
        try {
            $configurado = trim((string) ConfiguracionSistema::getValor('mysqldump_path', ''));
        } catch (Throwable $e) {
            // Sin base o sin la tabla: se sigue con las rutas típicas.
        }
        if ($configurado !== '' && is_file($configurado)) {
            return $configurado;
        }

        $esWindows = DIRECTORY_SEPARATOR === '\\';
        $nombres = $esWindows ? ['mysqldump.exe', 'mariadb-dump.exe'] : ['mysqldump', 'mariadb-dump'];
        $candidatos = $esWindows
            ? [
                'C:\\xampp\\mysql\\bin\\mysqldump.exe',
                dirname(PHP_BINARY) . '\\..\\mysql\\bin\\mysqldump.exe',
            ]
            : [
                '/usr/bin/mysqldump', '/usr/bin/mariadb-dump',
                '/usr/local/bin/mysqldump', '/usr/local/bin/mariadb-dump',
                '/usr/local/mysql/bin/mysqldump',
                '/opt/lampp/bin/mysqldump',
                '/usr/sbin/mysqldump',
            ];

        foreach (array_filter(explode(PATH_SEPARATOR, (string) getenv('PATH'))) as $dir) {
            foreach ($nombres as $nombre) {
                $candidatos[] = rtrim($dir, '\\/') . DIRECTORY_SEPARATOR . $nombre;
            }
        }

        foreach ($candidatos as $candidato) {
            $real = @realpath($candidato);
            if ($real !== false && is_file($real) && ($esWindows || is_executable($real))) {
                return $real;
            }
        }
        return null;
    }
}
