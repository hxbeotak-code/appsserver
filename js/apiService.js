/* ==========================================================================
   AMZ GAME MANAGER — envoi de la configuration au jeu (v3)
   --------------------------------------------------------------------------
   Remplace l'ancien sendData() qui appelait directement http://<ip>:3000/api/data.

   Désormais :  navigateur → /api/launch.php → application de jeu (Electron)
   Le serveur lit le code HTTP réel et ne compte la partie que si le jeu
   répond 200 ou 202. Le navigateur ne décide donc plus de rien.
   ========================================================================== */
(function (global) {
  'use strict';

  // /appsserver/js/apiService.js  →  /appsserver/api/
  const API_BASE = (function () {
    try {
      return new URL('../api/', document.currentScript.src).href;
    } catch (e) {
      return '../api/';
    }
  })();

  const registry = global.AMZ_GAME_REGISTRY || [];

  function findMachine(ipOrMachine) {
    if (ipOrMachine && typeof ipOrMachine === 'object') {
      return ipOrMachine;
    }
    return registry.filter(function (m) { return m.ip === ipOrMachine; })[0] || null;
  }

  function machineForCurrentGame() {
    const title = (function () {
      try { return sessionStorage.getItem('gametype'); } catch (e) { return null; }
    })() || global.AMZ_CURRENT_GAME || '';
    if (!title) return null;
    if (typeof registry.findByTitle === 'function') {
      return registry.findByTitle(title);
    }
    return registry.filter(function (m) { return m.title === title; })[0] || null;
  }

  /* ------------------------------------------------------------------ */
  /* Habillage de l'écran de lancement (aucune dépendance CSS externe)   */
  /* ------------------------------------------------------------------ */
  let overlay = null;

  function ensureStyles() {
    if (document.getElementById('amz-launch-style')) return;
    const style = document.createElement('style');
    style.id = 'amz-launch-style';
    style.textContent = `
      #amz-launch-overlay{position:fixed;inset:0;z-index:9999;display:grid;place-items:center;
        background:rgba(3,7,12,.86);backdrop-filter:blur(6px);padding:24px}
      #amz-launch-overlay .box{width:min(560px,100%);background:linear-gradient(180deg,#121b27,#0a1018);
        border:1px solid #23304a;border-radius:18px;padding:30px;text-align:center;
        box-shadow:0 40px 80px -40px #000;color:#e8eef8;font-family:"Segoe UI",Roboto,Arial,sans-serif}
      #amz-launch-overlay h3{margin:12px 0 6px;font-size:13px;letter-spacing:.2em;text-transform:uppercase}
      #amz-launch-overlay p{margin:6px 0;font-size:14px;color:#9fb0c8}
      #amz-launch-overlay .code{font-family:ui-monospace,Consolas,monospace;font-size:12.5px;color:#6b7d96;
        word-break:break-word;margin-top:10px}
      #amz-launch-overlay .spinner{width:46px;height:46px;margin:0 auto;border-radius:50%;
        border:3px solid rgba(255,92,0,.22);border-top-color:#ff5c00;animation:amzspin .9s linear infinite}
      @keyframes amzspin{to{transform:rotate(360deg)}}
      #amz-launch-overlay .actions{display:flex;gap:10px;justify-content:center;margin-top:22px;flex-wrap:wrap}
      #amz-launch-overlay button,#amz-launch-overlay a.btn{font:inherit;font-size:13.5px;font-weight:600;
        padding:11px 18px;border-radius:9px;border:1px solid #23304a;background:#17202e;color:#e8eef8;
        cursor:pointer;text-decoration:none}
      #amz-launch-overlay a.btn.primary{background:linear-gradient(120deg,#ff5c00,#ff8a3d);
        border-color:#ff5c00;color:#12070a}
      #amz-launch-overlay button:hover,#amz-launch-overlay a.btn:hover{border-color:#ff5c00}
      #amz-launch-overlay .ok{color:#2ee6a8}#amz-launch-overlay .err{color:#ff4d5e}
      #amz-launch-overlay .warn{color:#ff5c00}
      #amz-launch-overlay .count{font-variant-numeric:tabular-nums;color:#ff5c00;font-weight:700}
      #amz-launch-overlay .big{font-size:44px;line-height:1}
    `;
    document.head.appendChild(style);
  }

  function openOverlay(html) {
    ensureStyles();
    if (!overlay) {
      overlay = document.createElement('div');
      overlay.id = 'amz-launch-overlay';
      document.body.appendChild(overlay);
    }
    overlay.innerHTML = '<div class="box">' + html + '</div>';
    overlay.style.display = 'grid';
  }

  function closeOverlay() {
    if (overlay) overlay.style.display = 'none';
  }

  function showPending(machine) {
    openOverlay(
      '<div class="spinner"></div>' +
      '<h3>Transmission au jeu…</h3>' +
      '<p><strong style="color:#e8eef8">' + escapeHtml(machine.name) + '</strong></p>' +
      '<div class="code">' + escapeHtml(machine.ip) + ' · port ' + (machine.port || 3000) + '</div>'
    );
  }

  function showResult(machine, data) {
    const counted = !!(data && data.counted);
    const code = data && data.electron ? data.electron.httpCode : 0;

    if (counted) {
      const c = data.counter || {};
      openOverlay(
        '<div class="big">🏁</div>' +
        '<h3 class="ok">Partie lancée</h3>' +
        '<p><strong style="color:#e8eef8">' + escapeHtml(machine.name) + '</strong></p>' +
        '<p>Réponse du jeu : HTTP ' + code + ' · ' + (data.electron.latencyMs || 0) + ' ms</p>' +
        '<p style="margin-top:14px">Parties aujourd\'hui : <strong style="color:#e8eef8">' + (c.today || 0) +
        '</strong> · cette machine : <strong style="color:#e8eef8">' + (c.machineTotal || 0) + '</strong></p>' +
        '<div class="actions"><a class="btn primary" href="../index.php?launched=' + encodeURIComponent(machine.id) + '">Retour au portail</a></div>' +
        '<div class="code">Retour au portail dans <span class="count" id="amz-countdown">8</span> s — cliquez pour rester.</div>'
      );
      /* Retour automatique après 8 secondes (comportement validé) */
      let remaining = 8;
      const counter = document.getElementById('amz-countdown');
      const timer = setInterval(function () {
        remaining -= 1;
        if (counter) counter.textContent = String(Math.max(0, remaining));
        if (remaining <= 0) {
          clearInterval(timer);
          global.location.href = '../index.php?launched=' + encodeURIComponent(machine.id);
        }
      }, 1000);
      /* Un clic sur un bouton annule le retour automatique */
      const actions = document.querySelector('#amz-launch-overlay .actions');
      if (actions) {
        actions.addEventListener('click', function () { clearInterval(timer); });
      }
      return;
    }

    const dupe = data && data.duplicate;
    const reason = (data && data.message) || 'Le jeu n\'a pas confirmé le lancement.';
    openOverlay(
      '<div class="big">' + (dupe ? '↻' : '⚠') + '</div>' +
      '<h3 class="' + (dupe ? 'warn' : 'err') + '">' + (dupe ? 'Partie déjà comptée' : 'Partie non lancée') + '</h3>' +
      '<p>' + escapeHtml(reason) + '</p>' +
      (data && data.hint ? '<p style="font-size:13px">' + escapeHtml(data.hint) + '</p>' : '') +
      '<div class="code">' + escapeHtml((data && data.electron && data.electron.url) || '') + ' → HTTP ' + code + '</div>' +
      '<div class="actions">' +
        '<button type="button" onclick="document.getElementById(\'amz-launch-overlay\').style.display=\'none\'">Réessayer</button>' +
        '<a class="btn" href="../index.php">Retour au portail</a>' +
      '</div>'
    );
  }

  function escapeHtml(value) {
    return String(value == null ? '' : value)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
  }

  /* ------------------------------------------------------------------ */
  /* Envoi                                                              */
  /* ------------------------------------------------------------------ */
  async function sendData(datas, ipOrMachine) {
    const machine = findMachine(ipOrMachine) || machineForCurrentGame();

    if (!machine) {
      openOverlay(
        '<div class="big">⚠</div><h3 class="err">Machine introuvable</h3>' +
        '<p>Aucune machine du registre ne correspond à ce jeu.</p>' +
        '<div class="actions"><a class="btn" href="../index.php">Retour au portail</a></div>'
      );
      return { ok: false, counted: false, error: 'machine_inconnue' };
    }

    machine.port = machine.port || 3000;
    showPending(machine);

    let data;
    try {
      const response = await fetch(API_BASE + 'launch.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ machineId: machine.id, payload: datas })
      });
      data = await response.json();
      if (!response.ok && !data.message) {
        throw new Error('HTTP ' + response.status);
      }
    } catch (error) {
      openOverlay(
        '<div class="big">⚠</div><h3 class="err">Serveur du portail injoignable</h3>' +
        '<p>' + escapeHtml(error.message) + '</p>' +
        '<div class="code">' + escapeHtml(API_BASE + 'launch.php') + '</div>' +
        '<div class="actions"><button type="button" onclick="document.getElementById(\'amz-launch-overlay\').style.display=\'none\'">Réessayer</button>' +
        '<a class="btn" href="../index.php">Retour au portail</a></div>'
      );
      return { ok: false, counted: false, error: 'portail_injoignable' };
    }

    showResult(machine, data);
    return data;
  }

  global.sendData = sendData;                 // compatibilité avec l'ancien code
  global.AMZ_LAUNCH = { sendData: sendData, close: closeOverlay, apiBase: API_BASE };
})(window);
