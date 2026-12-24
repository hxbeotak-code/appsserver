#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
patch-crazyshoot-goal.py — AMZ GAME MANAGER (Linux / macOS / Windows avec « py »)

Même travail que patch-crazyshoot-goal.js : prononcer « GOAL » quand le ballon
est détecté par le capteur du panier (événement "pt1") et sur le bonus des
3 paniers en 5 secondes ("bns").

UTILISATION :
    1. copier ce fichier dans  crazyshootUI/renderer/js/
    2. cd crazyshootUI/renderer/js
    3. py patch-crazyshoot-goal.py        (Windows : le lanceur s'appelle « py »)
       python3 patch-crazyshoot-goal.py   (Linux / macOS)

Options : --dry-run · --copy · --force
Codes de sortie : 0 ok (ou déjà patché) · 2 fichier introuvable
                  3 point d'insertion introuvable · 4 écriture impossible
"""
import io
import os
import re
import sys
import shutil

MODULE_SOURCE = r'''/**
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
'''

DRY = '--dry-run' in sys.argv
FORCE = '--force' in sys.argv
COPY = '--copy' in sys.argv or FORCE

TAG = '<script type="text/javascript" src="js/amz-goal-voice.js"></script>'

cwd = os.getcwd()
if os.path.exists(os.path.join(cwd, 'renderer.js')):
    RENDERER = os.path.join(cwd, 'renderer.js')
elif os.path.exists(os.path.join(cwd, 'renderer', 'js', 'renderer.js')):
    RENDERER = os.path.join(cwd, 'renderer', 'js', 'renderer.js')
else:
    sys.stderr.write('ERREUR : renderer.js introuvable.\n')
    sys.stderr.write('Placez-vous dans crazyshootUI/renderer/js (ou crazyshootUI) et relancez.\n')
    sys.exit(2)

BASE = os.path.dirname(RENDERER)
INDEX = os.path.join(BASE, '..', 'index.html')
MODULE = os.path.join(BASE, 'amz-goal-voice.js')

if not os.path.exists(INDEX):
    sys.stderr.write('ERREUR : index.html introuvable a cote de renderer.js.\n')
    sys.exit(2)


def rel(p):
    return os.path.relpath(p, cwd)


def say(msg):
    print(msg)


def read(path):
    with io.open(path, 'r', encoding='utf-8', newline='') as f:
        return f.read()


def write(path, text):
    with io.open(path, 'w', encoding='utf-8', newline='') as f:
        f.write(text)


problems = 0
changes = 0
module_ok = False

say('AMZ - annonce vocale "GOAL" pour crazyshoot')
say('  renderer.js : ' + rel(RENDERER))
say('  index.html  : ' + rel(INDEX))
say('  module      : ' + rel(MODULE))
say('')

# ------------------------------------------------------------------ 1. module
if DRY:
    say('[dry-run] ' + ('remplacerait ' if os.path.exists(MODULE) else 'creerait ') + rel(MODULE))
else:
    try:
        write(MODULE, MODULE_SOURCE)
        say('1/3  module ecrit : ' + rel(MODULE))
        module_ok = True
    except OSError as e:
        sys.stderr.write('1/3  ecriture impossible : %s\n' % e)
        sys.exit(4)

# -------------------------------------------------------------- 2. index.html
html = read(INDEX)
eol_html = '\r\n' if '\r\n' in html else '\n'

if 'amz-goal-voice.js' in html:
    say('2/3  index.html : balise deja presente')
else:
    anchor = re.compile(r'([ \t]*)<script[^>]*src="js/text-to-speech\.js"[^>]*></script>', re.I)
    m = anchor.search(html)
    if not m:
        sys.stderr.write('2/3  index.html : ligne <script src="js/text-to-speech.js"> introuvable.\n')
        problems += 1
    elif DRY:
        say('[dry-run] insererait dans index.html : ' + TAG)
    else:
        html = html[:m.start()] + m.group(1) + TAG + eol_html + m.group(0) + html[m.end():]
        write(INDEX, html)
        say('2/3  index.html : balise ajoutee avant text-to-speech.js')
        changes += 1

# -------------------------------------------------------------- 3. renderer.js
js = read(RENDERER)
original = js
eol_js = '\r\n' if '\r\n' in js else '\n'

if not DRY and (COPY or not os.path.exists(RENDERER + '.avant-tts')):
    shutil.copyfile(RENDERER, RENDERER + '.avant-tts')


def insert_in_block(source, marker, code, label, affichage):
    m = re.search(r'(^|\n)([ \t]*)' + marker + r'[^\n]*\{', source, re.M)
    if not m:
        sys.stderr.write('3/3  ' + label + ' : ligne << ' + affichage + ' { >> introuvable.\n')
        return source, 1
    if 'amzSayGoal' in source[m.end():m.end() + 400]:
        say('3/3  ' + label + ' : deja patche')
        return source, 0
    if DRY:
        say('[dry-run] ' + label + ' : insererait  amzSayGoal();')
        return source, 0
    eol = source.find('\n', m.end())
    cut = len(source) if eol == -1 else eol
    out = source[:cut] + eol_js + m.group(2) + '    ' + code + source[cut:]
    say('3/3  ' + label + ' : appel ajoute')
    return out, 2


js, st = insert_in_block(
    js,
    r'if\s*\(\s*data\s*==\s*["\']pt1["\']\s*&&\s*shootStart\s*\)',
    'if (typeof amzSayGoal === \'function\') { amzSayGoal(); }   /* AMZ - ballon detecte / panier : "GOAL" */',
    'panier (pt1)',
    'if (data == "pt1" && shootStart)')
if st == 1:
    problems += 1
if st == 2:
    changes += 1

js, st = insert_in_block(
    js,
    r'if\s*\(\s*data\s*==\s*["\']bns["\']\s*&&\s*shootStart\s*\)',
    'if (typeof amzSayGoal === \'function\') { amzSayGoal(); }   /* AMZ - bonus (3 paniers en 5 s) : "GOAL" */',
    'bonus (bns)',
    'if (data == "bns" && shootStart)')
if st == 1:
    problems += 1
if st == 2:
    changes += 1

if not DRY and js != original:
    try:
        write(RENDERER, js)
    except OSError as e:
        sys.stderr.write('3/3  ecriture impossible : %s\n' % e)
        sys.exit(4)

say('')
if DRY:
    say('Simulation terminee - aucun fichier modifie.')
    sys.exit(3 if problems else 0)

if problems:
    sys.stderr.write("Termine avec %d probleme(s) : le jeu n'est pas entierement patche.\n" % problems)
    sys.exit(3)

if changes == 0:
    say('Rien a ajouter : le patch semble deja applique.')
else:
    say('Termine. Verifiez la syntaxe avec :  node --check renderer.js')
    say('Puis lancez une partie : le mot "GOAL" est prononce a chaque panier.')
say('Diagnostic en jeu (console) : amzGoalInfo()')
sys.exit(0)
