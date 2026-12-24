/* ==========================================================================
   views/config.php — amélioration progressive (étape 10)
   --------------------------------------------------------------------------
   Le formulaire fonctionne SANS ce fichier : il poste vers ../launch.php, qui
   transmet au jeu et compte la partie. Ce script ne fait qu'ajouter du confort :

     - mémorise les pseudos du dernier match (localStorage) ;
     - envoie la configuration sans quitter la page (via js/apiService.js, donc
       /api/launch.php — jamais directement au jeu) et affiche le résultat ;
     - empêche le double lancement (deux clics = deux parties facturées).

   Aucune décision de comptage n'est prise ici : le serveur seul décide.
   ========================================================================== */
(function () {
  'use strict';

  const form = document.getElementById('formpseudo');
  if (!form) return;

  const STORAGE_KEY = 'amz.lastPlayers';

  /* ---------- 1. Mémoire des pseudos ---------- */
  try {
    const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) || '[]');
    if (Array.isArray(saved)) {
      saved.forEach(function (value, index) {
        const input = document.getElementById('pseudo' + (index + 1));
        if (input && !input.value) input.value = value;
      });
    }
  } catch (e) { /* stockage indisponible : sans importance */ }

  function rememberPlayers() {
    try {
      const values = [];
      form.querySelectorAll('input.pseudo, input[name^="pseudo"]').forEach(function (input) {
        values.push(input.value.trim());
      });
      localStorage.setItem(STORAGE_KEY, JSON.stringify(values));
    } catch (e) { /* idem */ }
  }

  /* ---------- 2. Envoi sans rechargement ---------- */
  form.addEventListener('submit', async function (event) {
    // API absente (fichier non chargé) : on laisse le navigateur poster vers launch.php
    if (typeof window.sendData !== 'function') return;

    event.preventDefault();

    const button = document.getElementById('sendBtn');
    if (button && button.disabled) return;           // double clic bloqué

    const duration = form.querySelector('input[name="duration"]:checked');
    const payload = {
      pseudo1: (document.getElementById('pseudo1') || {}).value || '',
      pseudo2: (document.getElementById('pseudo2') || {}).value || '',
      pseudo3: (document.getElementById('pseudo3') || {}).value || '',
      pseudo4: (document.getElementById('pseudo4') || {}).value || '',
      duration: duration ? parseInt(duration.value, 10) || 0 : 0,
      durationUnit: window.AMZ_CURRENT_UNIT || '',
      nbPlayers: window.AMZ_NB_PLAYERS || 1,
      gameId: window.AMZ_CURRENT_GAME || ''
    };

    rememberPlayers();
    if (button) button.disabled = true;

    try {
      await window.sendData(payload, form.querySelector('input[name="machineId"]').value);
    } finally {
      if (button) button.disabled = false;
    }
  });
})();
