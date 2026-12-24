# Intégrer un jeu au portail AMZ

Objectif : faire passer une machine du 🟠 **portail seul** au 🟢 **opérationnelle**, et compter
les parties proprement.

Trois ajouts suffisent, dans le serveur Node/Electron du jeu (celui qui écoute sur le port 3000) :

| # | Ajout | Effet |
|---|---|---|
| 1 | `require('./amz-health')` | charge le module (aucune dépendance à installer) |
| 2 | `amz.attach(app, {...})` **avant** les routes | expose `GET /health` + compte chaque configuration acceptée |
| 3 | `app.listen(port, '0.0.0.0', …)` | le portail peut joindre le jeu depuis le réseau |

---

## 1. Crazyshoot (ARCADE BASKET) — patch exact

Fichier concerné : **`crazyshootUI/server.js`** (celui de votre dépôt GitHub).

### Avant

```js
const express = require('express');
const cors = require('cors');

function createServer(onDataReceived) {
  const app = express();
  const port = 3000;

  app.use(cors());
  app.use(express.json());

  app.get('/api/test', (req, res) => { res.json({ message: 'Server is running!' }); });

  app.post('/api/data', (req, res) => {
    const data = req.body;
    console.log('Received data from external front-end:', data);
    if (onDataReceived) { onDataReceived(data); }
    res.json({ success: true, received: data, config: 'ok' });
  });

  const IP = "192.168.1.202";
  const serverInstance = app.listen(port, IP, () => {
    console.log(`Server running at http://${IP}:${port}`);
  });

  return serverInstance;
}
```

### Après (3 ajouts, rien d'autre ne change)

```js
const express = require('express');
const cors = require('cors');
const amz = require('./amz-health');               // ← AJOUT 1

function createServer(onDataReceived) {
  const app = express();
  const port = 3000;

  app.use(cors());
  app.use(express.json());

  amz.attach(app, {                                 // ← AJOUT 2 (avant les routes)
    game: 'arcade basket',
    version: require('./package.json').version,
  });

  app.get('/api/test', (req, res) => { res.json({ message: 'Server is running!' }); });

  app.post('/api/data', (req, res) => {
    const data = req.body;
    console.log('Received data from external front-end:', data);
    if (onDataReceived) { onDataReceived(data); }
    res.json({ success: true, received: data, config: 'ok' });
  });

  const serverInstance = app.listen(port, '0.0.0.0', () => {   // ← AJOUT 3
    console.log(`Server running on port ${port}`);
  });
  amz.attachServer(serverInstance);

  return serverInstance;
}

module.exports = { createServer };
```

**Copier `amz-health.js` dans `crazyshootUI/`** (à côté de `server.js`). Rien à installer : le module
n'utilise que le Node standard.

Une version complète du fichier patché est fournie : `electron/exemples/crazyshoot-server.js`.

### Pourquoi passer de `"192.168.1.202"` à `"0.0.0.0"` ?

Avec l'IP écrite en dur :

- si l'adresse du PC change (bail DHCP), **le serveur refuse de démarrer** (`EADDRINUSE` / `EADDRNOTAVAIL`) ;
- le serveur n'écoute que sur cette IP : impossible de le joindre en `127.0.0.1`, ce qui gêne les tests ;
- le portail doit connaître exactement l'IP du poste, alors que le registre AMZ est justement fait
  pour la changer en un clic.

`0.0.0.0` = « toutes les interfaces de ce PC », y compris son IP LAN. C'est le réglage attendu.

---

## 2. Ce que renvoie `/health`

```json
{
  "status": "ok",
  "app": "AMZ GAME",
  "amz": "3.0.0",
  "game": "arcade basket",
  "version": "1.0.0",
  "uptimeSec": 842,
  "startedAt": "2026-12-04T18:00:00.000Z",
  "lastGameAt": "2026-12-04T18:12:31.000Z",
  "launches": { "session": 7, "last": { "at": "2026-12-04T18:12:31.000Z", "players": 2, "duration": 15 } },
  "host": "192.168.1.202"
}
```

Le portail n'exige que `status: "ok"` et un code HTTP `200`. Le reste est affiché à titre
d'information (version du jeu, uptime) et pourra servir au tableau de bord de l'étape 9.

**Si le jeu est lancé mais que le moteur de jeu est occupé**, `/health` répond quand même :
il ne fait que lire des compteurs en mémoire, aucune interaction avec la partie en cours.

---

## 3. Autres cas

### Node HTTP natif (Connect 4, Loyinle s'ils n'utilisent pas Express)

```js
const amz = require('./amz-health');
const OPTIONS = { game: 'arcade connect4', version: '1.0.0' };

