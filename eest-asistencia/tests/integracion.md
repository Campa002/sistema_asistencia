# Pruebas de integración (manuales)

Checklist de punta a punta para correr sobre una base nueva creada
importando **solo** `sql/eest_asistencia.sql` (datos reales de la escuela
+ datos demo). Usuarios demo en el README (todos con `1234`).

Marcar cada punto con ✅ / ❌ y anotar lo que falle.

## 1. Login, logout y redirección
- [ ] `admin@`, `directivo@`, `preceptor.demo@`, `lucas.alumno@` y
  `carlos.padre@eest1.edu.ar` entran y caen en su panel
  (admin/dashboard, directivo/directivo, preceptor/preceptor,
  alumno/alumnos, padre_tutor/padre-tutor).
- [ ] Contraseña incorrecta → "Email o contraseña incorrectos".
- [ ] Un preceptor de la escuela (por ejemplo `mariela.basarte@eest1.edu.ar`)
  → lo manda a "Cambiá tu contraseña"; no puede abrir ningún panel hasta
  cambiarla; después entra normal.
- [ ] En el login no está "Registrarse" e `index.php?page=register_alumno`
  da 404.
- [ ] Cerrar sesión → login; botón Atrás → no muestra el panel.
- [ ] Con la sesión abierta, pegar `index.php?page=logout` (o
  `index.php?action=logout`) en la barra: vuelve al panel y la sesión sigue
  abierta. Solo el botón "Cerrar sesión" (POST con token) la cierra.

## 2. Alta de usuarios por el Admin → primer ingreso → asistencia
- [ ] Admin → Usuarios → "Agregar usuario": no pide contraseña; el Rol
  ofrece los 5 roles (Administrador, Directivo, Preceptor, Alumno y
  Padre/Tutor).
- [ ] Rol Alumno → pide el curso (y oculta el DNI). Crear uno en 4° 1ª: en
  la lista dice "Todavía no creó su contraseña".
- [ ] En el login, poner solo el email de ese alumno → "Creá tu
  contraseña" (Nueva + Confirmar). Al guardar entra a su panel; aparece en
  "Tomar asistencia" de 4° 1ª con `preceptor.demo@`.
- [ ] Rol Padre/Tutor → elegir uno o dos hijos (buscador) y la relación;
  al crear su contraseña ve a esos hijos.
- [ ] Una cuenta inactiva sin contraseña no llega a "Creá tu contraseña";
  `index.php?page=crear_password` sin pasar por el login vuelve al login.
- [ ] Editar usuario: no hay campo de contraseña ni "Restablecer contraseña".
- [ ] Filtros por rol de la lista: Todos, Admin, Directivos, Preceptores,
  Alumnos, Padres/Tutores.

## 3. Padre/Tutor
- [ ] Alumno → Padre/Tutor → cargar nombre, apellido, DNI, email,
  teléfono y relación → "Mis solicitudes" la muestra pendiente.
- [ ] Directivo → Vinculaciones → Aprobar → la fila dice "Todavía no creó
  su contraseña" (si el tutor es nuevo).
- [ ] El tutor pone su email en el login → "Creá tu contraseña" → entra y
  ve solo a ese alumno. Antes de la aprobación (cuenta pendiente) no puede.
- [ ] Rechazar una vinculación → el alumno ve el motivo.

## 3b. "¿Olvidaste tu clave?" (lucas.alumno@eest1.edu.ar)
- [ ] Login → "¿Olvidaste tu clave?" → poner el email → "Solicitud de
  restablecimiento de contraseña enviada al administrador".
- [ ] Repetirlo → el mismo mensaje y sigue habiendo UNA sola solicitud
  pendiente en `solicitudes_password`.
- [ ] Con un email que no existe → el mismo mensaje y no se crea nada.
- [ ] Mientras está pendiente, la contraseña vieja (`1234`) sigue entrando.
- [ ] Admin: la campana del header muestra el contador y "Lucas Morales
  pidió restablecer su contraseña"; al tocarla abre Usuarios con Lucas
  resaltado en amarillo y el botón "Aceptar cambio de contraseña".
- [ ] Aceptar → la fila vuelve a la normalidad, la solicitud queda
  `aprobada`, la notificación desaparece de la campana y el contador baja.
