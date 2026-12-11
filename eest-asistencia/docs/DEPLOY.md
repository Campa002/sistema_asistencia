# Despliegue en servidor — Sistema de Gestión de Asistencia (EEST N°1)

Guía para instalar o actualizar el sistema en el servidor institucional
(GEdeCon) o cualquier otro. Para una PC con XAMPP ver
`guia_instalacion.md`.

## 1. Requisitos

- **PHP 8.0 o superior** (desarrollado sobre 8.0; probado también con 8.3).
- **Extensiones PHP:** `pdo_mysql`, `mbstring`, `curl` (emails con Resend),
  `gd` (PDF de reportes con Dompdf), `json`, `session`, `openssl`.
- **MySQL 5.7+/8 o MariaDB 10.4+**, motor InnoDB, `utf8mb4`.
- **Composer: no hace falta.** `vendor/` (Dompdf) está commiteado a propósito.
- **mod_rewrite: no hace falta.** Todo el ruteo es por query string
  (`index.php?page=...`).
- **Permisos de escritura** para el usuario del servidor web en:
  - `vendor/dompdf/dompdf/lib/fonts/` (caché de fuentes de Dompdf).
- **Backups:** se hacen fuera de la aplicación, con phpMyAdmin o
  `mysqldump` (ver sección 6).

## 2. Configuración sin tocar código

- **URL base:** se calcula sola (`config/constants.php`), sirve en la raíz
  o en una subcarpeta.
- **Base de datos** (`config/database.php`), en este orden:
  1. `config/database.local.php` (copiar de `database.example.php`; está
     en `.gitignore`). Si existe, sus valores mandan sobre las variables
     de entorno.
  2. Variables de entorno `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`,
     `DB_PASS`, `DB_CHARSET`, `DB_TIMEZONE` (recomendado en el servidor:
     en ese caso no crear `database.local.php`).
  3. Valores de XAMPP (`root` sin contraseña).
- **Zona horaria:** PHP trabaja en `America/Argentina/Buenos_Aires` y la
  conexión hace `SET time_zone = '-03:00'` (`DB_TIMEZONE`). Así `NOW()` da
  la hora argentina aunque el servidor MySQL esté en UTC. Vacío = usar la
  zona del servidor MySQL.
- **Email (opcional):** `RESEND_API_KEY` por variable de entorno o en
  `config/email.local.php` (ver `email.example.php`). Sin clave el sistema
  funciona igual.

## 3. Instalación nueva

### Probar (XAMPP o cualquier servidor de prueba)

Crear la base `eest_asistencia` (`utf8mb4_unicode_ci`) e importar **solo**
`sql/eest_asistencia.sql`. Trae la estructura completa, los datos reales de
la escuela y datos demo; no hace falta recalcular. Usuarios demo en el
`README.md` (contraseña `1234`).

### Producción (GEdeCon)

```sql
CREATE DATABASE eest_asistencia CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'eest_user'@'localhost' IDENTIFIED BY 'CONTRASEÑA_REAL';
GRANT ALL PRIVILEGES ON eest_asistencia.* TO 'eest_user'@'localhost';
FLUSH PRIVILEGES;
```

```bash
mysql -u eest_user -p eest_asistencia < sql/eest_asistencia.sql
mysql -u eest_user -p eest_asistencia < sql/limpiar_demo.sql
```

1. `eest_asistencia.sql` carga la base completa.
2. `limpiar_demo.sql` borra todo lo ficticio (alumnos, tutores, cuentas
   demo, asistencias, justificaciones, mensajes, notificaciones,
   reemplazos, log y registro de backups) y conserva la
   institución, especialidades, bloques, cursos y turnos, materias, el
   horario, la configuración, los preceptores de la escuela con sus cursos
   y `admin@eest1.edu.ar`. Va en una transacción y se puede correr dos veces
   sin problema.
3. El Admin entra con `admin@eest1.edu.ar` / `1234`; el sistema le
   exige cambiar la contraseña en ese primer ingreso.
4. El Admin da de alta a los directivos, alumnos y padres/tutores
   (Admin → Usuarios → "Agregar usuario"). Se crean sin contraseña: cada
   uno la crea la primera vez que pone su email en el inicio de sesión.