require('http').createServer((req, res) => {
  if (amz.handle(req, res, OPTIONS)) return;   // /health et /api/health traités
  // ... vos routes existantes
}).listen(3000, '0.0.0.0');
```

### Compter explicitement (si vous préférez éviter la surveillance automatique)

```js
app.post('/api/data', (req, res) => {
  amz.recordLaunch(req.body);        // met à jour lastGameAt et le compteur de session
  res.json({ success: true });
});
```

---

## 4. Tester sans toucher au jeu (2 minutes)

Arrêtez le jeu, puis :

```
cd crazyshootUI
node amz-health.js --port 3000 --game "arcade basket"
```

Dans le navigateur : `http://<ip>/appsserver/` → la carte Basket doit passer **🟢 en ligne**
en moins de 10 secondes. `http://<ip>/appsserver/liaison.php` doit afficher
« version 1.0.0 · uptime … ».

`Ctrl+C` pour arrêter, puis relancez le vrai jeu.

---

## 5. Dépannage

| Symptôme | Cause probable | Solution |
|---|---|---|
| Toujours 🟠 portail seul | `/health` absent ou erreur 500 | tester `http://<ip>:3000/health` dans un navigateur |
| `EADDRINUSE` au démarrage | un ancien processus occupe le 3000 | Gestionnaire des tâches → arrêter `node.exe` / `electron.exe`, ou redémarrer |
| `EADDRNOTAVAIL` | IP écrite en dur qui n'existe plus | écouter sur `0.0.0.0` |
| 🟢 mais compteur à 0 | parties lancées hors du portail | lancer via **Portail → ▶ Jouer** (voir `docs/FAQ-COMPTAGE.md`) |
| Le jeu répond 200 mais rien n'est compté | le POST ne passe pas par le portail | vérifier `data/games.json` et `liaison.php` → « Derniers lancements » |

Firewall Windows, une seule fois par PC : autoriser l'application du jeu sur le **réseau privé**.
Sinon le portail voit le PC mais pas le port 3000.

---

## 2. VOLTRUSH (ex-LOYINLE) — nouveau dépôt

Dépôt : **https://github.com/hxbeotak-code/voltrushdual**

Particularité : dans ce dépôt, le fichier **`loyinleUI/server.js` est vide**. Il faut donc le
créer. Un fichier prêt à l'emploi est fourni :

> **`electron/exemples/voltrush-server.js`** → à copier sous `loyinleUI/server.js`

Il contient les trois ajouts habituels (`/health`, écoute sur `0.0.0.0`, réponse JSON explicite)
et remplace la réponse fixe du dépôt d'origine. La ligne `onDataReceived(data)` marque l'endroit
exact où votre jeu démarre.

### Configuration reçue par VOLTRUSH

```json
{
  "pseudo1": "Dora",
  "pseudo2": "Boots",
  "pseudo3": "",
  "pseudo4": "",
  "duration": 5,
  "durationUnit": "min",
  "nbPlayers": 2,
  "gameId": "voltrush"
}
```

- `pseudo1` est toujours renseigné, `pseudo2` seulement en mode duel (1 ou 2 joueurs pour VoltRush).
- `duration` vaut **3, 5 ou 10** — réglé dans l'administration, jamais codé en dur.
- `durationUnit` vaut `min` : la valeur est une durée de partie en minutes.

### ARCADE BASKET : la durée est un tour, pas une partie

Basket enchaîne **5 tours par joueur**. La valeur transmise est donc la durée d'**un tour** :

```json
{ "pseudo1": "Awa", "pseudo2": "Koffi", "duration": 30, "durationUnit": "s/tour" }
```

Dans le jeu : `durationSecondesParTour = data.duration`, et la partie dure `5 × duration`.

---

## 3. Récapitulatif des règles de jeu (registre)

| Machine | Joueurs | Durées | Unité transmise |
|---|---|---|---|
| ARCADE BASKET (crazyshoot) | 1 à 4 | 15 / 30 / 60 | `s/tour` (× 5 tours) |
| CONNECT 4 | 1 à 4 | 10 / 15 / 25 | `min` |
| VOLTRUSH (voltrushdual) | 1 à 2 | 3 / 5 / 10 | `min` |
| ELECTRIC BOWLING TABLE | 2 (figé) | à venir | — |

Ces valeurs sont **modifiables dans l'administration**, machine par machine :
champ « Nombre de joueurs (maximum) » et « Durées proposées » (format `valeur:libellé`).
Aucune intervention dans le code n'est nécessaire pour un nouveau jeu.
