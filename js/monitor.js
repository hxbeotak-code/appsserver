/* ==========================================================================
   AMZ GAME MANAGER — supervision automatique du parc (étape 4)
   --------------------------------------------------------------------------
   Le portail est déjà rendu avec un état par PHP. Ce script ne fait que le
   rafraîchir toutes les N secondes, sans recharger la page.
   Si JavaScript est bloqué ou le réseau filtré, l'état rendu par PHP reste
   affiché : rien ne casse.
   ========================================================================== */
(function () {
  'use strict';

  const INTERVAL = (function () {
    const el = document.querySelector('[data-health-interval]');
    const value = el ? parseInt(el.getAttribute('data-health-interval'), 10) : NaN;
    return Number.isFinite(value) && value >= 3000 ? value : 10000;
  })();

  const BASE = (function () {
    const path = window.location.pathname;
    return path.slice(0, path.lastIndexOf('/') + 1);
  })();

  const STATE_COLOR = {
    'operational': 'ok',
    'game-only': 'ok',
    'portal-only': 'warn',
    'down': 'err',
    'disabled': 'idle',
    'unknown': ''
  };
  const STATE_TEXT = {
    'operational': 'en ligne',
    'game-only': 'jeu actif',
    'portal-only': 'portail seul',
    'down': 'hors service',
    'disabled': 'désactivée',
    'unknown': 'non vérifiée'
  };

  let timer = null;
  let countdown = INTERVAL / 1000;
  let lastPayload = null;
  let failures = 0;

  function pad(n) { return String(n).padStart(2, '0'); }
  function clock(iso) {
    const d = iso ? new Date(iso) : new Date();
    return Number.isNaN(d.getTime()) ? '--:--:--' : pad(d.getHours()) + ':' + pad(d.getMinutes()) + ':' + pad(d.getSeconds());
  }
  function setText(selector, value) {
    document.querySelectorAll(selector).forEach(function (el) { el.textContent = value; });
  }
  function setHTML(selector, value) {
    document.querySelectorAll(selector).forEach(function (el) { el.innerHTML = value; });
  }

  function paintCounters(summary) {
    ['operational', 'game-only', 'portal-only', 'down'].forEach(function (key) {
      setText('[data-health-count="' + key + '"]', String(summary[key] || 0));
    });
    const online = (summary.operational || 0) + (summary['game-only'] || 0);
    const total = summary.total || 0;
    setHTML('[data-health-online]', '<strong>' + online + '/' + total + '</strong> en ligne');
  }

  function paintCard(machine) {
    const card = document.querySelector('[data-machine="' + machine.id + '"]');
    if (!card) return;

    card.setAttribute('data-state', machine.state);
    card.classList.toggle('is-alert', !!machine.alert);

    const dot = card.querySelector('[data-state-label] .dot');
    if (dot) {
      dot.className = 'dot ' + (STATE_COLOR[machine.state] || '') + (machine.state === 'disabled' ? '' : ' live');
    }
    const text = card.querySelector('[data-state-text]');
    if (text) text.textContent = machine.label ? machine.label.toLowerCase() : STATE_TEXT[machine.state];

    const latency = card.querySelector('[data-state-latency]');
    const ms = Math.max(machine.portal ? machine.portal.latencyMs || 0 : 0,
                        machine.electron ? machine.electron.latencyMs || 0 : 0);
    if (latency) {
      latency.textContent = ms > 0 ? ms + ' ms' : '';
    } else if (ms > 0) {
      const host = card.querySelector('[data-state-label]');
      if (host) {
        const span = document.createElement('span');
        span.className = 'latency';
        span.setAttribute('data-state-latency', '');
        span.textContent = ms + ' ms';
        host.appendChild(span);
      }
    }

    const portal = card.querySelector('[data-state-portal]');
    if (portal) portal.textContent = machine.portal && machine.portal.reachable ? 'portail ✓' : 'portail ✕';
    const electron = card.querySelector('[data-state-electron]');
    if (electron) electron.textContent = machine.electron && machine.electron.reachable ? 'jeu ✓' : 'jeu ✕';
  }

  function paintAlerts(ids, names) {
    let banner = document.querySelector('[data-health-alerts]');
    if (!ids || ids.length === 0) {
      if (banner) banner.remove();
      return;
    }
    if (!banner) {
      banner = document.createElement('div');
      banner.className = 'banner err';
      banner.setAttribute('data-health-alerts', '');
      banner.style.marginBottom = '18px';
      banner.innerHTML = '<span class="dot err"></span><span></span>';
      const anchor = document.querySelector('[data-health-panel]');
      const target = document.querySelector('.banner.ok') || document.querySelector('section[aria-labelledby="machines-title"]');
      if (target && target.parentNode) {
        target.parentNode.insertBefore(banner, target);
      } else if (anchor) {
        anchor.parentNode.insertBefore(banner, anchor);
      }
    }
    const span = banner.querySelector('span:last-child');
    if (span) {
      span.innerHTML = '<strong>Alerte :</strong> ' + (names || ids).join(', ') +
        ' — hors service depuis plusieurs vérifications consécutives.';
    }
  }

  function paintStatus(text, color) {
    const host = document.querySelector('[data-health-status]');
    if (!host) return;
    const dot = host.parentNode ? host.parentNode.querySelector('.dot') : null;
    if (dot) dot.className = 'dot ' + (color || 'ok') + ' live';
    host.textContent = text;
  }

  async function refresh(force) {
    try {
      const response = await fetch(BASE + 'api/health.php?light=1' + (force ? '&force=1' : ''), {
        credentials: 'same-origin',
        cache: 'no-store'
      });
      if (!response.ok) throw new Error('HTTP ' + response.status);
      const data = await response.json();
      if (!data || data.ok !== true) throw new Error('réponse invalide');

      lastPayload = data;
      failures = 0;

      paintCounters(data.summary);
      (data.machines || []).forEach(paintCard);
      paintAlerts(data.alerts || []);
      setText('[data-health-checked]', 'vérifié ' + clock(data.checkedAt));
      setText('[data-health-checked-inline]', clock(data.checkedAt));
      paintStatus('vérification automatique toutes les ' + Math.round(INTERVAL / 1000) + ' s', 'ok');

      const panel = document.querySelector('[data-health-panel]');
      if (panel && !panel.classList.contains('health-flash')) {
        panel.classList.remove('health-flash');
        void panel.offsetWidth;
        panel.classList.add('health-flash');
      }
    } catch (error) {
      failures++;
      paintStatus('supervision indisponible (' + error.message + ') — dernier état connu affiché', 'warn');
    }
    countdown = INTERVAL / 1000;
  }

  function tick() {
    if (document.hidden) return;          // on ne sonde pas un onglet invisible
    countdown -= 1;
    if (countdown <= 0) {
      refresh(false);
    }
  }

  function start() {
    if (timer) clearInterval(timer);
    timer = setInterval(tick, 1000);
    // premier rafraîchissement différé : l'état rendu par PHP est déjà bon
    setTimeout(function () { refresh(false); }, Math.min(4000, INTERVAL));
  }

  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) refresh(false);
  });

  // Rafraîchissement immédiat si demandé par l'URL (?force=1)
  if (location.search.indexOf('force=1') !== -1) {
    refresh(true);
  }

  window.AMZ_MONITOR = { refresh: refresh, last: function () { return lastPayload; } };
  start();
})();
