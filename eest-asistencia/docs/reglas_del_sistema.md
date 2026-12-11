# reglas_del_sistema.md

# Reglas del Sistema de Gestión de Asistencia Escolar

Este archivo contiene las reglas principales que debe respetar el sistema. Estas reglas tienen prioridad sobre versiones anteriores del informe o del backend.

## 1. Tecnología general

El sistema será una PWA escolar desarrollada en PHP nativo, MySQL y estructura MVC simple.

Debe funcionar en el servidor institucional GEdeCon.

Se utilizarán sesiones PHP nativas para login y control de roles.

No usar JWT en esta primera versión.

Las notificaciones, mensajes y alertas deben actualizarse mediante polling simple cada cierto intervalo de tiempo.

No usar WebSockets.

El sistema debe tener diseño responsive para funcionar en computadora y celular.

## 2. Roles del sistema

Los roles principales son:

Administrador.

Directivo.

Preceptor.

Alumno.

Padre/Tutor.

Cada rol debe tener permisos diferentes.

Ningún usuario debe poder acceder a funciones que no correspondan a su rol.

## 3. Permisos por rol

## Administrador

El Administrador tiene permisos completos sobre el sistema.

Puede crear, editar, borrar, auditar, corregir y configurar.

Es el único que crea usuarios (de los 5 roles). Puede gestionar usuarios, cursos, materias, horarios, reportes, parámetros técnicos y mantenimiento. Ve los comunicados globales, pero no los publica (los publica el Directivo).

No hay cierre mensual: ningún mes queda bloqueado. El Administrador no corrige asistencias: las edita el Preceptor.

## Directivo

El Directivo supervisa la información institucional.

Puede aprobar o rechazar vinculaciones de padres/tutores.

Puede asignar y gestionar reemplazos de preceptores.

Puede consultar asistencia institucional. En **Asistencia Institucional** elige un curso (año, división, especialidad y turnos) y una fecha (por defecto hoy); el listado se actualiza solo al cambiar cualquiera de los dos. Sin curso dice "Elegí un curso para ver la asistencia de sus alumnos". Con curso muestra un renglón por alumno inscripto en el curso en el ciclo de esa fecha, por apellido: el estado del día (Presente, Ausente, Llegada tarde, Retiro anticipado, Justificado o "Sin toma" si ese día no se tomó asistencia), el detalle de cada clase al tocar el renglón (materia, horario, turno y estado, con la hora de llegada o de retiro) los **Presentes** del ciclo (días que asistió en ese curso, ver §12) y las faltas del ciclo, en amarillo desde el primer aviso (10) y en rojo desde el máximo (28). Arriba, el resumen del curso (Presentes, Ausentes, Llegadas tarde, Retiros) y las cinco tarjetas (Presentes, Ausentes sin justificar, Tarde, Justificados y % de asistencia del día) del curso y la fecha elegidos o, sin curso, de toda la escuela en esa fecha.

Puede ver alertas y notificaciones. En su Panel ve la **Asistencia de hoy** de toda la escuela (zona horaria Argentina): Presentes, Ausentes, Llegadas tarde y Retiros anticipados. Cuenta alumnos distintos, no registros por materia: cada alumno con toma ese día queda en un solo estado del día, con el mismo criterio del calendario del alumno (un ausente pesa más que un retiro anticipado o una llegada tarde, y estos más que un justificado). Presentes son los que asistieron ese día (presente, llegada tarde o retiro anticipado, la misma regla de §12), así que incluye las llegadas tarde y los retiros; Ausentes incluye los justificados; Presentes + Ausentes = alumnos con toma. Si todavía no hay tomas, dice "Todavía no se tomó asistencia hoy". Las seis tarjetas de arriba del Panel muestran los totales del ciclo lectivo (dicen "Ciclo lectivo <año>"): **Días con clase** de la escuela, **Presentes** y **Ausentes** (la suma de los presentes y de las faltas de todos los alumnos, ver §12), **Llegadas tarde** (tomas con llegada tarde, como en Reportes), **Vinculaciones** pendientes y **Reemplazos** por asignar. El gráfico **Asistencia por Curso** muestra los presentes y ausentes del ciclo de cada curso (la suma de los de sus alumnos), con una pestaña por turno principal del curso (Mañana, Tarde y Vespertino); la suma de todos los cursos es igual a las tarjetas Presentes y Ausentes. Accesos rápidos del Panel: **Asistencia de hoy** (abre Asistencia Institucional con la fecha de hoy), **Buscar Alumno** (por nombre, apellido o DNI; muestra el curso del ciclo, los presentes y las faltas del ciclo y los tutores vinculados), **Nuevo Reemplazo** e **Imprimir Reporte** (la asistencia de hoy de toda la escuela y curso por curso, con los alumnos ausentes, con llegada tarde o con retiro, lista para imprimir).

