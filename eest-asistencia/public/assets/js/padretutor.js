
// ═══════════════════════════════════════
//  DATA
// ═══════════════════════════════════════
// Provistos por el servidor (ver padre-tutor.php -> window.SERVER_DATA),
// generados por PadreTutorController::portalData() a partir de la BD real
// (vinculaciones, detalles_asistencia, mensajes).
const SD = window.SERVER_DATA || { porMes: {}, anioInicial: new Date().getFullYear(), mesInicial: new Date().getMonth() + 1, msgs: [], csrfToken: '' };

const MONTHS = ['Enero','Febrero','Marzo','Abril','Mayo','Junio','Julio','Agosto','Septiembre','Octubre','Noviembre','Diciembre'];
let currentMonth = SD.mesInicial;
let currentYear  = SD.anioInicial;

const DIAS_DATA = SD.porMes;
let ausenciasJustificablesData = SD.ausenciasJustificables || [];
let justificacionesEnviadasData = SD.justificacionesEnviadas || [];
const msgsData = SD.msgs.map(function (m) {
  return {
    id: m.id, from: m.from, role: m.role, time: m.time, unread: m.unread,
    preview: m.preview, preview2: '', conversation: m.conversation
  };
});

let activeConv = null;
let filteredMsgs = [...msgsData];

// ═══════════════════════════════════════
//  NAV
// ═══════════════════════════════════════
function showView(name){
  document.querySelectorAll('.view').forEach(v=>v.classList.remove('active'));
  document.querySelectorAll('.nav-item').forEach(n=>n.classList.remove('active'));
  document.getElementById('view-'+name).classList.add('active');
  const nav = document.getElementById('nav-'+name);
  if(nav) nav.classList.add('active');
  if(name==='mensajes') renderMsgList();
  if(name==='registro') renderDayRows();
  if(name==='justificaciones') renderJustificaciones();
  closeSidebar();
  syncBNav(name);
  window.scrollTo(0,0);
  document.getElementById('notif-panel').classList.remove('open');
  // Se recuerda la sección activa: si alguna acción necesita recargar la
  // página completa (ej. cambiar de alumno vinculado), se restaura acá
  // mismo en vez de volver siempre a "Resumen" — mismo mecanismo que ya
  // usa el portal de Directivo.
  try { sessionStorage.setItem('ptSeccionActiva', name); } catch (e) {}
}

// ═══════════════════════════════════════
//  SELECTOR DE ALUMNO (varios vinculados)
// ═══════════════════════════════════════
function toggleSelectorAlumno(){
  var dd = document.getElementById('selector-alumno-dropdown');
  if (!dd) return;
  dd.style.display = dd.style.display === 'none' ? 'block' : 'none';
}
document.addEventListener('click', function (e) {
  var dd = document.getElementById('selector-alumno-dropdown');
  if (!dd || dd.style.display === 'none') return;
  if (!e.target.closest('.alumno-selector') && !e.target.closest('#selector-alumno-dropdown')) {
    dd.style.display = 'none';
  }
});

// ═══════════════════════════════════════
//  NOTIFICACIONES (marcar leída, real)
// ═══════════════════════════════════════
function marcarNotificacionLeidaPT(notificacionId){
  var body = new URLSearchParams({ notificacion_id: notificacionId, csrf_token: SD.csrfToken });
  fetch('index.php?page=padre_tutor/marcar_notificacion_leida_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (!data.ok) {
        showToast(data.error || 'No se pudo marcar como leída.', 'error');
        return;
      }
      actualizarBadgeNotifPT(data.noLeidas);
      var item = document.getElementById('pt-notif-' + notificacionId);
      if (item) {
        item.style.cursor = 'default';
        item.style.background = '';
        item.removeAttribute('onclick');
        var badge = item.querySelector('.notif-p-title span');
        if (badge) badge.remove();
      }
    })
    .catch(function () {
      showToast('No se pudo marcar como leída. Verificá tu conexión.', 'error');
    });
}

// ═══════════════════════════════════════
//  JUSTIFICACIONES
// ═══════════════════════════════════════
var ETIQUETAS_TIPO_JUST = { medica: 'Médica', personal: 'Personal', academica: 'Académica', otro: 'Otro' };
var ETIQUETAS_ESTADO_JUST = { pendiente: 'Pendiente', aprobada: 'Aprobada', rechazada: 'Rechazada' };

