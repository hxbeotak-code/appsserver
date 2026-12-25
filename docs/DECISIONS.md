# AMZ GAME MANAGER — Journal des décisions

Toute décision validée ici fait foi pour la suite du projet. Une décision révisée est
conservée avec sa nouvelle version (jamais effacée).

| # | Date | Décision | Statut |
|---|------|----------|--------|
| D1 | 04/12 | Coordinateur provisoire = **PC Basket 192.168.1.202** (source de vérité du registre et des compteurs) | validée |
| D2 | 04/12 | Mode **hybride** : chaque PC reste autonome ; si le coordinateur est éteint, les événements sont mis en file locale et renvoyés à son retour | validée |
| D3 | 04/12 | Réinitialisation **non destructive** : nouvelle origine `resetAt`, historique et journal des remises à zéro conservés | validée |
| D4 | 04/12 | Administration protégée par mot de passe (initial : `amz2026`, à changer) ; la **consultation** du portail, de l'état et des statistiques reste libre | validée |
| D5 | 04/12 | Le registre des machines vit dans `data/machines.json` — **aucune machine codée en dur**, aucune ligne de JavaScript à modifier pour en ajouter | validée |
| D6 | 04/12 | Les pages sont **rendues par PHP** ; JavaScript n'est qu'une amélioration (postes d'arcade verrouillés, navigateurs anciens) | validée |
| D7 | 04/12 | Les visuels proviennent de l'ancien `assets/images` ; originaux conservés, versions optimisées dans `assets/images/web/` | validée |
| D8 | 04/12 | **Comptage des parties = réponse HTTP 200 ou 202 de l'application de jeu (Electron)**. La fin de partie n'est plus prise en compte. Le comptage est fait par le serveur PHP (`/api/launch.php`), jamais par le navigateur | validée |
| D9 | 04/12 | **Le jeu fait foi** : si Electron répond 200/202, le portail affiche « Partie lancée » et la partie est comptée, **même si le portail n'est pas installé sur ce PC de jeu** | validée |
| D10 | 04/12 | Conséquence de D9 pour le monitoring : un PC dont le **jeu répond** mais dont le **portail est absent** n'est pas « hors service ». Il sera affiché vert avec la mention *« jeu actif — portail non installé »*, jamais rouge | à appliquer à l'étape 4 |

| D31 | 11/12 | **Mode grand événement réglable par machine** : interrupteur `eventMode` + `eventTurnSeconds` dans la fiche, poussés à l'application Electron (POST `/api/event/config`, repli `/api/data`). Sans saisie de noms (PLAYER 1…4), le nombre de joueurs se choisit au bouton JOUEURS (broche 7) et START (broche 6) lance ; les deux boutons sont verrouillés pendant la partie ; après une partie, seul JOUEURS est actif et START le devient après la première incrémentation. Chaque partie est enregistrée par l'application (fichier local) puis **rapatriée** par le portail (page Événement, récupération automatique toutes les 45 s + bouton). Ces parties ne sont pas injectées dans les compteurs de l'étape 11 : ce ne sont pas des lancements du portail | validée |
| D30 | 11/12 | **Toutes les adresses sont dans `config/adresses.txt`** : adresse du coordinateur + IP de chaque PC de jeu (une ligne `identifiant = adresse`). Le fichier est relu à chaque chargement et **s'applique par-dessus `data/machines.json`** ; aucune adresse n'est écrite dans le code PHP. Conséquences : les champs « Adresse IP » et « Coordinateur » disparaissent de l'administration (valeur affichée en lecture seule + carte « Adresses du parc »), une machine ne peut être créée que si sa ligne existe dans le fichier, et une machine absente du fichier conserve son ancienne adresse avec une alerte « à compléter » | validée |
| D29 | 11/12 | **Le jeu basket annonce « GOAL » par synthèse vocale** à chaque panier (`pt1`) et sur le bonus 3 paniers / 5 s (`bns`). Réalisé côté jeu, sans dépendance : module `amz-goal-voice.js` (Web Speech API de Windows, aucune ressource externe) + 2 appels dans `renderer.js`, installés par `electron/outils/patch-crazyshoot-goal.js` (ou `.py`). Anti-répétition 500 ms, repli sur la voix par défaut si aucune voix anglaise, réglages par `localStorage` | validée |
| D26 | 11/12 | **La comptabilité compte les joueurs, pas seulement les parties.** Le nombre de joueurs vient de l'écran de configuration (`nbPlayers`, borné 0–8) et suit la partie jusqu'aux compteurs. Aucun tarif n'est codé à ce stade ; la devise retenue pour l'étape tarifaire est le **FCFA** | validée |
| D27 | 11/12 | **Remise à zéro par machine, non destructive.** `admin.php` → action `reset-machine`, via une **vue de confirmation dédiée** (`admin.php?reset=<machine>`, mot de passe + case de confirmation + note). Effet : `stats.machineResets[machineId]` + compteurs de cette machine retirés des totaux et des compteurs journaliers. Les autres machines et l'historique détaillé restent intacts. La remise à zéro globale reste disponible et efface aussi les époques par machine | validée |
| D28 | 11/12 | **Les compteurs journaliers (`periods`), et non l'historique détaillé, portent la comptabilité.** Une ligne par jour et par machine (`games`, `players`, heures **par machine**), conservée sans limite ; le détail des parties reste borné à 5 000 (rotation vers `games-archive.json`). Cela garantit que les totaux ne baissent jamais avec le temps, et permet de retirer une machine — y compris de l'histogramme horaire — sans toucher aux autres | validée |
| D11 | 04/12 | Les écrans **PLAYER SELECTION** et **GAME CONFIGURATION** validés en v2 sont **conservés tels quels** (fichiers `views/`, `css/style.css`, `js/code.js`), seulement raccordés au nouveau flux de lancement. Aucune refonte visuelle non demandée | validée |
| D12 | 04/12 | Champ **`webPort`** ajouté au registre (défaut 80) : permet de superviser un XAMPP installé sur le port 8080 | validée |
| D25 | 06/12 | La durée du basket est appliquée **côté jeu** : correctif `electron/outils/patch-crazyshoot-duree.py` sur `crazyshootUI/renderer/js/renderer.js` (`clock.start()` en secondes + lecture de `gamedatas.duration`). Le portail, lui, envoyait déjà la bonne valeur | validée |
| D24 | 06/12 | **Loyinle devient VOLTRUSH** (dépôt `voltrushdual`). L'identifiant passe à `voltrush` ; les alias `loyinle` / `arcade loyinle` restent acceptés, donc les anciens liens `?launch=loyinle` continuent de fonctionner. Images d'origine conservées sous leur nom d'origine | validée |
| D23 | 06/12 | Les écrans PLAYER SELECTION et GAME CONFIGURATION sont **refondus à la charte GAME MANAGER** (D11 est remplacée). Le **nombre de joueurs** et les **durées** sont réglés **par machine dans l'administration** (champ `maxPlayers`, `durations`, `durationUnit`), avec valeurs par défaut déduites du jeu | validée |
| D22 | 06/12 | Troisième couleur de la charte : **orange néon `#FF5C00`** = action (boutons Lancer/Jouer/ACTUALISER/RÉINITIALISER) **et** attention (avertissements, machines à surveiller) **et** accent (chiffres clés, icônes, barres du graphique). Vert = état sain, bleu = information. L'ancien ambre `#ffb020` des avertissements est remplacé | validée |
| D21 | 05/12 | Tableau de bord : réutilise la supervision (étape 4) et les compteurs (étape 7) sans réécrire de règle ; **auto-rafraîchissement 15 s facultatif par en-tête HTTP** (sans JS) ; une machine **désactivée n'accumule jamais d'échec** ; délai coordinateur **1,2 s** sur cette page pour qu'elle s'affiche vite | validée |
| D20 | 05/12 | Page statistiques : graphique en **barres CSS pur** (aucune bibliothèque externe), **répartition horaire sur cette page**, et **RÉINITIALISER confirmé par le mot de passe** (session admin + case + mot de passe, API comprise) | validée |
| D19 | 04/12 | Le **coordinateur** tient le décompte consolidé ; chaque machine conserve son registre local, transmet chaque partie (anti-doublon par `eventId`) et met en file locale si le coordinateur est éteint (vidage automatique). Lecture : coordinateur en priorité, sinon local **avec mention explicite de la source** | validée |
| D18 | 04/12 | L'administration est une page PHP avec de **vrais formulaires** (POST → redirection → GET), utilisable sans JavaScript ; suppressions journalisées ; cache de supervision invalidé après chaque modification | validée |
| D16 | 04/12 | Les serveurs de jeu écoutent sur **`0.0.0.0`** et non sur une IP écrite en dur (une IP figée bloque le démarrage si le bail DHCP change) | validée |
| D17 | 04/12 | Chaque jeu expose `GET /health` via le module `electron/amz-health.js` (aucune dépendance) ; `/health` reste en lecture seule et ne perturbe pas la partie en cours | validée |
| D14 | 04/12 | Bouton **plein écran** sur le portail (un clic, sans clavier) ; le bandeau de navigation est masqué en plein écran | validée |
| D15 | 04/12 | La **latence réseau** reste affichée sur les cartes | validée |
| D13 | 04/12 | Supervision : cycle de **10 s**, alertes après **3 échecs consécutifs**, sondes HTTP parallèles, cache 5 s. Le monitoring ne bloque jamais le rendu du portail (cache + délai court) | validée |

---

## Détail de D9 — « le jeu fait foi »

Trois états sont distingués à partir de l'étape 4 :

| Situation | Affichage | Comptage |
|---|---|---|
| Portail + jeu répondent | 🟢 VERT — *Machine opérationnelle* | 200/202 → comptée |
| Jeu répond, portail absent | 🟢 VERT + mention — *Jeu actif, portail non installé* | 200/202 → **comptée** |
| Portail répond, jeu muet | 🟠 ORANGE — *Portail seul, jeu indisponible* | aucun (le jeu ne répond pas) |
| Ni l'un ni l'autre | 🔴 ROUGE — *Machine hors service* | aucun |

Vérifié le 04/12 : une machine déclarée avec un `appPath` inexistant (portail non installé)
et un moteur de jeu actif sur le port 3000 produit bien `counted: true`, `httpCode: 200`.
Le lancement ne passe **jamais** par le portail du PC de jeu : `api/launch.php` s'adresse
directement à l'application Electron, donc l'installation du portail n'a aucune influence
sur le comptage.
