# ÉTAPE 4 / 10 — Supervision automatique du parc

> **Statut : livré et testé — en attente de votre validation.**
> Étapes validées : 1, 2, 3. Décisions appliquées : D9/D10 (« le jeu fait foi »), D11 (écrans v2 conservés).

---

## 1. Ce qui a changé pour vous

Le portail n'affiche plus « supervision à venir » : **chaque carte porte l'état réel de sa machine**,
et cet état se met à jour tout seul toutes les 10 secondes, sans recharger la page.

```
┌──────────────────────────────────────────────────────────────┐
│  ARCADE BASKET         ● en ligne            34 ms          │
│  [visuel]                                                    │
│  ▶ Jouer  Réglages  Stats  Test                              │
│  192.168.1.202:3000 · 128 parties · portail ✓ / jeu ✓        │
└──────────────────────────────────────────────────────────────┘
```

Et un panneau **Supervision du parc** résume le parc :

| Opérationnelles | Jeu seul | Portail seul | Hors service |
|---|---|---|---|
| 🟢 2 | 🟢 1 | 🟠 0 | 🔴 0 |

---

## 2. La règle d'état (celle que vous avez validée)

| Portail XAMPP | Application de jeu | État affiché | Comptage |
|---|---|---|---|
| répond | répond | 🟢 **Opérationnelle** | oui (200/202) |
| **absent** | **répond** | 🟢 **Jeu actif — portail non installé** | **oui** |
| répond | muet | 🟠 **Portail seul** | non |
| muet | muet | 🔴 **Hors service** | non |
| machine désactivée | — | ⚪ **Désactivée** | non |

**Alerte** : une machine 🔴 pendant **3 vérifications consécutives** déclenche un bandeau rouge en haut
du portail et une bordure rouge sur sa carte. Elle disparaît dès que la machine répond à nouveau.
C'est ce qui évite de crier au loup pour une coupure Wi-Fi de 10 secondes.

---

## 3. Comment les sondes sont faites (et pourquoi)

| Sonde | Adresse | Ce qu'elle prouve |
|---|---|---|
| Portail | `http://<ip>[:port]/appsserver/api/version.php` | le PC est allumé **et** le portail est installé |
| Jeu | `http://<ip>:3000/health` | l'application de jeu tourne vraiment |

- **Aucun ping ICMP** : il est bloqué par le pare-feu Windows par défaut. Tout passe en HTTP.
- **Sondes en parallèle** (`curl_multi`) : 7 machines = **1,5 s** au total, pas 10 s.
- **Cache de 5 s** : que 3 navigateurs ou 30 tablettes consultent le portail, les PC d'arcade ne
  reçoivent pas 30 requêtes par cycle de 10 s.
- **Délai adaptatif** : le rendu de la page accepte 1,2 s (cache 15 s) pour rester rapide ; l'API de
  supervision utilise le délai complet de 2,5 s.
- **Côté navigateur** : la boucle s'arrête si l'onglet est masqué (`document.hidden`) — utile sur un
  PC d'arcade qui reste allumé 12 h par jour.

---

## 4. Fichiers livrés

| Fichier | Rôle |
|---|---|
| `api/lib/health.php` | sondes parallèles, calcul des 5 états, cache, mémoire des échecs |
| `api/health.php` | API JSON : `GET /api/health.php`, `?force=1`, `?ids=basket`, `?light=1` |
| `js/monitor.js` | rafraîchissement automatique, mise à jour des badges et compteurs |
| `index.php` | badges d'état, panneau de supervision, bandeau d'alerte |
| `css/theme.css` | styles d'alerte, latence, flash de mise à jour |
| `data/health-cache.json` | dernier état du parc (créé automatiquement) |
| `data/health-state.json` | échecs consécutifs, dernière fois en ligne, alertes (créé automatiquement) |

**Amélioration ajoutée en chemin** : champ `webPort` sur chaque machine. Il manquait, et sans lui
impossible de superviser un XAMPP configuré sur le port 8080 (fréquent quand Skype occupe le 80).
Par défaut 80 : les adresses restent `http://192.168.1.202/appsserver/`.

---

## 5. Tests exécutés

Simulateur de jeu sur 6 ports (200, 202, 500, 204, 404, silence) + 4 machines de test
recréant chaque situation.