El Directivo publica los comunicados globales: los crea, los edita y los activa o desactiva (sección Comunicados).

El Directivo no corrige asistencias ni resuelve justificaciones: ya no existe la sección Correcciones. Las ediciones y las justificaciones (también las fuera de término) las resuelve el Preceptor.

No debe tener funciones técnicas como backups, configuración avanzada o mantenimiento interno.

No debe editar asistencias como tarea normal: los meses abiertos los corrige el Preceptor.

## Preceptor

El Preceptor toma asistencia.

Puede registrar asistencia por materia, de hoy o de un día anterior del ciclo lectivo (el calendario de la toma no deja elegir días futuros y el servidor lo vuelve a validar). Si la materia y fecha elegidas ya tienen asistencia guardada, la toma carga esas marcas para editarlas: al guardar se actualiza ese mismo registro (solo cambian los alumnos que cambiaron y queda en el historial de cambios y en auditoría); no se crea otro ni se borra el anterior. En **Módulo / Hora** solo aparecen las clases de ese día que ya empezaron (para un día anterior, todas); una clase de hoy que todavía no empezó no se puede tomar y el servidor lo vuelve a validar. Después de guardar, la pantalla vuelve a **Selección de Cursos**, con el estado del curso (Pendiente → Completa), el Historial y los contadores actualizados sin recargar.

"Indicar ausencia" (Mi Perfil) se carga para hoy o un día próximo del ciclo lectivo: genera los pedidos de reemplazo de las clases que todavía no tienen asistencia. Cada directivo activo recibe una notificación ("Pedido de reemplazo: <preceptor>, <fecha>", prioridad alta, con los cursos y la cantidad de clases) y en su menú, **Reemplazos** muestra un número con los pedidos sin asignar.

Puede modificar asistencias de cualquier día hasta hoy (no las de fechas futuras ni las de clases anuladas). No hay cierre mensual: ningún mes queda bloqueado.

Puede registrar retiros anticipados desde la toma: el botón **RA** de cada alumno (en Tomar Asistencia y en Editar del Historial) abre el modal del retiro (ver §13). No hay una sección "Retiros" aparte.

Puede aprobar o rechazar justificaciones.

Puede consultar historial de asistencias de sus cursos y materias asignadas.

Puede comunicarse por mensaje privado con padres/tutores.

## Alumno

El Alumno solo consulta su información.

Puede ver historial de asistencia, porcentaje de asistencia, llegadas tarde, retiros, avisos y notificaciones. Su **Panel** muestra, en dos columnas parejas, Asistencia total y Hoy tenés; Avisos recientes y Notificaciones (las tres más nuevas de cada uno); y abajo, a todo el ancho, Mis faltas por materia. En **Asistencia** (Historial de Asistencia) ve siete tarjetas grandes: cuatro arriba y tres abajo. Arriba: **Días con clase**, **Presentes** (días con clase − faltas), **Faltas** (la suma fraccionaria: ausente 1, retiro ½, tarde ¼) y Asistencia total; Presentes + Faltas = Días con clase. Abajo, el detalle: **Justificados** (días ausente con todas sus clases justificadas), Llegadas tarde y Retiro anticipado (clases).

No puede modificar asistencias.

No puede chatear directamente con preceptores.

Puede iniciar la vinculación de un Padre/Tutor desde su perfil.

## Padre/Tutor

El Padre/Tutor solo puede ver información del alumno vinculado.

