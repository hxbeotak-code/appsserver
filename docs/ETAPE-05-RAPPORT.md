# ÉTAPE 5 / 10 — Sonde de santé des applications de jeu

> **Statut : livré et testé sur votre projet Crazyshoot réel.**
> Étapes validées : 1 à 4. Votre test : `Tester l'envoi` sur le Basket → **HTTP 200** ✅

---

## 1. Ce que votre test a prouvé

`Tester l'envoi` vers le Basket a renvoyé **HTTP 200**. La chaîne est donc déjà correcte :

```
Portail → /api/launch.php → http://192.168.1.202:3000/api/data → 200
```

- ✅ **Le comptage fonctionnera** dès la première partie lancée depuis le portail.
- ❌ Il manquait seulement `GET /health`, d'où l'état 🟠 « portail seul ».

---

## 2. Ce qui est livré

| Fichier | Rôle |
|---|---|
| `electron/amz-health.js` | module à coller dans le projet du jeu : expose `/health`, compte les configurations reçues, **zéro dépendance** |
| `electron/exemples/crazyshoot-server.js` | **votre `server.js` patché** (3 ajouts), prêt à comparer/copier |
| `docs/INTEGRATION-JEU.md` | mode d'emploi : patch Crazyshoot, cas Node natif, tests, dépannage |

### Le patch tient en 3 lignes ajoutées

```js
const amz = require('./amz-health');          // 1

amz.attach(app, { game: 'arcade basket',      // 2  (avant les routes)
                  version: require('./package.json').version });

const serverInstance = app.listen(port, '0.0.0.0', () => {…});   // 3
```

### Un défaut trouvé dans votre `server.js`

```js
const IP = "192.168.1.202";
app.listen(port, IP, …)
```

L'IP est **écrite en dur**. Conséquences :

- si l'adresse du PC change (bail DHCP), **le serveur refuse de démarrer** ;
- impossible de le joindre en `127.0.0.1`, ce qui complique les tests ;
- cela contredit l'intérêt du registre AMZ, fait pour changer une IP en un clic sans toucher au code.

→ remplacer par `'0.0.0.0'` (toutes les interfaces du PC).

---

## 3. Réponse de `/health`

```json
{
  "status": "ok",
  "game": "arcade basket",
  "version": "1.0.0",
  "uptimeSec": 842,
  "startedAt": "2026-12-04T18:00:00.000Z",
  "lastGameAt": "2026-12-04T18:12:31.000Z",
  "launches": { "session": 7, "last": { "players": 2, "duration": 15 } },
  "host": "192.168.1.202"
}
```

Le portail ne réclame que `status: "ok"` + HTTP 200. Le reste (version, uptime, dernière partie)
est affiché et servira au tableau de bord de l'étape 9.

`/health` ne touche pas à la partie en cours : il lit des compteurs en mémoire.

---

## 4. Tests réellement exécutés

J'ai cloné votre dépôt `hxbeotak-code/crazyshoot`, appliqué le patch à **votre** `server.js`,
installé express/cors et lancé le serveur.

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | `GET :3000/health` avant tout lancement | état initial | ✅ `status ok`, `game arcade basket`, `launches.session 0` |
| 2 | `POST :3000/api/data` | route du jeu préservée | ✅ `HTTP 200`, `{success:true,…}` |
| 3 | `GET /health` après ce POST | partie enregistrée | ✅ `lastGameAt` rempli, `session 1`, `players 2`, `duration 15` |
| 4 | `GET /api/test` (route d'origine) | intacte | ✅ `{message:"Server is running!"}` |
| 5 | Portail : sonde de la machine | 🟢 opérationnelle | ✅ `operational`, portail 200, jeu 200, `version 0.0.0`, `uptime 8 s` |
| 6 | Lancement complet via l'API | partie comptée | ✅ `counted: true`, HTTP 200, compteur 1 |
| 7 | Le jeu voit la partie | données cohérentes | ✅ `lastGameAt` + `session 2` + `players 2` |
| 8 | Carte du portail | état vert | ✅ `data-state="operational"` |
| 9 | Mode autonome `node amz-health.js --port 3101` | test sans toucher au jeu | ✅ `/health` ok, `POST /api/data` 200, session 1 |
| 10 | Port déjà occupé | message clair | ✅ « Le port 3000 est déjà utilisé… choisissez --port 3100 » |

---

## 5. Comment valider de votre côté (10 minutes)

1. Copier `electron/amz-health.js` dans `crazyshootUI/`.
2. Appliquer les 3 ajouts à `crazyshootUI/server.js` (ou comparer avec `electron/exemples/crazyshoot-server.js`).
3. Relancer le jeu.
4. Ouvrir `http://192.168.1.202:3000/health` dans un navigateur → le JSON doit s'afficher.
5. Ouvrir le portail → la carte Basket passe **🟢 en ligne** (au plus tard 10 s après).
6. `liaison.php` → « Application de jeu : sonde /health → 200 · version … ».

**Test sans risque avant de modifier le jeu** : arrêter le jeu, puis
`node amz-health.js --port 3000 --game "arcade basket"` → le portail passe au vert ;
`Ctrl+C` pour revenir à la normale.

---

## 6. Suite

| Étape | Contenu |
|---|---|
| 6 | Administration : ajouter / modifier / supprimer / désactiver une machine, changer une IP depuis le navigateur |
| 7 | API statistiques : périodes, par machine, série par jour et par heure |
| 8 | Page « Parties lancées » : total, aujourd'hui, semaine, mois, ACTUALISER, RÉINITIALISER |
| 9 | Tableau de bord général (états + compteurs + alertes sur un seul écran) |
| 10 | Intégration Connect 4 et Loyinle, documentation finale, archive complète |

### Points à valider pour l'étape 6

1. Le patch `0.0.0.0` vous convient-il pour les trois jeux (il faudra l'appliquer aussi à Connect 4
   et Loyinle) ?
2. Souhaitez-vous que `/health` expose aussi **le dernier score** ou **le nombre de paniers** ?
   (utile pour un futur classement — je ne l'ajoute pas sans votre accord, cela touche au jeu)
3. Pour l'administration : mot de passe `amz2026` à changer dès la première connexion — OK ?