function renderJustificaciones(){
  var contAus = document.getElementById('ausencias-justificables-list');
  var contEnv = document.getElementById('justificaciones-enviadas-list');
  if (!contAus || !contEnv) return;

  contAus.innerHTML = ausenciasJustificablesData.length
    ? ausenciasJustificablesData.map(function (a) {
        return '<div style="display:flex;justify-content:space-between;align-items:center;padding:10px 0;border-bottom:1px solid #F1F3F5;">'
          + '<div><div style="font-weight:600;font-size:13.5px;">' + a.fecha + '</div>'
          + '<div style="font-size:12px;color:#6C757D;">' + Polling.esc(a.materia) + '</div></div>'
          + '<button class="btn-soporte" style="padding:7px 14px;font-size:12.5px;" onclick="abrirModalJustificar(' + a.detalleId + ', \'' + Polling.esc(a.fecha) + '\', ' + Polling.esc(JSON.stringify(a.materia)) + ')">Justificar</button>'
          + '</div>';
      }).join('')
    : '<div style="padding:12px 0;color:#6C757D;font-size:13px;">No hay ausencias pendientes de justificar.</div>';

  contEnv.innerHTML = justificacionesEnviadasData.length
    ? justificacionesEnviadasData.map(function (j) {
        var color = j.estado === 'aprobada' ? '#28A745' : (j.estado === 'rechazada' ? '#DC3545' : '#F39C12');
        return '<div style="padding:10px 0;border-bottom:1px solid #F1F3F5;">'
          + '<div style="display:flex;justify-content:space-between;align-items:center;">'
          + '<div style="font-weight:600;font-size:13.5px;">' + Polling.esc(j.fecha + ' — ' + j.materia) + '</div>'
          + '<span style="color:' + color + ';font-weight:700;font-size:12px;">' + ETIQUETAS_ESTADO_JUST[j.estado] + '</span>'
          + '</div>'
          + '<div style="font-size:12px;color:#6C757D;">' + Polling.esc(ETIQUETAS_TIPO_JUST[j.tipo] || j.tipo) + ': ' + Polling.esc(j.motivo) + '</div>'
          + (j.comentarioRevisor ? '<div style="font-size:12px;color:#6C757D;margin-top:2px;"><i>' + Polling.esc(j.comentarioRevisor) + '</i></div>' : '')
          + '</div>';
      }).join('')
    : '<div style="padding:12px 0;color:#6C757D;font-size:13px;">Todavía no enviaste ninguna justificación.</div>';
}

var justificarDetalleActual = null;

function abrirModalJustificar(detalleId, fecha, materia){
  justificarDetalleActual = detalleId;
  document.getElementById('just-detalle-info').textContent = fecha + ' — ' + materia;
  document.getElementById('just-tipo').value = 'personal';
  document.getElementById('just-motivo').value = '';
  document.getElementById('modal-justificar-overlay').style.display = 'flex';
}

function cerrarModalJustificar(){
  justificarDetalleActual = null;
  document.getElementById('modal-justificar-overlay').style.display = 'none';
}

function enviarJustificacion(){
  if (!justificarDetalleActual) return;
  var tipo = document.getElementById('just-tipo').value;
  var motivo = document.getElementById('just-motivo').value.trim();
  if (!motivo) { showToast('Ingresá el motivo de la justificación.', 'warning'); return; }

  var detalleId = justificarDetalleActual;
  var btn = document.getElementById('btn-enviar-justificacion');
  if (btn) btn.disabled = true;

  var body = new URLSearchParams({ detalle_id: detalleId, tipo: tipo, motivo: motivo, csrf_token: SD.csrfToken });
  fetch('index.php?page=padre_tutor/enviar_justificacion_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: body
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      if (btn) btn.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo enviar la justificación.', 'error'); return; }
      cerrarModalJustificar();

      var idx = ausenciasJustificablesData.findIndex(function (a) { return a.detalleId === detalleId; });
      var ausencia = idx >= 0 ? ausenciasJustificablesData[idx] : null;
      if (idx >= 0) ausenciasJustificablesData.splice(idx, 1);
      if (ausencia) {
        justificacionesEnviadasData.unshift({
          id: data.justificacionId, fecha: ausencia.fecha, materia: ausencia.materia,
          tipo: tipo, motivo: motivo, estado: 'pendiente', comentarioRevisor: null
        });
      }
      renderJustificaciones();
      showToast('Justificación enviada correctamente.', 'success');
    })
    .catch(function () {
      if (btn) btn.disabled = false;
      showToast('No se pudo enviar la justificación. Verificá tu conexión.', 'error');
    });
}

