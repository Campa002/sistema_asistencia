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
| **Administrador** | Usuarios (los crea sin contraseña, con los 5 roles), cursos, materias, reportes (filtros en la URL, indicadores con variación contra el período anterior, gráficos, rankings de alumnos y cursos, detalle de cada alumno y exportación CSV/PDF con los filtros), configuración (ajustes, registro de actividad), mensajes institucionales. Ve los comunicados, pero no los publica. |
| **Directivo** | Aprueba vinculaciones de padres/tutores, asigna reemplazos, consulta asistencia institucional (por curso y fecha, alumno por alumno), publica los comunicados globales, ve en su Inicio los alumnos con 10/20/28 faltas y registra las actas, mensajes con Administración. |
| **Preceptor** | Toma asistencia por materia (llegadas tarde con su hora), edita registros de cualquier mes (no hay cierre mensual), registra retiros anticipados (botón RA de la toma, con su modal), aprueba/rechaza justificaciones (también las fuera de término), mensajes con tutores y Administración. |
| **Alumno** | Consulta su asistencia (días con clase, presentes, faltas, porcentaje y faltas por materia), el detalle de cada día con clase, su horario semanal, notificaciones y vincula a su padre/madre/tutor. No chatea. |
| **Padre/Tutor** | Consulta la asistencia de sus hijos vinculados (los mismos números y el mismo detalle por día que ve el alumno), envía justificaciones (adjuntando el certificado en PDF, JPG o PNG) y conversa con el preceptor. Crea su contraseña la primera vez que pone su email en el inicio de sesión. |

## Menú de cada rol

Los cinco paneles usan el diseño del Administrador: el mismo menú lateral, el
mismo encabezado (con el nombre del rol: "Administrador", "Directivo",
"Preceptor", "Alumno", "Padre/Tutor") y los mismos títulos, tarjetas, tablas,
botones, insignias, modales y chat, definidos una sola vez en
`public/assets/css/styles.css`. Cada panel solo agrega en su CSS lo que es
propio de esa pantalla.

| Rol | Menú lateral |
|---|---|
| **Administrador** | Panel, Gestión de Cursos, Materias, Usuarios, Mensajes, Reportes, Configuración. Mi Perfil, desde el encabezado. |
| **Directivo** | Panel, Solicitudes, Vinculaciones, Reemplazos, Asistencia, Comunicados, Notificaciones, Mensajes, Mi Perfil. El Panel muestra arriba los totales del ciclo lectivo (días con clase, presentes, ausentes, llegadas tarde, vinculaciones pendientes y reemplazos por asignar), la "Asistencia de hoy" de toda la escuela (presentes —con llegadas tarde y retiros—, ausentes, llegadas tarde y retiros anticipados, contando alumnos) y accesos rápidos: Asistencia de hoy, Buscar Alumno, Nuevo Reemplazo e Imprimir Reporte. |
| **Preceptor** | Panel, Asistencia, Historial, Alumnos, Justificaciones, Mensajes, Notificaciones, Mi Perfil. Los retiros anticipados se cargan desde la toma (botón RA). |
| **Alumno** | Panel, Asistencia, Horarios, Notificaciones, Padre/Tutor, Mi Perfil. |
| **Padre/Tutor** | Resumen, Registro, Mensajes, Justificaciones, Mi Perfil. Registro y Justificaciones aparecen cuando tiene un alumno vinculado. |

- **Horarios (Alumno):** muestra la semana de su propio curso con la grilla
  que antes tenía el Administrador (un bloque por día, el día de hoy
  resaltado). Solo ve su curso, aunque se cambie la URL. Si todavía no tiene
  curso asignado, ve el aviso "Todavía no tenés un curso asignado".
- **El Administrador ya no tiene Horarios:** `index.php?page=admin/horarios`
  redirige al Panel. El horario se sigue cargando en `asignaciones_materias`
  (ver [`docs/DEPLOY.md`](eest-asistencia/docs/DEPLOY.md)).
- **Celular:** en todos los roles el menú lateral se abre con el botón de
  menú del encabezado y se cierra al elegir una opción. No hay barra
  inferior.
- Si después de actualizar el sistema se ve el diseño viejo, ver
  [`guia_instalacion.md`](eest-asistencia/guia_instalacion.md) (borrar los datos del sitio y recargar).

## Asistencia del alumno y del tutor

- **Días con clase:** días del ciclo lectivo, hasta hoy, en los que el
  curso del alumno tuvo al menos una toma de asistencia (no anulada).
  **Porcentaje de asistencia** = (días con clase − faltas) / días con
  clase, con un decimal. Las faltas son las oficiales
  (`resumen_asistencia_diaria`). El mismo número aparece en el Alumno, el
  Padre/Tutor, el Preceptor, el Directivo y los Reportes del Admin (también
  en el CSV y el PDF). Ver `docs/reglas_del_sistema.md` §12.
