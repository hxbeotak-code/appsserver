# Crazyshoot — annonce vocale « GOAL »

Ajout au jeu **crazyshoot** (PC basket) : quand le ballon est détecté par le capteur
du panier, le jeu prononce **« GOAL »** par synthèse vocale.

Aucune dépendance, aucun fichier audio, aucune connexion Internet : c'est la voix de
Windows, utilisée via Chromium (le moteur d'Electron), comme les annonces déjà
présentes dans le jeu (« Be Ready », « Goooo », « OOOOOH YESSS »).

---

## 1. Quand le mot est prononcé

Le firmware Arduino du jeu (`crazishootv2.ino`) n'envoie que deux messages liés au
panier — les deux déclenchent maintenant « GOAL » :

| Message Arduino | Ce qui se passe dans le jeu | Avant | Maintenant |
|---|---|---|---|
| `pt1` | le ballon est détecté par le capteur du panier → **+1 point** | animation + compteur | **« GOAL »** + animation + compteur |
| `bns` | **bonus** : 3 paniers en moins de 5 s → **+5 points** | « OOOOOOH !!! YESSS !!! » | **« GOAL »** + « OOOOOOH !!! YESSS !!! » |

À savoir : il n'existe **qu'un seul capteur** dans ce jeu (celui du panier). Il n'y a
donc pas d'événement distinct « ballon capté » côté électronique : le capteur qui
« capte » le ballon, c'est celui du panier. Si un jour un second capteur est ajouté à
l'Arduino et envoie un nouveau message, il suffit d'ajouter une ligne `amzSayGoal();`
dans le `parser.on('data', …)` de `renderer.js` — le module s'occupe du reste.

---

## 2. Installation sur le PC du basket (Windows)

### 2.1 Avec Node (recommandé, rien d'autre à installer)

1. Copier **`patch-crazyshoot-goal.js`** dans
   `crazyshootUI\renderer\js\`
   (le dossier qui contient déjà `renderer.js`).
2. Ouvrir une invite de commandes dans ce dossier
   (`Maj + clic droit` → *Ouvrir une fenêtre PowerShell ici*), puis :

   ```bat
   node patch-crazyshoot-goal.js
   node --check renderer.js
   ```

3. Relancer le jeu. C'est tout.

Le script est **autonome** : il écrit lui-même `amz-goal-voice.js`, ajoute la balise
`<script>` dans `index.html` et les deux appels dans `renderer.js`.

### 2.2 Avec Python (si vous préférez)

```bat
py patch-crazyshoot-goal.py
node --check renderer.js
```

(`python3` n'existe pas par défaut sous Windows ; le lanceur s'appelle `py`.)

### 2.3 À la main (si vous ne voulez pas de script)

Trois modifications, rien de plus :

1. Copier `amz-goal-voice.js` dans `crazyshootUI\renderer\js\`.
2. Dans `crazyshootUI\renderer\index.html`, **avant** la ligne `text-to-speech.js` :

   ```html
   <script type="text/javascript" src="js/amz-goal-voice.js"></script>
   ```

3. Dans `crazyshootUI\renderer\js\renderer.js`, ajouter cette ligne en première
   position des deux blocs `if (data == "pt1" && shootStart) {` et
   `if (data == "bns" && shootStart) {` :

   ```js
   if (typeof amzSayGoal === 'function') { amzSayGoal(); }
   ```

   Le test `typeof` évite une erreur si le module n'était pas chargé : le jeu
   continuerait de compter normalement, simplement sans le son.

---

## 3. Ce que fait le module `amz-goal-voice.js`

| Point | Comportement |
|---|---|
| Mot prononcé | `GOAL` (modifiable, voir §4) |
| Voix | la première voix **anglaise** disponible (Microsoft Zira, David, Mark…), sinon **n'importe quelle voix** — une voix française prononce « goal » correctement |
| Vitesse / hauteur | 1,05 / 1,15 — un « GOAL » franc et énergique, réglable |
| Anti-répétition | deux paniers à moins de **500 ms** = une seule annonce (le capteur peut déclencher deux fois sur un ballon qui rebondit) |
| Files d'attente | les « GOAL » s'enchaînent sans se couper, y compris avec les annonces existantes du jeu |
| Panne de voix | si Windows n'a aucune voix installée, le jeu continue normalement : aucune erreur, aucun écran bloqué |
| Hors ligne | aucune ressource externe, aucun fichier son |

Le module est chargé **avant** `renderer.js`, donc `amzSayGoal` existe dès le premier
panier.

---

## 4. Régler sans toucher au code

Ouvrir la console du jeu (`Ctrl + Maj + I`), onglet *Console* :

```js
localStorage.setItem('amzGoalText', 'PANIER');   // changer le mot
localStorage.setItem('amzGoalGapMs', '800');     // espacer davantage
localStorage.setItem('amzGoalRate', '1.2');      // plus rapide
localStorage.setItem('amzGoalPitch', '0.9');     // plus grave
removeItem = localStorage.removeItem;            // (ou) repartir des valeurs par défaut :
localStorage.removeItem('amzGoalText');
```

Puis relancer le jeu. Diagnostic immédiat :

```js
amzGoalInfo();
// { voixUtilisee: "Microsoft Zira Desktop - English (United States) (en-US)",
//   voixDisponibles: 6, annonces: 12, ignorees: 1, derniereErreur: null, … }
```

---

## 5. Dépannage

| Symptôme | Cause probable | Solution |
|---|---|---|
| Aucun son, `derniereErreur: "not-allowed"` | Chromium bloque l'audio sans interaction | déjà neutralisé par les annonces existantes du jeu ; sinon ajouter dans `main.js` : `app.commandLine.appendSwitch('autoplay-policy', 'no-user-gesture-required');` |
| `voixDisponibles: 0` | aucune voix Windows installée | *Paramètres → Heure et langue → Parole → Ajouter des voix* (une voix anglaise est un plus) |
| La voix prononce « go-al » bizarrement | voix de synthèse de mauvaise qualité | installer une voix anglaise Microsoft, ou changer le mot (`amzGoalText`) |
| Deux « GOAL » pour un seul panier | rebond du ballon sur le capteur | augmenter `amzGoalGapMs` à 800-1000 |
| « GOAL » arrive après « OOOOOH YESSS » sur un bonus | les deux annonces sont mises en file | normal ; pour ne garder que « GOAL », supprimer les deux lignes `speech.text = " OOOOOOH…"` du bloc `bns` |
| Le script dit *« ligne introuvable »* | `renderer.js` a été modifié | patcher à la main (§2.3) ; le script n'abîme rien, il s'arrête avec le code 3 |

---

## 6. Revenir en arrière

- `renderer.js.avant-tts` est la copie d'origine créée au premier passage.
- Remettre ce fichier à la place de `renderer.js`, et supprimer la balise
  `amz-goal-voice.js` de `index.html` (facultatif : sans appel, le module ne fait
  rien).

---

## 7. Fichiers livrés

| Fichier | Rôle |
|---|---|
| `electron/outils/amz-goal-voice.js` | le module vocal (référence, copie du fichier installé) |
| `electron/outils/patch-crazyshoot-goal.js` | correctif pour Windows (Node), autonome |
| `electron/outils/patch-crazyshoot-goal.py` | même correctif en Python (`py`) |
| `docs/CRAZYSHOOT-GOAL-VOCAL.md` | ce document |
| `crazyshoot-goal-vocal.zip` | les trois fichiers ci-dessus + ce guide, prêts à copier sur le PC du basket |

---

## 8. Vérifications effectuées

Sur une copie du dépôt `hxbeotak-code/crazyshoot` (`crazyshootUI`) :

| # | Test | Résultat |
|---|---|---|
| 1 | `node patch-crazyshoot-goal.js --dry-run` | aucune écriture, liste des 4 actions ✔ |
| 2 | Application réelle (Node) | module écrit, balise ajoutée, 2 appels ajoutés ✔ |
| 3 | `node --check renderer.js` après patch | aucune erreur de syntaxe ✔ |
| 4 | Diff du fichier | exactement **2 lignes** ajoutées, aux bons endroits, dans les blocs `pt1` et `bns` ✔ |
| 5 | Deuxième passage du script | « déjà patché », aucun doublon, code 0 ✔ |
| 6 | Fichier volontairement altéré (bloc introuvable) | message clair, code 3, fichier non touché ✔ |
| 7 | Version Python sur une copie propre | résultat identique à la version Node (hors accents des commentaires) ✔ |
| 8 | Module : appel de base | annonce « GOAL », voix anglaise choisie, `lang = en-US` ✔ |
| 9 | Module : anti-répétition | 2ᵉ appel immédiat ignoré, compteur `ignorees` incrémenté ✔ |
| 10 | Module : après le délai / `force: true` | annonce de nouveau lancée ✔ |
| 11 | Module : aucune voix française / aucune voix du tout | repli correct, aucune exception ✔ |
| 12 | Module : mot et délai réglés par `localStorage` | pris en compte ✔ |
| 13 | Module : `speechSynthesis` absent | renvoie `false`, ne plante pas ✔ |
| 14 | Module chargé dans un vrai Chromium | API présente, appel sans erreur, erreur système capturée ✔ |
| 15 | Module volontairement supprimé, `renderer.js` patché | aucun plantage : l'appel est court-circuité, le comptage continue ✔ |

Non vérifiable ici : le son réellement entendu sur le PC du basket (pas de voix
Windows dans l'environnement de test) et la réaction du capteur Arduino.