function restaurarSeccionActivaPT(){
  var guardada = null;
  try { guardada = sessionStorage.getItem('ptSeccionActiva'); } catch (e) {}
  if (!guardada || guardada === 'resumen') return;
  if (!document.getElementById('view-' + guardada)) return;
  showView(guardada);
}

function syncBNav(name){
  document.querySelectorAll('.bottom-nav-item').forEach(b=>b.classList.remove('active'));
  const el = document.getElementById('bnav-'+name);
  if(el) el.classList.add('active');
}

// ═══════════════════════════════════════
//  SIDEBAR MOBILE
// ═══════════════════════════════════════
function toggleSidebar(){
  document.getElementById('sidebar').classList.toggle('open');
  document.getElementById('sidebar-overlay').classList.toggle('open');
}
function closeSidebar(){
  document.getElementById('sidebar').classList.remove('open');
  document.getElementById('sidebar-overlay').classList.remove('open');
}

// ═══════════════════════════════════════
//  NOTIF PANEL
// ═══════════════════════════════════════
function toggleNotifPanel(){
  document.getElementById('notif-panel').classList.toggle('open');
}
document.addEventListener('click',function(e){
  const panel = document.getElementById('notif-panel');
  if(!panel.contains(e.target) && !e.target.closest('.notif-wrap')){
    panel.classList.remove('open');
  }
});

// ═══════════════════════════════════════
//  REGISTRO – DAY ROWS
// ═══════════════════════════════════════
function renderDayRows(){
  const key = currentYear+'-'+currentMonth;
  const dias = DIAS_DATA[key] || [];
  document.getElementById('month-label').textContent = MONTHS[currentMonth-1]+' '+currentYear;
  const container = document.getElementById('day-rows');
  if(dias.length===0){
    container.innerHTML='<div class="card" style="text-align:center;padding:30px;color:var(--gray-400);">Sin registros para este mes.</div>';
    return;
  }
  container.innerHTML = dias.map(d=>{
    let borderClass, badgeHtml, horaText;
    if(d.estado==='presente'){
      borderClass='border-green';
      badgeHtml='<span class="badge badge-green">PRESENTE</span>';
      horaText='Ingreso: '+d.ingreso;
    } else if(d.estado==='tarde'){
      borderClass='border-yellow';
      badgeHtml='<span class="badge badge-yellow">TARDE</span>';
      horaText='Ingreso: '+d.ingreso;
    } else {
      borderClass='border-red';
      badgeHtml='<span class="badge badge-red">AUSENTE</span>';
      horaText='Sin registro de ingreso';
    }
    return `
    <div class="day-row">
      <div class="day-col">
        <div class="day-name">${d.dia}</div>
        <div class="day-num">${d.num}</div>
      </div>
      <div class="day-content day-left-border ${borderClass}">
        <div>
          <div class="day-type">${d.tipo}</div>
          <div class="day-hour">${horaText}</div>
          ${d.sinToma && d.sinToma.length ? '<div class="day-hour" style="color:#6C757D;font-style:italic;">Sin toma: ' + Polling.esc(d.sinToma.join(', ')) + '</div>' : ''}
        </div>
        ${badgeHtml}
      </div>
    </div>`;
  }).join('');
}

function changeMonth(dir){
  currentMonth += dir;
  if(currentMonth<1){ currentMonth=12; currentYear--; }
  if(currentMonth>12){ currentMonth=1; currentYear++; }
  renderDayRows();
}

function attachFile(input){
  if(!input.files.length) return;
  const file = input.files[0];
  if(activeConv===null) return;
  const conv = msgsData.find(m=>m.id===activeConv);
  if(!conv) return;
  conv.conversation.push({ dir:'out', text:null, time:nowTime(), hasFile:true, fileName:file.name, fileSize:(file.size/1024/1024).toFixed(1)+' MB' });
  renderChat(conv);
  input.value='';
}

