/* ==========================================================================
   AMZ GAME MANAGER — client d'API partagé
   Utilisé par toutes les pages (portail, monitoring, admin, stats, dashboard).
   Aucune dépendance externe. Toutes les requêtes sont en same-origin.
   ========================================================================== */
(function (global) {
  'use strict';

  // Base de l'API calculée depuis l'URL courante → fonctionne aussi bien dans
  // /appsserver/ (XAMPP) qu'à la racine (serveur de prévisualisation).
  const BASE = (function () {
    const path = global.location.pathname;
    const idx = path.lastIndexOf('/');
    return path.slice(0, idx + 1) + 'api/';
  })();

  async function request(endpoint, options) {
    const opts = Object.assign({ credentials: 'same-origin', headers: {} }, options || {});
    if (opts.body !== undefined && typeof opts.body !== 'string') {
      opts.headers['Content-Type'] = 'application/json';
      opts.body = JSON.stringify(opts.body);
    }
    const url = /^https?:/i.test(endpoint) ? endpoint : BASE + endpoint;
    let res;
    try {
      res = await fetch(url, opts);
    } catch (err) {
      const e = new Error('Réseau injoignable — le serveur répond-il ?');
      e.network = true;
      e.cause = err;
      throw e;
    }
    const text = await res.text();
    let data = null;
    try { data = text ? JSON.parse(text) : {}; } catch (_) { data = { raw: text }; }
    if (!res.ok || (data && data.ok === false)) {
      const e = new Error((data && (data.error || data.message)) || ('HTTP ' + res.status));
      e.status = res.status;
      e.payload = data;
      throw e;
    }
    return data;
  }

  const api = {
    base: BASE,
    get: (path, params) => {
      const q = params ? '?' + new URLSearchParams(params).toString() : '';
      return request(path + q);
    },
    post: (path, body) => request(path, { method: 'POST', body: body || {} }),
    put: (path, body) => request(path, { method: 'PUT', body: body || {} }),
    del: (path) => request(path, { method: 'DELETE' }),

    /* --- raccourcis métier --- */
    version: () => api.get('version.php'),
    registry: () => api.get('registry.php'),
    health: (ids) => api.get('health.php', ids ? { ids: ids } : undefined),
    stats: (params) => api.get('stats.php', params),
    authStatus: () => api.get('auth.php'),
    login: (password) => api.post('auth.php', { password }),
    logout: () => api.post('auth.php?action=logout', {}),
    configCheck: () => api.get('config-check.php'),
  };

  /* ---------------------------------------------------------------- */
  /* Interface : notifications et utilitaires d'affichage             */
  /* ---------------------------------------------------------------- */
  const ui = {
    toast(message, kind) {
      let wrap = document.querySelector('.toast-wrap');
      if (!wrap) {
        wrap = document.createElement('div');
        wrap.className = 'toast-wrap';
        document.body.appendChild(wrap);
      }
      const el = document.createElement('div');
      el.className = 'toast ' + (kind || '');
      el.textContent = message;
      wrap.appendChild(el);
      setTimeout(() => el.remove(), 4200);
    },
    esc(value) {
      return String(value === null || value === undefined ? '' : value)
        .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    },
    ago(iso) {
      if (!iso) return '—';
      const t = new Date(iso).getTime();
      if (Number.isNaN(t)) return '—';
      const s = Math.max(0, Math.round((Date.now() - t) / 1000));
      if (s < 5) return "à l'instant";
      if (s < 60) return 'il y a ' + s + ' s';
      if (s < 3600) return 'il y a ' + Math.round(s / 60) + ' min';
      if (s < 86400) return 'il y a ' + Math.round(s / 3600) + ' h';
      return 'il y a ' + Math.round(s / 86400) + ' j';
    },
    time(iso) {
      if (!iso) return '—';
      const d = new Date(iso);
      return Number.isNaN(d.getTime()) ? '—' : d.toLocaleTimeString('fr-FR');
    },
    dateTime(iso) {
      if (!iso) return '—';
      const d = new Date(iso);
      return Number.isNaN(d.getTime()) ? '—' : d.toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
    },
  };

  /* Préférences locales (thème, filtres, dernier onglet) — non officielles */
  const prefs = {
    key: 'amz.prefs.v3',
    all() {
      try { return JSON.parse(global.localStorage.getItem(prefs.key) || '{}'); } catch (_) { return {}; }
    },
    get(name, fallback) {
      const all = prefs.all();
      return Object.prototype.hasOwnProperty.call(all, name) ? all[name] : fallback;
    },
    set(name, value) {
      const all = prefs.all();
      all[name] = value;
      try { global.localStorage.setItem(prefs.key, JSON.stringify(all)); } catch (_) { /* quota / mode privé */ }
      return value;
    },
    clear() {
      try { global.localStorage.removeItem(prefs.key); } catch (_) { /* ignore */ }
    },
  };

  global.AMZ = { api, ui, prefs };
})(window);
