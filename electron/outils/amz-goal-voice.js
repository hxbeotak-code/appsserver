/**
 * AMZ GAME MANAGER — annonce vocale "GOAL" pour crazyshoot
 * ------------------------------------------------------------------
 * À placer dans  crazyshootUI/renderer/js/  (le script de correctif le fait).
 * Chargé par index.html AVANT renderer.js.
 *
 * Utilise la synthèse vocale de Windows via Chromium (Web Speech API) :
 * aucune dépendance, aucun fichier audio, aucune connexion Internet.
 *
 * Appel :  amzSayGoal();          -> prononce "GOAL"
 *          amzSayGoal("PANIER");  -> autre mot si besoin
 *
 * Réglages sans toucher au code (console du jeu, puis redémarrer) :
 *   localStorage.setItem('amzGoalGapMs', '500');   // anti-répétition (ms)
 *   localStorage.setItem('amzGoalText', 'GOAL');   // mot prononcé
 *   localStorage.setItem('amzGoalRate', '1.05');   // vitesse
 *   localStorage.setItem('amzGoalPitch', '1.15');  // hauteur
 *   localStorage.removeItem('amzGoalText');        // revenir au défaut
 *   amzGoalInfo();                                 // diagnostic (voix retenue)
 */
(function () {
  'use strict';

  var synth = window.speechSynthesis || null;

  /* --- Réglages (valeurs par défaut sûres) ---------------------------- */
  function num(key, def, min, max) {
    var v = parseFloat(window.localStorage.getItem(key));
    if (!isFinite(v)) { return def; }
    if (typeof min === 'number' && v < min) { return min; }
    if (typeof max === 'number' && v > max) { return max; }
    return v;
  }

  var CFG = {
    text:  window.localStorage.getItem('amzGoalText') || 'GOAL',
    gapMs: num('amzGoalGapMs', 500, 0, 5000),   /* deux GOAL à moins de 500 ms = un seul */
    rate:  num('amzGoalRate', 1.05, 0.5, 2),
    pitch: num('amzGoalPitch', 1.15, 0, 2),
    volume: num('amzGoalVolume', 1, 0, 1)
  };

  var state = {
    voice: null,
    voicesTried: 0,
    lastAt: 0,
    spoken: 0,
    skipped: 0,
    lastError: null,
    keepUtterance: null    /* évite le ramasse-miettes de Chromium pendant la lecture */
  };

  /* Voix anglaises préférées : "goal" y sonne juste.
     À défaut, la voix française prononce « goal » correctement. */
  var PREFERRED = [
    'Microsoft Zira', 'Microsoft Aria', 'Microsoft Jenny', 'Microsoft David',
    'Microsoft Mark', 'Microsoft Guy', 'Google US English', 'Samantha', 'Alex'
  ];

  function pickVoice() {
    if (!synth || typeof synth.getVoices !== 'function') { return null; }
    var voices = synth.getVoices() || [];
    if (!voices.length) { return null; }

    var i, p, v;
    for (p = 0; p < PREFERRED.length; p++) {
      for (i = 0; i < voices.length; i++) {
        v = voices[i];
        if (v && v.name && v.name.indexOf(PREFERRED[p]) === 0 && (!v.lang || v.lang.indexOf('en') === 0)) {
          return v;
        }
      }
    }
    for (i = 0; i < voices.length; i++) {
      v = voices[i];
      if (v && v.lang && v.lang.indexOf('en') === 0) { return v; }
    }
    return voices[0];
  }

  function refreshVoice() {
    var found = pickVoice();
    if (found) { state.voice = found; }
    state.voicesTried++;
    return state.voice;
  }

  /* Les voix arrivent de façon asynchrone au premier lancement. */
  if (synth) {
    refreshVoice();
    if (typeof synth.addEventListener === 'function' && !state.voice) {
      synth.addEventListener('voiceschanged', refreshVoice);
    } else {
      synth.onvoiceschanged = refreshVoice;
    }
  }

  /**
   * Prononce le mot (par défaut « GOAL »).
   * @param {string} [word]  mot à prononcer
   * @param {object} [opts]  { force: true } ignore l'anti-répétition
   * @returns {boolean}      true si une annonce a été lancée
   */
  window.amzSayGoal = function (word, opts) {
    if (!synth || typeof synth.speak !== 'function') { return false; }

    var now = Date.now();
    var force = !!(opts && opts.force);
    if (!force && now - state.lastAt < CFG.gapMs) {
      state.skipped++;
      return false;
    }

    /* Chromium : une synthèse restée en pause (fenêtre en arrière-plan)
       peut bloquer les annonces suivantes. */
    if (synth.paused && typeof synth.resume === 'function') { synth.resume(); }

    var voice = state.voice || refreshVoice();
    var utter = new SpeechSynthesisUtterance(String(word || CFG.text));
    if (voice) { utter.voice = voice; utter.lang = voice.lang || 'en-US'; }
    else { utter.lang = 'en-US'; }
    utter.rate = CFG.rate;
    utter.pitch = CFG.pitch;
    utter.volume = CFG.volume;

    utter.onerror = function (e) { state.lastError = (e && e.error) || 'erreur inconnue'; };
    utter.onend = function () { state.keepUtterance = null; };

    state.lastAt = now;
    state.keepUtterance = utter;
    state.spoken++;
    try {
      synth.speak(utter);
    } catch (err) {
      state.lastError = (err && err.message) || String(err);
      return false;
    }
    return true;
  };

  /** Diagnostic : amzGoalInfo() dans la console du jeu. */
  window.amzGoalInfo = function () {
    var voices = [];
    try { voices = (synth && synth.getVoices()) || []; } catch (e) { voices = []; }
    return {
      voixUtilisee: state.voice ? state.voice.name + ' (' + state.voice.lang + ')' : 'voix par défaut',
      voixDisponibles: voices.length,
      annonces: state.spoken,
      ignorees: state.skipped,
      derniereErreur: state.lastError,
      mot: CFG.text,
      antiRepetitionMs: CFG.gapMs
    };
  };
})();
