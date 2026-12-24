# Pourquoi le basket ne reçoit pas les 15 / 30 / 60 s

Analyse du dépôt **https://github.com/hxbeotak-code/crazyshoot** (dossier `crazyshootUI`).
Conclusion : **le portail envoie bien la durée ; c'est le jeu qui ne la lit jamais.**

---

## 1. Le trajet réel d'un lancement

```
portail (views/config.php)          POST /api/launch.php      {"machineId":"basket","payload":{...}}
        │                                                        "duration": 30, "durationUnit":"s/tour"
        ▼
launch_service.php  ──►  POST http://192.168.1.202:3000/api/data   (le jeu répond 200 ⇒ comptée)
        ▼
crazyshootUI/server.js              reçoit `data`, le passe à onDataReceived(data)
        ▼
crazyshootUI/main.js                mainWindow.webContents.send('externalData', data)
        ▼
crazyshootUI/renderer/js/renderer.js
        localStorage.setItem('gameDatas', JSON.stringify(data))
        ▼
rechargement → DOMContentLoaded  ◄── C'EST ICI QUE TOUT SE JOUE
```

## 2. Ce que le jeu lit vraiment

`renderer/js/renderer.js`, au chargement (vers la ligne 387) :

```js
const storedGameDatas = localStorage.getItem('gameDatas');
if (storedGameDatas) {
    const gamedatas = JSON.parse(storedGameDatas)

    rdplayer1 = gamedatas.pseudo1;
    rdplayer2 = gamedatas.pseudo2;
    rdplayer3 = gamedatas.pseudo3;
    rdplayer4 = gamedatas.pseudo4;
    ...
    localStorage.removeItem('gameDatas');
```

**Quatre champs lus : les pseudos. C'est tout.** Aucune occurrence de `duration`, `gtime`,
`time`, `secondes`… dans tout le renderer (vérifié par recherche sur le fichier complet).
Le `duration` que le portail envoie arrive donc jusqu'à `localStorage`, puis **reste dans
l'objet et n'est jamais utilisé**.

## 3. Et le chronomètre ?

`renderer/js/renderer.js`, objet `clock` (vers la ligne 457) :

```js
start: function (t) {
    let pie = 0;
    let num = 0;
    let min = t ? t : 1;
    let sec = 60;        // ← toujours 60, quoi qu'il arrive
    let lop = sec;
    countDom.innerText = 60;
```

`t` n'influence **que** la vitesse du cadran (`100 / (lop / min)`), jamais le décompte :
celui-ci part de 60 secondes et descend jusqu'à 0, dans tous les cas.

Et les endroits qui démarrent un tour n'appellent même pas l'argument :

```js
clock.start();     // lignes ~159 (lancer), ~783 et ~809 (tours suivants)
```

Conséquence mesurable : **chaque tour dure 60 secondes**, quelle que soit la durée choisie
sur le portail. C'est exactement le symptôme que vous décrivez.

## 4. Le correctif

Il faut modifier **un seul fichier du jeu** : `crazyshootUI/renderer/js/renderer.js`.
Le portail n'a rien à changer (il envoie déjà `duration` = 15, 30 ou 60 et `durationUnit` = `s/tour`).