function nowTime(){
  const d=new Date();
  return d.getHours().toString().padStart(2,'0')+':'+d.getMinutes().toString().padStart(2,'0');
}

// ═══════════════════════════════════════
//  MENSAJES
// ═══════════════════════════════════════
function renderMsgList(){
  const list = document.getElementById('msg-list');
  list.innerHTML = filteredMsgs.map(m=>`
    <div class="msg-item ${activeConv===m.id?'active':''}" onclick="openConv(${m.id})">
      <div class="msg-avatar">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 3.6-7 8-7s8 3 8 7"/></svg>
        ${m.unread?'<div class="msg-dot"></div>':''}
      </div>
      <div class="msg-info">
        <div class="msg-from">${Polling.esc(m.from)}</div>
        <div class="${m.unread?'msg-preview-bold':'msg-preview'}">${Polling.esc(m.preview)}</div>
      </div>
      <div class="msg-meta">
        <span class="${m.unread?'msg-time':'msg-time-gray'}">${Polling.esc(m.time)}</span>
      </div>
    </div>
  `).join('');
}

function filterMsgs(q){
  const lower = q.toLowerCase();
  filteredMsgs = msgsData.filter(m=>
    m.from.toLowerCase().includes(lower) || m.preview.toLowerCase().includes(lower)
  );
  renderMsgList();
}

function openConv(id){
  activeConv = id;
  const conv = msgsData.find(m=>m.id===id);
  conv.unread = false;
  renderMsgList();
  // El servidor marca la conversación como leída al consultarla.
  Polling.ahora('mensajes');

  const chatPanel = document.getElementById('chat-panel');
  const chatEmpty = document.getElementById('chat-empty');
  chatPanel.style.display='flex';
  chatPanel.style.flexDirection='column';
  chatPanel.style.flex='1';
  chatPanel.style.overflow='hidden';
  chatEmpty.style.display='none';

  document.getElementById('chat-name-head').textContent = conv.from;
  document.getElementById('chat-status-head').textContent = 'En línea ahora';

  renderChat(conv);

  // Mobile: show panel, hide list
  if(window.innerWidth<=768){
    document.getElementById('msg-panel').classList.add('mobile-open');
    document.getElementById('msg-list-panel').style.display='none';
  }
}

function renderChat(conv){
  const body = document.getElementById('chat-body');
  body.innerHTML = conv.conversation.map(msg=>{
    if(msg.hasFile){
      return `
      <div class="bubble-wrap ${msg.dir}">
        <div class="file-bubble">
          <div class="file-bubble-header">
            <div class="file-icon">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/></svg>
            </div>
            <div class="file-info">
              <div class="file-name">${Polling.esc(msg.fileName)}</div>
              <div class="file-size">${Polling.esc(msg.fileSize)}</div>
            </div>
          </div>
          <div class="file-preview-placeholder">
            <svg width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
          </div>
          <a class="file-download" href="#" onclick="return false">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
            Descargar
          </a>
        </div>
        <div class="bubble-time">${Polling.esc(msg.time)}</div>
      </div>`;
    }
    if(msg.dir==='out'){
      return `
      <div class="bubble-wrap out">
        <div class="bubble bubble-out">${Polling.esc(msg.text)}</div>
        <div class="bubble-check">${Polling.esc(msg.time)} <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"/><polyline points="20 6 9 17 4 12" transform="translate(4,0)"/></svg></div>
      </div>`;
    }
    return `
    <div class="bubble-wrap in">
      <div class="bubble bubble-in">${Polling.esc(msg.text)}</div>
      <div class="bubble-time">${Polling.esc(msg.time)}</div>
    </div>`;
  }).join('');
  body.scrollTop = body.scrollHeight;
}

function sendMsg(){
  if(activeConv===null) return;
  const input = document.getElementById('chat-input');
  const text = input.value.trim();
  if(!text) return;
  const conv = msgsData.find(m=>m.id===activeConv);

  input.value='';
  input.style.height='';
  input.disabled = true;

  fetch('index.php?page=padre_tutor/enviar_mensaje_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ conversacion_id: activeConv, contenido: text, csrf_token: SD.csrfToken })
  })
    .then(function (r) { return r.json(); })
    .then(function (data) {
      input.disabled = false;
      if (!data.ok) {
        showToast(data.error || 'No se pudo enviar el mensaje.', 'error');
        input.value = text;
        return;
      }
      conv.conversation.push({ id: data.mensajeId, dir:'out', text, time: data.hora || nowTime(), hasFile:false });
      conv.preview = text;
      renderChat(conv);
      showToast('Mensaje enviado correctamente.', 'success');
    })
    .catch(function () {
      input.disabled = false;
      showToast('No se pudo enviar el mensaje. Verificá tu conexión.', 'error');
      input.value = text;
    });
}

