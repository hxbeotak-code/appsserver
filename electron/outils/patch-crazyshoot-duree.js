#!/usr/bin/env node
/* ==========================================================================
   patch-crazyshoot-duree.js — correctif « durée du tour » du jeu ARCADE BASKET
   --------------------------------------------------------------------------
   Version Node.js (Windows / macOS / Linux) : aucun Python nécessaire.
   Fait exactement la même chose que patch-crazyshoot-duree.py.

   POURQUOI CE CORRECTIF
   ---------------------
   Le portail envoie bien la durée choisie (15 / 30 / 60 s) dans le POST
   /api/data, mais crazyshootUI/renderer/js/renderer.js ne lit QUE les pseudos
   (`gamedatas.pseudo1`…`pseudo4`) : `duration` n'est jamais utilisé.
   Et le chronomètre contient `let sec = 60;` : il repart toujours de 60 s.

   UTILISATION (dans le dossier renderer/js du jeu)
   ------------------------------------------------
     node patch-crazyshoot-duree.js renderer.js
     node patch-crazyshoot-duree.js renderer.js --dry-run   (montre, n'écrit pas)
     node patch-crazyshoot-duree.js renderer.js --copy      (écrit renderer.js.patched)

   Sur Windows avec Python installé, l'équivalent est :
     py patch-crazyshoot-duree.py renderer.js
   ========================================================================== */
'use strict';

const fs = require('fs');
const path = require('path');

const MARKER = "AMZ — durée d'un tour";

/* (nom, texte attendu, remplacement) — chaque motif doit être présent une fois */
const PATCHES = [
  {
    name: '1. variable de durée',
    from: 'var numTour = 1;\nvar trj = 1;',
    to:
      'var numTour = 1;\nvar trj = 1;\n\n' +
      "/* AMZ — durée d'un tour en secondes, fournie par le portail (15 / 30 / 60). */\n" +
      'var amzTurnSeconds = 60;',
  },
  {
    name: '2. lecture de gamedatas.duration',
    from: '        console.log(player1, player2, player3, player4);',
    to:
      '        console.log(player1, player2, player3, player4);\n\n' +
      "        /* AMZ — durée d'un tour transmise par le portail (15 / 30 / 60 s).\n" +
      "           Avant ce correctif, cette valeur n'était jamais lue. */\n" +
      '        var amzDuration = parseInt(gamedatas.duration, 10);\n' +
      '        if (isFinite(amzDuration) && amzDuration > 0) {\n' +
      '            amzTurnSeconds = amzDuration;\n' +
      '        }\n' +
      '        if (countDom) { countDom.innerText = amzTurnSeconds; }',
  },
  {
    name: '3. affichage initial du cadran',
    from: "countDom.innerText = 60;\ncurrentScoreDom.innerText = '000';",
    to: "countDom.innerText = amzTurnSeconds;\ncurrentScoreDom.innerText = '000';",
  },
  {
    name: '4. clock.start() en secondes',
    from:
      '    start: function (t) {\n' +
      '\n' +
      '        let pie = 0;\n' +
      '        let num = 0;\n' +
      '        let min = t ? t : 1;\n' +
      '        let sec = 60;\n' +
      '        let lop = sec;\n' +
      '\n' +
      '        countDom.innerText = 60;',
    to:
      '    start: function (t) {\n' +
      '\n' +
      '        /* AMZ — t est désormais une DURÉE EN SECONDES (15 / 30 / 60).\n' +
      '           Avant ce correctif : « let sec = 60 » et t n\'était utilisé que\n' +
      '           pour le cadran, donc le tour durait toujours 60 s. */\n' +
      '        clock.stop();\n' +
      '        let sec = parseInt(t, 10);\n' +
      '        if (!isFinite(sec) || sec <= 0) {\n' +
      '            sec = amzTurnSeconds || 60;\n' +
      '        }\n' +
      '        let pie = 0;\n' +
      '        let num = 0;\n' +
      '        let min = sec >= 60 ? Math.round(sec / 60) : 0;\n' +
      '        let lop = sec;\n' +
      '\n' +
      '        countDom.innerText = sec;',
  },
  {
    name: '5. progression du cadran',
    from:
      '            if (min > 1) {\n' +
      '                pie = pie + (100 / (lop / min));\n' +
      '            } else {\n' +
      '                pie = pie + (100 / lop);\n' +
      '            }',
    to:
      '            /* AMZ — le cadran fait 100 % sur la durée totale du tour. */\n' +
      '            pie = pie + (100 / lop);',
  },
];

