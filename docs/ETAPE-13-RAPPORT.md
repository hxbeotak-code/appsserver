# Étape 13 — Mode grand événement

**Date** : 11/12/2026 · **Demande** : « Dans ces événements où il y a du monde,
l'app Electron doit pouvoir être lancée et relancée rapidement. Ce mode est
choisi une fois pour de bon sur le game manager et envoyé à l'app Electron ainsi
que le temps par défaut pour un tour. Plus besoin de mettre les noms des
joueurs : ce sera PLAYER 1 à PLAYER 4. Avec un bouton connecté à l'Arduino, on
choisit le nombre de joueurs, puis START lance la partie. Les parties jouées sont
sauvegardées dans l'app Electron, et le game manager les récupère et les
affiche. »

Guides : [`EVENEMENT.md`](EVENEMENT.md) (côté portail) et
`crazyshootUI/docs/MODE-EVENEMENT.md` (côté borne, livré avec le correctif).

---

## 1. Décisions prises avec vous

| Point | Choix retenu |
|---|---|
| Portée du réglage | **par machine** (une borne peut rester en mode normal) |
| Premier appui sur JOUEURS | affiche « CHOISIR NOMBRE DE JOUEURS », **START reste inactif** ; les appuis suivants incrémentent et arment START |
| Récupération des parties | **automatique** à l'ouverture de la page Événement **et** bouton de récupération forcée |
| Bouton nombre de joueurs | broche **7** (`#define btnPlayers 7`, modifiable en tête du sketch) |

Décision tracée : **D31**.

## 2. Ce qui a été livré

### Côté application de jeu (dépôt `crazyshoot`)

Correctif autonome `patch-crazyshoot-evenement.js` :

- `crazyshootUI/amz-event.js` — magasin local (`amz-event-config.json`,
  `amz-event-games.json`) + routes `/api/event/config`, `/api/event/games`,
  `/api/event/summary`, `/api/event/game`, `/api/event/reset` ;
- `crazyshootUI/renderer/js/amz-event-machine.js` — les trois états
  (idle / selecting / playing), sans DOM ni port série ;
- écran « MODE GRAND ÉVÉNEMENT » dans `index.html` + styles ;
- `renderer.js` : démarrage en mode événement, messages `pb` / `st`, enregistrement
  en fin de partie, réarmement de l'Arduino ;
- `main.js` / `server.js` : magasin, IPC, montage des routes ;
- sketch Arduino : bouton JOUEURS (broche 7), verrou `b0`/`b1`, `ledFlash()`.

### Côté game manager

| Fichier | Apport |
|---|---|
| `api/lib/event_model.php` | nouveau : configuration, envoi, récupération, rapport |
| `api/lib/registry_model.php` | `eventMode` + `eventTurnSeconds` par machine |
| `admin.php` | champs dans la fiche, envoi automatique après enregistrement, carte « Mode grand événement » |
| `evenement.php` | nouvelle page : chiffres, machines, dernières parties |
| `launch.php` | `?event=1` : prépare la borne **sans compter de partie** |
| `index.php` | badge « événement · 30 s » et bouton « Mode événement » |
| `api/lib/launch_service.php` | un lancement normal transmet aussi le mode |
| `api/lib/diagnostics.php` | contrôle « Mode grand événement » |
| `partials/layout.php`, `css/theme.css` | entrée de menu, styles |

## 3. Le parcours du joueur

```
JOUEURS  →  « CHOISIR NOMBRE DE JOUEURS »  →  appuis suivants 1→2→3→4→1
         →  START s'allume  →  START  →  partie  →  boutons inactifs
         →  fin  →  partie enregistrée  →  JOUEURS redevient actif
```

Le premier appui **n'arme pas** START : il faut avoir incrémenté au moins une
fois. Après une partie, START reste inactif tant que JOUEURS n'a pas été pressé.

## 4. Vérifications

| Série | Résultat |
|---|---|
| Machine à états (10 vérifications) | 10/10 |
| Magasin + routes HTTP de l'application (15 vérifications) | 15/15 |
| Renderer réel exécuté dans une DOM simulée (23 vérifications) | 23/23 |
| Bout en bout portail ↔ application : envoi de la config (25 s/tour), enregistrement de 2 parties, récupération automatique et forcée, désactivation | OK |
| Aucune partie comptée par un envoi de mode | 0 partie |
| Pages portail, tableau de bord, statistiques, administration, événement, diagnostic | HTTP 200 |
| Correctif rejoué sur un dépôt vierge | fichiers identiques au développement |
| Correctif relancé sur un dépôt déjà corrigé | refus explicite, aucun fichier touché |

## 5. Reste à faire

- Tarifs des parties (reporté, montants en FCFA).
- Vérifier sur la vraie borne : rebond des boutons, longueur du compte à rebours,
  éventuel réglage du nombre maximum de joueurs.
