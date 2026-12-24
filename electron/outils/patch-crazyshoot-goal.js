#!/usr/bin/env node
/**
 * patch-crazyshoot-goal.js — AMZ GAME MANAGER
 * ------------------------------------------------------------------
 * Ajoute l'annonce vocale « GOAL » au jeu crazyshoot : elle est prononcée
 * quand le ballon est détecté par le capteur du panier (événement "pt1")
 * et sur le bonus des 3 paniers en 5 secondes ("bns").
 *
 * UTILISATION (Windows, sans Python) :
 *   1. Copier ce fichier dans   crazyshootUI\renderer\js\
 *   2. Ouvrir une invite de commandes dans ce dossier
 *   3. node patch-crazyshoot-goal.js
 *   4. node --check renderer.js            (vérifie la syntaxe)
 *
 * Le script est autonome : il écrit lui-même amz-goal-voice.js, ajoute le
 * <script> dans index.html et les deux appels dans renderer.js.
 * Les fins de ligne du fichier d'origine (LF ou CRLF) sont conservées.
 *
 * Options :
 *   --dry-run   montre ce qui serait fait, sans rien écrire
 *   --copy      force une nouvelle sauvegarde renderer.js.avant-tts
 *   --force     réapplique même si le patch semble déjà présent
 *
 * Codes de sortie : 0 ok (ou déjà patché) · 2 fichier introuvable
 *                   3 point d'insertion introuvable · 4 écriture impossible
 */

'use strict';

const fs = require('fs');
const path = require('path');

/* Contenu du module vocal, écrit tel quel dans renderer/js/amz-goal-voice.js */
const MODULE_SOURCE = "/**\n * AMZ GAME MANAGER — annonce vocale \"GOAL\" pour crazyshoot\n * ------------------------------------------------------------------\n * À placer dans  crazyshootUI/renderer/js/  (le script de correctif le fait).\n * Chargé par index.html AVANT renderer.js.\n *\n * Utilise la synthèse vocale de Windows via Chromium (Web Speech API) :\n * aucune dépendance, aucun fichier audio, aucune connexion Internet.\n *\n * Appel :  amzSayGoal();          -> prononce \"GOAL\"\n *          amzSayGoal(\"PANIER\");  -> autre mot si besoin\n *\n * Réglages sans toucher au code (console du jeu, puis redémarrer) :\n *   localStorage.setItem('amzGoalGapMs', '500');   // anti-répétition (ms)\n *   localStorage.setItem('amzGoalText', 'GOAL');   // mot prononcé\n *   localStorage.setItem('amzGoalRate', '1.05');   // vitesse\n *   localStorage.setItem('amzGoalPitch', '1.15');  // hauteur\n *   localStorage.removeItem('amzGoalText');        // revenir au défaut\n *   amzGoalInfo();                                 // diagnostic (voix retenue)\n */\n(function () {\n  'use strict';\n\n  var synth = window.speechSynthesis || null;\n\n  /* --- Réglages (valeurs par défaut sûres) ---------------------------- */\n  function num(key, def, min, max) {\n    var v = parseFloat(window.localStorage.getItem(key));\n    if (!isFinite(v)) { return def; }\n    if (typeof min === 'number' && v < min) { return min; }\n    if (typeof max === 'number' && v > max) { return max; }\n    return v;\n  }\n\n  var CFG = {\n    text:  window.localStorage.getItem('amzGoalText') || 'GOAL',\n    gapMs: num('amzGoalGapMs', 500, 0, 5000),   /* deux GOAL à moins de 500 ms = un seul */\n    rate:  num('amzGoalRate', 1.05, 0.5, 2),\n    pitch: num('amzGoalPitch', 1.15, 0, 2),\n    volume: num('amzGoalVolume', 1, 0, 1)\n  };\n\n  var state = {\n    voice: null,\n    voicesTried: 0,\n    lastAt: 0,\n    spoken: 0,\n    skipped: 0,\n    lastError: null,\n    keepUtterance: null    /* évite le ramasse-miettes de Chromium pendant la lecture */\n  };\n\n  /* Voix anglaises préférées : \"goal\" y sonne juste.\n     À défaut, la voix française prononce « goal » correctement. */\n  var PREFERRED = [\n    'Microsoft Zira', 'Microsoft Aria', 'Microsoft Jenny', 'Microsoft David',\n    'Microsoft Mark', 'Microsoft Guy', 'Google US English', 'Samantha', 'Alex'\n  ];\n\n  function pickVoice() {\n    if (!synth || typeof synth.getVoices !== 'function') { return null; }\n    var voices = synth.getVoices() || [];\n    if (!voices.length) { return null; }\n\n    var i, p, v;\n    for (p = 0; p < PREFERRED.length; p++) {\n      for (i = 0; i < voices.length; i++) {\n        v = voices[i];\n        if (v && v.name && v.name.indexOf(PREFERRED[p]) === 0 && (!v.lang || v.lang.indexOf('en') === 0)) {\n          return v;\n        }\n      }\n    }\n    for (i = 0; i < voices.length; i++) {\n      v = voices[i];\n      if (v && v.lang && v.lang.indexOf('en') === 0) { return v; }\n    }\n    return voices[0];\n  }\n\n  function refreshVoice() {\n    var found = pickVoice();\n    if (found) { state.voice = found; }\n    state.voicesTried++;\n    return state.voice;\n  }\n\n  /* Les voix arrivent de façon asynchrone au premier lancement. */\n  if (synth) {\n    refreshVoice();\n    if (typeof synth.addEventListener === 'function' && !state.voice) {\n      synth.addEventListener('voiceschanged', refreshVoice);\n    } else {\n      synth.onvoiceschanged = refreshVoice;\n    }\n  }\n\n  /**\n   * Prononce le mot (par défaut « GOAL »).\n   * @param {string} [word]  mot à prononcer\n   * @param {object} [opts]  { force: true } ignore l'anti-répétition\n   * @returns {boolean}      true si une annonce a été lancée\n   */\n  window.amzSayGoal = function (word, opts) {\n    if (!synth || typeof synth.speak !== 'function') { return false; }\n\n    var now = Date.now();\n    var force = !!(opts && opts.force);\n    if (!force && now - state.lastAt < CFG.gapMs) {\n      state.skipped++;\n      return false;\n    }\n\n    /* Chromium : une synthèse restée en pause (fenêtre en arrière-plan)\n       peut bloquer les annonces suivantes. */\n    if (synth.paused && typeof synth.resume === 'function') { synth.resume(); }\n\n    var voice = state.voice || refreshVoice();\n    var utter = new SpeechSynthesisUtterance(String(word || CFG.text));\n    if (voice) { utter.voice = voice; utter.lang = voice.lang || 'en-US'; }\n    else { utter.lang = 'en-US'; }\n    utter.rate = CFG.rate;\n    utter.pitch = CFG.pitch;\n    utter.volume = CFG.volume;\n\n    utter.onerror = function (e) { state.lastError = (e && e.error) || 'erreur inconnue'; };\n    utter.onend = function () { state.keepUtterance = null; };\n\n    state.lastAt = now;\n    state.keepUtterance = utter;\n    state.spoken++;\n    try {\n      synth.speak(utter);\n    } catch (err) {\n      state.lastError = (err && err.message) || String(err);\n      return false;\n    }\n    return true;\n  };\n\n  /** Diagnostic : amzGoalInfo() dans la console du jeu. */\n  window.amzGoalInfo = function () {\n    var voices = [];\n    try { voices = (synth && synth.getVoices()) || []; } catch (e) { voices = []; }\n    return {\n      voixUtilisee: state.voice ? state.voice.name + ' (' + state.voice.lang + ')' : 'voix par défaut',\n      voixDisponibles: voices.length,\n      annonces: state.spoken,\n      ignorees: state.skipped,\n      derniereErreur: state.lastError,\n      mot: CFG.text,\n      antiRepetitionMs: CFG.gapMs\n    };\n  };\n})();\n";

