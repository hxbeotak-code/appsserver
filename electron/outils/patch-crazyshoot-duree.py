#!/usr/bin/env python3
"""
patch-crazyshoot-duree.py — applique le correctif « durée du tour » au jeu ARCADE BASKET
=========================================================================================

PROBLÈME (analyse du dépôt hxbeotak-code/crazyshoot, branche main)
-----------------------------------------------------------------
Le portail AMZ envoie bien la durée choisie (15 / 30 / 60 secondes) au jeu :

    POST /api/data  {"pseudo1":"Awa", ..., "duration":30, "durationUnit":"s/tour"}

`crazyshootUI/server.js` la transmet au renderer, mais `renderer/js/renderer.js`
ne lit QUE les pseudos :

    rdplayer1 = gamedatas.pseudo1;      (ligne ~387)
    ...
    localStorage.removeItem('gameDatas');

Aucune ligne ne lit `gamedatas.duration`. Et les trois appels qui démarrent le
chronomètre sont sans argument :

    clock.start();                      (lignes ~159, ~783, ~809)

Or `clock.start(t)` ignore `t` pour le décompte :

    let min = t ? t : 1;
    let sec = 60;        ← toujours 60 secondes, quoi qu'il arrive
    let lop = sec;

Résultat : le basket chronomètre systématiquement 60 secondes. La durée choisie
sur le portail n'a aucun effet — ce que vous avez constaté.

CE QUE FAIT CE SCRIPT (5 modifications, aucune autre)
-----------------------------------------------------
  1. déclare `amzTurnSeconds` (valeur par défaut 60 s) ;
  2. lit `gamedatas.duration` au démarrage et l'applique ;
  3. le cadran affiche la durée réellement configurée ;
  4. `clock.start(t)` interprète désormais `t` comme des SECONDES ;
  5. les trois appels `clock.start()` passent `amzTurnSeconds`.

UTILISATION
-----------
    python3 patch-crazyshoot-duree.py /chemin/vers/crazyshoot/crazyshootUI/renderer/js/renderer.js

    --dry-run   montre ce qui serait fait, sans écrire
    --copy      écrit le résultat dans renderer.js.patched (le fichier d'origine
                n'est pas modifié) : pratique pour comparer avant de remplacer

Le script est IDEMPOTENT : relancé sur un fichier déjà corrigé, il ne fait rien.
S'il ne trouve pas un morceau attendu, il s'arrête sans rien écrire — jamais de
fichier à moitié patché.
"""
from __future__ import annotations

import argparse
import shutil
import sys
from pathlib import Path

MARKER = "AMZ — durée d'un tour"

# (nom, texte attendu, texte de remplacement, nombre d'occurrences attendues)
PATCHES: list[tuple[str, str, str, int]] = [
    (
        "1. variable de durée",
        "var numTour = 1;\nvar trj = 1;",
        "var numTour = 1;\nvar trj = 1;\n\n"
        "/* AMZ — durée d'un tour en secondes, fournie par le portail (15 / 30 / 60). */\n"
        "var amzTurnSeconds = 60;",
        1,
    ),
    (
        "2. lecture de gamedatas.duration",
        "        console.log(player1, player2, player3, player4);",
        "        console.log(player1, player2, player3, player4);\n\n"
        "        /* AMZ — durée d'un tour transmise par le portail (15 / 30 / 60 s).\n"
        "           Avant ce correctif, cette valeur n'était jamais lue. */\n"
        "        var amzDuration = parseInt(gamedatas.duration, 10);\n"
        "        if (isFinite(amzDuration) && amzDuration > 0) {\n"
        "            amzTurnSeconds = amzDuration;\n"
        "        }\n"
        "        if (countDom) { countDom.innerText = amzTurnSeconds; }",
        1,
    ),
    (
        "3. affichage initial du cadran",
        "countDom.innerText = 60;\ncurrentScoreDom.innerText = '000';",
        "countDom.innerText = amzTurnSeconds;\ncurrentScoreDom.innerText = '000';",
        1,
    ),
    (
        "4. clock.start() en secondes",
        "    start: function (t) {\n"
        "\n"
        "        let pie = 0;\n"
        "        let num = 0;\n"
        "        let min = t ? t : 1;\n"
        "        let sec = 60;\n"
        "        let lop = sec;\n"
        "\n"
        "        countDom.innerText = 60;",
        "    start: function (t) {\n"
        "\n"
        "        /* AMZ — t est désormais une DURÉE EN SECONDES (15 / 30 / 60).\n"
        "           Avant ce correctif : « let sec = 60 » et t n'était utilisé que\n"
        "           pour le cadran, donc le tour durait toujours 60 s. */\n"
        "        clock.stop();\n"
        "        let sec = parseInt(t, 10);\n"
        "        if (!isFinite(sec) || sec <= 0) {\n"
        "            sec = amzTurnSeconds || 60;\n"
        "        }\n"
        "        let pie = 0;\n"
        "        let num = 0;\n"
        "        let min = sec >= 60 ? Math.round(sec / 60) : 0;\n"
        "        let lop = sec;\n"
        "\n"
        "        countDom.innerText = sec;",
        1,
    ),
    (
        "5. progression du cadran",
        "            if (min > 1) {\n"
        "                pie = pie + (100 / (lop / min));\n"
        "            } else {\n"
        "                pie = pie + (100 / lop);\n"
        "            }",
        "            /* AMZ — le cadran fait 100 % sur la durée totale du tour. */\n"
        "            pie = pie + (100 / lop);",
        1,
    ),
]

