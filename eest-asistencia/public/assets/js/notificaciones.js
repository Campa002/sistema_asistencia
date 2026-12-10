/*
 * notificaciones.js — Avisos y notificaciones de Alumno, Padre/Tutor y
 * Preceptor (reglas_del_sistema.md §16). Un solo estado para:
 *   - la tarjeta "Avisos recientes" del inicio (los 3 comunicados vigentes
 *     más nuevos; los no leídos resaltados);
 *   - el modal con el texto completo de un aviso o notificación (al abrirlo
 *     se marca como leído);
 *   - los contadores de la campana y del menú;
 *   - "Marcar como leída" en cada notificación y "Marcar todas como
 *     leídas": las leídas dejan de verse en la lista por defecto (No leídas)
 *     y en el resumen del inicio, y el contador baja;
 *   - lo que trae el polling (comunicados nuevos, editados, reactivados o
 *     desactivados sin recargar).
 *
 * Uso (cada panel):
 *   Notificaciones.iniciar({
 *     rol: 'alumno',                       // ruta de los endpoints
 *     csrfToken: SD.csrfToken,
 *     avisos: SD.avisos,                   // Notificacion::paraPanel()
 *     conocidas: SD.notificaciones,        // las que ya trae la página
 *     noLeidas: SD.notifNoLeidas,
 *     contadores: ['nav-notif-count', 'notif-badge-count'],
 *     irANotificaciones: function () { ... },  // muestra la pantalla
 *     pantalla: 'id-del-contenedor',       // pantalla Notificaciones
 *     resumen: { contenedor: 'id', cantidad: 5 },  // opcional (inicio)
 *     alMarcarLeida: function (id, noLeidas) { ... }  // opcional
 *   });
 *   Notificaciones.aplicarPolling(data.notificaciones);  // en onNotificaciones
 */