/* ------------------------------------------------------------------ */

const args  = process.argv.slice(2);
const DRY   = args.includes('--dry-run');
const FORCE = args.includes('--force');
const COPY  = args.includes('--copy') || FORCE;

const cwd = process.cwd();
const inRendererJs = fs.existsSync(path.join(cwd, 'renderer.js'));
const inUiRoot     = fs.existsSync(path.join(cwd, 'renderer', 'js', 'renderer.js'));

if (!inRendererJs && !inUiRoot) {
  console.error('ERREUR : renderer.js introuvable.');
  console.error('Placez-vous dans crazyshootUI\\renderer\\js (ou dans crazyshootUI) et relancez.');
  process.exit(2);
}

const RENDERER = inRendererJs ? path.join(cwd, 'renderer.js') : path.join(cwd, 'renderer', 'js', 'renderer.js');
const BASE     = path.dirname(RENDERER);
const INDEX    = path.join(BASE, '..', 'index.html');
const MODULE   = path.join(BASE, 'amz-goal-voice.js');

if (!fs.existsSync(INDEX)) {
  console.error('ERREUR : index.html introuvable à côté de renderer.js.');
  console.error('Chemin attendu : ' + path.resolve(INDEX));
  process.exit(2);
}

function rel(p) { return path.relative(cwd, p) || p; }
function say(msg) { console.log(msg); }

say('AMZ — annonce vocale "GOAL" pour crazyshoot');
say('  renderer.js : ' + rel(RENDERER));
say('  index.html  : ' + rel(INDEX));
say('  module      : ' + rel(MODULE));
say('');

let problems = 0;
let changes  = 0;
let moduleOk = false;

/* ------------------------------------------------------------------ */
/* 1. Le module vocal                                                  */
/* ------------------------------------------------------------------ */
if (DRY) {
  say('[dry-run] ' + (fs.existsSync(MODULE) ? 'remplacerait ' : 'créerait ') + rel(MODULE));
} else {
  try {
    fs.writeFileSync(MODULE, MODULE_SOURCE, 'utf8');
    say('1/3  module écrit : ' + rel(MODULE));
    moduleOk = true;
  } catch (e) {
    console.error('1/3  écriture impossible : ' + e.message);
    process.exit(4);
  }
}