5. Se les comunica a los preceptores su contraseña provisoria (`1234`):
   al primer ingreso el sistema les pide cambiarla.
6. No hay registro público. A un alumno se le asigna el curso al crearlo
   y a un Padre/Tutor, sus hijos. Los alumnos también pueden pedir la
   vinculación de su padre/madre/tutor desde su panel (la aprueba el
   Directivo).

No hace falta correr `updates.sql` ni recalcular: el archivo ya los trae.

## 4. Actualizar una base existente con datos

Nunca importar `eest_asistencia.sql` sobre una base con datos reales:
reemplaza todas las tablas.

1. Hacer un backup completo de la base.
2. Importar **solo** `sql/updates.sql`. Es idempotente: comprueba cada
   cambio antes de hacerlo y se puede correr varias veces sin perder datos.
   Después importar **`sql/actualizacion_2026_12.sql`** (también se puede
   correr varias veces): contraseñas demo `1234`, columna
   `materias.abreviatura`, usuarios sin contraseña (`password_hash` NULL),
   tabla `solicitudes_password` ("¿Olvidaste tu clave?"). Por consola:
   `mysql -u root eest_asistencia < sql/actualizacion_2026_12.sql`.
   Después importar **`sql/actualizacion_2026_12b.sql`** (también se
   puede correr varias veces): la alerta de 20 faltas pasa a ser un segundo
   aviso a tutores, alumno y preceptores (actualiza las ya enviadas y borra
   las copias de la Dirección), borra la tabla `actas_inasistencia`, pasa
   los registros "cerrada" a "abierta", quita `registros_asistencia.cierre_mensual_id`
   y `cerrado_en` y borra la tabla `cierres_mensuales` (no hay cierre
   mensual: ningún mes queda bloqueado). Por consola:
   `mysql -u root eest_asistencia < sql/actualizacion_2026_12b.sql`.
   Por último importar **`sql/actualizacion_2026_12c.sql`** (también se
   puede correr varias veces): quita el estado "ausente con presente" (las
   tomas y el historial de cambios con ese estado pasan a "llegada tarde",
   conservando la hora de llegada, y se recalculan las faltas de esos días
   en `resumen_asistencia_diaria`), lo saca de las columnas `estado` de
   `detalles_asistencia` y `estado_anterior`/`estado_nuevo` de
   `historial_cambios_asistencia`, corrige el texto de los avisos de
   llegada tarde ya enviados, borra la clave `regla_15_minutos` y deja sin
   leer los avisos de faltas (10, 20 y 28) de alumnos y padres/tutores
   (borra esas lecturas de `notificaciones_leidas`). Por consola: `mysql -u root eest_asistencia < sql/actualizacion_2026_12c.sql`.
3. Revisar las consultas de diagnóstico que muestra al final (no modifican
   nada): alumnos activos sin curso en el ciclo actual (asignarlos en
   Admin → Usuarios → Editar), registros "modificada" sin auditoría de un
   administrador y cursos con clases en los tres turnos el mismo día.
4. **Recalcular los resúmenes de todo el ciclo lectivo actual** (obligatorio:
   cambió la forma de calcular las faltas por turno principal y contraturno
   y se agregó la marca de bloques "sin toma"), por consola:
   ```bash
   php scripts/recalcular_resumenes.php            # todo el ciclo lectivo actual
   php scripts/recalcular_resumenes.php --simular  # solo muestra cuántos días recalcularía
   ```
   En XAMPP: `C:\xampp\php\php.exe scripts\recalcular_resumenes.php`.

   El recálculo no envía alertas ni emails. También conviene repetirlo si se
   corrige el horario (`asignaciones_materias`) de un curso.

### Qué agrega `updates.sql`

