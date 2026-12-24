# AMZ GAME MANAGER — V3
## Étape 1 / 10 — Architecture générale, plan de livraison et arborescence

> **Statut : à valider avant de passer à l'étape 2.**
> Ce document est le contrat de référence du projet. Les étapes suivantes s'y conforment.

---

## 1. Décisions actées

| # | Décision | Conséquence technique |
|---|----------|----------------------|
| 1 | Le registre des machines n'est **plus codé en dur** dans `game-registry.js` | Il devient une donnée : `data/machines.json`, éditable depuis l'interface |
| 2 | Un serveur central provisoire (coordinateur) = **192.168.1.202** (PC Basket) | Tous les compteurs officiels y sont écrits |
| 3 | Chaque machine garde **son** XAMPP + **son** Electron | Le portail est identique partout ; les autres serveurs lisent le coordinateur |
| 4 | Indicateur **vert / orange / rouge** automatique, rafraîchi toutes les **10 s** | Sonde HTTP côté PHP (pas de ping ICMP, bloqué par les pare-feu Windows) |
| 5 | **(révisé le 04/12)** Une partie est comptée quand **l'application de jeu accepte la configuration et répond HTTP 200 ou 202**. La fin de partie n'est plus utilisée. | `POST /api/launch.php` relaie la configuration à Electron, lit le code HTTP réel et compte seulement 200/202 |
| 6 | `localStorage` conservé pour les **préférences / filtres / cache**, pas pour les compteurs officiels | Compteurs = serveur (JSON + verrou d'écriture) |
| 7 | **Réinitialisation = nouveau point de départ** (`resetAt`), pas de destruction des données | Historique conservé, consultable via `includeHistory` |
| 8 | Le backend est en **PHP 8** (XAMPP, comme l'existant v2) | Aucune dépendance à installer sur les 3 PC |
| 9 | Les visuels viennent de l'ancien `assets/images` (dépôt `appsserver`) | Originaux conservés + versions optimisées `assets/images/web/*-card.jpg` (900 px, ~100 Ko) |

---

## 2. Les 10 étapes de livraison (une validation par étape)

| Étape | Contenu | Livrable concret | État |
|-------|---------|------------------|------|
| **1** | Architecture, modèle de données, contrat d'API, arborescence | ce document + squelette du projet | **en cours de validation** |
| **2** | Socle serveur + registre central `machines.json` (lecture, CRUD, verrou) | `api/*.php`, `data/machines.json` | à venir |
| **3** | Portail d'accueil dynamique (une icône par machine, généré depuis le registre) | `index.php` + `js/portal.js` | à venir |
| **4** | Monitoring LAN automatique : sonde serveur + badge vert/orange/rouge toutes les 10 s | `api/health.php`, `js/monitor.js` | à venir |
| **5** | Surveillance Electron : endpoint `/health` de référence + sonde dédiée | `electron/health-server.js`, sonde `:3000` | à venir |
| **6** | Interface d'administration (ajouter / modifier / désactiver / supprimer / tester) | `admin.php` + `js/admin.js` | à venir |
| **7** | API statistiques : agrégations par période, par machine, historique, export (l'**enregistrement des lancements** est déjà livré en 2.2) | `api/stats.php` | à venir |
| **8** | Page statistiques : total, aujourd'hui, semaine, mois, par machine, historique, ACTUALISER / RÉINITIALISER | `stats.php` + `js/stats.js` | à venir |
| **9** | Tableau de bord général du parc (état + stats + alertes, une seule vue) | `dashboard.php` + `js/dashboard.js` | à venir |
| **10** | Intégration Crazyshoot (Basket) : détection de fin de partie + `/health`, mode dégradé, doc d'installation, ZIP final | `electron/*`, `docs/INSTALLATION.md`, `appsserver-v3.zip` | à venir |

Chaque étape est **livrée testable** : je ne passe à la suivante qu'après votre « OK ».

---

## 3. Vue d'ensemble

```
                        ┌──────────────────────────────┐
   Navigateur LAN ─────▶ │  http://192.168.1.XXX/appsserver/  │
   (PC, tablette, tel.)  └───────────────┬──────────────┘
                                         │
              ┌──────────────────────────┼───────────────────────────┐
              ▼                          ▼                           ▼
      PC CONNECT4 192.168.1.200   PC BASKET 192.168.1.202      PC LOYINLE 192.168.1.205
      XAMPP + Electron :3000      XAMPP + Electron :3000       XAMPP + Electron :3000
      (portail complet)           (portail + COORDINATEUR)     (portail complet)
                                         │
                                         │  data/machines.json  (registre)
                                         │  data/games.json     (compteurs + historique)
                                         ▼
                              ┌─────────────────────────┐
                              │  API REST PHP /api/...  │  ← source de vérité
                              └─────────────────────────┘
```

**Principe de lecture/écriture :**
- **Lecture** du registre et des stats : chaque PC lit d'abord son propre fichier local ; si `centralMode = "follower"`, il interroge le coordinateur (`192.168.1.202`).
- **Écriture** des parties : toujours vers le coordinateur (il tient le verrou `flock`). Si le coordinateur est injoignable, l'événement est **mis en file locale** (`data/queue-local.json`) puis renvoyé automatiquement à son retour : **aucune partie perdue**.
- Chaque PC reste **autonome** : si le coordinateur est éteint, le portail et le monitoring local continuent de fonctionner (seuls les compteurs consolidés attendent).

---

## 4. Modèle de données

### 4.1 `data/machines.json` — registre unique

```json
{
  "version": 3,
  "updatedAt": "2026-12-04T17:00:00+01:00",
  "central": {
    "baseUrl": "http://192.168.1.202/appsserver/",
    "mode": "hybrid"
  },
  "settings": {
    "monitorIntervalMs": 10000,
    "healthTimeoutMs": 2500,
    "electronPort": 3000,
    "healthPath": "/health"
  },
  "machines": [
    {
      "id": "connect4",
      "name": "ARCADE CONNECT 4",
      "shortName": "Connect 4",
      "description": "Puissance 4 arcade — partie 1 contre 1 ou contre l'IA.",
      "ip": "192.168.1.200",
      "appPath": "/appsserver/",
      "electronPort": 3000,
      "healthPath": "/health",
      "image": "assets/images/connect4.png",
      "color": "#2ee6a8",
      "enabled": true,
      "order": 1,
      "gameId": "connect4"
    },
    {
      "id": "basket",
      "name": "ARCADE BASKET",
      "shortName": "Basket",
      "description": "Crazyshoot — basket arcade temps réel.",
      "ip": "192.168.1.202",
      "appPath": "/appsserver/",
      "electronPort": 3000,
      "healthPath": "/health",
      "image": "assets/images/basket.png",
      "color": "#ff8a3d",
      "enabled": true,
      "order": 2,
      "gameId": "basket"
    },
    {
      "id": "loyinle",
      "name": "ARCADE LOYINLE",
      "shortName": "Loyinle",
      "description": "Loyinlé — jeu de stratégie traditionnel.",
      "ip": "192.168.1.205",
      "appPath": "/appsserver/",
      "electronPort": 3000,
      "healthPath": "/health",
      "image": "assets/images/loyinle.png",
      "color": "#7c9dff",
      "enabled": true,
      "order": 3,
      "gameId": "loyinle"
    }
  ]
}
```

**Ajouter une machine = ajouter un objet ici (ou 1 formulaire dans l'admin). Zéro ligne de code à modifier.**
`enabled: false` = la machine reste visible mais grisée / exclue du monitoring et des stats.

### 4.2 `data/games.json` — compteurs de parties lancées

```json
{
  "version": 3,
  "counting": {
    "rule": "electron_http_200_202",
    "accepted": [200, 202],
    "label": "Partie comptée = configuration acceptée par l'application de jeu (HTTP 200 ou 202)."
  },
  "resetAt": "2026-12-01T00:00:00+01:00",
  "lastEventAt": "2026-12-04T18:00:00+01:00",
  "totals": { "all": 148, "byMachine": { "basket": 80, "connect4": 68 } },
  "periods": {
    "2026-12-04": { "total": 12, "byMachine": { "basket": 7, "connect4": 5 }, "byHour": { "18": 4 } }
  },
  "events": [
    {
      "id": "evt_20261204_180000_a1f3c9",
      "machineId": "basket",
      "gameId": "basket",
      "gameTitle": "arcade basket",
      "ip": "192.168.1.202",
      "httpCode": 202,
      "latencyMs": 34,
      "players": 2,
      "duration": 90,
      "at": "2026-12-04T18:00:00+01:00",
      "source": "192.168.1.205",
      "counted": true
    }
  ],
  "attempts": [
    { "machineId": "loyinle", "httpCode": 500, "error": null, "at": "2026-12-04T17:58:00+01:00", "counted": false }
  ],
  "seenEventIds": ["evt_20261204_180000_a1f3c9"],
  "resets": [ { "at": "2026-12-01T00:00:00+01:00", "by": "admin", "totalAtReset": 96 } ]
}
```

Règles de comptage (verrouillées) :

1. **Seuls HTTP 200 et 202 comptent.** Un 204, un 301/302, un 400/404/500 ou une absence de réponse ne comptent pas.
2. Le comptage se fait **côté serveur PHP**, jamais dans le navigateur : le portail ne peut pas « gonfler » le compteur.
3. `attempts` conserve les lancements refusés (300 derniers) pour diagnostiquer un jeu qui ne démarre pas — ils n'entrent pas dans les totaux.
4. Un `eventId` déjà vu est ignoré (`duplicate: true`) ; un lancement identique dans les 5 s est aussi ignoré (double-clic, rafraîchissement).
5. `resets` = journal des réinitialisations : rien n'est effacé, `resetAt` devient la nouvelle origine.
6. `events` est plafonné à 5 000 entrées, le reste part dans `data/games-archive.json`.

## 5. Contrat d'API (figé à l'étape 1)

Base : `http://<ip>/appsserver/api/` — réponses JSON, `Content-Type: application/json`, codes HTTP standards.

### Registre / monitoring
| Méthode | Endpoint | Rôle |
|---|---|---|
| `GET` | `/api/registry.php` | Registre complet (machines + settings + central) |
| `POST` | `/api/registry.php` | Ajouter une machine |
| `PUT` | `/api/registry.php?id=…` | Modifier une machine (dont l'IP) |
| `DELETE` | `/api/registry.php?id=…` | Supprimer une machine |
| `GET` | `/api/health.php?ids=all` | Sonde toutes les machines → état + latence + Electron |
| `GET` | `/api/health.php?id=basket` | Sonde une machine (bouton « Tester » de l'admin) |
| `GET` | `/api/probe.php?url=…` | Test ponctuel d'une URL arbitraire (CORS by-pass, admin) |
| `GET` | `/api/version.php` | Version du serveur + coordinateur détecté |

### Statistiques
| Méthode | Endpoint | Rôle |
|---|---|---|
| `POST` | `/api/launch.php` | **Lance un jeu et compte la partie si Electron répond 200/202** |
| `POST` | `/api/launch.php?action=test` | Teste la liaison avec le jeu sans compter |
| `GET` | `/api/launch.php?action=recent` | 20 derniers lancements + 20 derniers refus |
| `GET` | `/api/stats.php?from=…&to=…` | Totaux période + aujourd'hui/semaine/mois + par machine + série quotidienne (étape 7) |
| `POST` | `/api/stats.php?action=reset` | Réinitialisation non destructive (étape 7) |

### Diagnostic
| Méthode | Endpoint | Rôle |
|---|---|---|
| `GET` | `/api/config-check.php` | Dossiers inscriptibles, extension `curl`, `flock`, port 3000, heure système |

---

## 6. Logique des indicateurs (figée)

| Badge | Signification | Calcul |
|---|---|---|
| 🟢 **VERT** | Machine OK **et** jeu opérationnel | `GET http://ip/appsserver/api/version.php` répond **et** `GET http://ip:3000/health` répond `status:"ok"` |
| 🟠 **ORANGE** | Machine joignable, Electron indisponible | XAMPP répond, `:3000/health` échoue ou répond `status != ok` |
| 🔴 **ROUGE** | Machine injoignable | XAMPP ne répond pas dans `healthTimeoutMs` |
| ⚪ **GRIS** | Machine désactivée | `enabled: false` |

Informations affichées par sonde : `latencyMs`, `httpCode`, `electronVersion`, `uptimeSec`, `lastGameAt`, `checkedAt`.
Une machine **ROUGE depuis > 3 sondes** passe en alerte sur le tableau de bord (anti-faux-positif réseau).

---

## 7. Arborescence cible (créée à cette étape)

```
appsserver/                      ← contenu à copier dans C:\xampp\htdocs\appsserver
├── index.php                    portail (étape 3)
├── dashboard.php                tableau de bord (étape 9)
├── stats.php                    statistiques (étape 8)
├── admin.php                    administration (étape 6)
├── api/
│   ├── registry.php             étape 2
│   ├── health.php               étape 4
│   ├── probe.php                étape 4
│   ├── stats.php                étape 7
│   ├── version.php              étape 2
│   ├── config-check.php         étape 2
│   └── lib/                     helpers PHP partagés (JSON, verrou, HTTP, CORS)
├── js/
│   ├── app-shell.js             navigation, thème, préférences localStorage
│   ├── portal.js                étape 3
│   ├── monitor.js               étape 4
│   ├── admin.js                 étape 6
│   ├── stats.js                 étape 8
│   └── dashboard.js             étape 9
├── css/                         thème AMZ (néon sombre, responsive)
├── assets/images/               visuels des jeux
├── data/
│   ├── machines.json            registre (étape 2)
│   ├── games.json               compteurs (étape 7)
│   └── queue-local.json         file d'attente hors-ligne (étape 7)
├── electron/
│   ├── health-server.js         serveur /health de référence (étape 5)
│   └── amz-tracker.js           module d'événements à inclure dans les jeux (étape 10)
├── docs/
│   ├── ETAPE-01-ARCHITECTURE.md ← ce document
│   ├── INSTALLATION.md          étape 10
│   └── INTEGRATION-JEU.md       étape 10
└── tools/
    └── preview-server.js        serveur Node de prévisualisation (hors production)
```

> `tools/preview-server.js` n'est **pas** installé sur les PC d'arcade : il me permet de vous montrer les écrans en direct ici (aperçu navigateur) alors que XAMPP/PHP n'existe pas dans mon environnement. Le code livré reste du PHP pour XAMPP.

---

## 8. Contraintes de sécurité et d'exploitation

1. **Réseau local uniquement** : l'API refuse toute requête dont l'`Origin` n'est pas une IP privée (10/8, 172.16/12, 192.168/16) ou l'hôte local — configurable.
2. **Admin protégé** : mot de passe unique stocké haché (`data/auth.json`), session PHP, sinon `admin.php` redirige vers un écran de connexion. Écritures = `POST` uniquement.
3. **Écritures atomiques** : `flock` exclusif + écriture dans un fichier temporaire puis `rename()` → jamaisde JSON tronqué si le PC s'éteint.
4. **Aucune dépendance externe** : pas de CDN, pas de npm côté production (le réseau des salles de jeu est souvent hors Internet).
5. **Sauvegarde** : bouton « Exporter » (JSON) sur chaque page de données, avant toute réinitialisation.

---

## 9. Ce que je ne peux pas vérifier depuis ma session (à tester sur le LAN)

- Joignabilité réelle des 3 PC et du port `3000` (pare-feu Windows, CORS Electron).
- Rendu sur les écrans d'arcade physiques (résolutions cibles 1024×768 et 1920×1080).
- Le point d'accroche exact de « fin de partie » dans **Crazyshoot** : j'ai besoin du ZIP du dépôt (étape 10) ou j'utiliserai un mode générique documenté (`window.AMZ.finishGame()`).

---

## 10. Validation attendue pour l'étape 1

Merci de confirmer (ou corriger) ces 4 points, qui conditionnent la suite :

1. **Coordinateur** = PC Basket `192.168.1.202` — OK ?
2. **Modèle « hybride »** (chaque PC autonome + file d'attente locale si le coordinateur tombe) — OK ?
3. **Réinitialisation non destructive** (nouvelle origine `resetAt`, historique gardé) — OK ?
4. **Admin protégé par mot de passe** — OK, et quel mot de passe initial souhaitez-vous (ou je mets `amz2026` à changer à la 1ʳᵉ connexion) ?