function countOccurrences(haystack, needle) {
  return haystack.split(needle).length - 1;
}

function main() {
  const args = process.argv.slice(2);
  const target = args.find((a) => !a.startsWith('-'));
  const dryRun = args.includes('--dry-run');
  const copy = args.includes('--copy');

  if (!target) {
    console.log('Usage : node patch-crazyshoot-duree.js <chemin>/renderer.js [--dry-run] [--copy]');
    process.exit(2);
  }

  const file = path.resolve(target);
  if (!fs.existsSync(file)) {
    console.error('✗ Fichier introuvable : ' + file);
    process.exit(2);
  }

  const source = fs.readFileSync(file, 'utf8');

  if (source.indexOf(MARKER) !== -1) {
    console.log('✓ Ce fichier est déjà corrigé — rien à faire.');
    return;
  }

  /* --- vérification préalable : tout doit pouvoir s'appliquer --- */
  for (const patch of PATCHES) {
    const found = countOccurrences(source, patch.from);
    if (found !== 1) {
      console.error(
        '✗ Modification « ' + patch.name + ' » : ' + found + ' occurrence(s) trouvée(s), 1 attendue.\n' +
        "  Le fichier a probablement évolué depuis l'analyse.\n" +
        "  Rien n'a été écrit."
      );
      process.exit(3);
    }
  }

  const calls = countOccurrences(source, 'clock.start();');
  if (calls === 0) {
    console.error('✗ Aucun appel « clock.start(); » trouvé — fichier inattendu.');
    process.exit(3);
  }

  let patched = source;
  for (const patch of PATCHES) {
    patched = patched.replace(patch.from, patch.to);
    console.log('  • ' + patch.name);
  }
  patched = patched.split('clock.start();').join('clock.start(amzTurnSeconds);');
  console.log('  • 6. ' + calls + ' appel(s) clock.start() → clock.start(amzTurnSeconds)');

  /* --- contrôle de sanité : accolades et parenthèses équilibrées --- */
  const braces = (s) => countOccurrences(s, '{') === countOccurrences(s, '}');
  const parens = (s) => countOccurrences(s, '(') === countOccurrences(s, ')');
  if (!braces(patched) || !parens(patched)) {
    console.error('✗ Contrôle interne : accolades ou parenthèses déséquilibrées. Rien n\'a été écrit.');
    process.exit(4);
  }

  if (dryRun) {
    console.log('\n(dry-run : aucune écriture)');
    return;
  }

  if (copy) {
    const out = file.replace(/\.js$/, '') + '.js.patched';
    fs.writeFileSync(out, patched, 'utf8');
    console.log('\n✓ Écrit dans ' + out + '\n  Comparez, puis remplacez renderer.js si tout est bon.');
  } else {
    const backup = file.replace(/\.js$/, '') + '.js.avant-patch';
    if (!fs.existsSync(backup)) {
      fs.copyFileSync(file, backup);
      console.log('\n  (sauvegarde : ' + path.basename(backup) + ')');
    }
    fs.writeFileSync(file, patched, 'utf8');
    console.log('\n✓ ' + file + ' corrigé.');
  }

  console.log(
    '\nÀ vérifier ensuite :\n' +
    '  1. node --check renderer.js            (syntaxe)\n' +
    '  2. relancer le jeu, lancer une partie depuis le portail en 15 s,\n' +
    '     puis en 30 s : le chronomètre doit afficher la durée choisie.\n' +
    '  3. le portail doit compter la partie (HTTP 200/202).'
  );
}

main();