| Cambio | Para qué |
|---|---|
| `usuarios.intentos_codigo` | Intentos fallidos del código de primer acceso del tutor (se bloqueaba a los 5). Ya no se usa: el código se quitó en `actualizacion_2026_12.sql`. |
| Tabla `retiros_anticipados` | Motivo, mayor/menor de edad, adulto que retira (nombre, apellido, DNI), observaciones y quién registró cada retiro. |
| `notificaciones.usuario_destino_id`, `alumno_id`, `clave_dedup` (+ índice único) | Alertas dirigidas a un usuario puntual y sin repetir. |
| Claves `alerta_faltas_aviso` (10) y `alerta_faltas_acta` (20) | Umbrales de alerta editables en Admin → Configuración (28 sigue siendo `maximo_faltas`). |
| Tabla `actas_inasistencia` | Registraba el acta de la alerta de 20 faltas. La borra `actualizacion_2026_12b.sql`: las 20 faltas son un segundo aviso. |
| Clave `mysqldump_path` | Ruta de mysqldump si `scripts/generar_sql_completo.php` no lo encuentra solo. |
| Borra la clave `maximo_tardanzas` | Contradecía la regla de 0,25 por llegada tarde; no se usaba. |
| Clave `alertas_tarde_desde` (uso interno) | Fecha y hora desde la que se avisan llegadas tarde: al aplicar `updates.sql` queda en "ahora menos 7 días", así no se avisa el historial viejo; después se avisa cada llegada tarde nueva aunque se cargue días más tarde. No se toca si ya existe. |
| `resumen_asistencia_diaria.sin_toma` | Marca el turno principal o contraturno con clases pero sin asistencia tomada ("Sin toma"). |

## 5. Servidor web

### Apache

Apuntar el sitio (o un alias) a la carpeta `public/`, o servir el proyecto
completo y entrar por `.../public/index.php`. `public/.htaccess` solo
agrega el tipo MIME del manifest de la PWA (requiere `mod_mime`, que viene
activo casi siempre).

### Nginx

El `.htaccess` no se lee. Configuración mínima (ajustar rutas y versión
de PHP-FPM):

```nginx
server {
    listen 80;
    server_name asistencia.ejemplo.edu.ar;
    root /var/www/eest-asistencia/public;
    index index.php;

    # Tipo MIME del manifest de la PWA (equivalente al .htaccess)
    types { application/manifest+json webmanifest; }
    include /etc/nginx/mime.types;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
        # Credenciales por entorno (en lugar de database.local.php):
        # fastcgi_param DB_USER eest_user;
        # fastcgi_param DB_PASS CONTRASEÑA_REAL;
    }

    # Nunca servir carpetas internas aunque se apunte mal el root.
    location ~ ^/(config|controllers|models|views|includes|sql|backups|uploads|vendor|tests|docs)/ { deny all; }
}
```

Importante: si el `root` apunta a la carpeta del proyecto y no a
`public/`, las carpetas `config/`, `sql/`, `backups/`, `uploads/`, etc.
quedan expuestas por URL (`uploads/.htaccess` igual bloquea esa carpeta en
Apache). Con Apache pasa lo mismo: apuntar siempre a `public/`
o bloquear esas carpetas.

### HTTPS

La PWA (instalación y service worker) necesita HTTPS en el servidor real
(en `localhost` funciona sin HTTPS).

### Archivos de justificaciones (`uploads/`)

El Padre/Tutor adjunta a cada justificación un PDF, JPG o PNG. Se guardan
en `uploads/justificaciones/` (fuera de `public/`, con nombre aleatorio) y
solo se descargan desde la aplicación, por
`index.php?page=justificacion_archivo&id=N`, que controla quién puede verlos
(Admin, Directivo, el Preceptor del curso, los tutores vinculados del alumno
y el alumno). En el servidor:

- La carpeta `uploads/` tiene que poder escribirla el usuario de PHP
  (`uploads/justificaciones/` se crea sola la primera vez).
- El tamaño máximo es 5 MB, o menos si `upload_max_filesize` o
  `post_max_size` de PHP son menores (en XAMPP vienen en 2M y 8M: el
  formulario muestra el máximo real). Para permitir 5 MB, subir
  `upload_max_filesize` a 5M en `php.ini`.
- Incluir `uploads/` en las copias de seguridad, junto con la base.

## 6. Backups

La aplicación no hace copias de seguridad (Admin → Configuración ya no
tiene esa sección). Hacerlas con phpMyAdmin (Exportar → SQL) o por
consola:

```bash
mysqldump -u USUARIO -p --single-transaction --routines --triggers eest_asistencia > backups/backup_AAAA-MM-DD.sql
```