| # | Modification | Ligne d'origine |
|---|---|---|
| 1 | nouvelle variable `amzTurnSeconds = 60` | après `var trj = 1;` |
| 2 | lecture de `gamedatas.duration` au démarrage | après `console.log(player1, player2, player3, player4);` |
| 3 | le cadran affiche la durée configurée | `countDom.innerText = 60;` |
| 4 | `clock.start(t)` = **secondes** (au lieu d'un `sec = 60` figé) | `start: function (t)` |
| 5 | cadran : 100 % réparti sur la durée réelle | `pie = pie + (100 / (lop / min))` |
| 6 | les **11** appels `clock.start()` passent `amzTurnSeconds` | lignes 159, 783, 809… |

### Application automatique

Deux scripts équivalents sont fournis — **prenez celui qui correspond à votre machine** :

| Script | Quand l'utiliser | Commande |
|---|---|---|
| `patch-crazyshoot-duree.js` | **Windows : c'est celui-là** (Node est déjà installé avec Electron) | `node patch-crazyshoot-duree.js renderer.js` |
| `patch-crazyshoot-duree.py` | Linux / macOS, ou Python installé | `python3 patch-crazyshoot-duree.py renderer.js` |

#### Sous Windows (PowerShell)

```powershell
# 1. se placer dans le dossier du jeu
cd C:\Users\amzElite\Desktop\crazyshootPiste1\crazyshootUI\renderer\js

# 2. copier patch-crazyshoot-duree.js DANS ce dossier (depuis electron\outils de l'archive)
#    puis :
node patch-crazyshoot-duree.js renderer.js

# 3. vérifier la syntaxe
node --check renderer.js
```

> `python3` n'existe pas par défaut sous Windows : la commande `python3` ouvre le Microsoft
> Store. Si Python est installé, le lanceur s'appelle **`py`** :
> `py patch-crazyshoot-duree.py renderer.js`.
> Pour vérifier la présence de Node : `node -v` (doit afficher une version, par ex. `v20.x`).

Options utiles :

```powershell
node patch-crazyshoot-duree.js renderer.js --dry-run   # montre les 6 modifications, n'écrit rien
node patch-crazyshoot-duree.js renderer.js --copy      # écrit renderer.js.patched (comparer avant)
```

#### Si aucun des deux ne fonctionne : les 6 modifications à la main

Le fichier à modifier est **`crazyshootUI/renderer/js/renderer.js`**. Six endroits, rien d'autre.

1. Après `var trj = 1;`, ajouter :
   ```js
   var amzTurnSeconds = 60;
   ```
2. Juste après `console.log(player1, player2, player3, player4);`, ajouter :
   ```js
   var amzDuration = parseInt(gamedatas.duration, 10);
   if (isFinite(amzDuration) && amzDuration > 0) { amzTurnSeconds = amzDuration; }
   if (countDom) { countDom.innerText = amzTurnSeconds; }
   ```
3. Remplacer la première ligne `countDom.innerText = 60;` (près du haut du fichier) par :
   ```js
   countDom.innerText = amzTurnSeconds;
   ```
4. Dans `start: function (t) {`, remplacer les lignes
   ```js
   let min = t ? t : 1;
   let sec = 60;
   let lop = sec;
   countDom.innerText = 60;
   ```
   par
   ```js
   clock.stop();
   let sec = parseInt(t, 10);
   if (!isFinite(sec) || sec <= 0) { sec = amzTurnSeconds || 60; }
   let pie = 0;
   let num = 0;
   let min = sec >= 60 ? Math.round(sec / 60) : 0;
   let lop = sec;
   countDom.innerText = sec;
   ```
   (les `let pie = 0;` et `let num = 0;` déjà présents juste au-dessus restent en place)
5. Plus bas dans la même fonction, remplacer le bloc
   ```js
   if (min > 1) {
       pie = pie + (100 / (lop / min));
   } else {
       pie = pie + (100 / lop);
   }
   ```
   par
   ```js
   pie = pie + (100 / lop);
   ```
6. Partout dans le fichier, remplacer `clock.start();` par `clock.start(amzTurnSeconds);`
   (**11 occurrences** — la saisie manuelle `clock.start(document.querySelector('.input-num').value)`
   n'est pas concernée).

Le script fait exactement ces six choses, avec vérification préalable : si un motif est absent,
il s'arrête **sans rien écrire**.

### Vérifications faites sur le dépôt réel

| Vérification | Résultat |
|---|---|
| Application sur la copie du dépôt `main` (version **Node**) | ✅ 6 modifications, 11 appels corrigés |
| Version **Python** sur le même fichier | ✅ identique |
| Fichier volontairement altéré | ✅ refus, code de sortie 3, **aucune écriture** |
| `node --check` du fichier patché | ✅ aucune erreur de syntaxe |
| Relance du script (idempotence) | ✅ « déjà corrigé, rien à faire » |
| `let sec = 60` figé supprimé | ✅ |
| Appels `clock.start()` sans durée restants | ✅ 0 |
| Saisie manuelle (`.input-num`) préservée | ✅ (interprétée en secondes désormais) |
| Cadran : 15 s → 15 ticks → 100 % | ✅ (idem 30 s et 60 s) |

## 5. Après le correctif

1. Relancer le jeu (`npm start` dans `crazyshootUI`).
2. Portail → Arcade Basket → **15 s / tour** → lancer : le chrono doit partir de 15 et le
   cadran se remplir en 15 secondes.
3. Refaire avec 30 s : le chrono doit partir de 30.
4. Vérifier que la partie est comptée (HTTP 200) dans les statistiques.

Si le chrono affiche encore 60 : c'est que le `renderer.js` corrigé n'est pas celui qui
tourne (cache Electron ou mauvais dossier) — `Ctrl+Shift+I` puis onglet *Application* →
*Local Storage* montre le `gameDatas` réellement reçu, avec son `duration`.

## 6. Remarque annexe (à ne pas confondre avec un bug)

Toujours dans `renderer.js`, la branche « pas de `gameDatas` » fait :

```js
await sendData({ gamestate: "start", gamename: "arcade basket", piste: 1 }, "192.168.1.157");
```

Le jeu s'envoie lui-même un message de remise à zéro sur l'IP **192.168.1.157** en dur. Cela
n'intervient pas quand une partie est lancée depuis le portail (le `gameDatas` existe), mais si
cette machine change d'adresse, ce chemin échouera silencieusement. À traiter séparément si le
besoin apparaît.
