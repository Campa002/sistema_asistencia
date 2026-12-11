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

## 5. Importar la base

Con la base `eest_asistencia` seleccionada, pestaña **Importar**, elegir
**solo** este archivo:

```
C:\xampp\htdocs\eest-asistencia\sql\eest_asistencia.sql
```

Trae todo: las 30 tablas, los datos reales de la escuela (cursos, turnos,
materias, horario y preceptores) y datos de demostración ficticios
(alumnos, tutores, asistencias, mensajes). Los resúmenes de faltas ya
vienen calculados: no hay que correr nada más.

El archivo pesa unos 37 MB (trae todo el ciclo lectivo de demostración) y
entra en el límite de 40 MB con el que viene XAMPP, sin tocar `php.ini`.
La importación tarda menos de un minuto. Si tu phpMyAdmin tiene un límite
más bajo ("Tamaño máximo: 2 MB" o similar al lado del botón), importá en
su lugar **`sql\eest_asistencia.sql.zip`** (2 MB, mismo contenido):
phpMyAdmin lo descomprime solo. También se puede importar por consola:
`C:\xampp\mysql\bin\mysql.exe -u root eest_asistencia < sql\eest_asistencia.sql`.

> **¿Ya tenías una base con datos reales cargados?** No importes
> `eest_asistencia.sql` (reemplaza todo). Hacé un backup (phpMyAdmin →
> Exportar) e importá **solo** `sql/updates.sql`, después
> `sql/actualizacion_2026_12.sql`, `sql/actualizacion_2026_12b.sql` y por
> último `sql/actualizacion_2026_12c.sql` sobre tu base actual. Al
> final muestra consultas de diagnóstico que solo muestran datos para
> revisar a mano (alumnos sin curso, registros "modificada" sin auditoría
> de Admin, cursos con clases en tres turnos); no cambian nada. Después
> **recalculá los resúmenes del ciclo lectivo**: en una consola (cmd)
> dentro de la carpeta del proyecto,
> `C:\xampp\php\php.exe scripts\recalcular_resumenes.php`.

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

## Usuarios demo (vienen en `eest_asistencia.sql`)

Todos con la contraseña `1234`. Son para probar: en el servidor de la
escuela se borran con `sql/limpiar_demo.sql` (ver `docs/DEPLOY.md`). La
lista completa, con el curso de cada uno, está en el `README.md`.

| Rol | Email | Para probar |
|---|---|---|
| Administrador | `admin@eest1.edu.ar` | Todo el panel de Administración. |
| Directivo | `directivo@eest1.edu.ar` | Vinculaciones, reemplazos, comunicados y asistencia de hoy. |
| Preceptor | `preceptor.demo@eest1.edu.ar` | Toma de asistencia de 4° 1ª y 4° 2ª con el horario real. |
| Alumno | `lucas.alumno@eest1.edu.ar` | Panel del alumno (4° 1ª). |
| Padre/Tutor | `carlos.padre@eest1.edu.ar` | Panel del tutor (padre de Lucas). |

Para probar flujos especiales:

- `mariela.basarte@eest1.edu.ar` / `1234` (o cualquier preceptor de la
  escuela): tiene contraseña provisoria; al entrar el sistema lo obliga a
  cambiarla.
- Primer ingreso sin contraseña: el Admin crea un usuario en Usuarios →
  "Agregar usuario" (sin contraseña). Ese usuario pone su email en el
  inicio de sesión y el sistema le pide "Creá tu contraseña".

Casos para mostrar (datos hasta el 3/12/2026):

| Para mostrar | Email | Qué se ve |
|---|---|---|
| Alumno con más de 28 faltas | `tomas.ferreyra@alumnos.eest1.edu.ar` | 35,25 faltas en 2° 2ª: aviso de máximo. |
| Alumno con 20 faltas | `ciro.benitez@alumnos.eest1.edu.ar` | 20 faltas en 4° 3ª: advertencia y segundo aviso. |
| Tutor con dos hijos | `leonardo.ramos@familias.eest1.edu.ar` | Dylan (1° 1ª) y Gonzalo Ramos (3° 1ª). |
| Curso con más ausentismo | Admin → Reportes | 2° 2ª Ciclo Básico encabeza el ranking de cursos. |

### Actualizar la demo hasta hoy

La base trae asistencias hasta el 3/12/2026. Para agregar los días de
clase que faltan hasta ayer, en una consola (cmd) dentro de la carpeta del
proyecto:

```
C:\xampp\php\php.exe scripts\generar_datos_demo.php --continuar
```

No cambia los días anteriores. Sin `--continuar` vuelve a generar toda la
demo desde marzo (tarda un par de minutos).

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

- **Hay que corregir una asistencia de un mes anterior:** la corrige el
  Preceptor desde Historial (no hay cierre mensual: ningún mes queda
  bloqueado). Las justificaciones fuera de término también las resuelve el
  Preceptor, en Justificaciones.
- **Un usuario olvidó su contraseña:** usa "¿Olvidaste tu clave?" en el
  inicio de sesión. Al Administrador le llega el aviso en la campana del
  header; lo acepta desde Usuarios (la fila aparece en amarillo, botón
  "Aceptar cambio de contraseña") y el usuario, al poner su email en el inicio de
  sesión, elige la contraseña nueva.
- **Un usuario nuevo no puede entrar:** los usuarios los crea el
  Administrador (no hay registro público) y se crean sin contraseña: la
  primera vez, el usuario pone solo su email en el inicio de sesión y el
  sistema le pide que cree su contraseña.
- **Apache no inicia:** cerrar IIS, Skype u otro servidor local (puerto 80).
- **MySQL no inicia:** el puerto 3306 está ocupado.
- **Página en blanco o error de base:** revisar que la base se llame
  `eest_asistencia` y que se haya importado `sql/eest_asistencia.sql`.
- **"Table ... doesn't exist" (retiros_anticipados):**
  la base es de una versión anterior: importar `sql/updates.sql`.
- **CSS o JS viejos:** recargar con `Ctrl + F5`.
- Si después de actualizar el sistema se ve igual que antes: F12 → Application → Clear site data, y recargar con Ctrl+F5.
- **Hacer un backup:** phpMyAdmin → Exportar (el sistema ya no hace copias
  desde Admin → Configuración); ver `docs/DEPLOY.md`, sección 6.
