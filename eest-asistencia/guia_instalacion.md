# Guía de instalación en XAMPP (Windows)

Pensada para alguien que nunca instaló un proyecto PHP. Para un servidor
real (GEdeCon, Linux, Nginx) ver `docs/DEPLOY.md`.

## 1. Instalar XAMPP

Descargar e instalar XAMPP para Windows con **PHP 8.0 o superior**.
Incluir Apache, MySQL (MariaDB), PHP y phpMyAdmin. La carpeta habitual es
`C:\xampp`.

## 2. Copiar el proyecto

Copiar la carpeta `eest-asistencia` dentro de `C:\xampp\htdocs`. La ruta
tiene que quedar así:

```
C:\xampp\htdocs\eest-asistencia
```

No dejarla duplicada (`htdocs\eest-asistencia\eest-asistencia` está mal).

## 3. Iniciar XAMPP

En el XAMPP Control Panel, presionar **Start** en Apache y en MySQL.
Ambos tienen que quedar en verde. Si no arrancan, otro programa está usando
los puertos 80/443 (Apache) o 3306 (MySQL).

## 4. Crear la base de datos

1. Abrir `http://localhost/phpmyadmin`.
2. **Nueva** → nombre `eest_asistencia` → cotejamiento `utf8mb4_unicode_ci` → **Crear**.

## 5. Importar los archivos SQL (en este orden)

Con la base `eest_asistencia` seleccionada, pestaña **Importar**, importar
uno por uno estos archivos de `C:\xampp\htdocs\eest-asistencia\sql\`:

| Orden | Archivo | Qué hace |
|---|---|---|
| 1 | `database.sql` | Crea las 28 tablas base (sin datos). |
| 2 | `seed.sql` | Carga datos de prueba **ficticios** (usuarios, cursos, horarios). |
| 3 | `updates.sql` | Agrega las tablas y columnas nuevas (retiros, alertas, actas, etc.). |

Al terminar tiene que haber 30 tablas. `updates.sql` se puede volver a
importar sin problema: no repite cambios ya hechos.

> **¿Ya tenías la base de una versión anterior con datos reales?** No
> importes `database.sql` ni `seed.sql`: importá **solo** `updates.sql`
> sobre tu base actual. Antes, hacé un backup (phpMyAdmin → Exportar).
> Al final de `updates.sql` hay consultas de diagnóstico que solo muestran
> datos para revisar a mano (alumnos sin curso, registros "modificada" sin
> auditoría de Admin, cursos con clases en tres turnos); no cambian nada.
> Después **recalculá los resúmenes del ciclo lectivo**: en una consola
> (cmd) dentro de la carpeta del proyecto,
> `C:\xampp\php\php.exe scripts\recalcular_resumenes.php`, o desde
> Admin → Gestión Técnica → "Recalcular resúmenes de asistencia".

## 6. Conexión a la base

No hay que tocar código. En XAMPP la conexión usa por defecto
`localhost`, usuario `root` sin contraseña y la base `eest_asistencia`.
Si tu MySQL tiene otra contraseña, copiá `config\database.example.php` a
`config\database.local.php` y completá los datos (ese archivo no se sube
al repositorio).

## 7. Abrir el sistema

Con Apache y MySQL encendidos:

```
http://localhost/eest-asistencia/public/index.php
```

Nunca abrir los `.php` con doble clic: tienen que pasar por Apache.

## Usuarios de prueba (del `seed.sql`)

Todos con la contraseña `password`. Son solo para probar: en el servidor
real no se importa `seed.sql`, o se dan de baja estos usuarios desde
Admin → Usuarios apenas estén cargados los reales (ver `docs/DEPLOY.md`).

| Rol | Email | Entra a |
|---|---|---|
| Administrador | `admin@eest1.edu.ar` | `index.php?page=admin/dashboard` |
| Directivo | `directivo@eest1.edu.ar` | `index.php?page=directivo/directivo` |
| Preceptor | `preceptor@eest1.edu.ar` | `index.php?page=preceptor/preceptor` |
| Preceptor (otro curso) | `preceptor2@eest1.edu.ar` | `index.php?page=preceptor/preceptor` |
| Alumno | `lucas.alumno@eest1.edu.ar` | `index.php?page=alumno/alumnos` |
| Padre/Tutor | `carlos.padre@eest1.edu.ar` | `index.php?page=padre_tutor/padre-tutor` |

Para probar flujos especiales:

- `preceptor.nuevo@eest1.edu.ar` / `password`: tiene contraseña provisoria;
  al entrar el sistema lo obliga a cambiarla.
- `sofia.pendiente@eest1.edu.ar` / `password`: alumna con solicitud
  pendiente; no puede entrar hasta que el Directivo la apruebe.

## 8. Probar el cierre de sesión

En cada panel: **Cerrar sesión** → vuelve al login → botón **Atrás** del
navegador → el panel no tiene que volver a mostrarse.

## 9. Correr los tests

En una consola (cmd) dentro de la carpeta del proyecto:

```
C:\xampp\php\php.exe tests\run.php
```

Tiene que terminar con "Todo OK". El checklist de pruebas manuales está en
`tests\integracion.md`.

## Problemas comunes

- **Apache no inicia:** cerrar IIS, Skype u otro servidor local (puerto 80).
- **MySQL no inicia:** el puerto 3306 está ocupado.
- **Página en blanco o error de base:** revisar que la base se llame
  `eest_asistencia` y que se hayan importado los tres SQL.
- **"Table ... doesn't exist" (retiros_anticipados, actas_inasistencia):**
  falta importar `updates.sql`.
- **CSS o JS viejos:** recargar con `Ctrl + F5`.
- **El backup de Gestión Técnica falla:** ver `docs/DEPLOY.md`, sección backups.