function closeChatMobile(){
  document.getElementById('msg-panel').classList.remove('mobile-open');
  document.getElementById('msg-list-panel').style.display='flex';
  document.getElementById('msg-list-panel').style.flexDirection='column';
  activeConv = null;
  renderMsgList();
}

function autoGrow(el){
  el.style.height='';
  el.style.height = Math.min(el.scrollHeight, 100)+'px';
}

// ═══════════════════════════════════════
//  INIT
// ═══════════════════════════════════════
showView('resumen');
restaurarSeccionActivaPT();
renderDayRows();
renderMsgList();

// ═══════════════════════════════════════
//  POLLING (mensajes cada 12 s, notificaciones cada 45 s)
// ═══════════════════════════════════════
let ultimaNotifIdPT = SD.ultimaNotifId || 0;

function actualizarBadgeNotifPT(valor) {
  const badge = document.getElementById('pt-notif-badge');
  if (!badge || typeof valor !== 'number') return;
  badge.textContent = valor;
  badge.style.display = valor > 0 ? '' : 'none';
}

Polling.iniciar({
  url: 'index.php?page=padre_tutor/poll_ajax',
  csrfToken: SD.csrfToken,
  mensajes: {
    intervalo: 12000,
    conversacionAbierta: function () { return activeConv; },
    ultimoMensajeId: function () {
      const conv = msgsData.find(m => m.id === activeConv);
      if (!conv) return 0;
      return conv.conversation.reduce((max, c) => Math.max(max, c.id || 0), 0);
    },
    onConversaciones: function (lista) {
      let cambio = false;
      lista.forEach(function (c) {
        const local = msgsData.find(m => m.id === c.id);
        if (!local) {
          // Conversación nueva iniciada por un preceptor: se agrega sin recargar.
          if (!c.otro) return;
          msgsData.unshift({
            id: c.id, from: c.otro.apellidoNombre + ' (' + c.otro.rolNombre + ')', role: c.otro.rolNombre,
            time: c.hora || '', unread: c.noLeidos > 0, preview: c.preview || '(sin mensajes)', preview2: '', conversation: []
          });
          filteredMsgs = [...msgsData];
          showToast('Nueva conversación de ' + c.otro.nombre + '.', 'info');
          cambio = true;
          return;
        }
        const noLeido = c.id !== activeConv && c.noLeidos > 0;
        if (Boolean(local.unread) !== noLeido || (c.preview && local.preview !== c.preview)) {
          local.unread = noLeido;
          if (c.preview) { local.preview = c.preview; local.time = c.hora; }
          cambio = true;
        }
      });
      if (cambio && document.getElementById('msg-list')) renderMsgList();
    },
    onMensajes: function (conversacionId, nuevos) {
      const conv = msgsData.find(m => m.id === conversacionId);
      if (!conv) return;
      const ids = new Set(conv.conversation.map(c => c.id));
      let agregados = 0;
      nuevos.forEach(function (n) {
        if (ids.has(n.id)) return;
        conv.conversation.push({ id: n.id, dir: n.propio ? 'out' : 'in', text: n.texto, time: n.hora, hasFile: false });
        agregados++;
      });
      if (agregados && activeConv === conversacionId) renderChat(conv);
    }
  },
  notificaciones: {
    intervalo: 45000,
    ultimoId: function () { return ultimaNotifIdPT; },
    onNotificaciones: function (noLeidas, nuevas, ultimoId) {
      const cont = document.getElementById('pt-notif-nuevas');
      nuevas.forEach(function (n) {
        if (document.getElementById('pt-notif-' + n.id)) return;
        const item = document.createElement('div');
        item.className = 'notif-p-item';
        item.id = 'pt-notif-' + n.id;
        item.style.cursor = 'pointer';
        item.style.background = '#F1F5FB';
        item.onclick = function () { marcarNotificacionLeidaPT(n.id); };
        item.innerHTML = '<div class="notif-p-title">' + Polling.esc(n.titulo) + ' <span style="color:var(--blue-btn,#3498DB);font-size:11px;">● nueva</span></div>'
          + '<div class="notif-p-body">' + Polling.esc(n.contenido) + '</div>'
          + '<div class="notif-p-time">' + Polling.esc(n.fecha) + '</div>';
        if (cont) cont.insertBefore(item, cont.firstChild);
      });
      if (nuevas.length) showToast(nuevas.length === 1 ? 'Nueva notificación: ' + nuevas[0].titulo : nuevas.length + ' notificaciones nuevas.', 'info');
      ultimaNotifIdPT = Math.max(ultimaNotifIdPT, ultimoId || 0);
      actualizarBadgeNotifPT(noLeidas);
    }
  }
});