- **Presentes:** días con clase en los que el alumno asistió (presente,
  llegada tarde o retiro anticipado); un día ausente, justificado o no, no
  cuenta (20 días con clase y 5 ausentes = 15 presentes). No depende de las
  faltas fraccionarias. Para un curso o la escuela es la suma de los
  alumnos. Se calcula en un solo lugar (`Reporte::presentesPorCursoYAlumno`)
  y aparece en todos los paneles, en los Reportes del Admin y en sus
  exportaciones.
- **Mis faltas por materia (Alumno):** clases y faltas de cada materia con
  el peso de cada estado. La suma puede superar el total oficial porque el
  tope de 1 falta por día se aplica al total del día.
- **Advertencia del máximo de faltas:** en rojo en el Alumno y en el
  Padre/Tutor. Pasa arriba de todo desde las 20 faltas y, al llegar a 28,
  avisa que hay que pedir una extensión a los directivos.
- **Detalle de cada día:** en el calendario del Alumno (Asistencia) y en el
  Registro del Padre/Tutor, cada día con clase se puede tocar: muestra cada
  clase con horario, turno, materia, estado (presente, tarde con la hora,
  ausente, retirado con la hora o justificado) y la falta que sumó cada
  turno. Los días sin tomas dicen "No hubo clase este día" o "Sin toma de
  asistencia".
- **Registros recientes:** los últimos 10 días con clase, del más nuevo al
  más viejo, con la falta del día y "Presente en todas las clases",
  "Ausente en todos los horarios" o una línea por cada clase con novedades
  (por ejemplo `08:35–11:55 · Mañana · Física · Ausente`).
- El detalle se pide a `alumno/detalle_dia_ajax?fecha=AAAA-MM-DD` (siempre
  del alumno que inició sesión) y a
  `padre_tutor/detalle_dia_ajax?fecha=AAAA-MM-DD&alumno_id=N` (solo hijos
  con vinculación aprobada; si no, 403). Una fecha inválida responde 422.

## Instalación en XAMPP

Guía paso a paso: [`eest-asistencia/guia_instalacion.md`](eest-asistencia/guia_instalacion.md). Resumen:

1. Copiar `eest-asistencia` a `C:\xampp\htdocs\`.
2. Crear la base `eest_asistencia` (cotejamiento `utf8mb4_unicode_ci`).
3. Importar **solo** `sql/eest_asistencia.sql`. Trae la estructura completa,
   los datos reales de la escuela (cursos, turnos, materias, horario y
   preceptores) y datos demo para probar. No hace falta recalcular nada.
   Pesa unos 37 MB y entra en el límite de 40 MB de XAMPP; si phpMyAdmin
   muestra un límite más bajo, importar en su lugar
   `sql/eest_asistencia.sql.zip` (2 MB, mismo contenido: phpMyAdmin lo
   descomprime solo). Por consola:
   `C:\xampp\mysql\bin\mysql.exe -u root eest_asistencia < sql\eest_asistencia.sql`.
4. Abrir `http://localhost/eest-asistencia/public/index.php` y entrar con
   un usuario demo (contraseña `1234`).

### Producción (servidor de la escuela)

Crear la base → importar `sql/eest_asistencia.sql` → correr
`sql/limpiar_demo.sql` (borra alumnos, tutores, asistencias y cuentas demo;
deja cursos, materias, horario, preceptores y el administrador) → el Admin
entra con `admin@eest1.edu.ar` / `1234` y el sistema le exige cambiarla
→ da de alta a los directivos → se les comunica a los preceptores su
contraseña provisoria (`1234`; la cambian en el primer ingreso).
Detalle en [`docs/DEPLOY.md`](eest-asistencia/docs/DEPLOY.md).

### Actualizar una base existente con datos

**No** importes `eest_asistencia.sql` (reemplaza todo). Hacé un backup y
después importá solo `sql/updates.sql`, luego `sql/actualizacion_2026_12.sql`, `sql/actualizacion_2026_12b.sql` (las 20 faltas pasan a ser un segundo aviso, se borran las tablas `actas_inasistencia` y `cierres_mensuales` y los registros "cerrada" vuelven a "abierta") y por último `sql/actualizacion_2026_12c.sql` (sin "ausente con presente": esas tomas pasan a "llegada tarde" y se recalculan sus faltas; los avisos de faltas de alumnos y tutores quedan sin leer): son idempotentes (se puede correr más
de una vez) y no borra datos. Al final muestra consultas de diagnóstico para
revisar a mano. Después, recalculá los resúmenes del ciclo lectivo:

