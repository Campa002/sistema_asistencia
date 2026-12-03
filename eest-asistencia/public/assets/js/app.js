/*
 * app.js — Utilidades comunes a todos los paneles. Se incluye antes del JS
 * de cada panel (y de polling.js).
 *
 *   esc(valor)              Escapa texto para insertarlo en innerHTML. Todo
 *                           dato que venga del servidor (nombres, mensajes,
 *                           motivos, títulos...) pasa por acá antes de
 *                           armar HTML con él.
 *   csrfToken()             Token CSRF de la sesión: SERVER_DATA.csrfToken o,
 *                           si la página no lo tiene, el primer
 *                           input[name=csrf_token] del documento.
 *   postJSON(url, datos)    POST application/x-www-form-urlencoded con el
 *                           token CSRF agregado; devuelve una promesa con el
 *                           JSON de la respuesta ({ok:false, error} si el
 *                           servidor no respondió JSON) y su código HTTP en
 *                           la propiedad _status.
 */
(function (global) {
  'use strict';

  var REEMPLAZOS = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' };

  function esc(valor) {
    return String(valor == null ? '' : valor).replace(/[&<>"']/g, function (c) { return REEMPLAZOS[c]; });
  }

  function csrfToken() {
    if (global.SERVER_DATA && global.SERVER_DATA.csrfToken) return global.SERVER_DATA.csrfToken;
    var input = global.document && global.document.querySelector('input[name="csrf_token"]');
    return input ? input.value : '';
  }

  function postJSON(url, datos) {
    var body = datos instanceof URLSearchParams ? datos : new URLSearchParams(datos || {});
    if (!body.has('csrf_token')) body.append('csrf_token', csrfToken());
    return fetch(url, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/x-www-form-urlencoded', 'X-Requested-With': 'XMLHttpRequest' },
      body: body
    }).then(function (res) {
      return res.json()
        .catch(function () { return { ok: false, error: 'Respuesta inválida del servidor.' }; })
        .then(function (json) {
          if (json && typeof json === 'object') json._status = res.status;
          return json;
        });
    });
  }

  global.esc = esc;
  global.csrfToken = csrfToken;
  global.postJSON = postJSON;
})(window);

// Modales del Admin (.modal, ver styles.css): se cierran con Esc y con clic
// en el fondo, en todas las páginas, además de la X y "Cancelar".
(function () {
  function abiertos() {
    return Array.prototype.filter.call(document.querySelectorAll('.modal'), function (m) {
      return window.getComputedStyle(m).display !== 'none';
    });
  }
  document.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Escape') return;
    abiertos().forEach(function (m) { m.style.display = 'none'; });
  });
  document.addEventListener('click', function (ev) {
    if (ev.target && ev.target.classList && ev.target.classList.contains('modal')) ev.target.style.display = 'none';
  });
})();
