# ÉTAPE 11 — Nombre de joueurs par partie et remise à zéro par machine

Date de livraison : 11/12/2026 (date du serveur de test)
Version du projet : AMZ GAME MANAGER v3

---

## 1. Ce qui était demandé

Deux insuffisances signalées après l'étape 10 :

1. **« Il y a une insuffisance dans les données enregistrées : il faut connaître le
   nombre de joueurs pour chaque partie, pour la comptabilité, car chaque joueur paye
   un tarif. »**
2. **« La réinitialisation de compteur pour chaque machine ne fonctionne pas »** —
   seule une remise à zéro **globale** existait jusqu'ici.

Arbitrages retenus avec vous avant réalisation :

| Question | Réponse retenue |
|---|---|
| Tarif appliqué maintenant ? | **Non** — on compte les joueurs, le prix viendra plus tard |
| Devise prévue ? | **FCFA** (réservée pour l'étape tarifaire) |
| Où remettre à zéro une machine ? | **Dans l'administration** (`admin.php`), à côté de la machine |

---

## 2. Résultat en une phrase

Chaque partie enregistre désormais **le nombre de joueurs** envoyé par l'écran de
configuration, et l'administration permet de **remettre à zéro les compteurs d'une
seule machine**, sans toucher aux autres machines ni supprimer aucune partie.

---

## 3. D'où vient le nombre de joueurs

Rien à saisir à la main : le chiffre descend l'écran existant de l'étape 10.

```
views/nbplayers.php   choix 1..4 (limite de la machine)
        ↓ nbplayers=N
views/config.php      pseudos + durée
        ↓ POST { pseudo1..pseudo4, duration, durationUnit, nbPlayers }
api/launch.php        → api/lib/launch_service.php
        ↓ playersCount (0 à 8, borné)
jeu Electron :3000/api/data  →  200/202
        ↓
compteurs : +1 partie, +N joueurs
```

- `playersCount` est lu en priorité dans `nbPlayers`, puis `playersCount`, puis
  `nbplayers` (tolérance aux majuscules des anciens envois), et **borné de 0 à 8**.
  Un envoi douteux compte la partie avec **0 joueur** plutôt que d'inventer un chiffre.
- `durationUnit` (`min`, `s/tour`) est également conservé avec la partie.
- Une partie **non comptée** (code HTTP autre que 200/202) n'ajoute ni partie ni joueur.

---

## 4. Remise à zéro par machine

### Dans l'administration

`admin.php` → chaque ligne de machine affiche maintenant, sous son nom :

```
7 partie(s) · 20 joueur(s) depuis la dernière remise à zéro
↺ Remettre les compteurs à zéro
```

Le lien ouvre une **vue dédiée** (`admin.php?reset=basket`) en haut de la page — pas
une fenêtre, pas de JavaScript, et assez de place pour lire ce qu'on fait :

- le rappel des compteurs de la machine (« Cette machine a compté **7** partie(s) et
  **20** joueur(s) depuis la dernière remise à zéro, origine le 08/12/2026 à 12:47 ») ;
- ce qui va se passer, en clair (les autres machines ne bougent pas, aucune partie
  n'est supprimée, le geste est journalisé) ;
- **le mot de passe administrateur** (comme pour la remise à zéro globale) ;
- une **case de confirmation** à cocher ;
- une **note facultative** (« fin de mois », « remise du patron », …) qui part dans le
  journal ;
- deux boutons : **Remettre les compteurs à zéro** (orange/rouge, action sensible) et
  **Annuler**.

Après validation, retour sur la page d'administration, message vert
« Compteurs de « ARCADE BASKET » remis à zéro (les autres machines sont intactes) »
et la page se replace sur la machine concernée (`#m-basket`).

Si vous oubliez le mot de passe ou la case :

- mot de passe faux → *« Mot de passe incorrect — les compteurs n'ont pas été modifiés. »*
- case non cochée → *« Cochez la case de confirmation avant de remettre à zéro. »*

Dans les deux cas **rien n'est modifié** et vous restez sur la vue de confirmation,
avec le message d'erreur, pour corriger sans tout retaper.

### Ce qui se passe exactement

| Élément | Remise à zéro d'une machine | Remise à zéro globale |
|---|---|---|
| Parties de cette machine (aujourd'hui, semaine, mois, tout) | **0** | 0 |
| Joueurs de cette machine | **0** | 0 |
| Heures de pointe de cette machine | retirées du graphique | 0 |
| Autres machines | **intactes, à la partie près** | 0 |
| Historique détaillé des parties (`data/games.json`) | **conservé** | conservé |
| Journal des remises à zéro | +1 ligne « machine » | +1 ligne « globale » |
| Époques par machine (`machineResets`) | +1 date pour cette machine | remises à blanc |

Aucune partie n'est effacée : c'est un compteur remis à zéro, pas une suppression.
Sur la page statistiques, le journal affiche la **portée** de chaque remise à zéro
(« Globale » ou le nom de la machine) avec le rappel des totaux au moment du geste.

### Par l'API (pour un script ou un futur écran)

```
POST /api/stats.php?action=reset
{ "scope": "machine", "machineId": "basket", "password": "…", "note": "fin de mois" }
```

- `scope` absent ou `global` → remise à zéro générale (comportement de l'étape 8 inchangé).
- `scope=machine` + `machineId` inconnu → **404** « Machine inconnue : … ».
- mot de passe faux → **401**, aucun compteur modifié.

---

## 5. Comment les compteurs sont calculés maintenant

Point important, corrigé en cours de route : le calcul ne repose **pas** sur
l'historique détaillé des parties, mais sur des **compteurs journaliers**
(`data/games.json` → `periods`), une ligne par jour et par machine :

```json
"periods": {
  "2026-12-11": {
    "byMachine": {
      "basket": {
        "games": 7,
        "players": 20,
        "hours":        { "9": 2, "10": 3, "14": 2 },
        "hoursPlayers": { "9": 6, "10": 9, "14": 5 }
      },
      "voltrush": { "games": 2, "players": 2, "hours": { "11": 2 }, "hoursPlayers": { "11": 2 } }
    }
  }
}
```

Pourquoi ce choix :

- **La comptabilité ne s'arrête jamais.** L'historique détaillé est borné à 5 000
  parties (au-delà, rotation vers `data/games-archive.json`) ; les compteurs
  journaliers, eux, ne sont pas bornés (environ 300 octets par jour et par machine).
  Un calcul basé sur l'historique aurait fait **baisser les totaux** au bout d'un an.
- **Remise à zéro chirurgicale.** Comme chaque machine porte ses propres heures,
  retirer une machine la retire aussi du graphique des heures de pointe ; les autres
  machines gardent leurs chiffres exacts.
- **Rapidité.** Mesuré sur un cas extrême (24 machines, 20 parties/jour/machine,
  3 ans = 525 600 parties) : agrégation de toute la période en **66 ms**, mois en
  cours en **1 ms**. Aucun risque de lenteur sur 24 postes.

Ancien format : les fichiers `games.json` créés avant cette étape restent lisibles
(parties seules, sans joueurs). Aucune conversion manuelle n'est nécessaire.

---

## 6. Ce que l'on voit à l'écran

### `stats.php`

- Trois chiffres clés supplémentaires : **joueurs** (jour, semaine, mois, tout).
- Bandeau de la période : « 5 parties · **10 joueurs** · 2,00 joueur(s)/partie ».
- Tableau par machine : colonnes **Joueurs** et **Joueurs / partie**.
- Graphique et heures de pointe : infobulles avec le nombre de joueurs.
- Journal des remises à zéro : colonne **Portée** + note.
- Un renvoi vers l'administration pour la remise à zéro par machine.

### `dashboard.php`

- « 5 parties aujourd'hui · **10 joueurs** · 2 machine(s) ».
- Chaque carte du parc : « 8 parties aujourd'hui · **21 joueurs** ».
- « 7 derniers jours » : total + joueurs + moyenne par jour.
- Lien direct vers l'administration pour remettre un compteur à zéro.

### `index.php` (portail)

- Ligne d'état : « 5 parties aujourd'hui · **10 joueurs** · 5 au total ».

### Export CSV (Excel, FCFA prêt)

Séparateur `;`, BOM UTF-8, une colonne par machine :

```
date;parties;joueurs;basket_parties;basket_joueurs;voltrush_parties;voltrush_joueurs
2026-12-11;5;10;2;6;3;4
TOTAL;5;10;2;6;3;4
```

Il suffira de multiplier `joueurs` par le tarif FCFA à l'étape tarifaire.

---

## 7. Fichiers modifiés

| Fichier | Modification |
|---|---|
| `api/lib/stats_model.php` | écriture des périodes v2 (`amz_stats_add_to_periods`), agrégation parties + joueurs, `amz_stats_reset_machine()`, époques par machine, rapport et CSV enrichis |
| `api/lib/launch_service.php` | `playersCount` (0–8) + `durationUnit` transmis au comptage |
| `api/stats.php` | `scope=machine` sur `?action=reset` (mot de passe obligatoire, 404 si machine inconnue) |
| `admin.php` | action `reset-machine`, compteurs par machine, vue de confirmation dédiée (`?reset=<machine>`) |
| `stats.php` | KPI joueurs, colonnes joueurs, infobulles, portée du journal |
| `dashboard.php` | joueurs du jour et de la semaine |
| `index.php` | joueurs du jour dans la ligne d'état |
| `css/theme.css` | styles du bloc de remise à zéro (aucune couleur nouvelle) |

Aucune règle validée des étapes 1 à 10 n'a été changée : le comptage reste déclenché
par la réponse 200/202 du jeu, la supervision, les durées par machine et les écrans de
mise en place sont intacts.

---

## 8. Tests effectués (serveur de test, faux jeu Electron sur le port 3000)

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | 3 parties à 4 joueurs + 4 à 2 joueurs (basket) + 2 à 1 joueur (volt) | 9 parties / 22 joueurs | 9 / 22 ✔ (basket 7 / 20, volt 2 / 2) |
| 2 | Moyenne joueurs par partie | 2,44 | 2,44 ✔ |
| 3 | Remise à zéro du basket | basket 0, volt intact | basket retiré, volt 2 / 2 ✔ |
| 4 | Heures de pointe après la remise à zéro du basket | seules les heures du volt | 12 h → 2 parties / 2 joueurs ✔ |
| 5 | 2 nouvelles parties basket après remise à zéro | recompte à partir de 0 | basket 2 / 6 ✔ |
| 6 | Remise à zéro sans mot de passe (administration) | refus, rien de modifié | message d'erreur, compteurs identiques ✔ |
| 7 | Remise à zéro sans cocher la case | refus | message d'erreur ✔ |
| 8 | `scope=machine` avec machine inconnue | 404 | 404 ✔ |
| 9 | `scope=machine` sans mot de passe | 401 | 401 ✔ |
| 10 | Remise à zéro globale | tout à 0, époques machine effacées | 0 / 0, `machineResets` vide ✔ |
| 11 | Nouvelle partie après remise à zéro globale | 1 partie / 2 joueurs | ✔ |
| 12 | Export CSV | colonnes `parties` + `joueurs` par machine | ✔ |
| 13 | Ancien `games.json` (avant l'étape 11) | lisible, sans joueurs | 1 partie / 0 joueur, pas d'erreur ✔ |
| 14 | Volume extrême : 3 ans, 24 machines | totaux justes et rapides | 525 600 parties, 1 576 800 joueurs, 66 ms ✔ |
| 15 | Pages `index.php`, `dashboard.php`, `stats.php`, `admin.php` | 200, sans JavaScript | 200 ✔ |
| 16 | `admin.php?reset=basket` (vue dédiée) | formulaire complet, machine et compteurs rappelés | ✔ |
| 17 | `admin.php?reset=inconnu` | message « Machine introuvable » | ✔ |
| 18 | Erreur de mot de passe dans la vue dédiée | message + retour sur le même formulaire | ✔ |
| 19 | Mise en page administration (1280 px, 820 px, mobile) | compteurs lisibles, formulaire assez large | ✔ (captures d'écran) |

Matériel de test : PHP 8.3.9, faux jeu Node sur le port 3000 répondant 200/202.
Les vrais jeux (basket lié à 192.168.1.202) ne sont pas joignables depuis le serveur de
test ; ce point reste à vérifier chez vous.

---

## 9. À vérifier de votre côté (Windows / XAMPP)

1. **Remplacez** le dossier `api/` et les pages `admin.php`, `stats.php`, `dashboard.php`,
   `index.php`, `css/theme.css` par ceux du ZIP (`data/machines.json` peut être conservé
   tel quel ; sinon vos machines sont à ressaisir).
2. Ouvrez `http://<ip>/appsserver/admin.php` : chaque machine affiche
   « … partie(s) · … joueur(s) » et un lien **Remettre les compteurs à zéro**.
3. Lancez une partie normale (portail → nombre de joueurs → pseudos → LANCER).
   Sur `stats.php`, le nombre de joueurs doit augmenter d'autant.
4. Remettez à zéro **une seule machine** : ses chiffres repartent de zéro, les autres
   ne bougent pas, et le journal indique « machine » avec la note saisie.
5. Exportez le CSV et ouvrez-le dans Excel : colonnes `parties` et `joueurs` par machine.

Si un chiffre de joueurs reste à 0 alors que la partie est comptée : c'est que le jeu
n'a pas reçu `nbPlayers` (écran de configuration d'un PC de jeu resté à l'étape 10) —
dites-le moi, je regarde le PC concerné.

---

## 10. Ce qui n'est pas fait (volontairement)

- **Aucun tarif codé**, comme convenu. Les joueurs sont comptés, le prix par joueur
  viendra à l'étape tarifaire, en **FCFA**.
- Pas de remise à zéro automatique en fin de mois : elle reste un geste manuel
  (mot de passe), pour éviter toute surprise comptable.
- La remise à zéro par machine **n'efface pas** les parties de l'historique détaillé ;
  elle ne concernait que les compteurs. Si vous voulez aussi purger l'historique d'une
  machine, c'est un autre geste, à décider ensemble.

---

## 11. Rappel

Dites-moi **« ETAPE 11 OK »** pour que j'enchaîne sur l'étape suivante (tarifs FCFA,
ou ce que vous préférez). Le correctif durée basket de l'étape 10 reste à appliquer
sur le PC du basket : `node patch-crazyshoot-duree.js renderer.js`.