```bash
php eest-asistencia/scripts/recalcular_resumenes.php
```

## Usuarios demo

Vienen en `sql/eest_asistencia.sql` (datos ficticios, salvo los
preceptores de la escuela). Contraseña de todos: `1234`.
**En producción se borran con `sql/limpiar_demo.sql`.**

No hay registro público: los usuarios (de los 5 roles) los crea el Administrador desde Usuarios, sin contraseña. La primera vez que el usuario pone su email en el inicio de sesión, el sistema le pide "Creá tu contraseña" y entra.

Si un usuario olvida su contraseña, usa "¿Olvidaste tu clave?" en el inicio de sesión: se crea una solicitud para el Administrador, que recibe el aviso en la campana del header y la acepta desde Usuarios (la fila aparece en amarillo con el botón "Aceptar cambio de contraseña"); después el usuario pone su email en el inicio de sesión y elige la contraseña nueva.

| Email | Nombre | Rol | Curso | Para probar |
|---|---|---|---|---|
| `admin@eest1.edu.ar` | Admin Sistema | Administrador | — | Todo el panel de Administración (usuarios, cursos, materias, reportes, Configuración). |
| `directivo@eest1.edu.ar` | Juan Acosta | Directivo | — | Vinculaciones de padres/tutores, reemplazos, comunicados, asistencia de hoy, asistencia institucional por curso, mensajes con Administración. |
| `directivo.demo@eest1.edu.ar` | Gabriela Romero | Directivo | — | Otra directiva; tiene una conversación con Administración. |
| `directivo2.demo@eest1.edu.ar` | Héctor Villalba | Directivo | — | Otro directivo (alertas y mensajes por usuario). |
| `laura.directora@eest1.edu.ar` | Laura Gutiérrez | Directivo | — | Otra directiva. |
| `preceptor.demo@eest1.edu.ar` | Natalia Ferrari | Preceptor | 4° 1ª y 4° 2ª | **Toma de asistencia con el horario real**, historial, retiros (botón RA), justificaciones, mensajes con tutores. |
| `preceptor@eest1.edu.ar` | María Sánchez | Preceptor | sin cursos | Panel sin cursos; permisos (no puede ver registros de otros cursos); también figura en reemplazos demo. |
| `sofia.pereyra@`, `martin.gomez@`, `paula.rivas@`, `diego.fernandez@`, `valeria.suarez@eest1.edu.ar` | Sofía Pereyra, Martín Gómez, Paula Rivas, Diego Fernández, Valeria Suárez | Preceptor | sin cursos | Titulares y reemplazantes de los reemplazos demo (panel del Directivo). |
| `mariela.basarte@eest1.edu.ar` (y los otros 15 preceptores de la escuela) | nombres reales | Preceptor real | sus cursos reales | Contraseña provisoria: el sistema obliga a cambiarla al entrar. |
| `lucas.alumno@eest1.edu.ar` | Lucas Morales | Alumno | 4° 1ª (doble turno) | Panel del alumno con días con clase, faltas por materia, el calendario con el detalle de cada día (por ejemplo el 1/6), registros recientes, "Sin toma", el horario de 4° 1ª, notificaciones y vincular tutor. |
| `carlos.padre@eest1.edu.ar` | Carlos Morales | Padre/Tutor | hijo: Lucas (4° 1ª) | Asistencia del hijo (Registro con el detalle de cada día), justificaciones, mensajes con el preceptor. |
| `alumno.demo@alumnos.eest1.edu.ar` | Julián Castillo | Alumno | sin curso | Aparece en el diagnóstico de `updates.sql` (alumno activo sin curso); en Horarios ve el aviso de que todavía no tiene curso. |
| `tutor.demo@familias.eest1.edu.ar` | Sergio Medina | Padre/Tutor | sin hijos vinculados | Panel del tutor sin alumnos. |
| `nombre.apellido@alumnos.eest1.edu.ar` (unos 285 alumnos ficticios) | por ejemplo Tomás Ferreyra | Alumno | los 26 cursos | Asistencia día por día de todo el ciclo lectivo, generada con `scripts/generar_datos_demo.php`. |
| `nombre.apellido@familias.eest1.edu.ar` (unos 270 tutores ficticios) | por ejemplo Leonardo Ramos | Padre/Tutor | hijos en esos cursos | Justificaciones, mensajes con el preceptor; algunos con dos hijos y algunos con vinculaciones pendientes o rechazadas (esos tutores todavía no tienen contraseña). |

### Casos para mostrar

Con la base recién importada (datos hasta el 3/12/2026):

