# ÉTAPE 10 / 10 — Charte orange, mise en place de la partie, intégration VOLTRUSH

> **Statut : livré et testé — en attente de votre validation.**
> Cette dernière étape contient trois chantiers : la **troisième couleur**, la **refonte des deux
> écrans de mise en place** (avec trois bugs corrigés), et **VOLTRUSH** qui remplace Loyinle.

---

## 1. La troisième couleur : orange néon `#FF5C00`

Votre réponse était claire : *actions **et** avertissements **et** accents*. C'est appliqué :

| Rôle | Couleur | Exemples |
|---|---|---|
| Action | **orange néon** | boutons *Lancer la partie*, *Jouer*, *ACTUALISER*, *RÉINITIALISER* |
| Attention | **orange néon** | bandeau « coordinateur muet », machines à surveiller, alerte partielle |
| Accent | **orange néon** | chiffres clés (statistiques, tableau de bord), icônes, barres des graphiques |
| État sain | vert `#2EE6A8` | machine opérationnelle, « Partie lancée », succès |
| Information | bleu `#7C9DFF` | liens, navigation, aides |

L'ancien ambre des avertissements (`#ffb020`) a disparu : il n'y a plus qu'un seul orange, donc
plus d'ambiguïté entre « à surveiller » et « à faire ». Sur bouton orange, le texte est brun très
foncé (`#140803`, contraste ≈ 8:1) pour rester lisible à distance sur un écran d'arcade.

Détail complet : `docs/CHARTE-GRAPHIQUE.md`.

## 2. Mise en place de la partie : trois bugs corrigés

Vous aviez raison : **le comptage ne pouvait pas être systématique.** Voici ce qui cassait, et
ce que ça provoquait sur le terrain :

| Bug | Effet réel | Correction |
|---|---|---|
| `js/config.js` lisait `gmname` **au lieu de** `nbplayers` | l'écran restait sur 1 joueur, les champs 2/3/4 étaient masqués → impossible de lancer un duel correctement | le nombre de joueurs est maintenant décidé par PHP, le JS ne peut plus se tromper |
| Le lien « ← BACK » pointait vers `nbplayers.html` | fichier inexistant → **page d'erreur**, l'opérateur était coincé après une partie | retour vers `nbplayers.php` |
| Les durées s'appelaient `gtime`, `launch.php` attendait `duration` | sans JavaScript, la partie était **comptée avec une durée de 0** | le champ s'appelle `duration` : la durée est enfin enregistrée |

## 3. Les écrans, refaits à la charte

**Écran 1 — Combien de joueurs ?** : le jeu et la machine sont affichés (vignette + nom), puis
**uniquement les choix possibles** pour ce jeu. Grandes cartes tactiles, étape 1/2 visible.

