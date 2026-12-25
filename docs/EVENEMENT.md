# Mode grand événement — mode d'emploi

Pour les journées portes ouvertes, les salons, les kermesses : du monde, une
file d'attente, et **aucune saisie de nom**. Le joueur choisit le nombre de
participants avec un bouton de la borne, appuie sur START, et joue.

---

## 1. Pourquoi ce mode

En mode normal, l'opérateur saisit les pseudos sur l'écran du portail avant
chaque partie. Sur un événement grand public, cela prend plus de temps que la
partie elle-même. En mode grand événement :

- les joueurs s'appellent **PLAYER 1** à **PLAYER 4** ;
- le nombre de joueurs se choisit **au bouton**, sur la borne ;
- le temps d'un tour est **fixé une fois pour toutes** par le game manager ;
- l'application **enregistre** chaque partie, et le portail les rapatrie.

Le mode se règle **machine par machine** : une borne peut être en événement et
une autre rester en mode normal.

---

## 2. Mise en route

### a) Régler le mode (une fois)

Administration → fiche de la machine :

| Champ | Rôle |
|---|---|
| **Mode grand événement** | coche = la borne passe en mode événement |
| **Temps d'un tour (s)** | durée d'un tour pendant tout l'événement (ex. 30) |

Enregistrer : la configuration est **envoyée immédiatement** à l'application.
Le message de confirmation l'indique :

> *Machine « ARCADE BASKET » mise à jour · mode grand événement envoyé (30 s/tour)*

Si l'application n'est pas allumée, le message le dit aussi ; il suffit de
renvoyer la configuration plus tard depuis la carte **Mode grand événement**
(bouton « Envoyer » ou « Envoyer à toutes les machines »).

### b) Vérifier sur le portail

La carte de la machine affiche un badge **événement · 30 s** et le bouton
principal devient **▶ Mode événement** : il prépare la borne et rappelle les
trois gestes du joueur.

### c) Pendant l'événement

L'opérateur n'a plus rien à faire entre deux parties. La borne enchaîne :

1. le joueur appuie sur **JOUEURS** → l'écran affiche « CHOISIR NOMBRE DE JOUEURS » ;
2. chaque nouvel appui incrémente 1 → 2 → 3 → 4 → 1, et **START** s'allume ;
3. **START** lance la partie (les deux boutons deviennent inactifs) ;
4. à la fin, la partie est enregistrée et **JOUEURS** redevient actif.

---

## 3. Récupérer les parties

Page **Événement** du portail (`evenement.php`), accessible depuis le menu :

| Bloc | Contenu |
|---|---|
| Chiffres | parties enregistrées, aujourd'hui, joueurs cumulés, machines en mode événement |
| Machines | mode, temps de tour, parties, dernière partie, état de la synchronisation |
| Dernières parties | date, machine, nombre de joueurs, temps par tour, gagnant, scores |

La récupération est **automatique** à l'ouverture de la page (au plus une fois
toutes les 45 s). Le bouton **« Récupérer les parties maintenant »** force la
mise à jour, y compris pour une seule machine.

Les parties sont conservées dans `data/event-games.json` (500 par machine).
Elles ne sont **pas** mélangées aux compteurs de l'étape 11 : une partie
d'événement n'est pas un lancement du portail, elle est simplement rapportée par
l'application de jeu.

---

## 4. Ce qui se passe sur la borne

| Élément | Détail |
|---|---|
| Bouton **JOUEURS** | broche **7** de l'Arduino, entre la broche et GND |
| Bouton **START** | broche **6** (déjà câblée) |
| Écran | panneau « MODE GRAND ÉVÉNEMENT » : état des deux boutons, nombre choisi, temps du tour |
| Compte à rebours | 3 s (au lieu de 7 s en mode normal) |
| Fin de partie | « PARTIE TERMINÉE » + gagnant, puis retour à l'état « JOUEURS actif » |
| Verrouillage | les deux boutons sont inertes pendant la partie (commande `b0` envoyée à l'Arduino) |

Les noms PLAYER 1…4 restent affichés dans le tableau et dans l'annonce vocale,
afin de garder le même déroulé de jeu.

---

## 5. Désactiver le mode

Décocher **Mode grand événement** et enregistrer : l'application repasse en mode
normal (elle attend de nouveau les noms du portail). Les parties déjà
enregistrées restent disponibles sur la page Événement.

---

## 6. En cas de souci

| Symptôme | Vérifier |
|---|---|
| Le badge n'apparaît pas sur le portail | la case est-elle cochée dans la fiche de la machine ? |
| Les boutons ne réagissent pas | le sketch de la borne est-il le nouveau (bouton broche 7) ? |
| « Application injoignable » | le jeu est-il lancé sur ce PC ? (port 3000) |
| « Récupérer » ne ramène rien | le jeu a-t-il terminé au moins une partie depuis l'activation ? |
| START ne fait rien | le nombre de joueurs a-t-il été choisi après la dernière partie ? |
| Deux joueurs ajoutés pour un appui | rebond du bouton : condensateur 100 nF entre la broche et GND |

Le diagnostic (`diagnostic.php`) indique en une ligne l'état du mode :
*« 1 machine(s) en mode événement · 12 partie(s) récupérée(s) · dernière synchro … »*.

---

## 7. Fichiers concernés

| Fichier | Rôle |
|---|---|
| `api/lib/event_model.php` | configuration, envoi, récupération, stockage |
| `api/lib/registry_model.php` | champs `eventMode` / `eventTurnSeconds` par machine |
| `admin.php` | champs dans la fiche + carte « Mode grand événement » + actions |
| `evenement.php` | page Événement |
| `launch.php` | `?machine=…&event=1` : préparation de la borne (aucune partie comptée) |
| `index.php` | badge et bouton « Mode événement » |
| `api/lib/launch_service.php` | un lancement normal transmet aussi le mode |
| `api/lib/diagnostics.php` | contrôle « Mode grand événement » |
| `data/event-games.json` | parties rapatriées |