| Para mostrar | Usuario | Qué se ve |
|---|---|---|
| Alumno con más de 28 faltas | `tomas.ferreyra@alumnos.eest1.edu.ar` (2° 2ª, Ciclo Básico) | 33,25 faltas: aviso de máximo alcanzado y las alertas de 10, 20 y 28 sin leer en la campana y en Notificaciones. Es el primero del ranking de Reportes. |
| Alumno con 20 faltas | `ciro.benitez@alumnos.eest1.edu.ar` (4° 3ª, Electrónica, turno tarde) | Exactamente 20 faltas: advertencia de faltas y segundo aviso. |
| Tutor con dos hijos | `leonardo.ramos@familias.eest1.edu.ar` | Dylan (1° 1ª) y Gonzalo Ramos (3° 1ª): elige el hijo en su panel. |
| Tutor de un alumno con muchas faltas | `ines.nunez@familias.eest1.edu.ar` | Madre de Tomás Ferreyra: ve sin leer las alertas de 10, 20 y 28 faltas (con el aviso de máximo) y las justificaciones enviadas. |
| Curso con más ausentismo | Admin → Reportes → Ciclo lectivo | 2° 2ª Ciclo Básico (5,8 % de ausentismo) encabeza el ranking de cursos. |
| Alertas | `preceptor@eest1.edu.ar` | Avisos de 10 y 20 faltas y del máximo de 28 de los alumnos de sus cursos. |
| Comunicados sin leer | `lucas.alumno@eest1.edu.ar`, `carlos.padre@eest1.edu.ar` y `preceptor.demo@eest1.edu.ar` | Contador de la campana con avisos sin leer y la tarjeta "Avisos recientes" en el Inicio ("Credencial escolar obligatoria" para el alumno y el tutor, "Asistencia de diciembre" para el preceptor). Al abrir un aviso (o tocar "Marcar como leída") baja el contador y la notificación deja de verse en la lista por defecto (No leídas); "Ver todos" lleva a Notificaciones con el filtro Comunicados. |

Los números cambian si la demo se actualiza hasta otra fecha (ver abajo).

### Actualizar la demo hasta hoy

`eest_asistencia.sql` trae asistencias hasta el 3/12/2026. Para sumar los
días de clase que faltan hasta ayer (sin tocar los anteriores), desde la
carpeta `eest-asistencia`:

```bash
php scripts/generar_datos_demo.php --continuar
```

En XAMPP: `C:\xampp\php\php.exe scripts\generar_datos_demo.php --continuar`.
Sin `--continuar` borra los datos demo y genera todo el ciclo de nuevo
(tarda un par de minutos; siempre los mismos datos). No se corre sobre
una base con alumnos reales: si los encuentra, se detiene.

## Tests

```bash
php eest-asistencia/tests/run.php
```

En XAMPP: `C:\xampp\php\php.exe tests\run.php` desde la carpeta
`eest-asistencia`. Prueban, sin base de datos, el cálculo de faltas, las
llegadas tarde, la edición sin cierre mensual, los umbrales de alertas, los días
con clase y el porcentaje, las faltas por materia, la advertencia del
máximo de faltas y el armado del detalle de cada día. El
checklist de pruebas manuales está en
[`eest-asistencia/tests/integracion.md`](eest-asistencia/tests/integracion.md).

## Estructura

```
eest-asistencia/
├── public/            index.php (único punto de entrada y router), assets/ (incluye vendor/chart), PWA (manifest, service worker)
├── controllers/       un controller por rol y por sección del Admin
├── models/            acceso a datos y reglas (Asistencia, CalculadoraFaltas, NotificacionFaltas, AsistenciaDelDia, ...)
├── views/             auth/, admin/, directivo/, preceptor/, alumno/, padre_tutor/, layouts/, errors/
├── includes/          sesión, permisos y helpers (e(), csrf_token(), ...)
├── config/            base de datos y email (credenciales por variables de entorno o *.local.php)
├── sql/               eest_asistencia.sql (instalación completa), updates.sql (actualizar bases existentes), limpiar_demo.sql
├── scripts/           recalcular_resumenes.php, generar_sql_completo.php (tareas de consola)
├── tests/             run.php e integracion.md
├── docs/              reglas, informe, aclaraciones, DEPLOY.md
├── backups/           backups hechos a mano (phpMyAdmin o mysqldump; no se suben a git)
└── vendor/            Dompdf (commiteado a propósito)
```

## Documentación

- [`docs/reglas_del_sistema.md`](eest-asistencia/docs/reglas_del_sistema.md): reglas que manda sobre todo lo demás.
- [`docs/informe_actualizado.md`](eest-asistencia/docs/informe_actualizado.md) y [`docs/aclaraciones.md`](eest-asistencia/docs/aclaraciones.md).
- [`docs/DEPLOY.md`](eest-asistencia/docs/DEPLOY.md): requisitos y pasos para el servidor (Apache o Nginx, Windows o Linux).