/* ------------------------------------------------------------------ */
/* 2. index.html : charger le module avant renderer.js                 */
/* ------------------------------------------------------------------ */
let html = fs.readFileSync(INDEX, 'utf8');
const EOL_HTML = html.indexOf('\r\n') !== -1 ? '\r\n' : '\n';
const TAG = '<script type="text/javascript" src="js/amz-goal-voice.js"></script>';

if (html.indexOf('amz-goal-voice.js') !== -1) {
  say('2/3  index.html : balise déjà présente');
} else {
  const anchor = /([ \t]*)<script[^>]*src="js\/text-to-speech\.js"[^>]*><\/script>/i;
  const m = html.match(anchor);
  if (!m) {
    console.error('2/3  index.html : ligne <script src="js/text-to-speech.js"> introuvable.');
    problems++;
  } else if (DRY) {
    say('[dry-run] insérerait dans index.html : ' + TAG);
  } else {
    html = html.replace(anchor, m[1] + TAG + EOL_HTML + m[0]);
    fs.writeFileSync(INDEX, html, 'utf8');
    say('2/3  index.html : balise ajoutée avant text-to-speech.js');
    changes++;
  }
}

/* ------------------------------------------------------------------ */
/* 3. renderer.js : un appel à chaque panier / bonus                   */
/* ------------------------------------------------------------------ */
let js = fs.readFileSync(RENDERER, 'utf8');
const ORIGINAL = js;
const EOL_JS = js.indexOf('\r\n') !== -1 ? '\r\n' : '\n';

if (!DRY && (COPY || !fs.existsSync(RENDERER + '.avant-tts'))) {
  fs.copyFileSync(RENDERER, RENDERER + '.avant-tts');
}

/** Insère `code` juste après la ligne d'ouverture du bloc `marker`. */
function insertInBlock(source, marker, code, label, affichage) {
  const re = new RegExp('(^|\\n)([ \\t]*)' + marker + '[^\\n]*\\{', 'm');
  const m = source.match(re);
  if (!m) {
    console.error('3/3  ' + label + ' : ligne « ' + affichage + ' { » introuvable.');
    return { source: source, status: 1 };
  }
  const after = source.slice(m.index + m[0].length, m.index + m[0].length + 400);
  if (after.indexOf('amzSayGoal') !== -1) {
    say('3/3  ' + label + ' : déjà patché');
    return { source: source, status: 0 };
  }
  if (DRY) {
    say('[dry-run] ' + label + ' : insérerait  amzSayGoal();');
    return { source: source, status: 0 };
  }
  const lineStart = m.index + m[0].length;
  const eol   = source.indexOf('\n', lineStart);
  const cut   = eol === -1 ? source.length : eol;
  const out   = source.slice(0, cut) + EOL_JS + m[2] + '    ' + code + source.slice(cut);
  say('3/3  ' + label + ' : appel ajouté');
  return { source: out, status: 2 };
}

let r = insertInBlock(js,
  'if\\s*\\(\\s*data\\s*==\\s*["\']pt1["\']\\s*&&\\s*shootStart\\s*\\)',
  'if (typeof amzSayGoal === \'function\') { amzSayGoal(); }   /* AMZ — ballon détecté / panier : "GOAL" */',
  'panier (pt1)',
  'if (data == "pt1" && shootStart)');
js = r.source;
if (r.status === 1) { problems++; }
if (r.status === 2) { changes++; }

r = insertInBlock(js,
  'if\\s*\\(\\s*data\\s*==\\s*["\']bns["\']\\s*&&\\s*shootStart\\s*\\)',
  'if (typeof amzSayGoal === \'function\') { amzSayGoal(); }   /* AMZ — bonus (3 paniers en 5 s) : "GOAL" */',
  'bonus (bns)',
  'if (data == "bns" && shootStart)');
js = r.source;
if (r.status === 1) { problems++; }
if (r.status === 2) { changes++; }

if (!DRY && js !== ORIGINAL) {
  try {
    fs.writeFileSync(RENDERER, js, 'utf8');
  } catch (e) {
    console.error('3/3  écriture impossible : ' + e.message);
    process.exit(4);
  }
}

say('');
if (DRY) {
  say('Simulation terminée — aucun fichier modifié.');
  process.exit(problems ? 3 : 0);
}

if (problems) {
  console.error('Terminé avec ' + problems + ' problème(s) : le jeu n\'est pas entièrement patché.');
  console.error('renderer.js.avant-tts permet de revenir en arrière.');
  process.exit(3);
}

if (changes === 0) {
  say(moduleOk
    ? 'Rien à ajouter : le module vocal est à jour, renderer.js et index.html sont déjà patchés.'
    : 'Rien à faire : le patch semble déjà appliqué.');
} else {
  say('Terminé. Vérifiez la syntaxe avec :  node --check renderer.js');
  say('Puis lancez une partie : le mot "GOAL" est prononcé à chaque panier.');
}
say('Diagnostic en jeu (Ctrl+Maj+I, console) : amzGoalInfo()');
process.exit(0);