(function (global) {
  'use strict';

  var ICONOS = {
    comunicado: '<path d="M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1z"/><path d="M15.54 8.46a5 5 0 0 1 0 7.07"/><path d="M19.07 4.93a10 10 0 0 1 0 14.14"/>',
    faltas: '<path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
    tarde: '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    retiro: '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/>',
    justificacion: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/>',
    vinculacion: '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>',
    mensaje: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    reemplazo: '<polyline points="17 1 21 5 17 9"/><path d="M3 11V9a4 4 0 0 1 4-4h14"/><polyline points="7 23 3 19 7 15"/><path d="M21 13v2a4 4 0 0 1-4 4H3"/>',
    aviso: '<path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"/><path d="M13.73 21a2 2 0 0 1-3.46 0"/>'
  };
  var ETIQUETAS = {
    comunicado: 'Comunicado', faltas: 'Alerta de faltas', tarde: 'Llegada tarde', retiro: 'Retiro anticipado',
    justificacion: 'Justificación', vinculacion: 'Vinculación', mensaje: 'Mensaje', reemplazo: 'Reemplazo', aviso: 'Aviso'
  };

  var cfg = {};
  var porId = {};          // id -> notificación (paraPanel)
  var avisos = [];         // ids de la tarjeta "Avisos recientes"
  var noLeidas = 0;
  var abierta = null;      // id en el modal
  var marcando = {};       // ids con el "marcar leída" en curso
  var oyentes = [];        // funciones a llamar cuando cambia el estado

  function esc(t) {
    return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function icono(subtipo, tam) {
    return '<svg width="' + (tam || 17) + '" height="' + (tam || 17) + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
      + (ICONOS[subtipo] || ICONOS.aviso) + '</svg>';
  }
  // Guarda o actualiza (sin cambiar el objeto: las listas de cada panel
  // apuntan a los mismos objetos y ven el texto y el estado nuevos).
  function guardar(lista) {
    (lista || []).forEach(function (n) {
      if (!n || !n.id) return;
      if (marcando[n.id]) n.leida = true;
      porId[n.id] = porId[n.id] ? Object.assign(porId[n.id], n) : n;
    });
  }
  function ordenados(lista) {
    return lista.slice().sort(function (a, b) { return (b.orden || 0) - (a.orden || 0) || b.id - a.id; });
  }
  function avisar() {
    oyentes.forEach(function (f) { try { f(); } catch (e) { /* un oyente no frena a los demás */ } });
  }

  // ─── Contadores ───
  function pintarContadores() {
    (cfg.contadores || []).forEach(function (id) {
      var el = document.getElementById(id);
      if (!el) return;
      el.textContent = noLeidas;
      el.style.display = noLeidas > 0 ? '' : 'none';
    });
  }
  function setNoLeidas(valor) {
    if (typeof valor === 'number' && !isNaN(valor)) noLeidas = valor;
    pintarContadores();
  }

  // ─── Tarjeta "Avisos recientes" ───
  function htmlAviso(n) {
    return '<button type="button" class="aviso-boton' + (n.leida ? '' : ' aviso-boton--nuevo') + '" data-notificacion="' + n.id + '"'
      + ' aria-label="' + esc((n.leida ? '' : 'No leído: ') + n.titulo) + '">'
      + '<span class="aviso-boton__icono">' + icono('comunicado') + '</span>'
      + '<span class="aviso-boton__cuerpo">'
      + '<span class="aviso-boton__titulo">' + (n.leida ? '' : '<span class="punto-no-leido" aria-hidden="true"></span>') + esc(n.titulo) + '</span>'
      + '<span class="aviso-boton__texto">' + esc(n.contenido) + '</span>'
      + '<span class="aviso-boton__fecha">' + esc(n.fecha) + '</span>'
      + '</span></button>';
  }
  function pintarAvisos() {
    var cont = document.getElementById('avisos-recientes-lista');
    if (!cont) return;
    var lista = avisos.map(function (id) { return porId[id]; }).filter(Boolean);
    cont.innerHTML = lista.length
      ? lista.map(htmlAviso).join('')
      : '<div class="texto-vacio">Sin avisos vigentes.</div>';
  }

  // ─── Modal de detalle ───
  function abrir(id) {
    var n = porId[id];
    var modal = document.getElementById('modal-notificacion');
    if (!n || !modal) return;
    abierta = id;
    document.getElementById('modal-notif-tipo').innerHTML = icono(n.subtipo, 16) + ' ' + esc(ETIQUETAS[n.subtipo] || 'Aviso');
    document.getElementById('modal-notif-tipo').className = 'notif-etiqueta notif-etiqueta--' + (n.subtipo || 'aviso');
    document.getElementById('modal-notif-titulo').textContent = n.titulo;
    var meta = [];
    if (n.autor) meta.push('<span><strong>Publica:</strong> ' + esc(n.autor) + '</span>');
    meta.push('<span><strong>' + (n.autor ? 'Publicado:' : 'Fecha:') + '</strong> ' + esc(n.fechaHora || n.fecha) + '</span>');
    if (n.vigencia) meta.push('<span><strong>Vigencia:</strong> ' + esc(n.vigencia) + '</span>');
    document.getElementById('modal-notif-meta').innerHTML = meta.join('');
    document.getElementById('modal-notif-texto').textContent = n.contenido;
    modal.style.display = 'flex';
    var cerrarBtn = modal.querySelector('.modal-close-btn');
    if (cerrarBtn) cerrarBtn.focus();
    if (!n.leida) marcarLeida(id);
  }
  function cerrar() {
    var modal = document.getElementById('modal-notificacion');
    if (modal) modal.style.display = 'none';
    var origen = abierta && document.querySelector('[data-notificacion="' + abierta + '"]');
    abierta = null;
    if (origen) origen.focus();
  }

  function post(ruta, datos) {
    var body = new URLSearchParams(datos || {});
    body.append('csrf_token', cfg.csrfToken);
    return fetch('index.php?page=' + ruta, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'fetch' },
      body: body
    }).then(function (r) { return r.json(); });
  }

  function marcarLeida(id) {
    var n = porId[id];
    if (n) n.leida = true;
    marcando[id] = true;
    pintarAvisos();
    avisar();
    return post(cfg.rol + '/marcar_notificacion_leida_ajax', { notificacion_id: id })
      .then(function (data) {
        delete marcando[id];
        if (!data || !data.ok) return;
        setNoLeidas(data.noLeidas);
        if (cfg.alMarcarLeida) cfg.alMarcarLeida(id, data.noLeidas);
        avisar();
      })
      .catch(function () {
        // Se reintenta al abrirla de nuevo.
        delete marcando[id];
        if (n) n.leida = false;
        pintarAvisos();
        avisar();
      });
  }

  // ─── Pantalla Notificaciones: filtros, lista, "Ver más", marcar todas ───
  // Por defecto se ven las no leídas: una notificación leída deja de
  // aparecer (sigue en "Todas").
  var FILTROS = [
    ['no_leidas', 'No leídas'], ['todas', 'Todas'], ['comunicados', 'Comunicados'],
    ['asistencia', 'Asistencia'], ['cuenta', 'Cuenta']
  ];
  var VACIOS = {
    todas: 'No tenés notificaciones.',
    no_leidas: 'Estás al día: no tenés notificaciones sin leer.',
    comunicados: 'No tenés comunicados de la Dirección.',
    asistencia: 'No tenés avisos de asistencia.',
    cuenta: 'No tenés avisos de tu cuenta.'
  };
  var pantalla = null;     // {cont, filtro, ids, hayMas, cargada, pedido}
  var pedidaAntes = null;  // la pantalla se pidió antes de iniciar (sección restaurada)

  // Cada notificación va en una fila con su botón "Marcar como leída" (si
  // no está leída): el botón queda afuera del de abrir (no se anidan).
  function htmlItem(n) {
    var etiqueta = ETIQUETAS[n.subtipo] || 'Aviso';
    return '<div class="notif-fila' + (n.leida ? '' : ' notif-fila--nueva') + '">'
      + '<button type="button" class="notif-item notif-item--' + esc(n.subtipo || 'aviso') + (n.leida ? '' : ' notif-item--nueva') + '" data-notificacion="' + n.id + '"'
      + ' aria-label="' + esc((n.leida ? '' : 'No leída: ') + etiqueta + ': ' + n.titulo) + '">'
      + '<span class="notif-item__icono">' + icono(n.subtipo, 18) + '</span>'
      + '<span class="notif-item__cuerpo">'
      + '<span class="notif-item__cabecera"><span class="notif-item__tipo">' + esc(etiqueta) + '</span>'
      + (n.vencido ? '<span class="notif-item__vencido">Vencido</span>' : '')
      + '<span class="notif-item__fecha">' + esc(n.fecha) + '</span></span>'
      + '<span class="notif-item__titulo">' + (n.leida ? '' : '<span class="punto-no-leido" aria-hidden="true"></span>') + esc(n.titulo) + '</span>'
      + '<span class="notif-item__texto">' + esc(n.contenido) + '</span>'
      + '</span></button>'
      + (n.leida ? '' : '<button type="button" class="notif-fila__marcar" data-marcar-leida="' + n.id + '"'
        + ' aria-label="' + esc('Marcar como leída: ' + n.titulo) + '">Marcar como leída</button>')
      + '</div>';
  }

  function montarPantalla(id) {
    var cont = document.getElementById(id);
    if (!cont) return;
    pantalla = { cont: cont, filtro: 'no_leidas', ids: [], hayMas: false, cargada: false, pedido: 0 };
    cont.innerHTML = '<div class="notif-barra">'
      + '<div class="notif-filtros" role="group" aria-label="Filtrar notificaciones">'
      + FILTROS.map(function (f) {
        return '<button type="button" class="notif-filtro" data-filtro="' + f[0] + '" aria-pressed="false">' + f[1] + '</button>';
      }).join('')
      + '</div>'
      + '<button type="button" class="btn-outline btn-sm notif-marcar-todas" id="notif-marcar-todas">Marcar todas como leídas</button>'
      + '</div>'
      + '<div class="notif-lista" id="notif-lista" aria-live="polite"></div>'
      + '<div class="notif-mas"><button type="button" class="btn-outline btn-sm" id="notif-ver-mas" hidden>Ver más</button></div>';
    cont.addEventListener('click', function (ev) {
      var f = ev.target.closest('[data-filtro]');
      if (f) { mostrarPantalla(f.getAttribute('data-filtro')); return; }
      if (ev.target.closest('#notif-marcar-todas')) { marcarTodas(); return; }
      if (ev.target.closest('#notif-ver-mas')) cargar(false);
    });
  }

  // Muestra la pantalla con un filtro (o el que tenía) y trae la 1.ª página.
  function mostrarPantalla(filtro) {
    if (!pantalla) { pedidaAntes = filtro || 'no_leidas'; return; }
    if (filtro && FILTROS.some(function (f) { return f[0] === filtro; })) {
      if (filtro === pantalla.filtro && pantalla.cargada) { pintarPantalla(); return; }
      pantalla.filtro = filtro;
      pantalla.cargada = false;
    }
    if (!pantalla.cargada) cargar(true); else pintarPantalla();
  }

  function cargar(reiniciar) {
    if (!pantalla) return;
    var pedido = ++pantalla.pedido;
    var offset = reiniciar ? 0 : pantalla.ids.length;
    var lista = pantalla.cont.querySelector('#notif-lista');
    if (reiniciar) { pantalla.ids = []; pantalla.hayMas = false; }
    pintarPantalla(true);
    fetch('index.php?page=' + cfg.rol + '/notificaciones_ajax&filtro=' + encodeURIComponent(pantalla.filtro) + '&offset=' + offset,
      { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (pedido !== pantalla.pedido) return;   // llegó la respuesta de un filtro anterior
        if (!data || !data.ok) throw new Error();
        guardar(data.items);
        var ids = data.items.map(function (n) { return n.id; });
        pantalla.ids = reiniciar ? ids : pantalla.ids.concat(ids.filter(function (id) { return pantalla.ids.indexOf(id) < 0; }));
        pantalla.hayMas = !!data.hayMas;
        pantalla.cargada = true;
        setNoLeidas(data.noLeidas);
        pintarPantalla();
      })
      .catch(function () {
        if (pedido !== pantalla.pedido) return;
        if (lista) lista.innerHTML = '<div class="estado-vacio">No se pudieron cargar las notificaciones. Verificá tu conexión.</div>';
      });
  }

  function pintarPantalla(cargando) {
    if (!pantalla) return;
    cargando = cargando || !pantalla.cargada;
    var c = pantalla.cont;
    c.querySelectorAll('[data-filtro]').forEach(function (b) {
      var activo = b.getAttribute('data-filtro') === pantalla.filtro;
      b.classList.toggle('activo', activo);
      b.setAttribute('aria-pressed', activo ? 'true' : 'false');
    });
    var todas = c.querySelector('#notif-marcar-todas');
    if (todas) todas.disabled = noLeidas === 0;
    var lista = c.querySelector('#notif-lista');
    var items = pantalla.ids.map(function (id) { return porId[id]; }).filter(Boolean);
    // En "No leídas", la que se marca como leída se va de la lista.
    if (pantalla.filtro === 'no_leidas') items = items.filter(function (n) { return !n.leida; });
    if (!items.length) {
      lista.innerHTML = cargando ? '<div class="estado-vacio">Cargando…</div>'
        : '<div class="estado-vacio notif-vacio">' + icono('aviso', 28) + '<span>' + esc(VACIOS[pantalla.filtro]) + '</span></div>';
    } else {
      lista.innerHTML = items.map(htmlItem).join('');
    }
    var mas = c.querySelector('#notif-ver-mas');
    if (mas) mas.hidden = !pantalla.hayMas || !!cargando;
  }

  function correspondeAlFiltro(n) {
    if (!pantalla) return false;
    if (pantalla.filtro === 'todas') return true;
    if (pantalla.filtro === 'no_leidas') return !n.leida;
    return n.categoria === pantalla.filtro;
  }

  // Lo que trae el polling: arriba de la lista si corresponde al filtro.
  function sumarAPantalla(nuevas) {
    if (!pantalla || !pantalla.cargada) return;
    pantalla.ids = pantalla.ids.filter(function (id) { return porId[id]; });
    nuevas.forEach(function (n) {
      if (pantalla.ids.indexOf(n.id) < 0 && correspondeAlFiltro(porId[n.id] || n)) pantalla.ids.push(n.id);
    });
    pantalla.ids = ordenados(pantalla.ids.map(function (id) { return porId[id]; }).filter(Boolean))
      .map(function (n) { return n.id; });
  }

  function marcarTodas() {
    var boton = pantalla && pantalla.cont.querySelector('#notif-marcar-todas');
    if (boton) boton.disabled = true;
    post(cfg.rol + '/marcar_todas_leidas_ajax')
      .then(function (data) {
        if (!data || !data.ok) throw new Error();
        Object.keys(porId).forEach(function (id) { porId[id].leida = true; });
        setNoLeidas(data.noLeidas);
        pintarAvisos();
        avisar();
        if (global.showToast) global.showToast('Todas las notificaciones quedaron como leídas.', 'success');
      })
      .catch(function () {
        if (boton) boton.disabled = false;
        if (global.showToast) global.showToast('No se pudieron marcar como leídas. Verificá tu conexión.', 'error');
      });
  }

  // ─── Resumen del inicio: las últimas N que no son comunicados (esos ya
  //     están en "Avisos recientes"); cada una abre el modal ───
  function pintarResumen() {
    var r = cfg.resumen;
    var cont = r && document.getElementById(r.contenedor);
    if (!cont) return;
    var lista = ordenados(Object.keys(porId).map(function (id) { return porId[id]; })
      .filter(function (n) { return n.tipo !== 'comunicado' && !n.leida; })).slice(0, r.cantidad || 5);
    cont.innerHTML = lista.length
      ? lista.map(htmlItem).join('')
      : '<div class="texto-vacio">No tenés notificaciones sin leer.</div>';
  }

  // ─── Polling ───
  // datos: {noLeidas, nuevas, recientes, comunicadosIds, avisos} (Polling::responder).
  // Devuelve las que llegaron sin leer desde la última vez (nuevas o un
  // comunicado reactivado), para avisar con un toast.
  function aplicarPolling(datos) {
    if (!datos) return [];
    var nuevas = [];
    (datos.recientes || []).concat(datos.avisos || []).forEach(function (n) {
      if (!n || !n.id) return;
      var previa = porId[n.id];
      // Si se está marcando como leída, la respuesta vieja no la "desmarca".
      if (marcando[n.id]) n.leida = true;
      if (!n.leida && (!previa || previa.leida)) nuevas.push(n);
      // Texto actual: un comunicado editado se ve con el texto nuevo.
      guardar([n]);
    });
    // Comunicados que el Directivo desactivó: se van de todos lados.
    if (Array.isArray(datos.comunicadosIds)) {
      var visibles = {};
      datos.comunicadosIds.forEach(function (id) { visibles[id] = true; });
      Object.keys(porId).forEach(function (id) {
        if (porId[id].tipo === 'comunicado' && !visibles[id]) delete porId[id];
      });
    }
    if (Array.isArray(datos.avisos)) avisos = datos.avisos.map(function (n) { return n.id; });
    setNoLeidas(datos.noLeidas);
    pintarAvisos();
    sumarAPantalla(nuevas);
    avisar();
    // Si el comunicado abierto se desactivó, se cierra el modal.
    if (abierta && !porId[abierta]) cerrar();
    var vistas = {};
    return nuevas.filter(function (n) { if (vistas[n.id]) return false; vistas[n.id] = true; return true; });
  }

  function iniciar(opciones) {
    cfg = opciones || {};
    guardar(cfg.conocidas);
    guardar(cfg.avisos);
    avisos = (cfg.avisos || []).map(function (n) { return n.id; });
    setNoLeidas(cfg.noLeidas || 0);
    pintarAvisos();
    if (cfg.pantalla) montarPantalla(cfg.pantalla);
    if (pedidaAntes) mostrarPantalla(pedidaAntes);
    pintarResumen();
    oyentes.push(function () { pintarPantalla(); pintarResumen(); });

    // Clic en un aviso o una notificación (delegado: las listas se redibujan).
    document.addEventListener('click', function (ev) {
      var m = ev.target.closest && ev.target.closest('button[data-marcar-leida]');
      if (m) {
        var idLeida = parseInt(m.getAttribute('data-marcar-leida'), 10);
        if (porId[idLeida] && !porId[idLeida].leida) marcarLeida(idLeida);
        return;
      }
      var b = ev.target.closest && ev.target.closest('button[data-notificacion]');
      if (b) abrir(parseInt(b.getAttribute('data-notificacion'), 10));
    });
    var verTodos = document.getElementById('avisos-ver-todos');
    if (verTodos) verTodos.addEventListener('click', function () {
      if (cfg.irANotificaciones) cfg.irANotificaciones();
      mostrarPantalla('comunicados');
    });
    var modal = document.getElementById('modal-notificacion');
    if (modal) {
      modal.addEventListener('click', function (ev) { if (ev.target === modal) cerrar(); });
      document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && abierta) cerrar(); });
    }
  }

  global.Notificaciones = {
    iniciar: iniciar,
    abrir: abrir,
    cerrar: cerrar,
    aplicarPolling: aplicarPolling,
    mostrarPantalla: mostrarPantalla,
    filtroActual: function () { return pantalla ? pantalla.filtro : null; },
    guardar: guardar,
    obtener: function (id) { return porId[id] || null; },
    noLeidas: function () { return noLeidas; },
    setNoLeidas: setNoLeidas,
    alCambiar: function (f) { oyentes.push(f); },
    icono: icono,
    etiqueta: function (subtipo) { return ETIQUETAS[subtipo] || 'Aviso'; },
    esc: esc,
    post: post,
    config: function () { return cfg; }
  };
})(window);