// ═══════════════════════════════════════
//  NUEVO MENSAJE AL PRECEPTOR (el tutor inicia la conversación)
// ═══════════════════════════════════════
const CONTACTOS_PT = SD.contactosPreceptores || [];

function abrirModalNuevoMensajePT() {
  const selHijo = document.getElementById('nuevo-msg-pt-hijo');
  selHijo.innerHTML = CONTACTOS_PT.map(c => '<option value="' + c.alumnoId + '">' + Polling.esc(c.alumno) + '</option>').join('');
  // Con un solo hijo vinculado no hace falta elegir.
  document.getElementById('nuevo-msg-pt-hijo-wrap').style.display = CONTACTOS_PT.length > 1 ? '' : 'none';
  document.getElementById('nuevo-msg-pt-texto').value = '';
  cargarPreceptoresPT();
  document.getElementById('modal-nuevo-msg-pt').style.display = 'flex';
}

function cargarPreceptoresPT() {
  const alumnoId = parseInt(document.getElementById('nuevo-msg-pt-hijo').value, 10);
  const contacto = CONTACTOS_PT.find(c => c.alumnoId === alumnoId);
  const sel = document.getElementById('nuevo-msg-pt-preceptor');
  const lista = contacto ? contacto.preceptores : [];
  sel.innerHTML = lista.length
    ? lista.map(p => '<option value="' + p.id + '">' + Polling.esc(p.nombre) + '</option>').join('')
    : '<option value="">El curso no tiene preceptor asignado</option>';
}

function cerrarModalNuevoMensajePT() {
  document.getElementById('modal-nuevo-msg-pt').style.display = 'none';
}

function enviarNuevoMensajePT() {
  const alumnoId = document.getElementById('nuevo-msg-pt-hijo').value;
  const preceptorId = document.getElementById('nuevo-msg-pt-preceptor').value;
  const texto = document.getElementById('nuevo-msg-pt-texto').value.trim();
  if (!preceptorId || !texto) { showToast('Elegí un preceptor y escribí el mensaje.', 'warning'); return; }
  const btn = document.getElementById('btn-nuevo-msg-pt');
  btn.disabled = true;
  fetch('index.php?page=padre_tutor/nuevo_mensaje_ajax', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: new URLSearchParams({ alumno_id: alumnoId, preceptor_id: preceptorId, contenido: texto, csrf_token: SD.csrfToken })
  })
    .then(r => r.json())
    .then(data => {
      btn.disabled = false;
      if (!data.ok) { showToast(data.error || 'No se pudo enviar el mensaje.', 'error'); return; }
      let conv = msgsData.find(m => m.id === data.conversacionId);
      if (!conv) {
        conv = { id: data.conversacionId, from: data.from, role: data.role, time: data.hora, unread: false, preview: texto, preview2: '', conversation: [] };
        msgsData.unshift(conv);
        filteredMsgs = [...msgsData];
      }
      conv.conversation.push({ id: data.mensajeId, dir: 'out', text: texto, time: data.hora, hasFile: false });
      conv.preview = texto; conv.time = data.hora;
      cerrarModalNuevoMensajePT();
      showView('mensajes');
      renderMsgList();
      openConv(conv.id);
      showToast('Mensaje enviado.', 'success');
    })
    .catch(() => { btn.disabled = false; showToast('No se pudo enviar el mensaje. Verificá tu conexión.', 'error'); });
}