- [ ] El contador de "Alertas de inasistencias" del inicio del Admin no
  cuenta los pedidos de contraseña.
- [ ] Después de que el Admin la acepta: poner el email en el login →
  formulario Nueva contraseña + Confirmar contraseña → al guardar vuelve al
  login con "Tu contraseña se cambió"; la solicitud queda `completada`; la
  vieja ya no entra y la nueva sí.
- [ ] En `log_actividad` quedan SOLICITAR_RESTABLECER_PASSWORD,
  ACEPTAR_RESTABLECER_PASSWORD y RESTABLECER_PASSWORD_COMPLETADO.

## 4. Toma de asistencia (preceptor.demo@eest1.edu.ar, curso 4° 1ª)
- [ ] La toma muestra las materias y horarios reales de 4° 1ª para el día
  de hoy (los mismos que ve el alumno en Horarios).
- [ ] Marcar P, A, T (llega 10 min tarde), T (llega 40 min tarde) y
  guardar. Las dos llegadas tarde quedan como "Llegada tarde" con su hora
  y sus minutos (no hay botón AP ni otro estado por llegar más tarde).
- [ ] En la toma, tocar RA: se abre el modal del retiro. Cancelar: el
  alumno no queda RA. Tocar RA de nuevo, cargar hora, motivo, menor de
  edad y adulto que retira (nombre, apellido, DNI) y confirmar: queda RA
  con esos datos; se guardan con "Guardar asistencia" (el tutor recibe el
  aviso del retiro). Tocar RA otra vez abre el modal con los datos para
  corregirlos; pasarlo a P y guardar borra el retiro.
- [ ] Historial → Editar: RA también abre el modal del retiro.
- [ ] El menú del Preceptor ya no tiene "Retiros".
- [ ] El tutor ve el aviso de llegada tarde en su campana.
- [ ] Hoy, Módulo / Hora solo ofrece las clases que ya empezaron (a las
  14:00, Química, Historia y Geografía de 4° 1°, no Educación Física ni
  Literatura); un día anterior ofrece todas. Un POST de una clase de hoy
  que todavía no empezó responde "Esa clase todavía no empezó: se puede
  tomar desde las HH:MM".
- [ ] Al guardar, la página no se recarga y vuelve a Selección de Cursos:
  la materia pasa de Pendiente a Completa en el Panel y en Asistencia
  (también suben los contadores del Historial).
- [ ] Volver a abrir esa materia: carga las marcas y el botón dice
  "Guardar cambios". Cambiar un alumno y guardar: no se crea otro registro;
  cambia solo ese alumno (Historial lo marca "Modificada" y queda en
  historial_cambios_asistencia).
- [ ] Elegir una fecha anterior con toma (por ejemplo el 3/12): carga sus
  marcas. Una fecha anterior sin toma: planilla en blanco y se puede
  guardar. El calendario no deja elegir mañana y un POST con una fecha
  futura responde 422.
- [ ] "Indicar ausencia" (Mi Perfil): el calendario arranca en hoy y no
  deja elegir días anteriores.
- [ ] Después de "Indicar ausencia" con clases sin cubrir, cada directivo
  recibe la notificación "Pedido de reemplazo: <preceptor>, <fecha>" (tipo
  Reemplazo, con los cursos, la cantidad de clases y el motivo) y un botón
  "Ir a Reemplazos". En el menú del Directivo, Reemplazos muestra la
  cantidad de pedidos sin asignar; baja al asignar o cancelar uno.
- [ ] Cargar (o editar) hoy una llegada tarde de una clase de hace más de
  una semana: el tutor también recibe el aviso.
- [ ] Admin → Reportes → detalle del alumno: muestra hora de llegada,
  minutos y datos del retiro.
- [ ] Un alumno trasladado (matrícula "trasladado") o con usuario inactivo
  no aparece en la toma, pero sigue en los registros que ya tenía y en los
  reportes.

## 5. Edición (sin cierre mensual)
- [ ] Preceptor → Historial → Editar un registro del mes: sigue "Abierta".
- [ ] Preceptor → Historial → Editar un registro de marzo (o de cualquier
  mes viejo): se guarda igual. Ningún mes queda bloqueado.