| # | Situation simulée | Attendu | Obtenu |
|---|---|---|---|
| 1 | portail + jeu répondent | 🟢 opérationnelle | ✅ `operational`, portail 200 (4 ms), jeu 200 (4 ms) |
| 2 | jeu seul répond (portail absent) | 🟢 jeu actif | ✅ `game-only` — **pas rouge** (D10 respectée) |
| 3 | portail seul répond | 🟠 portail seul | ✅ `portal-only`, jeu injoignable |
| 4 | rien ne répond | 🔴 hors service | ✅ `down` |
| 5 | 3 sondes consécutives en échec | alerte | ✅ bandeau d'alerte + liste des machines |
| 6 | retour en ligne | alerte levée | ✅ compteur d'échecs remis à 0 |
| 7 | 7 machines sondées | rapide | ✅ **1,5 s** au total (parallèle) |
| 8 | 2ᵉ appel dans les 5 s | cache | ✅ `cached: true` |
| 9 | rendu serveur du portail | états visibles sans JS | ✅ 7 cartes avec `data-state` correct |
| 10 | diagnostic après coup | installation saine | ✅ 13/14 |

> **Important** : dans mon environnement d'essai, les 3 machines réelles (.200/.202/.205) apparaissent
> **🔴 hors service** — c'est normal, ce réseau n'existe pas ici. Sur votre LAN, elles passeront
> 🟢 dès que le portail v3 sera installé et le jeu lancé, 🟠 si Electron est fermé.

---

## 6. Ce que vous devez voir sur le terrain

| Scénario réel | Affichage attendu |
|---|---|
| Poste allumé, portail v3 installé, jeu lancé | 🟢 en ligne |
| Poste allumé, jeu lancé, **portail pas installé** | 🟢 jeu actif |
| Poste allumé, jeu fermé | 🟠 portail seul |
| Poste éteint | 🔴 hors service (alerte après 3 cycles ≈ 30 s) |

---

## 6 bis. Révision 4.2 — réponses du 04/12 et outil de diagnostic

Vos quatre réponses sont appliquées :

| Sujet | Décision |
|---|---|
| Cycle de supervision | **10 s** (inchangé) |
| Seuil d'alerte | **3 cycles** (~30 s) |
| Latence réseau sur la carte | **conservée** |
| Bouton plein écran | **ajouté** — un clic masque barre d'adresse et onglets (`⛶ Plein écran`, en haut du portail). Le bandeau de navigation est masqué en plein écran. |

### Nouvel écran : `liaison.php` — « Diagnostic de liaison »

Créé pour répondre à votre question « les statistiques ne sont pas mises à jour ».
Pour chaque machine il affiche :

- la sonde **portail** (installé ? joignable ? code HTTP, latence) ;
- la sonde **jeu `/health`** (absente pour l'instant → c'est normal, étape 5) ;
- le nombre de parties comptées **et l'adresse de lancement exacte** ;
- les **3 derniers refus** avec le code HTTP et la réponse réelle du jeu ;
- le compteur global, les 10 dernières parties comptées ;
- un bouton **« Tester l'envoi »** qui écrit réellement au jeu (avec confirmation) sans compter,
  et qui explique quoi faire si le jeu répond `404`.

Les tentatives refusées conservent désormais **le corps de la réponse du jeu** (300 caractères) :
on peut voir noir sur blanc ce que le moteur a répondu, au lieu de « ça ne marche pas ».

Tests : `liaison.php` → 200, 12 blocs de contrôle ; test d'envoi vers un jeu actif → « configuration
acceptée / Liaison OK : HTTP 200 » ; test vers un jeu en erreur → refus enregistré avec
`{"mode":500,"body":{"pseudo1":"A"}}` ; test vers un PC éteint → « Failed to connect … Timeout ».
Compteur resté à 0 après un test : conforme.

Voir aussi **`docs/FAQ-COMPTAGE.md`** : les 3 raisons pour lesquelles un compteur ne bouge pas,
et la procédure de vérification en 3 minutes.

---

## 7. Points à valider pour l'étape 5

1. Le cycle de **10 secondes** vous convient-il (réglable dans `data/machines.json` → `monitorIntervalMs`) ?
2. Seuil d'alerte **3 cycles** (~30 s) : correct, ou souhaitez-vous plus tôt (2) / plus tard (5) ?
3. Faut-il afficher la **latence réseau** sur la carte, ou garder l'écran plus sobre ?
4. ~~Le bouton plein écran~~ → **ajouté** (voir 6 bis).

**Étape 5** : l'application de jeu devra exposer `GET /health` (état, nom du jeu, version, uptime) —
je livrerai le module prêt à coller dans chaque projet Electron, avec un mode dégradé si la route
n'existe pas encore.