Puede consultar asistencia, faltas, llegadas tarde, retiros anticipados, justificaciones, alertas y notificaciones. En **Registro** de cada hijo ve las mismas siete tarjetas que el Alumno (Días con clase, Presentes, Faltas, Asistencia total, Justificados, Llegadas tarde y Retiro anticipado).

Puede enviar justificaciones.

Puede comunicarse por mensaje privado con el Preceptor.

No puede ver información de alumnos no vinculados.

## 4. Registro de usuarios

No hay registro público: no existe la opción "Registrarse". Todos los usuarios (Administrador, Directivo, Preceptor, Alumno y Padre/Tutor) los crea el Administrador desde Usuarios → "Agregar usuario".

El Administrador crea el usuario SIN contraseña (usuarios.password_hash queda en NULL).

Primer ingreso: el usuario pone su email en el inicio de sesión y, en lugar de un error, el sistema le muestra "Creá tu contraseña" (Nueva contraseña + Confirmar contraseña, mínimo 8 caracteres). Esa pantalla solo está disponible para cuentas activas que todavía no tienen contraseña. Al guardarla, entra al sistema.

## Alumno

El Administrador carga:

Nombre.

Apellido.

Correo electrónico.

Curso (define año, división, turno y especialidad): el alumno queda matriculado en el ciclo lectivo actual.

No se debe pedir DNI al alumno.

## Padre/Tutor

El Padre/Tutor no se registra libremente desde cero.

El Administrador lo crea y elige el o los hijos a vincular (la vinculación queda aprobada).

También el alumno puede pedir la vinculación desde su cuenta: desde la cuenta del alumno debe existir una sección llamada “Asignar Padre/Tutor” o “Vincular Padre/Tutor”.

El alumno carga los datos del padre/tutor:

Nombre.

Apellido.

DNI.

Correo electrónico.

Teléfono.

Relación con el alumno: padre, madre o tutor.

Esa carga genera una solicitud de vinculación para el Directivo.

El Directivo aprueba o rechaza la vinculación.

Si el Padre/Tutor es nuevo, la cuenta se crea sin contraseña: cuando el Directivo aprueba la vinculación, crea su contraseña la primera vez que pone su email en el inicio de sesión (ya no hay código de primer acceso).

## Preceptores, Directivos y Administradores

Estos usuarios no se registran desde formulario público.

Los crea el Administrador.

A estos usuarios sí se les pide DNI.

Se debe pedir:

Nombre.

Apellido.

DNI.

Correo institucional.

Teléfono.

Rol.

Cargo o turno según corresponda.

Cursos o materias asignadas si corresponde.

Las contraseñas no deben ser visibles para otros usuarios. El Administrador no pone ni ve contraseñas.

## Olvido de contraseña ("¿Olvidaste tu clave?")

Desde el inicio de sesión, "¿Olvidaste tu clave?" lleva a una página donde el usuario pone su email.

Al enviarlo se crea una solicitud de restablecimiento (tabla solicitudes_password, estado pendiente) y se muestra "Solicitud de restablecimiento de contraseña enviada al administrador". Mientras siga pendiente, si el usuario vuelve a intentarlo ve el mismo mensaje y no se crea otra solicitud. Con un email que no existe se muestra el mismo mensaje sin crear nada.

La contraseña vieja sigue funcionando hasta que el Administrador acepte la solicitud.

Cada solicitud genera una notificación para el Administrador ("<Nombre Apellido> pidió restablecer su contraseña"), que aparece en la campana del header con su contador. Al tocarla se abre Usuarios con ese usuario resaltado. En Usuarios, todo usuario con una solicitud pendiente aparece con la fila y el nombre en amarillo y el botón "Aceptar cambio de contraseña". Al aceptar, la fila vuelve a la normalidad, la solicitud pasa a aprobada y la notificación queda leída.

Cuando el Administrador la acepta (estado aprobada), el usuario pone su email en el inicio de sesión (o en "¿Olvidaste tu clave?") y elige la nueva contraseña (Nueva contraseña + Confirmar contraseña). Al guardarla, la solicitud pasa a completada y vuelve al inicio de sesión con un mensaje de éxito.

Cada paso queda en el registro de actividad (log_actividad).