- [ ] Admin → Configuración no tiene "Cierre mensual" y el subtítulo dice
  "Ajustes de la escuela y registro de actividad". Un POST con
  `action=admin_cerrar_mes` no hace nada.
- [ ] El Directivo no tiene "Correcciones" en el menú.
- [ ] El Admin ya no tiene el menú Asistencia: `index.php?page=admin/asistencias`
  lleva a su panel y las acciones viejas de corrección le responden 403.

- [ ] Preceptor → Historial: los filtros Curso/División, Horario, Turno,
  Fecha y Materia se combinan y buscan en todo el ciclo lectivo (no solo
  en los registros cargados). "Mostrando N de M registros" se actualiza,
  "Ver más registros" trae los siguientes 30 y "Limpiar filtros" vuelve al
  total. El turno de cada tarjeta es el de la clase (otro turno a la
  tarde dice "Tarde"). "Ver / Editar" del Panel abre el Historial con ese
  curso elegido. Pedir `preceptor/historial_ajax` con un curso ajeno
  responde 403.

## 6. Justificaciones
- [ ] Tutor justifica una ausencia → preceptor la aprueba → el registro
  queda "justificado" y la falta sigue sumando.
- [ ] Ausencia de antes del mes pasado: no aparece en "Ausencias sin
  justificar" del tutor y, si se fuerza el envío, el sistema responde que el
  plazo para justificarla ya venció.
- [ ] Justificación pendiente de antes del mes pasado: Preceptor →
  Justificaciones la muestra con "Fuera de término"; al aprobarla, la
  ausencia queda "justificado".

- [ ] Tutor → Justificar: el campo dice "Adjuntar archivo" (no hay
  motivo escrito) y muestra el tamaño máximo. Sin archivo avisa; un archivo
  que no es PDF/JPG/PNG por contenido (aunque se llame `.pdf`) o más grande
  que el máximo se rechaza. Con un PDF se envía y aparece en
  "Justificaciones enviadas" con el nombre del archivo como enlace.
- [ ] El Preceptor del curso ve en cada justificación el botón "Ver PDF"
  (o "Ver imagen") con el nombre del archivo y lo abre en otra pestaña. Con
  la base de instalación, las justificaciones de prueba traen un archivo de
  ejemplo (certificado-medico.pdf las médicas y constancia.pdf el resto). Otro tutor u otro preceptor que pidan
  `index.php?page=justificacion_archivo&id=N` reciben "Archivo no
  encontrado"; sin sesión, va al inicio de sesión.
- [ ] `uploads/` no se sirve por URL (Apache con `uploads/.htaccess` o
  Nginx con `root` en `public/`).

## 7. Alertas 10 / 20 / 28
- [ ] Cargar ausencias hasta superar 10, 20 y 28 faltas (o bajar los
  umbrales en Configuración para probar rápido).
- [ ] 10 y 20 → tutor, alumno y preceptor, con el texto "Aviso de
  inasistencias: <alumno>" / "<alumno> lleva X faltas en el ciclo <año>
  (se alcanzó el aviso de N)." y prioridad normal; al Directivo no le
  llega el de 20. 28 → también Directivo y Admin (Dashboard).
- [ ] En ninguna pantalla aparece "acta" (advertencias del Alumno y del
  Padre/Tutor, Reportes del Admin, CSV y PDF). Admin → Configuración
  muestra "Faltas para el segundo aviso de inasistencias".
- [ ] Panel del Directivo → "Asistencia de hoy": Presentes, Ausentes,
  Llegadas tarde y Retiros anticipados de toda la escuela, contando cada
  alumno una vez (un alumno ausente en una materia y presente en otra
  cuenta como ausente). Presentes incluye las llegadas tarde y los retiros:
  Presentes + Ausentes = alumnos con toma hoy. Sin tomas hoy: "Todavía no
  se tomó asistencia hoy".
- [ ] Tarjetas de arriba del Panel del Directivo: DÍAS CON CLASE,
  PRESENTES, AUSENTES y LLEGADAS TARDE con los totales del ciclo lectivo
  (dicen "Ciclo lectivo 2026"): PRESENTES es la suma de los presentes de
  todos los alumnos y AUSENTES la suma de sus faltas (con la base de
  instalación, 47.166,5 y 1.853,5); VINCULACIONES pendientes y REEMPLAZOS
  por asignar.
