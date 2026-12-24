# ÉTAPE 3 / 10 — Portail d'accueil et parcours de lancement

> **Statut : livré et testé — en attente de votre validation.**
> Étapes précédentes validées : 1 (architecture) et 2 (socle + registre + comptage 200/202).

---

## 1. Ce que fait le portail

`index.php` est maintenant la vraie page d'accueil. Elle est **générée depuis le registre** :
chaque machine de `data/machines.json` devient une carte (visuel, nom, description, IP, compteur).

```
┌─────────────────────────────────────────────────────────────────┐
│  AMZ GAME MANAGER · 192.168.1.202                               │
│                                                                  │
│  ARCADE MANAGEMENT SYSTEM · RÉSEAU LOCAL                         │
│  GAME CONTROL CENTER                                             │
│  Sélectionnez une machine pour lancer une partie…                │
│  3 machines actives · 0 partie aujourd'hui · 0 au total          │
├─────────────────────────────────────────────────────────────────┤
│  01 ARCADE CONNECT 4   02 ARCADE BASKET    03 ARCADE LOYINLE    │
│  [visuel]              [visuel]            [visuel]             │
│  ▶ Jouer  Réglages     ▶ Jouer  Réglages   ▶ Jouer  Réglages    │
│    Stats  Test           Stats  Test         Stats  Test        │
└─────────────────────────────────────────────────────────────────┘
```

- **▶ Jouer** → `http://<ip>/appsserver/?launch=<jeu>` (la machine visée prend le relais).
- **Test** → `launch.php?machine=<id>&test=1` : vérifie que l'application de jeu répond,
  **sans compter** de partie.
- **Réglages / Stats** : grisés tant que les pages des étapes 6 et 8 ne sont pas installées
  (aucun lien mort).
- `?mode=local` : les cartes ouvrent le parcours de **ce** serveur — pratique pour tester
  sur un seul PC avant de déployer sur les trois.

Ajouter une 4ᵉ machine dans le registre suffit : **la carte apparaît sans toucher au code**.

## 2. Le parcours complet, bout en bout

```
Portail (.202)  ──clic ARCADE BASKET──▶  http://192.168.1.200/appsserver/?launch=basket
                                               │  (index.php reconnaît le jeu)
                                               ▼
                                   views/nbplayers.php?gmname=arcade basket
                                               │  « 2 joueurs »
                                               ▼
                                   views/config.php?nbplayers=2&gmname=arcade basket
                                               │  pseudos + durée → START
                                               ▼
                                   POST /api/launch.php  ──▶  Electron :3000/api/data
                                               │
                          200/202 ────────────┴──────────── autre / silence
                             ▼                                     ▼
                     « PARTIE LANCÉE »                      « Partie non lancée »
                     compteur +1, retour auto                motif + code HTTP
```

### Vos écrans v2 sont conservés, pas réécrits

| Fichier | Origine | Modification |
|---|---|---|
| `views/nbplayers.php` | `views/nbplayers.html` (v2, validé) | `gmname` conservé dans les liens ; retour vers `../index.php` |
| `views/config.php` | `views/config.html` (v2, validé) | registre injecté par PHP ; formulaire utilisable sans JS ; champs `machineId` + `eventId` |
| `css/style.css`, `css/amz-theme.css`, `css/home2.css` | v2 | copiés tels quels |
| `js/config.js` | v2 | inchangé |
| `js/code.js` | v2 | seule la fin change : `sendData()` passe par le serveur, double-clic bloqué |
| `js/apiService.js` | v2 | **réécrit** : plus d'appel direct à Electron, tout passe par `/api/launch.php` |
| `js/game-registry.js` | v2 | supprimé : le registre vient de PHP (`window.AMZ_GAME_REGISTRY` reste compatible) |

> Les écrans gardent leur propre charte (bleu nuit). La charte AMZ v3 du portail sera
> harmonisée à l'étape 9 si vous le souhaitez — je ne l'ai pas touchée pour ne pas
> modifier une interface déjà validée.

## 3. Trois façons de lancer une partie

1. **Parcours normal** (JavaScript actif) : `views/config.php` → `js/apiService.js` →
   `POST /api/launch.php` → écran de résultat (code HTTP, latence, compteurs).