CALL_SITES = ("clock.start();", "clock.start(amzTurnSeconds);")


def main() -> int:
    parser = argparse.ArgumentParser(description="Correctif durée du tour — ARCADE BASKET (crazyshoot)")
    parser.add_argument("file", help="chemin de crazyshootUI/renderer/js/renderer.js")
    parser.add_argument("--dry-run", action="store_true", help="ne rien écrire")
    parser.add_argument("--copy", action="store_true", help="écrire renderer.js.patched")
    args = parser.parse_args()

    path = Path(args.file).expanduser()
    if not path.is_file():
        print(f"✗ Fichier introuvable : {path}", file=sys.stderr)
        return 2

    source = path.read_text(encoding="utf-8", errors="surrogateescape")

    if MARKER in source:
        print("✓ Ce fichier est déjà corrigé — rien à faire.")
        return 0

    # --- vérification préalable : tout doit pouvoir être appliqué ---
    for name, old, _new, expected in PATCHES:
        found = source.count(old)
        if found != expected:
            print(
                f"✗ Modification « {name} » : {found} occurrence(s) trouvée(s), "
                f"{expected} attendue(s).\n"
                "  Le fichier a probablement évolué depuis l'analyse.\n"
                "  Rien n'a été écrit.",
                file=sys.stderr,
            )
            return 3

    calls = source.count("clock.start();")
    if calls == 0:
        print("✗ Aucun appel « clock.start(); » trouvé — fichier inattendu.", file=sys.stderr)
        return 3

    patched = source
    for name, old, new, expected in PATCHES:
        patched = patched.replace(old, new, expected)
        print(f"  • {name}")

    patched = patched.replace("clock.start();", "clock.start(amzTurnSeconds);")
    print(f"  • 6. {calls} appel(s) clock.start() → clock.start(amzTurnSeconds)")

    # --- contrôle de sanité : accolades et parenthèses équilibrées ---
    if patched.count("{") != patched.count("}") or patched.count("(") != patched.count(")"):
        print(
            "✗ Contrôle interne : accolades ou parenthèses déséquilibrées. Rien n'a été écrit.",
            file=sys.stderr,
        )
        return 4

    if args.dry_run:
        print("\n(dry-run : aucune écriture)")
        return 0

    target = path.with_suffix(".js.patched") if args.copy else path
    if args.copy:
        shutil.copy2(path, target)
        target.write_text(patched, encoding="utf-8", errors="surrogateescape")
        print(f"\n✓ Écrit dans {target}\n  Comparez, puis remplacez renderer.js si tout est bon.")
    else:
        backup = path.with_suffix(".js.avant-patch")
        if not backup.exists():
            shutil.copy2(path, backup)
            print(f"\n  (sauvegarde : {backup.name})")
        path.write_text(patched, encoding="utf-8", errors="surrogateescape")
        print(f"\n✓ {path} corrigé.")

    print(
        "\nÀ vérifier ensuite :\n"
        "  1. node --check renderer.js            (syntaxe)\n"
        "  2. relancer le jeu, lancer une partie depuis le portail en 15 s,\n"
        "     puis en 30 s : le chronomètre doit afficher la durée choisie.\n"
        "  3. le portail doit compter la partie (HTTP 200/202)."
    )
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