- [ ] Gráfico "Asistencia por Curso" del Panel del Directivo: pestañas
  Mañana, Tarde y Vespertino (cada curso en la de su turno principal).
  Cada barra es la suma de los presentes y ausentes de los alumnos del
  curso; la suma de todos los cursos es igual a las tarjetas.
- [ ] Accesos rápidos del Panel del Directivo (los cuatro con manito):
  "Asistencia de hoy" abre Asistencia Institucional con la fecha de hoy;
  "Buscar Alumno" abre un buscador (nombre, apellido o DNI, desde 2 letras)
  que muestra curso, presentes del ciclo (en días), faltas del ciclo
  (amarillo desde 10, rojo desde 28) y
  tutores vinculados; "Nuevo Reemplazo" abre el modal de reemplazo;
  "Imprimir Reporte" abre en otra pestaña la asistencia de hoy por curso y
  el diálogo de impresión. Un Preceptor que llama a
  `directivo/buscar_alumno_ajax` recibe 403; sin token CSRF, 403.
- [ ] Campo **Presentes** = días con clase − faltas (Lucas Morales: 172 −
  7,25 = 164,75). Aparece con el
  mismo número en: panel del Alumno, panel del Padre/Tutor (por hijo),
  Preceptor (columna PRESENTES de Alumnos, al lado de FALTAS; ya no hay
  columna AUSENTES; detalle del alumno, historial de
  tomas), Directivo (Asistencia Institucional por alumno, Buscar Alumno) y
  Reportes del Admin (indicadores, tablas de alumnos y cursos, ficha del
  alumno, CSV y PDF). Para un curso es la suma de sus alumnos.
- [ ] Directivo → Asistencia: no hay botón ACTUALIZAR ni "Mostrando 20
  registros recientes". Sin curso: "Elegí un curso para ver la asistencia de
  sus alumnos" y las tarjetas dicen "Toda la escuela · Hoy". Elegir 4° 1ª y
  la fecha 03/12/2026 (último día de la demo): un renglón por alumno con su
  estado del día; al tocar uno se ven sus clases; las faltas del ciclo en
  amarillo desde 10 y en rojo desde 28; el resumen y las cinco tarjetas son
  del curso en esa fecha. Un sábado: todos "Sin toma" y "No se tomó
  asistencia en este curso".
- [ ] Cada umbral llega una sola vez.

## 8. Mensajería y polling
- [ ] Tutor ↔ Preceptor: un mensaje aparece en el otro panel sin recargar
  (≤ 15 s).
- [ ] Admin ↔ Directivo y Admin ↔ Preceptor: idem.
- [ ] El Admin no ve las conversaciones Tutor–Preceptor.
- [ ] El alumno no tiene chat. El preceptor no puede escribir a un directivo.
- [ ] Directivo, Preceptor y Padre/Tutor tienen la misma bandeja: "Nuevo
  mensaje" y el buscador arriba de la lista, las burbujas propias a la
  derecha con la hora adentro, y en celular "Volver" para regresar a la lista.

## 8b. Notificaciones leídas (todos los paneles)
- [ ] Alumno, Padre/Tutor, Preceptor y Directivo: Notificaciones abre en
  "No leídas"; cada una tiene "Marcar como leída". Al tocarlo desaparece de
  la lista y bajan los contadores de la campana y del menú; en "Todas"
  sigue apareciendo como leída.
- [ ] Datos demo: `tomas.ferreyra@alumnos.eest1.edu.ar` y su tutora
  `ines.nunez@familias.eest1.edu.ar` (clave 1234) tienen sin leer las
  alertas de 10, 20 y 28 faltas: suman al contador de la campana y
  aparecen en "No leídas" con el punto azul. "Todas" muestra también las
  notificaciones ya leídas. Lo mismo vale para cualquier alumno o tutor
  demo con avisos de faltas.