2. **Sans JavaScript** : le formulaire de `views/config.php` poste vers `launch.php`,
   qui rend une page de résultat en PHP pur. *Aucune fonction perdue.*
3. **Manuelle** : `launch.php?machine=basket` — utile pour l'exploitant (dépannage).

## 4. Tests exécutés

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | `GET /` | 3 cartes générées du registre | ✅ 3 cartes, 3 visuels `assets/images/web/*.jpg` |
| 2 | `GET /?launch=basket` | redirection vers la sélection des joueurs | ✅ `302 → views/nbplayers.php?gmname=arcade%20basket` |
| 3 | `GET /?launch=inconnu` | pas de boucle, retour portail | ✅ `302 → index.php` |
| 4 | `GET /?mode=local` | liens locaux | ✅ `views/nbplayers.php?gmname=…` |
| 5 | `views/nbplayers.php?gmname=…` | écran v2 intact | ✅ `200`, liens `config.php?nbplayers=N&gmname=…` |
| 6 | `views/config.php?nbplayers=2` | registre injecté, machine résolue | ✅ `machineId="basket"`, registre JSON présent, `action="../launch.php"` |
| 7 | POST `launch.php` (jeu 200) | partie comptée + page résultat | ✅ « Partie lancée », HTTP 200, compteurs 1/1/1 |
| 8 | POST `launch.php` (jeu 500) | refus affiché | ✅ « non comptée », HTTP 500 |
| 9 | `launch.php?machine=…&test=1` | test sans compter | ✅ « Liaison OK : HTTP 200 — la partie serait comptée » |
| 10 | `launch.php?machine=basket&test=1` | jeu absent | ✅ « Liaison impossible : Failed to connect… Timeout » |
| 11 | `POST /api/launch.php` | API inchangée | ✅ `counted: true`, compteur incrémenté |
| 12 | `GET /diagnostic.php` | installation saine | ✅ 13/14 (seul le coordinateur est orange) |

Machines de démonstration supprimées : le registre livré ne contient que **les 3 machines AMZ**.

## 5. Nouveaux fichiers de l'étape 3

| Fichier | Rôle |
|---|---|
| `index.php` | portail (réécrit complètement) |
| `launch.php` | lancement manuel + repli sans JavaScript + test de liaison |
| `api/lib/launch_service.php` | logique de lancement partagée (API JSON et page HTML) |
| `views/nbplayers.php`, `views/config.php` | écrans v2 conservés et raccordés |
| `js/apiService.js` | remplace l'appel direct à Electron |
| `js/code.js`, `js/config.js` | repris de la v2 |
| `css/style.css`, `css/amz-theme.css`, `css/home2.css` | charte des écrans de jeu |
| `css/theme.css` | +300 lignes : héros, grille des machines, bandeaux |

## 6. Ce qui reste à faire (rappel du plan)

| Étape | Contenu |
|---|---|
| 4 | Monitoring automatique toutes les 10 s : 🟢 vert / 🟠 orange / 🔴 rouge (règle D10 : un PC dont le jeu tourne n'est jamais rouge) |
| 5 | Sonde Electron `/health` + version et uptime du jeu |
| 6 | Administration : ajouter / modifier / supprimer / désactiver / tester une machine |
| 7 | API statistiques : périodes, par machine, série par jour et par heure |
| 8 | Page « Parties lancées » : total, aujourd'hui, semaine, mois, ACTUALISER, RÉINITIALISER |
| 9 | Tableau de bord général + harmonisation visuelle |
| 10 | Intégration Crazyshoot (Basket) : `/health` et lancement, documentation, archive finale |

## 7. Points à valider pour l'étape 3

1. La carte machine vous convient-elle (visuel, nom, IP:port, compteur, 4 boutons) ?
2. Faut-il **harmoniser** les écrans de jeu (sélection des joueurs / configuration)
   avec la charte AMZ v3, ou les laisser exactement tels qu'ils ont été validés ?
3. En fin de partie lancée, le retour automatique au portail se fait en **8 secondes** — correct ?
4. Souhaitez-vous un bouton **« Plein écran »** sur le portail (utile sur les bornes) ?