## 5. Asistencia por materia y bloques horarios

La asistencia se toma por materia, al inicio de la misma o del cambio de materia.

Si una materia dura varias horas seguidas, se toma una sola asistencia al inicio.

La asistencia debe guardar:

Fecha.

Curso.

División.

Turno.

Materia.

Bloque horario (primera_hora o segunda_hora).

Horario o módulo.

Preceptor que registra.

Lista de alumnos.

Estado de cada alumno.

### Bloques horarios oficiales:
(Corregidos según los Excel institucionales "Horarios ciclo básico" y "horarios ciclo superior", agosto 2026)
- **Turno mañana**:
  - 1ra hora: 07:35 a 09:35
  - Recreo: 09:35 a 09:55
  - 2da hora: 09:55 a 11:55
- **Almuerzo**: 11:55 a 12:55
- **Turno tarde**:
  - 1ra hora: 12:55 a 14:55
  - Recreo: 14:55 a 15:15
  - 2da hora: 15:15 a 17:15
- **Turno vespertino**:
  - 1ra hora: 17:35 a 19:35
  - Recreo: 19:35 a 19:45
  - 2da hora: 19:45 a 21:45

## 6. Estados de asistencia (alumno)

Los estados posibles son:
- Presente
- Ausente
- Llegada tarde
- Justificado
- Retirado anticipado

## 7. Llegadas tarde

Una llegada tarde es siempre "Llegada tarde", llegue a la hora que llegue: no hay margen de minutos ni otro estado por llegar más tarde. Al marcarla (botón T) el preceptor indica la hora de llegada; el sistema guarda esa hora y los minutos de atraso contra el inicio de la clase, y los muestra junto al estado. Suma 0.25 (ver §8).

## 8. Cálculo de inasistencias

### Regla fundamental
Máximo 1 falta por alumno y día. Nunca más de 1.

### Cálculo por curso

#### Turno único:
- Presente → 0
- Llegada tarde → 0.25
- Retirado anticipado → 0.5
- Ausente → 1
- Justificado → 1 (queda marcado como justificado pero suma falta)

#### Doble turno:
El día se divide en turno principal y otro turno. Las clases del otro turno cuentan como un solo bloque aunque ocupen más de un turno horario.
- El turno principal es el marcado como principal del curso (`curso_turnos.es_turno_principal`, o `cursos.turno`).
- El otro turno abarca todas las demás clases de ese día del curso (talleres, materias del otro turno), aunque estén en dos turnos horarios (por ejemplo, tarde y vespertino).
- Los turnos de cada día salen del horario del curso para ese día de la semana.
- Si ese día el curso tiene clases del turno principal y del otro turno, es día de doble turno: cada bloque vale como máximo 0.5 y el día como máximo 1.
- Si ese día solo tiene clases de uno de los dos, es día de turno único (máximo 1).

Pesos en día de doble turno:
- Presente en ambos → 0
- Llegada tarde en un turno → 0.25
- Retirado anticipado en un turno → 0.5
- Ausente en un turno → 0.5
- Ausente en ambos → 1
- Justificado → suma como falta normal

### Casos especiales dentro de un mismo turno:
- 1ra hora ausente, 2da hora presente → 1 falta para ese turno
- 1ra hora presente, 2da hora ausente → 0.5 faltas (retiro anticipado)
- 1ra hora llegada tarde, 2da hora ausente → 0.75 faltas (0.25 + 0.5) en turno único
- Varias llegadas tarde en el mismo turno cuentan una sola vez (0.25)

## 9. Estados del registro general de asistencia
- Abierta: la toma del preceptor (estado normal; se puede editar siempre)
- Modificada: corregida por Administración en versiones anteriores; el preceptor la edita igual
- Anulada: dada de baja (no suma faltas, visible para auditoría)

Ya no existe el estado "cerrada": `actualizacion_2026_12b.sql` pasa esos registros a "abierta".