- [ ] "Marcar todas como leídas" → la lista queda vacía ("no tenés
  notificaciones sin leer") y el contador desaparece.
- [ ] Alumno: el resumen de Notificaciones del inicio muestra solo las no
  leídas, con el mismo botón.
- [ ] Admin: la campana lista solo las no leídas; marcar una (o todas) la
  saca de la campana y de la tarjeta "Alertas de inasistencias" del inicio,
  y viceversa.

## 9. Permisos
- [ ] Con sesión de alumno, abrir `index.php?page=admin/usuarios` →
  "No autorizado". Sin sesión → login.
- [ ] `index.php?page=directivo/_partial_asistencia_alumnos` → 404.
- [ ] Llamar un endpoint `*_ajax` de otro rol → JSON 403.

## 10. Responsive y PWA
- [ ] Los cinco paneles en un celular (o DevTools a 390 × 844): el menú se
  abre con el botón de menú, se cierra al elegir una opción, no hay barra
  inferior ni desplazamiento horizontal.
- [ ] Instalar como app (Chrome → Instalar).

## 11. Despliegue en GEdeCon
- [ ] Seguir `docs/DEPLOY.md` y repetir los puntos 1, 4 y 8 en el servidor.
- [ ] Sobre una copia de la base real: importar `sql/updates.sql` dos veces
  (la segunda no tiene que dar errores ni cambiar nada) y correr
  `php scripts/recalcular_resumenes.php`.
- [ ] Producción: después de `eest_asistencia.sql`, correr
  `sql/limpiar_demo.sql`. Quedan solo `admin@eest1.edu.ar` y los
  preceptores de la escuela; los cursos, materias y horarios siguen.
- [ ] El Admin entra con `1234`, el sistema le exige cambiarla, y ve los
  26 cursos, las 73 materias y los horarios.
- [ ] Un preceptor de la escuela entra, cambia la contraseña y abre la toma
  sin errores (sin alumnos todavía).
- [ ] Correr `limpiar_demo.sql` otra vez no da error ni cambia nada.

## 12. XAMPP en Windows con PHP 8.0
- [ ] Instalar según `guia_instalacion.md` con un XAMPP que traiga PHP 8.0.
- [ ] `C:\xampp\php\php.exe tests\run.php` → "Todo OK".
- [ ] Repetir los puntos 1 a 8 de esta lista.
- [ ] `C:\xampp\php\php.exe scripts\generar_sql_completo.php` encuentra
  `mysqldump.exe` de XAMPP.

## 13. Diseño común y menú de cada rol
- [ ] El encabezado dice "Administrador", "Directivo", "Preceptor", "Alumno"
  o "Padre/Tutor" según quién entra.
- [ ] Menú del Administrador: Panel, Gestión de Cursos, Materias, Usuarios,
  Mensajes, Reportes, Configuración. Sin Horarios ni Asistencia:
  `index.php?page=admin/horarios` vuelve al Panel.
- [ ] Menú del Directivo: Panel, Solicitudes, Vinculaciones, Reemplazos,
  Asistencia, Comunicados, Notificaciones, Mensajes, Mi Perfil.
- [ ] Menú del Preceptor: Panel, Asistencia, Historial, Alumnos,
  Justificaciones, Mensajes, Notificaciones, Mi Perfil.
- [ ] Menú del Alumno: Panel, Asistencia, Horarios, Notificaciones,
  Padre/Tutor, Mi Perfil.
- [ ] Menú del Padre/Tutor: Resumen, Registro, Mensajes, Justificaciones,
  Mi Perfil (sin alumno vinculado: Resumen, Mensajes y Mi Perfil).
- [ ] lucas.alumno@eest1.edu.ar → Horarios: "4° 1ª — Electrónica · Mañana",
  cinco días con sus materias, horas y preceptor, el día de hoy resaltado.
  Con `&curso_id=` de otro curso en la URL sigue viendo solo el suyo.
- [ ] alumno.demo@alumnos.eest1.edu.ar → Horarios: "Todavía no tenés un
  curso asignado. Cuando el Directivo apruebe tu inscripción vas a ver tu
  horario acá."
- [ ] En cada rol: cambiar de sección desde el menú, abrir y cerrar un modal
  (con la ×, con Esc y con clic afuera) y mandar un mensaje.
- [ ] Mi Perfil se ve igual en todos los roles: título, tarjeta con avatar,
  nombre, insignias, botones y datos.

## 14. Comunicados
- [ ] El Admin no tiene el botón "Comunicado Global" en el encabezado.
  `index.php?page=admin/comunicados` vuelve al Panel, y las acciones POST
  `admin_create_comunicado`, `admin_update_comunicado` y
  `admin_toggle_comunicado` responden 403.
- [ ] El Admin sigue viendo el último comunicado vigente en su Panel.
- [ ] Directivo → Comunicados: crear uno para Alumno y Padre/Tutor →
  lo ven lucas.alumno@ y carlos.padre@, y no lo ve el preceptor.
- [ ] Editarlo (título y vencimiento) y desactivarlo: deja de verse en el
  Alumno y en el Padre/Tutor.
- [ ] Un comunicado vencido aparece como "Vencido" en el Directivo y ya no
  se muestra en los demás paneles.
- [ ] En la demo cada comunicado aparece una sola vez (antes había copias
  repetidas; `updates.sql` las borra).

## 15. Asistencia del alumno y del tutor (lucas.alumno@ y carlos.padre@)
- [ ] Panel del alumno: tarjetas parejas en dos columnas (cada fila con
  la misma altura): Asistencia total (círculo con Días con clase,
  Presentes, Faltas y Tardes) y Hoy tenés; Avisos recientes y
  Notificaciones (3 de cada uno); abajo, Mis faltas por materia a todo el
  ancho. En celular, una columna con Hoy tenés después de la asistencia.
  La fecha dice "Viernes, 11 de diciembre de 2026" (solo el día con
  mayúscula).
- [ ] Panel del alumno: no aparece "calificaciones"; "Mis faltas por
  materia" coincide con la base, ordenada de más a menos faltas y en rojo
  las materias con menos de 75 %.
- [ ] Días con clase y porcentaje: el mismo número en el Inicio y la
  Asistencia del alumno, el Resumen y el Registro del tutor, el directorio
  del Preceptor, la Asistencia por curso del Directivo y los Reportes del
  Admin (pantalla, CSV y PDF).
- [ ] Alumno → Asistencia y Padre/Tutor → Registro (de cada hijo): siete
  tarjetas grandes, cuatro arriba y tres abajo (dos columnas en celular,
  sin desplazarse de costado): DÍAS CON CLASE, PRESENTES, FALTAS,
  ASISTENCIA TOTAL / JUSTIFICADOS, LLEGADAS TARDE y RETIRO ANTICIPADO.
  Presentes + Faltas = Días con clase. Lucas Morales (carlos.padre@):
  172 días, 164,75 presentes, 7,25 faltas, 3 justificados.
- [ ] Advertencia de faltas: con pocas faltas aparece junto a la
  asistencia; con 20 o más, arriba de todo; con 28, "Llegaste a 28
  faltas…" (alumno) y "Lucas llegó a 28 faltas…" (tutor).
- [ ] Calendario del alumno: los días con datos se ven clickeables; tocar
  el 1/6 muestra cada clase (horario, turno, materia, estado, "Se retiró
  11:20") y "Sumó 0,5 falta"; el día queda marcado. Un sábado dice "No
  hubo clase este día".
- [ ] `index.php?page=alumno/detalle_dia_ajax&fecha=2026-02-30` responde
  422; agregar `&alumno_id=` de otro alumno devuelve igual los datos
  propios. Con otro rol responde 403.
- [ ] Registros recientes (alumno y tutor): los últimos 10 días con clase,
  sin columna E/S, con "Presente en todas las clases", "Ausente en todos
  los horarios" o solo las clases con novedades.
- [ ] Registro del tutor: cada día con clase del mes, con la falta del día;
  tocarlo abre el detalle y tocarlo de nuevo lo cierra.
  `padre_tutor/detalle_dia_ajax` con un alumno no vinculado, con un vínculo
  pendiente o sin `alumno_id` responde 403.
- [ ] En el celular (390 px) el detalle entra sin desplazarse de costado.

## 16. Generador de datos demo (scripts/generar_datos_demo.php)

Sobre una base de prueba con `sql/eest_asistencia.sql` importado (el
script borra y vuelve a generar todos los datos demo).

- [ ] `php scripts/generar_datos_demo.php` termina sin errores y el
  resumen muestra alumnos en los 26 cursos, días con clase desde el
  2/3 hasta ayer, 0 emails fuera de los dominios de la escuela y
  `log_actividad` vacío.
- [ ] Misma semilla, mismos datos: correrlo dos veces con las mismas
  opciones da la misma "Huella de los datos".
- [ ] `--continuar`: generar con `--hasta=2026-11-20` y después correr
  `--continuar` deja la misma cantidad de tomas, detalles, faltas y
  justificaciones que la corrida completa hasta ayer. Correr
  `--continuar` otra vez agrega 0 días y no hay dos tomas de la misma
  clase (curso, materia, fecha y módulo).
- [ ] Hay alumnos con 10, 20 y 28 o más faltas, retiros con motivo y
  adulto que retira, justificaciones aprobadas, rechazadas y pendientes
  (algunas pendientes, fuera de término en Preceptor → Justificaciones).
- [ ] Los comunicados tienen lecturas: Lucas, Carlos y Natalia Ferrari
  tienen leídos los anteriores y sin leer los más nuevos ("Credencial
  escolar obligatoria", publicado el último día generado para alumnos y
  tutores). Los retiros, las justificaciones, los mensajes y los
  reemplazos dejan su aviso en Notificaciones.
- [ ] Por web, `scripts/generar_datos_demo.php` y `scripts/demo/*.php`
  responden 403.

## 17. Mismas cifras en todos los paneles y tiempos con el ciclo completo

Con `sql/eest_asistencia.sql` recién importado (todo el ciclo lectivo):

- [ ] Elegir un alumno con faltas en un día de doble turno con tarde y
  vespertino (por ejemplo, de 4° 1° o 4° 2°). Sus faltas, días con clase
  y % de asistencia son los mismos en: su panel (Alumno), el del tutor,
  la lista del curso del Preceptor, las alertas del Directivo y Admin →
  Reportes (ranking de alumnos con el período "Ciclo lectivo").
- [ ] En Admin → Reportes, la suma de las faltas de la tabla por curso
  es igual al total de faltas de las tarjetas.
- [ ] Cada página carga en menos de 1 segundo: Inicio de cada rol,
  Admin → Reportes (sin filtros, con filtro de materia y ordenado por
  faltas) y el panel del Directivo.
- [ ] Inicio del Admin en un día sin tomas: dice "Todavía no se tomó
  asistencia hoy", muestra el último día con datos y el ausentismo de
  todos los cursos.
- [ ] `sql/updates.sql` corrido dos veces seguidas no da error (los
  índices `idx_resumen_reporte` e `idx_det_registro_estado` se crean una
  sola vez).

## 18. Admin → Reportes

- [ ] Cada período rápido (Hoy, Esta semana, Este mes, Mes anterior,
  Ciclo lectivo) cambia la URL y el texto del período. Al cambiar una
  fecha de Desde/Hasta y aplicar, el período pasa a ser un rango libre.
- [ ] Hoy, sin tomas: aparece "No hay tomas de asistencia en este
  período" con el enlace al último día con tomas.
- [ ] Año, especialidad, curso, turno (principal / otro turno),
  materia y preceptor filtran tarjetas, gráficos y rankings; cada filtro
  aplicado aparece como una etiqueta que se puede quitar. Copiar la URL
  en otra pestaña muestra el mismo reporte.
- [ ] Escribir parte del apellido y nombre de un alumno (por ejemplo,
  "ferreyra tom") muestra sugerencias; elegir una abre su detalle.
- [ ] Las tarjetas muestran la variación contra el período anterior
  (este mes: el mismo tramo del mes pasado); con el ciclo lectivo, sin
  variación.
- [ ] Los cinco gráficos cargan sin errores y cada uno tiene "Ver datos"
  con la tabla de los mismos números. Ya no está el gráfico "Turno
  principal y otro turno" (tampoco en el CSV ni en el PDF).
- [ ] El ranking de alumnos se ordena por cada columna y pagina de a 25;
  el ranking de cursos se ordena tocando el encabezado. La suma de las
  faltas de los cursos es igual a la tarjeta "Faltas".
- [ ] Detalle del alumno: resumen, calendario (elegir un día muestra
  cada clase), faltas por materia, justificaciones, retiros y alertas.
  Las cifras son las mismas que en el panel del alumno.
- [ ] Exportar CSV y PDF con filtros: el archivo dice el período, los
  filtros y la fecha de emisión, y trae los mismos números que la
  pantalla. Con un alumno elegido, se exporta su detalle.
