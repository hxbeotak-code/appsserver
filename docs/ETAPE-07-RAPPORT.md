# ÉTAPE 7 / 10 — Moteur de statistiques (API)

> **Statut : livré et testé — en attente de votre validation.**
> Étapes validées : 1 à 6. Choix retenu : statistiques **par machine** (pas de notion de salle).

---

## 1. Ce que l'API sait répondre

`GET /api/stats.php` renvoie un rapport complet :

| Donnée | Contenu |
|---|---|
| **Aujourd'hui** | parties du jour |
| **7 derniers jours** | semaine glissante |
| **Ce mois** | depuis le 1ᵉʳ du mois |
| **Tout** | depuis la dernière réinitialisation |
| **Plage libre** | `?from=2026-11-01&to=2026-11-30` |
| **Par machine** | total de chaque jeu sur la plage, trié |
| **Série quotidienne** | un point par jour (pour le graphique de l'étape 8) |
| **Répartition horaire** | 24 valeurs — pour voir les heures de pointe |
| **Journal des resets** | qui, quand, combien de parties avant |

Exports : `?action=export&format=csv` (ouvrable dans Excel, BOM UTF-8 inclus) et `&format=json`.

---

## 2. Le point délicat : trois machines, trois fichiers

Le compteur n'est pas écrit trois fois au hasard. Voici le trajet d'une partie :

```
Partie lancée sur le PC Basket (.202)
        │
        ▼
/api/launch.php  ──►  Electron :3000  ── 200/202 ? ── non ──► refus, non compté
        │ oui
        ▼
data/games.json du PC Basket                 (registre local, toujours écrit)
        │
        ├── ce PC est le coordinateur ? ── oui ──► c'est le décompte officiel
        │
        └── non ──► POST /api/stats.php?action=ingest vers 192.168.1.202
                        │
                        ├── reçu  ──► compté une seule fois (anti-doublon)
                        └── échec ──► data/queue-local.json (file d'attente)
                                        └── renvoyé automatiquement au retour
```

- **Anti-doublon** : chaque partie porte un identifiant (`evt_…`) ; le coordinateur ignore
  tout identifiant déjà vu. Un renvoi de la file ne crée jamais de double comptage.
- **Aucune partie perdue** : coordinateur éteint ⇒ la partie est comptée localement **et**
  mise en file. La file se vide toute seule (au plus un essai toutes les 20 s).
- **Lecture** : la page statistiques interroge le coordinateur. S'il est éteint, elle affiche
  les données locales **en indiquant clairement la source** — jamais un zéro trompeur.

---

## 3. Réinitialisation : non destructive, et protégée

`POST /api/stats.php?action=reset` (session administrateur obligatoire) :

- `resetAt` devient la nouvelle origine des compteurs ;
- les totaux repartent de zéro ;
- **les événements déjà comptés restent dans le fichier** ;
- le journal `resets` enregistre l'heure, l'auteur, le nombre de parties au moment du reset
  et un commentaire libre ;
- un événement antérieur à `resetAt` reçu d'une autre machine est refusé (pas de « résurrection »
  de l'ancien décompte).

---

## 4. Tests exécutés — avec un vrai coordinateur

J'ai monté **deux serveurs PHP distincts** (`.8080` = machine membre, `.8081` = coordinateur)
et un jeu réel sur le port 3000, pour tester le mode hybride de bout en bout.

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | Lancement sur la machine membre | transmis au coordinateur | ✅ `forwarded: true` |
| 2 | Le coordinateur reçoit | total 1 | ✅ `par machine {t-game: 1}` |
| 3 | Vue consolidée depuis la membre | source = coordinateur | ✅ `source: central`, aujourd'hui/semaine/mois/tout = 1 |
| 4 | **Coordinateur éteint** + lancement | mis en file | ✅ `queued: true`, file = 1 |
| 5 | Vue pendant la panne | données locales + alerte | ✅ `source: local`, `pending: 1`, erreur de connexion affichée |
| 6 | **Retour du coordinateur** | file vidée automatiquement | ✅ file = 0, coordinateur total = 2, **2 identifiants pour 2 parties** (aucun doublon) |
| 7 | Ingestion d'un événement HTTP 500 | refusé | ✅ « une partie n'est comptée que sur 200 ou 202 » |
| 8 | Ingestion d'un identifiant déjà vu | refusé | ✅ « déjà comptabilisé » |
| 9 | Plage libre 4 jours | agrégats | ✅ `from/to` respectés, série par jour |
| 10 | Export CSV | fichier Excel | ✅ `date;total;t-game` + ligne TOTAL, BOM UTF-8 |
| 11 | Export JSON | fichier complet | ✅ 3,2 Ko avec rapport et métadonnées |
| 12 | Reset sans session | refusé | ✅ `HTTP 401` |
| 13 | Reset avec session | non destructif | ✅ `resetAt` mis à jour, `resets[]` journalisé, **événements conservés (2)** |
| 14 | Partie après reset | nouveau décompte | ✅ total 1 (nouvelle ère), « tout » = 1 |
| 15 | Ingestion antérieure au reset | refusée | ✅ « antérieur à la réinitialisation » |

Le parc livré est revenu à l'état propre : 3 machines, coordinateur `192.168.1.202`,
aucun compteur de test.

---

## 5. Fichiers

| Fichier | Rôle |
|---|---|
| `api/stats.php` | API : rapport, summary, ingest, reset, export, diagnostics |
| `api/lib/stats_model.php` | agrégations quotidiennes/horaires, ingestion, CSV, reset |
| `api/lib/central.php` | identité du coordinateur, file d'attente, transmission, lecture consolidée |
| `api/launch.php` | renvoie désormais l'information de transmission (`forward`) |
| `api/lib/launch_service.php` | transmet la partie au coordinateur après comptage |

---

## 6. Suite

| Étape | Contenu |
|---|---|
| 8 | Page « Parties lancées » : indicateurs, filtres de dates, ACTUALISER / RÉINITIALISER, graphique |
| 9 | Tableau de bord général (états + compteurs + alertes sur un écran) |
| 10 | Intégration Connect 4 et Loyinle, documentation finale, archive complète |

### Points à valider pour l'étape 8

1. Sur la page statistiques, voulez-vous **un graphique** des 7 derniers jours (barres CSS, sans
   bibliothèque externe) ou uniquement des chiffres ? *Les postes d'arcade n'ont pas Internet : je
   n'utiliserai aucune bibliothèque distante.*
2. Faut-il afficher la **répartition horaire** (heures de pointe) sur cette page, ou la garder pour
   le tableau de bord de l'étape 9 ?
3. La réinitialisation demande-t-elle, en plus de la double confirmation, la saisie du **mot de passe** ?