## 10. Edición y anulación de asistencias
- El Preceptor edita sus registros de cualquier día hasta hoy, de cualquier mes (no hay cierre mensual); siguen "abiertos".
- Las fechas futuras no se toman ni se editan; los registros anulados tampoco.
- Tomar asistencia de una clase que ya la tiene edita ese mismo registro (`accion = 'actualizado'`): no se duplica ni se reemplaza.
- Ni el Directivo ni el Administrador editan ni anulan asistencias desde el sistema.
- Toda edición o anulación queda registrada en auditoría con el usuario que la hizo.
- Al editar, se recalculan automáticamente las faltas del alumno en ese día

## 11. Auditoría
Se registra:
- Usuario que realizó la acción (Preceptor o Directivo)
- Fecha y hora
- Registro de asistencia afectado
- Alumno afectado (si aplica)
- Campo modificado
- Valor anterior
- Valor nuevo
- Observaciones

## 12. Resumen de asistencia diaria
Se guarda un resumen diario por alumno, curso y turno con el total de faltas calculadas y el detalle del cálculo.

### Días con clase y porcentaje de asistencia
- **Días con clase**: días del ciclo lectivo, hasta hoy, en que el curso del alumno tuvo al menos un registro de asistencia no anulado. Un día con tomas en el turno principal y en el otro turno cuenta como un solo día.
- **Presentes** = días con clase − faltas (las faltas fraccionarias del resumen diario: ausente o justificado 1, retiro anticipado ½, llegada tarde ¼, máximo 1 por día). Ejemplo: 173 días con clase y 7 faltas = 166 presentes; con 7,25 faltas, 165,75. **Ausentes** = faltas, así Presentes + Ausentes = Días con clase, y el porcentaje de asistencia es Presentes / Días con clase. Para un curso o la escuela es la suma de los de sus alumnos. **Justificados** (en días) son los días ausente en los que todas sus clases quedaron justificadas. Se calcula en un solo lugar (`Reporte::presentesPorCursoYAlumno`). Se muestra en el panel del Alumno y en el del Padre/Tutor, en el Preceptor (lista de alumnos, columna Presentes al lado de Faltas), en el Directivo (tarjetas del ciclo, Asistencia Institucional por alumno y Buscar Alumno) y en Reportes del Administrador, incluidas las exportaciones CSV y PDF. La **Asistencia de hoy** del Directivo es otra cosa: cuenta alumnos de ese día (un alumno que llegó tarde o se retiró cuenta como presente).
- **Porcentaje de asistencia del alumno** = (días con clase − faltas) / días con clase, con un decimal. Las faltas son las del resumen diario (máximo 1 por día).
- **Porcentaje de un curso o de la escuela**: la suma de los de sus alumnos, (días con clase × alumnos − faltas) / (días con clase × alumnos).
- Es la misma fórmula en todos los paneles (Alumno, Padre/Tutor, Preceptor, Directivo y Reportes del Administrador, incluidas las exportaciones CSV y PDF).
- **Faltas por materia** (panel del Alumno): cada clase con toma suma el peso de su estado (ausente o justificado 1, retiro anticipado 0.5, llegada tarde 0.25); asistencia de la materia = (clases − faltas) / clases. En rojo las materias con menos de 75%.

## 13. Retiros anticipados
El sistema debe permitir registrar retiros anticipados. Datos obligatorios:
- Alumno
- Fecha
- Horario del retiro
- Motivo
- Si el alumno es mayor o menor de edad
- Si es menor, nombre y apellido del adulto que lo retira (autorizado en el legajo)
- El retiro anticipado impacta en la asistencia según las reglas

Cómo se carga: en la toma (o en Editar del Historial) el Preceptor toca **RA** y se abre el modal con hora, motivo, menor/mayor de edad (sugerido por la fecha de nacimiento, si está cargada), adulto autorizado (nombre, apellido y DNI, si es menor) y observaciones. Al **confirmar**, el alumno queda RA con esos datos, que se guardan junto con la planilla al tocar "Guardar asistencia" / "Guardar cambios" (en `retiros_anticipados`, con aviso al tutor). Al **cancelar**, el alumno queda como estaba (no pasa a RA). Tocar RA en un alumno que ya es RA vuelve a abrir el modal con sus datos para corregirlos. Si un alumno deja de ser RA, su retiro se borra. La hora del retiro no puede ser anterior al inicio de la clase.

