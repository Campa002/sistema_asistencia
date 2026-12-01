# Sistema de Gestión de Asistencia — EEST N°1 "Eduardo Ader"

Aplicación web (PWA) para registrar y consultar la asistencia escolar:
toma de asistencia por materia, cálculo de faltas según las reglas
institucionales, llegadas tarde, retiros anticipados, justificaciones,
reemplazos de preceptores, alertas por inasistencias, mensajería privada y
reportes.

## Stack

- PHP nativo **8.0 o superior** (sin frameworks), MVC simple.
- MySQL / MariaDB con PDO (sentencias preparadas).
- HTML dentro de archivos `.php`, CSS propio y JavaScript vanilla.
- Sesiones PHP nativas (sin JWT). Actualización por *polling* (sin WebSockets).
- Ruteo por query string (`index.php?page=rol/vista`): no necesita `mod_rewrite` ni `.htaccess`.
- Dompdf para los PDF de reportes (ya incluido en `vendor/`, no hace falta Composer).
- Chart.js **4.4.1** para los gráficos, copia local en `public/assets/vendor/chart/chart.umd.min.js` (no depende de internet; si no carga, los paneles siguen funcionando sin gráficos). Para actualizarlo, reemplazar ese archivo y anotar acá la versión nueva.

## Roles

| Rol | Qué hace |
|---|---|
| **Administrador** | Usuarios, cursos, materias, horarios, corrección y anulación de asistencias (con auditoría), cierre mensual, reportes CSV/PDF, comunicados, configuración, backups, mensajes institucionales. |
| **Directivo** | Aprueba alumnos (y los matricula) y vinculaciones de padres/tutores, asigna reemplazos, consulta asistencia institucional, alertas de 10/20/28 faltas con registro de actas, mensajes con Administración. |
| **Preceptor** | Toma asistencia por materia (con regla de 15 minutos), edita dentro del mes abierto, registra retiros anticipados, aprueba/rechaza justificaciones, mensajes con tutores y Administración. |
| **Alumno** | Consulta su asistencia, faltas, notificaciones y vincula a su padre/madre/tutor. No chatea. |
| **Padre/Tutor** | Consulta la asistencia de sus hijos vinculados, envía justificaciones y conversa con el preceptor. Crea su contraseña en "Primer acceso" con un código que le entrega la Dirección. |

## Instalación en XAMPP

Guía paso a paso: [`eest-asistencia/guia_instalacion.md`](eest-asistencia/guia_instalacion.md). Resumen:

1. Copiar `eest-asistencia` a `C:\xampp\htdocs\`.
2. Crear la base `eest_asistencia` (cotejamiento `utf8mb4_unicode_ci`).
3. Importar, en este orden: `sql/database.sql`, `sql/seed.sql`, `sql/updates.sql`.
4. Abrir `http://localhost/eest-asistencia/public/index.php`.

### Actualizar una base existente

Si ya tenés la base de la versión anterior (con datos reales), **no**
importes `database.sql` ni `seed.sql`. Hacé un backup y después importá
solo `sql/updates.sql`: es idempotente (se puede correr más de una vez) y
no borra datos. Al final muestra consultas de diagnóstico para revisar a mano.
Después, recalculá los resúmenes del ciclo lectivo:

```bash
php eest-asistencia/scripts/recalcular_resumenes.php
```

(o Admin → Gestión Técnica → "Recalcular resúmenes de asistencia").

## Usuarios de prueba

Vienen en `sql/seed.sql` (datos ficticios). Contraseña de todos: `password`.

| Rol | Email |
|---|---|
| Administrador | `admin@eest1.edu.ar` |
| Directivo | `directivo@eest1.edu.ar` |
| Preceptor | `preceptor@eest1.edu.ar` (1° 1ª y 4° 1ª) |
| Preceptor | `preceptor2@eest1.edu.ar` (5° 2ª) |
| Alumno | `lucas.alumno@eest1.edu.ar` (4° 1ª, doble turno) |
| Padre/Tutor | `carlos.padre@eest1.edu.ar` (padre de Lucas) |
| Preceptor con contraseña provisoria | `preceptor.nuevo@eest1.edu.ar` (debe cambiarla al entrar) |
| Alumna pendiente de aprobación | `sofia.pendiente@eest1.edu.ar` |

## Tests

```bash
php eest-asistencia/tests/run.php
```

En XAMPP: `C:\xampp\php\php.exe tests\run.php` desde la carpeta
`eest-asistencia`. Prueban, sin base de datos, el cálculo de faltas, la
regla de 15 minutos, el cierre mensual y los umbrales de alertas. El
checklist de pruebas manuales está en
[`eest-asistencia/tests/integracion.md`](eest-asistencia/tests/integracion.md).

## Estructura

```
eest-asistencia/
├── public/            index.php (único punto de entrada y router), assets/ (incluye vendor/chart), PWA (manifest, service worker)
├── controllers/       un controller por rol y por sección del Admin
├── models/            acceso a datos y reglas (Asistencia, CalculadoraFaltas, NotificacionFaltas, CierreMensual, ...)
├── views/             auth/, admin/, directivo/, preceptor/, alumno/, padre_tutor/, layouts/, errors/
├── includes/          sesión, permisos y helpers (e(), csrf_token(), ...)
├── config/            base de datos y email (credenciales por variables de entorno o *.local.php)
├── sql/               database.sql, seed.sql, updates.sql
├── scripts/           recalcular_resumenes.php (tareas de consola)
├── tests/             run.php e integracion.md
├── docs/              reglas, informe, aclaraciones, DEPLOY.md, AUDITORIA_FINAL.md
├── backups/           backups generados desde Gestión Técnica (no se suben a git)
└── vendor/            Dompdf (commiteado a propósito)
```

## Documentación

- [`docs/reglas_del_sistema.md`](eest-asistencia/docs/reglas_del_sistema.md): reglas que manda sobre todo lo demás.
- [`docs/informe_actualizado.md`](eest-asistencia/docs/informe_actualizado.md) y [`docs/aclaraciones.md`](eest-asistencia/docs/aclaraciones.md).
- [`docs/DEPLOY.md`](eest-asistencia/docs/DEPLOY.md): requisitos y pasos para el servidor (Apache o Nginx, Windows o Linux).
- [`docs/AUDITORIA_FINAL.md`](eest-asistencia/docs/AUDITORIA_FINAL.md): estado de esta entrega y pendientes.