**Écran 2 — Configuration** : durée (ou durée d'un tour), noms des joueurs **dans la limite choisie**,
rappel de la machine qui va recevoir la partie, gros bouton orange *LANCER LA PARTIE*, et la
mention explicite « une partie n'est comptée que si le jeu confirme (200 ou 202) ».

Avec JavaScript : résultat affiché sans quitter la page, retour automatique au portail après
**8 secondes** (comportement validé), double clic bloqué (deux clics = deux parties facturées).
Sans JavaScript : le formulaire poste vers `launch.php` et fonctionne à l'identique.

## 4. Règles de jeu par machine (dans l'administration)

Deux nouveaux champs par machine, plus rien en dur :

- **Nombre de joueurs (maximum)** → l'écran 1 n'affiche que les choix possibles ;
- **Durées proposées** (format `valeur:libellé`) et **unité transmise** (`min` ou `s/tour`).

Valeurs livrées, conformes à vos indications :

| Machine | Joueurs | Durées | Unité |
|---|---|---|---|
| ARCADE BASKET | 1 à 4 | 15 / 30 / 60 | `s/tour` (5 tours par joueur) |
| CONNECT 4 | 1 à 4 | 10 / 15 / 25 | `min` |
| **VOLTRUSH** | **1 à 2** | **3 / 5 / 10** | `min` |
| ELECTRIC BOWLING TABLE | 2 (figé) | à venir avec le dépôt | — |

## 5. Loyinle devient VOLTRUSH

- identifiant : `voltrush`, nom affiché **VOLTRUSH**, dépôt
  https://github.com/hxbeotak-code/voltrushdual ;
- **les anciens liens continuent de fonctionner** : `?launch=loyinle` est accepté grâce à un
  champ *alias* (`loyinle`, `arcade loyinle`) ;
- les images d'origine sont conservées telles quelles (noms de fichiers inchangés).

## 6. Intégration des deux dépôts Electron

- **Basket (crazyshoot)** : `electron/exemples/crazyshoot-server.js` (les 3 ajouts : `/health`,
  écoute sur `0.0.0.0`, réponse JSON).
- **VOLTRUSH (voltrushdual)** : ⚠ dans ce dépôt, **`loyinleUI/server.js` est vide**. Un fichier
  complet est fourni : `electron/exemples/voltrush-server.js`, à copier sous `loyinleUI/server.js`.
  Il documente le contrat reçu (`pseudo1`, `pseudo2`, `duration`, `durationUnit`, `nbPlayers`) et
  marque la ligne exacte où votre jeu doit démarrer.

Les autres jeux (Electric Bowling Table…) se régleront plus tard **sans code** : une fiche + des
durées dans l'administration suffisent.

---

## 7. Tests exécutés (24)

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | Écran 1 basket | 4 choix | ✅ Solo / Duel / 3 / 4 |
| 2 | Écran 1 VOLTRUSH | 2 choix seulement | ✅ |
| 3 | Écran 1 via alias `loyinle` | résout VOLTRUSH | ✅ 2 choix |
| 4 | Écran 2, 3 joueurs (bug corrigé) | 3 champs | ✅ pseudo1, pseudo2, pseudo3 |
| 5 | Écran 2, `nbplayers=9` | bridé au maximum | ✅ 4 champs |
| 6 | Durées basket | 15/30/60 s par tour | ✅ + mention « 5 tours par joueur » |
| 7 | Durées VOLTRUSH | 3/5/10 min | ✅ |
| 8 | Retour arrière | vers `nbplayers.php` | ✅ (plus de `.html` mort) |
| 9 | Champs cachés transmis | machine, eventId, joueurs, unité | ✅ |
| 10 | **Lancement SANS JavaScript** | partie comptée | ✅ `launch.php` → HTTP 200 jeu → comptée |
| 11 | **Durée enregistrée (bug corrigé)** | 30 s | ✅ événement : durée 30, joueurs 2 |
| 12 | Lancement JS (payload de `setup.js`) | comptée + compteur | ✅ `counted:true`, compteur du jour 2 |
| 13 | Machine muette | **non comptée** | ✅ « Application de jeu injoignable » |
| 14 | Compteurs après refus | inchangés | ✅ total reste 1 |
| 15 | Admin : max 9 joueurs | refusé | ✅ « entre 1 et 8 » |
| 16 | Admin : durée `abc:rien` | refusé, message précis | ✅ « Durée invalide : « abc:rien » » |
| 17 | Admin : durée valide | enregistrée | ✅ `10 min / 20 min` |
| 18 | Admin : alias | liens anciens | ✅ `vieuxnom` → machine retrouvée |
| 19 | Enregistrement | règles en base | ✅ `maxPlayers`, `durations`, `durationUnit`, `aliases` |
| 20 | Liste d'administration | règles visibles | ✅ « 1 à 2 joueurs · 3 min / 5 min / 10 min » |
| 21 | Palette | une seule source | ✅ 4 occurrences de `#ff5c00` dans `theme.css`, aucune couleur en dur ailleurs |
| 22 | Navigation | rien de cassé | ✅ portail, tableau de bord, statistiques, admin = 200 |
| 23 | Diagnostic | 14 contrôles | ✅ 13 OK, 1 avertissement attendu (coordinateur absent du bac à sable) |
| 24 | Registre livré | 3 machines | ✅ connect4, basket, voltrush |

Aperçus statiques fournis : `apercu-etape10-ecran1-joueurs.html`,
`apercu-etape10-ecran2-partie.html`, `apercu-etape10-tableau-de-bord.html`.

## 8. Fichiers modifiés / ajoutés

| Fichier | Rôle |
|---|---|
| `views/nbplayers.php` | écran 1 refait (choix limités par le registre) |
| `views/config.php` | écran 2 refait (durées + noms générés par PHP) |
| `js/setup.js` | **nouveau** : mémoire des pseudos, envoi sans rechargement, anti double clic |
| `js/apiService.js` | orange, compte à rebours 8 s annulable, bouton orange |
| `api/lib/registry_model.php` | `maxPlayers`, `durations`, `durationUnit`, `aliases`, `repoUrl` + validation |
| `api/lib/launch_service.php` | alias de jeu acceptés (`loyinle` → VOLTRUSH) |
| `admin.php` | deux champs de règles de jeu + affichage dans la liste |
| `data/machines.json` | règles des 3 machines, VOLTRUSH en place, alias conservés |
| `css/theme.css` | palette (`--neon`) + bloc « ÉTAPE 10 » (écrans de mise en place) |
| `docs/CHARTE-GRAPHIQUE.md` | **nouveau** — les trois couleurs et leurs rôles |
| `docs/INSTALLATION.md` | **nouveau** — installation sur les postes XAMPP |
| `docs/INTEGRATION-JEU.md` | contrats basket et VOLTRUSH, tableau des règles |
| `electron/exemples/voltrush-server.js` | **nouveau** — serveur prêt pour le dépôt voltrushdual |
| `js/config.js`, `js/code.js` | supprimés (remplacés par `setup.js` ; ils contenaient le bug) |
| `electron/outils/patch-crazyshoot-duree.js` | **nouveau** — correctif durée du tour (Windows / Node) |
| `electron/outils/patch-crazyshoot-duree.py` | **nouveau** — même correctif (Python) |
| `docs/ANALYSE-CRAZYSHOOT-DUREE.md` | **nouveau** — analyse ligne par ligne du dépôt crazyshoot |

# ÉTAPE 10 / 10 — Charte orange, mise en place de la partie, intégration VOLTRUSH

> **Statut : livré et testé — en attente de votre validation.**
> Cette dernière étape contient trois chantiers : la **troisième couleur**, la **refonte des deux
> écrans de mise en place** (avec trois bugs corrigés), et **VOLTRUSH** qui remplace Loyinle.

---

## 1. La troisième couleur : orange néon `#FF5C00`

Votre réponse était claire : *actions **et** avertissements **et** accents*. C'est appliqué :

| Rôle | Couleur | Exemples |
|---|---|---|
| Action | **orange néon** | boutons *Lancer la partie*, *Jouer*, *ACTUALISER*, *RÉINITIALISER* |
| Attention | **orange néon** | bandeau « coordinateur muet », machines à surveiller, alerte partielle |
| Accent | **orange néon** | chiffres clés (statistiques, tableau de bord), icônes, barres des graphiques |
| État sain | vert `#2EE6A8` | machine opérationnelle, « Partie lancée », succès |
| Information | bleu `#7C9DFF` | liens, navigation, aides |

L'ancien ambre des avertissements (`#ffb020`) a disparu : il n'y a plus qu'un seul orange, donc
plus d'ambiguïté entre « à surveiller » et « à faire ». Sur bouton orange, le texte est brun très
foncé (`#140803`, contraste ≈ 8:1) pour rester lisible à distance sur un écran d'arcade.

Détail complet : `docs/CHARTE-GRAPHIQUE.md`.

## 2. Mise en place de la partie : trois bugs corrigés

Vous aviez raison : **le comptage ne pouvait pas être systématique.** Voici ce qui cassait, et
ce que ça provoquait sur le terrain :

| Bug | Effet réel | Correction |
|---|---|---|
| `js/config.js` lisait `gmname` **au lieu de** `nbplayers` | l'écran restait sur 1 joueur, les champs 2/3/4 étaient masqués → impossible de lancer un duel correctement | le nombre de joueurs est maintenant décidé par PHP, le JS ne peut plus se tromper |
| Le lien « ← BACK » pointait vers `nbplayers.html` | fichier inexistant → **page d'erreur**, l'opérateur était coincé après une partie | retour vers `nbplayers.php` |
| Les durées s'appelaient `gtime`, `launch.php` attendait `duration` | sans JavaScript, la partie était **comptée avec une durée de 0** | le champ s'appelle `duration` : la durée est enfin enregistrée |

## 3. Les écrans, refaits à la charte

**Écran 1 — Combien de joueurs ?** : le jeu et la machine sont affichés (vignette + nom), puis
**uniquement les choix possibles** pour ce jeu. Grandes cartes tactiles, étape 1/2 visible.

**Écran 2 — Configuration** : durée (ou durée d'un tour), noms des joueurs **dans la limite choisie**,
rappel de la machine qui va recevoir la partie, gros bouton orange *LANCER LA PARTIE*, et la
mention explicite « une partie n'est comptée que si le jeu confirme (200 ou 202) ».

Avec JavaScript : résultat affiché sans quitter la page, retour automatique au portail après
**8 secondes** (comportement validé), double clic bloqué (deux clics = deux parties facturées).
Sans JavaScript : le formulaire poste vers `launch.php` et fonctionne à l'identique.

## 4. Règles de jeu par machine (dans l'administration)

Deux nouveaux champs par machine, plus rien en dur :

- **Nombre de joueurs (maximum)** → l'écran 1 n'affiche que les choix possibles ;
- **Durées proposées** (format `valeur:libellé`) et **unité transmise** (`min` ou `s/tour`).

Valeurs livrées, conformes à vos indications :

| Machine | Joueurs | Durées | Unité |
|---|---|---|---|
| ARCADE BASKET | 1 à 4 | 15 / 30 / 60 | `s/tour` (5 tours par joueur) |
| CONNECT 4 | 1 à 4 | 10 / 15 / 25 | `min` |
| **VOLTRUSH** | **1 à 2** | **3 / 5 / 10** | `min` |
| ELECTRIC BOWLING TABLE | 2 (figé) | à venir avec le dépôt | — |

## 5. Loyinle devient VOLTRUSH

- identifiant : `voltrush`, nom affiché **VOLTRUSH**, dépôt
  https://github.com/hxbeotak-code/voltrushdual ;
- **les anciens liens continuent de fonctionner** : `?launch=loyinle` est accepté grâce à un
  champ *alias* (`loyinle`, `arcade loyinle`) ;
- les images d'origine sont conservées telles quelles (noms de fichiers inchangés).

## 6. Intégration des deux dépôts Electron

- **Basket (crazyshoot)** : `electron/exemples/crazyshoot-server.js` (les 3 ajouts : `/health`,
  écoute sur `0.0.0.0`, réponse JSON).
- **VOLTRUSH (voltrushdual)** : ⚠ dans ce dépôt, **`loyinleUI/server.js` est vide**. Un fichier
  complet est fourni : `electron/exemples/voltrush-server.js`, à copier sous `loyinleUI/server.js`.
  Il documente le contrat reçu (`pseudo1`, `pseudo2`, `duration`, `durationUnit`, `nbPlayers`) et
  marque la ligne exacte où votre jeu doit démarrer.

Les autres jeux (Electric Bowling Table…) se régleront plus tard **sans code** : une fiche + des
durées dans l'administration suffisent.

---

## 7. Tests exécutés (24)

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | Écran 1 basket | 4 choix | ✅ Solo / Duel / 3 / 4 |
| 2 | Écran 1 VOLTRUSH | 2 choix seulement | ✅ |
| 3 | Écran 1 via alias `loyinle` | résout VOLTRUSH | ✅ 2 choix |
| 4 | Écran 2, 3 joueurs (bug corrigé) | 3 champs | ✅ pseudo1, pseudo2, pseudo3 |
| 5 | Écran 2, `nbplayers=9` | bridé au maximum | ✅ 4 champs |
| 6 | Durées basket | 15/30/60 s par tour | ✅ + mention « 5 tours par joueur » |
| 7 | Durées VOLTRUSH | 3/5/10 min | ✅ |
| 8 | Retour arrière | vers `nbplayers.php` | ✅ (plus de `.html` mort) |
| 9 | Champs cachés transmis | machine, eventId, joueurs, unité | ✅ |
| 10 | **Lancement SANS JavaScript** | partie comptée | ✅ `launch.php` → HTTP 200 jeu → comptée |
| 11 | **Durée enregistrée (bug corrigé)** | 30 s | ✅ événement : durée 30, joueurs 2 |
| 12 | Lancement JS (payload de `setup.js`) | comptée + compteur | ✅ `counted:true`, compteur du jour 2 |
| 13 | Machine muette | **non comptée** | ✅ « Application de jeu injoignable » |
| 14 | Compteurs après refus | inchangés | ✅ total reste 1 |
| 15 | Admin : max 9 joueurs | refusé | ✅ « entre 1 et 8 » |
| 16 | Admin : durée `abc:rien` | refusé, message précis | ✅ « Durée invalide : « abc:rien » » |
| 17 | Admin : durée valide | enregistrée | ✅ `10 min / 20 min` |
| 18 | Admin : alias | liens anciens | ✅ `vieuxnom` → machine retrouvée |
| 19 | Enregistrement | règles en base | ✅ `maxPlayers`, `durations`, `durationUnit`, `aliases` |
| 20 | Liste d'administration | règles visibles | ✅ « 1 à 2 joueurs · 3 min / 5 min / 10 min » |
| 21 | Palette | une seule source | ✅ 4 occurrences de `#ff5c00` dans `theme.css`, aucune couleur en dur ailleurs |
| 22 | Navigation | rien de cassé | ✅ portail, tableau de bord, statistiques, admin = 200 |
| 23 | Diagnostic | 14 contrôles | ✅ 13 OK, 1 avertissement attendu (coordinateur absent du bac à sable) |
| 24 | Registre livré | 3 machines | ✅ connect4, basket, voltrush |

Aperçus statiques fournis : `apercu-etape10-ecran1-joueurs.html`,
`apercu-etape10-ecran2-partie.html`, `apercu-etape10-tableau-de-bord.html`.

## 8. Fichiers modifiés / ajoutés

| Fichier | Rôle |
|---|---|
| `views/nbplayers.php` | écran 1 refait (choix limités par le registre) |
| `views/config.php` | écran 2 refait (durées + noms générés par PHP) |
| `js/setup.js` | **nouveau** : mémoire des pseudos, envoi sans rechargement, anti double clic |
| `js/apiService.js` | orange, compte à rebours 8 s annulable, bouton orange |
| `api/lib/registry_model.php` | `maxPlayers`, `durations`, `durationUnit`, `aliases`, `repoUrl` + validation |
| `api/lib/launch_service.php` | alias de jeu acceptés (`loyinle` → VOLTRUSH) |
| `admin.php` | deux champs de règles de jeu + affichage dans la liste |
| `data/machines.json` | règles des 3 machines, VOLTRUSH en place, alias conservés |
| `css/theme.css` | palette (`--neon`) + bloc « ÉTAPE 10 » (écrans de mise en place) |
| `docs/CHARTE-GRAPHIQUE.md` | **nouveau** — les trois couleurs et leurs rôles |
| `docs/INSTALLATION.md` | **nouveau** — installation sur les postes XAMPP |
| `docs/INTEGRATION-JEU.md` | contrats basket et VOLTRUSH, tableau des règles |
| `electron/exemples/voltrush-server.js` | **nouveau** — serveur prêt pour le dépôt voltrushdual |
| `js/config.js`, `js/code.js` | supprimés (remplacés par `setup.js` ; ils contenaient le bug) |
| `electron/outils/patch-crazyshoot-duree.js` | **nouveau** — correctif durée du tour (Windows / Node) |
| `electron/outils/patch-crazyshoot-duree.py` | **nouveau** — même correctif (Python) |
| `docs/ANALYSE-CRAZYSHOOT-DUREE.md` | **nouveau** — analyse ligne par ligne du dépôt crazyshoot |

---

## 9. Ce qui reste à faire de votre côté

1. Copier `electron/exemples/voltrush-server.js` → `loyinleUI/server.js` dans le dépôt
   `voltrushdual`, puis faire de même pour les 3 ajouts côté basket si ce n'est pas déjà fait.
2. Vérifier dans l'administration que les IP/ports des 3 machines correspondent à votre réseau.
3. Changer le mot de passe administrateur (`amz2026` par défaut).

Quand vous m'enverrez les autres dépôts Electron (Electric Bowling Table…), l'ajout se fera en
**une fiche d'administration** — aucun code à reprendre.

**Pour valider l'étape 10** : ouvrez les trois aperçus, puis dites-moi « ETAPE 10 OK » — ou ce qui
doit changer.


1. Copier `electron/exemples/voltrush-server.js` → `loyinleUI/server.js` dans le dépôt
   `voltrushdual`, puis faire de même pour les 3 ajouts côté basket si ce n'est pas déjà fait.
2. Vérifier dans l'administration que les IP/ports des 3 machines correspondent à votre réseau.
3. Changer le mot de passe administrateur (`amz2026` par défaut).

Quand vous m'enverrez les autres dépôts Electron (Electric Bowling Table…), l'ajout se fera en
**une fiche d'administration** — aucun code à reprendre.

**Pour valider l'étape 10** : ouvrez les trois aperçus, puis dites-moi « ETAPE 10 OK » — ou ce qui
doit changer.

---

## 10. Correctif ARCADE BASKET — la durée arrive enfin au jeu (06/12)

Vous m'avez signalé que le basket ne prend pas les 15 / 30 / 60 s. Analyse du dépôt
`crazyshoot`, dossier `crazyshootUI` : **le portail n'est pas en cause, le jeu ne lit jamais la
durée.**

- `renderer/js/renderer.js` ne lit que `gamedatas.pseudo1…4` — aucune ligne ne lit `duration` ;
- `clock.start(t)` contient `let sec = 60;` : le décompte part **toujours** de 60 s, `t` ne
  changeait que la vitesse du cadran ;
- les 11 appels qui démarrent un tour sont écrits `clock.start()` **sans argument**.

Correctif fourni en **deux versions équivalentes** — `electron/outils/patch-crazyshoot-duree.js`
(Windows, via Node déjà installé avec Electron) et `…-duree.py` (Python) — qui appliquent
6 modifications au seul fichier `renderer/js/renderer.js` :

| # | Modification |
|---|---|
| 1 | variable `amzTurnSeconds` (défaut 60) |
| 2 | lecture de `gamedatas.duration` au démarrage |
| 3 | le cadran affiche la durée configurée |
| 4 | `clock.start(t)` interprète `t` en **secondes** |
| 5 | cadran : 100 % sur la durée réelle |
| 6 | les 11 appels `clock.start()` transmettent `amzTurnSeconds` |

Garde-fous : vérifie chaque motif **avant** d'écrire (aucun fichier à moitié patché),
idempotent, contrôle des accolades, sauvegarde `.avant-patch`, mode `--dry-run` et `--copy`.

Tests sur le dépôt réel : application (Node **et** Python) ✅ · `node --check` ✅ · relance =
« déjà corrigé » ✅ · 0 appel sans durée restant ✅ · cadran 15 s → 15 ticks → 100 % ✅ ·
fichier volontairement altéré = **refus, aucune écriture** ✅.

Sous Windows, `python3` n'existe pas par défaut : la commande est
`node patch-crazyshoot-duree.js renderer.js` (les 6 modifications sont aussi décrites à la main
dans l'analyse, au cas où).

Détail complet : **`docs/ANALYSE-CRAZYSHOOT-DUREE.md`**.

> Le portail envoyait déjà la bonne valeur (`duration: 30`, `durationUnit: "s/tour"`) : rien à
> modifier côté AMZ GAME MANAGER. Ce correctif est à appliquer **dans le dépôt du jeu**, sur le PC
> du basket, puis à relancer le jeu.