## 14. Justificaciones
El Padre/Tutor puede enviar justificaciones. El Preceptor aprueba/rechaza. El justificado suma falta pero queda marcado.

Para justificar, el Padre/Tutor elige el tipo (médica, personal, académica u otro) y **adjunta un archivo** (certificado o constancia en PDF, JPG o PNG, hasta 5 MB o el máximo que permita PHP); el archivo reemplaza al motivo escrito y es obligatorio. Se valida por su contenido, no por la extensión. El Preceptor lo abre desde la tarjeta de la justificación, y el tutor desde "Justificaciones enviadas". Solo pueden abrirlo el Admin, el Directivo, el Preceptor del curso, los tutores vinculados del alumno y el alumno; para cualquier otro usuario responde "Archivo no encontrado". En los reportes del Admin el motivo figura como "Archivo adjunto: <nombre>". Las justificaciones anteriores, sin archivo, siguen mostrando su motivo escrito.

El Padre/Tutor justifica desde el sistema las ausencias del mes actual y del anterior (plazo para justificar). Las más viejas no se le ofrecen y, si se fuerza el envío, el sistema responde que el plazo ya venció. Todas las justificaciones las resuelve el Preceptor en Justificaciones: las pendientes de una ausencia de antes del mes pasado se marcan **"Fuera de término"** y se aprueban o rechazan igual (no hay meses cerrados).

## 15. Reemplazos de preceptores
Los reemplazos los asigna el Directivo. Registra quién cubrió a quién.

## 16. Alertas y telecomunicados
Matriz de alertas:
- Cada llegada tarde: aviso al Padre/Tutor
- 10 faltas (`alerta_faltas_aviso`): aviso de inasistencias al Padre/Tutor (cada tutor vinculado), al Alumno y a los preceptores del curso
- 20 faltas (`alerta_faltas_acta`): segundo aviso de inasistencias, a los mismos destinatarios, con el mismo texto ("Aviso de inasistencias: <alumno>" / "<alumno> lleva X faltas en el ciclo <año> (se alcanzó el aviso de 20).") y prioridad normal. No le llega al Directivo y no se labran actas: el sistema no registra actas de inasistencia. La clave conserva su nombre histórico; en Admin → Configuración figura como "Faltas para el segundo aviso de inasistencias".
- 28 faltas (`maximo_faltas`): notificación de máximo permitido a los mismos destinatarios más el Directivo y el Administrador

Cada umbral se avisa una sola vez por alumno y ciclo lectivo.

Al llegar al máximo de faltas (`configuracion_sistema.maximo_faltas`, 28 por defecto) el alumno tiene que pedir una **extensión** a los directivos.

### Notificaciones de cada rol
Todo lo que le llega a un usuario está en su pantalla **Notificaciones** (Alumno, Padre/Tutor, Preceptor y Directivo), con el contador de la campana y del menú y el polling cada 45 s. El Administrador las ve en la campana del header, que despliega el listado. La pantalla filtra por No leídas · Todas · Comunicados · Asistencia · Cuenta (el Directivo: No leídas · Todas).

En todos los paneles, cada notificación tiene su botón "Marcar como leída" (también queda leída al abrirla en el modal) y está "Marcar todas como leídas". Una notificación leída deja de verse en la campana y en el listado por defecto (No leídas; sigue en "Todas") y el contador baja; "Marcar todas como leídas" lo deja en 0. En el inicio, el resumen de notificaciones del Alumno y la tarjeta "Alertas de inasistencias" del Admin muestran solo las no leídas. El estado de leída es por usuario (`notificaciones_leidas`).