En Linux: instalar `mariadb-client` o `mysql-client`. Guardar las copias
en `backups/` (fuera de git) o fuera del servidor. Nota: las versiones nuevas
de `mariadb-dump` agregan una primera línea
`/*M!999999\- enable the sandbox mode */` que **MySQL** no entiende; si se
restaura un backup de MariaDB en MySQL, borrar esa línea antes.

## 7. Qué no subir nunca

- `config/*.local.php`, `.env` (credenciales).
- Contenido de `backups/` y de `uploads/` (datos reales de alumnos).
- Dumps con datos reales: el repositorio solo tiene `eest_asistencia.sql`,
  que tiene los datos de la escuela (cursos, horario, preceptores) y datos
  demo ficticios. Si se regenera, usar `scripts/generar_sql_completo.php`
  (sección 9), que se niega a exportar si encuentra datos personales.

## 8. Verificación después del despliegue

1. Abrir `.../public/index.php?page=login` y entrar con un usuario.
2. `php tests/run.php` en el servidor (si hay consola).
3. Recorrer `tests/integracion.md`, al menos los puntos 1, 4 y 8.

## 9. Regenerar `sql/eest_asistencia.sql`

`sql/eest_asistencia.sql` es la base completa de instalación (estructura +
datos de la escuela + demo). Cada vez que se agrega algo a `updates.sql`
hay que regenerarlo, para que una instalación nueva ya lo traiga:

1. Crear una base de trabajo vacía (`utf8mb4_unicode_ci`), por ejemplo
   `eest_regenerar`, e importar el `sql/eest_asistencia.sql` actual.
2. Aplicar `sql/updates.sql` sobre esa base.
3. Si el cambio afecta el cálculo de faltas, recalcular:
   `php scripts/recalcular_resumenes.php`.
4. Vaciar los registros técnicos (el recálculo deja una línea en el log):
   ```sql
   DELETE FROM log_actividad;
   DELETE FROM backups_registro;
   ```
5. Apuntar la conexión a esa base (`config/database.local.php` o
   variables de entorno; recordar que `database.local.php` manda) y correr,
   desde la carpeta `eest-asistencia`:
   ```bash
   php scripts/generar_sql_completo.php
   ```
   En XAMPP: `C:\xampp\php\php.exe scripts\generar_sql_completo.php`.
6. Revisar `git diff sql/eest_asistencia.sql` (tienen que verse solo los
   cambios esperados) y commitear. Si el archivo supera los 30 MB el
   script también escribe `sql/eest_asistencia.sql.zip` (para phpMyAdmin
   con límite de subida bajo): commitear los dos juntos.

Las tablas grandes (asistencias, resúmenes, auditoría, justificaciones,
notificaciones) se exportan con INSERT extendidos de hasta ~500 KB, que
entran en el `max_allowed_packet` de 1 MB de XAMPP; el resto, con un
INSERT por fila. Las fechas `TIMESTAMP` se exportan en UTC (el archivo fija
`time_zone='+00:00'` al importar), así no se corren de hora si la base se
importa en un servidor con otra zona horaria.

El script usa las mismas opciones de `mysqldump` que el archivo original,
le pone el mismo encabezado y quita lo que no funciona en XAMPP o MySQL 8
(línea "sandbox" de mariadb-dump, `DEFINER`, colaciones `uca1400`). Busca
`mysqldump` en la clave `mysqldump_path` de `configuracion_sistema`, en las
rutas típicas de XAMPP y Linux y en el `PATH` (`models/Mysqldump.php`).

**Se niega a exportar** (y no escribe nada) si encuentra emails fuera de
`@eest1.edu.ar`, `@alumnos.eest1.edu.ar` y `@familias.eest1.edu.ar`, filas
en `log_actividad` o `backups_registro`, o acentos rotos (`Ã`, texto guardado
con la codificación equivocada) en datos o comentarios: explica qué encontró para
corregirlo antes. Nunca regenerar el archivo desde la base de producción.

Para que no aparezcan acentos rotos, importar siempre en UTF-8: desde
phpMyAdmin o con `mysql --default-character-set=utf8mb4`. `updates.sql` y
`limpiar_demo.sql` empiezan con `SET NAMES utf8mb4`, y `updates.sql` repara
las descripciones dañadas por una ejecución anterior sin esa línea.
