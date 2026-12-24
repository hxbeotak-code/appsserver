# ÉTAPE 2 / 10 — Socle serveur + registre des machines

> **Statut : livré et testé — en attente de votre validation.**
> Précédent : étape 1 validée (coordinateur `.202`, mode hybride, reset non destructif, mot de passe `amz2026`).

---

## 1. Ce qui est maintenant en place

Le portail ne contient **plus aucune machine codée en dur**. Toutes les machines vivent dans un fichier
de registre unique, lu et écrit par une API REST. Ajouter une machine ne demandera **aucune modification de code**.

| Brique | Fichier | Rôle |
|---|---|---|
| Registre | `data/machines.json` | Les 3 machines + réglages + coordinateur |
| API registre | `api/registry.php` | Lire / ajouter / modifier / supprimer / régler |
| API session | `api/auth.php` | Connexion admin (`amz2026`, à changer) |
| API identité | `api/version.php` | Sonde « PC allumé + portail installé » (base du monitoring) |
| API diagnostic | `api/config-check.php` | 13 contrôles d'installation, visibles en 1 clic |
| Stockage | `api/lib/store.php` | JSON atomique + `flock` : aucune écriture concurrente perdue |
| Client JS | `js/api.js` | Couche unique utilisée par toutes les pages suivantes |
| Gabarit | `partials/layout.php` | En-tête, navigation auto (n'affiche que les pages existantes) |
| Page | `diagnostic.php` | Écran de vérification lisible par l'exploitant |
| Thème | `css/theme.css` | Charte AMZ (néon sombre, responsive, zéro ressource externe) |

### Autonomie des URL
`api/registry.php` calcule et renvoie pour chaque machine :

```
portalUrl       http://192.168.1.202/appsserver/
launchUrl       http://192.168.1.202/appsserver/?launch=basket     ← entrée directe du portail
adminUrl        http://192.168.1.202/appsserver/admin.php
statsUrl        http://192.168.1.202/appsserver/stats.php
serverProbeUrl  http://192.168.1.202/appsserver/api/version.php     ← sonde XAMPP
electronUrl     http://192.168.1.202:3000/health                    ← sonde Electron
isCentral       true
```

Le navigateur ne devine plus jamais une adresse : tout vient du registre. **Changer une IP = 1 formulaire**, pas une ligne de JavaScript.

---

## 2. Validation des données (testée)

Champs contrôlés côté serveur — un formulaire invalide est refusé en `422` avec le détail par champ :

```json
{
  "ok": false,
  "error": "Formulaire incomplet",
  "fields": {
    "name": "Le nom doit contenir au moins 2 caractères",
    "electronPort": "Le port doit être compris entre 1 et 65535",
    "color": "Couleur attendue au format #RRGGBB"
  }
}
```

Contrôles : nom (2–60 car.), identifiant unique, IPv4 ou nom de machine, port 1–65535,
chemin d'application (`/appsserver/`), chemin d'image (pas de `..`), couleur `#RRGGBB`, ordre d'affichage.

---

## 3. Résultats des tests réels (PHP 8.3, exécutés)

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | `GET /api/version.php` | identité serveur | ✅ `version 3.0.0`, `php 8.3.9`, `registryOk: true`, 3 machines |
| 2 | `GET /api/registry.php` | registre + URL calculées | ✅ 3 machines, `meta.dataWritable: true`, `isCentral` correct sur Basket |
| 3 | `POST /api/registry.php` sans session | refus | ✅ `HTTP 401` « Authentification administrateur requise » |
| 4 | `POST /api/auth.php` mauvais mot de passe | refus | ✅ `HTTP 401` |
| 5 | `POST /api/auth.php` `amz2026` | session ouverte | ✅ `authenticated: true`, avertissement « mot de passe par défaut » |
| 6 | Ajout machine invalide | `422` + champs | ✅ 3 erreurs de champ remontées |
| 7 | Ajout machine valide (`Arcade Hockey`, `.210`) | `201` + id auto | ✅ id `arcade-hockey`, URL complètes générées |
| 8 | Ajout du même nom | conflit | ✅ `422` « L'identifiant existe déjà » |
| 9 | `PUT ?id=arcade-hockey` IP `.222` port `3050` | mise à jour | ✅ `electronUrl → http://192.168.1.222:3050/health` |
| 10 | `DELETE ?id=arcade-hockey` | suppression + journal | ✅ retiré, trace horodatée conservée |
| 11 | `POST ?action=settings` | réglages persistés | ✅ coordinateur normalisé en `…/appsserver/` |
| 12 | `GET /api/config-check.php` | diagnostic complet | ✅ 12/13 OK, 1 avertissement attendu (coordinateur absent de mon réseau de test) |

Les fichiers de test ont été retirés : le registre livré contient exactement les **3 machines réelles**.

---

## 4. Comment vérifier de votre côté

### A. Dans l'aperçu (serveur de test ici)
1. Ouvrez l'aperçu du serveur puis l'adresse `/diagnostic.php`.
2. La page affiche les 13 contrôles, le registre et l'état de connexion.
3. Mot de passe : `amz2026` → la pastille passe en vert « connecté ».

### B. Sur les PC d'arcade (après copie du dossier)
```
http://192.168.1.200/appsserver/diagnostic.php
http://192.168.1.202/appsserver/diagnostic.php
http://192.168.1.205/appsserver/diagnostic.php
```
Attendu : 12 contrôles verts + « Coordinateur joignable » vert sur `.200` et `.205`
(sur le `.202` lui-même, cette ligne peut rester orange : il **est** le coordinateur).

### C. Ce qui doit rester orange/rouge aujourd'hui
- « Coordinateur joignable » : orange tant que le `.202` n'est pas allumé avec la v3.
- « IP(s) locale(s) » : peut être orange sous Windows (normal, sans effet).

---

## 5. Détails d'implémentation notables

- **Écritures sûres** : `flock` exclusif + fichier temporaire + `rename()`. Une coupure de courant
  pendant une écriture ne peut pas produire un `machines.json` tronqué (risque n°1 avec un simple `file_put_contents`).
- **CORS restreint** : seules les origines IP privées / localhost sont acceptées (requis pour que les
  serveurs s'interrogent entre eux, et pour que le portail d'une machine appelle l'API d'une autre).
- **Anti-bruteforce** : 8 échecs de mot de passe → blocage 60 s.
- **Suppressions journalisées** : une machine supprimée est archivée dans `data/deleted-machines.json`
  (200 dernières) — utile en cas de fausse manipulation en salle.
- **`data/` protégé** par `.htaccess` (Apache 2.2 et 2.4) : `machines.json` n'est pas téléchargeable directement.
- **Aucune dépendance externe** : ni CDN, ni npm. Le réseau des salles n'a pas besoin d'Internet.

---

## 6. Points à valider avant l'étape 3

1. La liste des champs d'une machine vous convient-elle (nom, nom court, description, IP, port Electron,
   chemin d'app, image, couleur, ordre, actif) ?
2. Souhaitez-vous **un champ « salle/zone »** (ex. « Salle 1 », « Salle 2 ») pour le tableau de bord ? *(je peux l'ajouter maintenant)*
3. Le nom affiché doit-il être en majuscules (comme aujourd'hui : `ARCADE BASKET`) ou tel que saisi ?
4. Confirmez-vous l'accès diagnostic **sans mot de passe** en lecture (les modifications, elles, restent protégées) ?

Après votre « OK », je livre l'**étape 3 : portail d'accueil** — la grille d'icônes générée depuis ce registre,
avec redirection vers `http://<ip>/appsserver/?launch=<jeu>`.

---

## 7. Correctif 2.1 — affichage des 13 contrôles (04/12/2026)

**Symptôme signalé :** la page `diagnostic.php` s'ouvre mais la liste des 13 contrôles n'apparaît pas.

**Cause réelle :** la page construisait son contenu en JavaScript via `fetch()` vers `/api/`.
Dans un cadre d'aperçu isolé (ou sur un poste dont le navigateur/pare-feu bloque les requêtes XHR),
les appels n'arrivent jamais au serveur — la page reste sur « Chargement… ». Les journaux du serveur
le confirment : `GET /diagnostic.php → 200`, puis **aucune** requête vers `/api/`.

**Correctif :** la page est désormais **rendue intégralement par PHP**. Le JavaScript n'est plus
qu'une amélioration facultative.

| Fichier | Changement |
|---|---|
| `api/lib/diagnostics.php` | **nouveau** — les 13 contrôles, une seule source de vérité |
| `api/config-check.php` | utilise la lib partagée (JSON inchangé) |
| `diagnostic.php` | rendu 100 % côté serveur : contrôles, registre, état de session |
| `login.php` | **nouveau** — connexion par formulaire HTML classique (sans JavaScript), anti-redirection ouverte, déconnexion |

**Bénéfice pour les salles de jeu :** le diagnostic reste consultable sur un poste verrouillé,
sans JavaScript, avec un navigateur ancien. C'est aussi la règle de conception retenue pour
toutes les étapes suivantes : *PHP affiche, JavaScript enrichit*.

**Tests après correctif :** 13 contrôles dans le HTML brut (12 OK + 1 avertissement coordinateur),
connexion `amz2026` → `302` vers `diagnostic.php`, mauvais mot de passe → message d'erreur,
`redirect=http://evil.com` → redirigé vers `index.php` (refus).

---

## 8. Révision 2.2 — visuels de l'ancien dépôt + nouvelle règle de comptage (04/12/2026)

### 8.1 Images de jeux reprises du dépôt `appsserver`

Les 6 fichiers de `assets/images/` du dépôt GitHub ont été importés **tels quels**, plus une
version optimisée pour l'affichage en grille (900×900, ~100 Ko) et une version large (1280 px) :

| Fichier d'origine | Taille d'origine | Version carte | Utilisé pour |
|---|---|---|---|
| `connectf00.png` | 600×600 | `web/connectf00-card.jpg` | **ARCADE CONNECT 4** |
| `Connectfour01.jpg` | 750×1000 | `web/Connectfour01-card.jpg` | alternative (cabine complète) |
| `basket00.jpg` | 7653×3974 (2 Mo) | `web/basket00-card.jpg` | **ARCADE BASKET** |
| `basket02.jpg` | 8762×4860 (1,9 Mo) | `web/basket02-card.jpg` | alternative |
| `loyinle01.webp` | 1280×720 | `web/loyinle01-card.jpg` | **ARCADE LOYINLE** (photo de la machine réelle) |
| `loyinle00.jpg` | 225×225 | `web/loyinle00-card.jpg` | alternative (visuel stock, basse résolution) |

> Les originaux restent dans `assets/images/` : rien n'est supprimé. Le registre contient
> `image` (utilisée à l'écran) et `imageOriginal` (référence). Le choix se change en une ligne
> dans l'administration (étape 6) ou dans `data/machines.json`.
> Une vignette a été ajoutée à côté de chaque machine dans `diagnostic.php` pour vérifier
> d'un coup d'œil que les visuels se chargent bien.

### 8.2 Nouvelle règle : 200 ou 202 = partie comptée

La fin de partie n'est **plus** utilisée. Le comptage est déplacé côté serveur PHP :

```
Navigateur (sélection des joueurs)
        │  POST /api/launch.php  { machineId, payload:{pseudo1..pseudo4, duration} }
        ▼
   Serveur XAMPP  ──curl POST──▶  http://<ip>:3000/api/data   (application Electron)
        │                                │
        │◀──────── code HTTP ────────────┘
        │
        ├── 200 ou 202 → partie comptée (games.json + total + période + machine)
        └── autre / pas de réponse → NON comptée (consignée dans `attempts`)
```

**Pourquoi c'est mieux que `sendData()` depuis le navigateur :**
- le comptage ne peut pas être contourné (le navigateur ne décide de rien) ;
- plus aucun problème de CORS avec Electron ;
- le code HTTP réel est conservé (`httpCode`, `latencyMs`), donc on peut prouver un lancement ;
- un lancement refusé n'est jamais compté comme une partie.

### 8.3 Tests réels exécutés (simulateur Electron, ports 3000-3005)

| Réponse du jeu | Attendu | Obtenu |
|---|---|---|
| `200 OK` | comptée | ✅ `counted: true`, total 1 |
| `202 Accepted` | comptée | ✅ `counted: true` |
| `204 No Content` | non comptée | ✅ `counted: false` |
| `404` | non comptée | ✅ `counted: false` — « a répondu HTTP 404 » |
| `500` | non comptée | ✅ `counted: false` — « a répondu HTTP 500 » |
| aucune réponse (timeout 1,2 s) | non comptée | ✅ `counted: false` — « Application de jeu injoignable » |
| même `eventId` renvoyé 2× | 1 seule partie | ✅ 2ᵉ appel `duplicate: true` |
| `?action=test` | rien de compté | ✅ `counted: false`, `accepted: true` |
| joueurs transmis | comptés | ✅ `players: 2`, `duration: 90` |
| vérification du fichier | totaux cohérents | ✅ `totals.all`, `byMachine`, `periods[date].byHour` |

Les machines de test ont été retirées : le registre livré ne contient que les **3 machines AMZ**.

### 8.4 Nouveaux fichiers

| Fichier | Rôle |
|---|---|
| `api/launch.php` | Relais + comptage 200/202 + test à blanc + historique récent |
| `api/lib/stats_model.php` | Écriture atomique des compteurs, dédoublonnage, réinitialisation non destructive |
| `assets/images/` + `assets/images/web/` | Visuels d'origine et versions optimisées |
| `data/machines.json` | Champs `gameTitle`, `launchPath`, `imageOriginal`, `imageLibrary`, bloc `counters` |

### 8.5 Conséquence sur les étapes suivantes

- **Étape 3 (portail)** : la vignette de chaque machine vient du registre ; le bouton « Lancer »
  passe par `/api/launch.php` et affiche le code HTTP reçu.
- **Étape 7** : API d'agrégation (périodes, par machine, série par jour et par heure).
- **Étape 8** : page « Parties lancées » avec ACTUALISER / RÉINITIALISER (réinitialisation non destructive).