| Rol | Notificación | Cuándo | Filtro | Origen |
|---|---|---|---|---|
| Alumno | Comunicado de la Dirección | Al publicarlo o reactivarlo, si el Alumno está entre los destinatarios | Comunicados | Ya existía (sin estado de leído); ahora llega como notificación |
| Alumno | Avisos de 10 y 20 y máximo de 28 faltas | Al alcanzar cada umbral; el de 28 dice que hay que pedir una extensión a los directivos | Asistencia | Ya existía; el texto del máximo es nuevo |
| Alumno | Vinculación aprobada o rechazada (con el motivo) | Cuando la Dirección resuelve la solicitud del padre/tutor | Cuenta | Nueva |
| Alumno | Justificación aprobada o rechazada (con el motivo) | Cuando el Preceptor la resuelve (también las fuera de término) | Asistencia | Nueva |
| Padre/Tutor | Comunicado de la Dirección | Igual que el Alumno | Comunicados | Ya existía (un solo "Aviso importante"); ahora llega como notificación |
| Padre/Tutor | Llegada tarde | Por cada una, de cada hijo | Asistencia | Ya existía |
| Padre/Tutor | Avisos de 10 y 20 y máximo de 28 faltas | Por cada hijo; el de 28 menciona la extensión | Asistencia | Ya existía; el texto del máximo es nuevo |
| Padre/Tutor | Justificación aprobada o rechazada | Igual que el Alumno | Asistencia | Nueva |
| Padre/Tutor | Retiro anticipado | Al registrarlo: hora, materia, quién lo retiró (o que se retiró solo, si es mayor) y motivo | Asistencia | Nueva |
| Padre/Tutor | Mensaje nuevo del preceptor | Al recibirlo; una sola notificación por conversación, que se actualiza y queda leída al abrir el chat | Cuenta | Nueva |
| Preceptor | Comunicado de la Dirección | Igual que el Alumno | Comunicados | Ya existía (sin estado de leído); ahora llega como notificación |
| Preceptor | Justificación para revisar | Cuando un padre/tutor envía una de sus cursos | Asistencia | Nueva |
| Preceptor | Avisos de 10 y 20 y máximo de 28 faltas | Por cada alumno de sus cursos | Asistencia | Ya existía |
| Preceptor | Mensaje nuevo de un padre/tutor o del Administrador | Igual que el Padre/Tutor | Cuenta | Nueva |
| Preceptor | Reemplazo asignado | Cuando la Dirección lo asigna a cubrir a otro preceptor | Cuenta | Nueva |

Cómo se guardan: los comunicados son filas de `notificaciones` con `tipo = 'comunicado'` y `rol_destino`; cada destinatario los ve sin leer hasta abrirlos. No se muestran antes de `fecha_inicio`; después de `fecha_expiracion` quedan en el historial como leídos y con la marca "Vencido"; si el Directivo los desactiva desaparecen, y si los reactiva vuelven a llegar sin leer. Editar un comunicado cambia el texto de la misma notificación, sin duplicarla. El resto son avisos a un usuario puntual (`usuario_destino_id`) con una `clave_dedup` (`faltas:`, `tarde:`, `justif:`, `justif_pend:`, `retiro:`, `vinc:`, `msg:`, `reemplazo:`, `reemplazo_pedido:`) que evita avisar dos veces el mismo hecho y define el tipo que muestra la pantalla. El Administrador y el Directivo ven los comunicados en su panel, pero no les llegan como notificación.
El panel del Alumno y el del Padre/Tutor (por cada hijo) muestran siempre una advertencia en rojo junto a la asistencia: "Atención: si llegás a 28 faltas vas a tener que pedir una extensión a los directivos. Llevás X faltas; te quedan Y." Desde el segundo aviso (`alerta_faltas_acta`, 20) la advertencia pasa arriba de todo y más grande, y al llegar al máximo dice "Llegaste a 28 faltas. Tenés que pedir una extensión a los directivos." (en el panel del tutor, en tercera persona).

## 17. Mensajería
- **Mensajería privada familiar**: Solo entre Padre/Tutor y Preceptor. No canal general.
- **Mensajería institucional**: 
  - Administrador ↔ Directivo
  - Administrador ↔ Preceptor
  - Administrador ↔ Administrador
- Cada usuario solo ve las conversaciones en las que participa.
- El Administrador no puede ver las conversaciones privadas entre Padre/Tutor y Preceptor.

## 18. Comunicado Global
Aviso institucional que publica el Directivo. Elige a qué roles va dirigido (o a toda la comunidad), la prioridad y hasta cuándo está vigente. Lo ven los roles destinatarios mientras esté activo y no vencido. El Administrador lo ve, pero no lo crea ni lo modifica.
