# INSTALLATION — AMZ GAME MANAGER (parc d'arcade, réseau local)

Ce guide installe le portail sur **un ou plusieurs PC Windows avec XAMPP**, sans Internet,
sans dépendance à installer côté navigateur.

---

## 1. Ce qu'il faut sur chaque PC

| Élément | Version | Remarque |
|---|---|---|
| XAMPP | 8.x (PHP **8.0 minimum**) | Apache + PHP suffisent ; MySQL n'est pas utilisé |
| Le dossier `appsserver` | fourni | à copier dans `C:\xampp\htdocs\` |
| L'application de jeu (Electron) | fournie séparément | écoute sur le port **3000** |

PHP 8.0 est le minimum : le code utilise `str_starts_with`, les types de retour et `match`.
XAMPP 8.2 / 8.3 conviennent.

---

## 2. Installation sur un poste (à répéter sur chaque machine)

1. Installer XAMPP, lancer **Apache** (panneau XAMPP → *Start*).
2. Copier le dossier **`appsserver`** dans `C:\xampp\htdocs\` — on obtient
   `C:\xampp\htdocs\appsserver\`.
3. Vérifier que le dossier `appsserver\data\` est **inscriptible** (clic droit → Propriétés →
   décocher « Lecture seule »). C'est là que vivent le registre, les compteurs et le journal.
4. Autoriser Apache dans le pare-feu Windows (réseau privé) : sans cela, les autres postes
   verront la machine 🔴 alors qu'elle fonctionne.
5. Ouvrir `http://localhost/appsserver/` sur le poste : le portail doit s'afficher.
6. Depuis un autre PC du réseau, ouvrir `http://<ip-du-poste>/appsserver/` : si la page
   s'affiche, la machine est prête.

> **Port 8080 ?** Si XAMPP utilise 8080, l'adresse devient `http://<ip>:8080/appsserver/`.
> Indiquez ce port dans la fiche de la machine (champ « Port du serveur web »).

---

## 3. Configurer le parc (une seule fois, depuis un PC)

Aller sur **⚙ Administration** (mot de passe par défaut `amz2026` — **à changer immédiatement**
dans la section Sécurité).

Pour chaque jeu présent sur le réseau :

1. **+ Ajouter une machine**
2. Renseigner : nom affiché, **adresse IP du PC de jeu**, port web (80 par défaut),
   port du jeu (3000), nombre maximum de joueurs, durées proposées.
3. Enregistrer : la machine apparaît sur le portail et dans le tableau de bord.

Rien n'est codé en dur : ajouter un jeu, changer une IP ou modifier les durées se fait
**dans le navigateur**, sans toucher à un fichier.

### Règles de jeu par défaut

| Machine | Joueurs | Durées |
|---|---|---|
| ARCADE BASKET | 1 à 4 | 15 / 30 / 60 s par tour (5 tours par joueur) |
| CONNECT 4 | 1 à 4 | 10 / 15 / 25 min |
| VOLTRUSH | 1 à 2 | 3 / 5 / 10 min |

Elles sont modifiables fiche par fiche.

---

## 4. Coordinateur (compteurs consolidés)

Une machine est le **coordinateur** : c'est elle qui totalise les parties de tout le parc.
Par défaut : `http://192.168.1.202/appsserver/` (voir `data/machines.json`, clé `central`).

- Chaque poste compte **ses** parties localement, puis les transmet au coordinateur.
- **Coordinateur éteint ?** Les parties sont mises en file (`data/queue-local.json`) et
  envoyées automatiquement à son retour. **Aucune partie n'est perdue.**
- Le coordinateur doit être le PC le plus souvent allumé (idéalement celui de l'accueil).

---

## 5. Intégrer l'application de jeu

Voir `docs/INTEGRATION-JEU.md`. En résumé, dans le serveur Node du jeu :

1. `GET /health` qui renvoie `{"status":"ok", ...}` (module fourni : `electron/amz-health.js`) ;
2. écoute sur `0.0.0.0` (et non `localhost`) ;
3. `POST /api/data` qui répond **200** quand la configuration est acceptée.

Fichiers prêts à l'emploi :
- `electron/exemples/crazyshoot-server.js` → basket
- `electron/exemples/voltrush-server.js` → VoltRush (le `server.js` du dépôt est vide)

---

## 6. Vérifications finales

| À vérifier | Où | Attendu |
|---|---|---|
| Diagnostic technique | `api/config-check.php` | 14 contrôles, aucun échec |
| Etat de chaque machine | Tableau de bord | 🟢 pour chaque jeu allumé |
| Liaison avec un jeu | `liaison.php` | « liaison établie » |
| Test de comptage | fiche machine → **Test** | répond sans compter de partie |
| Vraie partie | Portail → machine → Jouer | « Partie lancée » puis compteur +1 |

---

## 7. Sauvegarde

Tout l'état tient dans **`appsserver/data/`** :

| Fichier | Contenu |
|---|---|
| `machines.json` | le registre (machines, IP, règles de jeu) |
| `games.json` | compteurs et historique des parties |
| `auth.json` | mot de passe administrateur (haché) |
| `queue-local.json` | parties en attente d'envoi au coordinateur |

Copier ce dossier sur une clé USB une fois par semaine suffit à tout sauvegarder.
Pour repartir de zéro : supprimer `games.json` (les compteurs repartent de zéro, le registre
est conservé).

---

## 8. En cas de problème

| Symptôme | Cause probable | Solution |
|---|---|---|
| Machine 🔴 alors que le PC est allumé | pare-feu Windows | autoriser Apache en réseau privé |
| Machine 🟠 « portail seul » | jeu Electron fermé | relancer le jeu, vérifier le port 3000 |
| « Partie non lancée » | le jeu a répondu autre chose que 200/202 | voir `docs/FAQ-COMPTAGE.md` |
| Statistiques à zéro depuis un poste | coordinateur éteint | normal : les données locales s'affichent, la file se videra au retour |
| « Accès refusé » sur `data/` | dossier en lecture seule | décocher la lecture seule, redémarrer Apache |
