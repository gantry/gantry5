// Grav 2.2+ Admin2 Web Component page for Gantry 5.
// Authenticates via <api prefix>/gantry5/admin-boot and embeds Gantry 5's
// full admin UI in a same-origin responsive iframe.
(function () {
  var TAG = window.__GRAV_PAGE_TAG || 'grav-gantry5--page';
  if (customElements.get(TAG)) return;

  var apiBase = function () {
    return String(window.__GRAV_API_SERVER_URL || '') + String(window.__GRAV_API_PREFIX || '/api/v1');
  };
  var apiToken = function () {
    return String(window.__GRAV_API_TOKEN || '');
  };

  class Gantry5Page extends HTMLElement {
    connectedCallback() {
      if (this._root) return;
      this._root = this.attachShadow({ mode: 'open' });

      var style = document.createElement('style');
      style.textContent = [
        ':host { display: block; width: 100%; height: calc(100vh - 64px); min-height: 680px; }',
        '.g5-wrap { width: 100%; height: 100%; display: flex; flex-direction: column; }',
        '.g5-status { padding: 1rem 1.25rem; font-family: system-ui, -apple-system, sans-serif; font-size: 0.95rem; }',
        '.g5-status[role="alert"] { color: #b91c1c; }',
        'iframe { width: 100%; height: 100%; flex: 1 1 auto; border: 0; display: block; background: #fff; }'
      ].join('\n');

      var wrap = document.createElement('div');
      wrap.className = 'g5-wrap';

      var status = document.createElement('p');
      status.className = 'g5-status';
      status.textContent = 'Loading Gantry 5\u2026';

      wrap.appendChild(status);
      this._root.append(style, wrap);

      var subPath = '';
      if (window.location && window.location.hash) {
        subPath = window.location.hash.replace(/^#\/?/, '');
      }

      var bootUrl = apiBase() + '/gantry5/admin-boot' + (subPath ? ('?path=' + encodeURIComponent(subPath)) : '');

      fetch(bootUrl, {
        headers: {
          'Accept': 'application/json',
          'X-API-Token': apiToken()
        },
        credentials: 'same-origin'
      })
        .then(function (r) {
          return r.json().then(function (j) {
            if (!r.ok) {
              throw new Error((j && (j.detail || j.error || j.title || j.message)) || ('HTTP ' + r.status));
            }
            return j;
          });
        })
        .then(function (boot) {
          if (!boot || !boot.iframeUrl) {
            throw new Error('Gantry 5 admin boot returned no iframeUrl.');
          }
          var iframe = document.createElement('iframe');
          iframe.src = boot.iframeUrl;
          iframe.title = 'Gantry 5 Administration';
          iframe.setAttribute('data-gantry5-frame', '1');
          status.remove();
          wrap.appendChild(iframe);
        })
        .catch(function (e) {
          status.setAttribute('role', 'alert');
          status.textContent = 'Gantry 5: ' + (e && e.message ? e.message : String(e));
        });
    }
  }

  customElements.define(TAG, Gantry5Page);
})();
