# Adresses du parc — un seul fichier à modifier

**`config/adresses.txt`** est désormais le **seul endroit** où sont écrites les adresses
du parc :

- l'adresse du **serveur central** (le coordinateur) ;
- l'adresse **IP de chaque PC de jeu**.

Tout le reste (portail, tableau de bord, statistiques, liaison, administration,
surveillance) lit les adresses dans ce fichier. Plus aucune adresse n'est écrite dans
le code PHP ni dans l'administration.

---

## 1. Le fichier

```txt
# Serveur central (coordinateur)
coordinateur = http://192.168.1.202/appsserver/

# PC des jeux : identifiant = adresse IP
basket   = 192.168.1.202
connect4 = 192.168.1.200
voltrush = 192.168.1.205
```

Règles de lecture — volontairement tolérantes, pour éviter les erreurs de frappe :

| Ce que vous écrivez | Ce qui est compris |
|---|---|
| `basket = 192.168.1.202` | `192.168.1.202` |
| `BASKET   =   192.168.1.242` | même chose (majuscules et espaces ignorés) |
| `basket = 192.168.1.242  # PC du fond` | `192.168.1.242` (le commentaire est ignoré) |
| `coordinateur = 192.168.1.250/appsserver` | `http://192.168.1.250/appsserver/` (rajoutés automatiquement) |
| `basket.port = 3100` | port du jeu pour cette machine (facultatif, 3000 par défaut) |
| `mode = hybride` | mode de collecte (`hybride`, `central` ou `local`, facultatif) |
| ligne commençant par `#` | commentaire |

Le fichier est relu à **chaque chargement de page** : une modification est visible
immédiatement, sans redémarrer Apache. Aucun redémarrage, aucun cache à vider.

---

## 2. Changer une IP

1. Ouvrir `config/adresses.txt` (Bloc-notes suffit).
2. Modifier la ligne du jeu :

   ```txt
   basket   = 192.168.1.242
   ```

3. Enregistrer. Actualiser le portail : la nouvelle adresse est utilisée partout
   — lancement, surveillance, lien « Portail ↗ », lancement manuel, diagnostic.

C'est tout. Il n'y a **rien** à changer dans l'administration, ni dans
`data/machines.json`, ni dans un fichier PHP.

### Et sur les 24 postes ?

Chaque poste a sa copie du dossier `appsserver`. Comme le fichier fait partie du
dossier livré, une modification faite sur le poste de référence se propage en
recopiant le dossier — et ne concerne qu'un seul fichier si vous préférez copier
`config/adresses.txt` sur les autres postes.

---

## 3. Changer le serveur central

Une seule ligne :

```txt
coordinateur = http://192.168.1.250/appsserver/
```

Rappel : le coordinateur doit être un PC **allumé en permanence** (c'est lui qui
rassemble les statistiques et vers qui les autres postes envoient leurs parties).

---

## 4. Ajouter une machine

L'ordre est imposé par le fichier unique — c'est volontaire, pour qu'aucune machine
n'existe sans adresse :

1. Dans `config/adresses.txt`, ajouter la ligne :

   ```txt
   monjeu = 192.168.1.215
   ```

2. Dans l'administration → *Ajouter une machine*, mettre le même identifiant
   (`monjeu`) et enregistrer.

Si l'étape 1 est oubliée, l'administration refuse l'enregistrement avec un message
précis :

> *Adresse absente : ajoutez la ligne « monjeu = 192.168.1.xxx » dans config/adresses.txt*

Rien n'est créé, rien n'est cassé : on peut recommencer après avoir complété le fichier.

---

## 5. Ce qui a changé dans le code

| Fichier | Changement |
|---|---|
| `config/adresses.txt` | **nouveau** — le fichier unique |
| `api/lib/addresses.php` | **nouveau** — lecture du fichier, normalisation, application sur le registre |
| `api/lib/bootstrap.php` | charge ce module, définie `AMZ_CONFIG` |
| `api/lib/registry_model.php` | les adresses du fichier s'appliquent par-dessus `data/machines.json` ; plus d'IP en dur dans les valeurs par défaut ; l'IP ne se saisit plus |
| `admin.php` | champ « Adresse IP » et champ « Coordinateur » remplacés par un affichage en lecture seule + carte « Adresses du parc » |
| `api/lib/diagnostics.php` | nouveau contrôle *« Fichier d'adresses lisible »* |
| `css/theme.css` | styles de la carte et des valeurs en lecture seule |

### Ce qui ne change pas

- `data/machines.json` reste **la fiche** de chaque machine : nom, visuel, couleur,
  nombre de joueurs, durées, ordre, activation, port web, chemin du portail.
- Les **ports** restent réglables dans l'administration (sauf `identifiant.port`
  dans le fichier, qui prend le dessus).
- Le reste du fonctionnement (comptage 200/202, supervision, statistiques, étape 11)
  est intact.

---

## 6. Compatibilité avec un parc existant

- Machine présente dans `data/machines.json` mais **absente** du fichier : elle
  conserve son ancienne adresse (rien ne casse) et l'administration affiche
  *« à compléter »* en orange.
- Ligne du fichier **sans machine** correspondante : signalée
  *« sans machine »* (machine supprimée ? ligne à effacer).
- Fichier **absent** : bandeau rouge dans l'administration, et le coordinateur
  prend par défaut l'adresse du PC courant. L'installation continue de fonctionner.
- Ligne **invalide** (`basket = 999.999.999.999`, ou sans `=`) : erreur listée dans
  l'administration et dans le diagnostic ; les autres lignes continuent d'être lues.

---

## 7. Vérifier

- **Administration** → carte « Adresses du parc » : nombre d'adresses lues, date de
  modification, coordinateur, lignes à compléter.
- **`diagnostic.php`** → contrôle *« Fichier d'adresses lisible »*
  (ex. `3 adresse(s) de jeu lue(s) · coordinateur http://192.168.1.202/appsserver/`).
- **`liaison.php`** → teste réellement chaque machine avec l'adresse du fichier.

---

## 8. Tests effectués

Sur votre dépôt `appsserver` et sur la version livrable :

| # | Test | Résultat |
|---|---|---|
| 1 | Changer l'IP du basket dans le fichier seul | nouvelle IP utilisée partout (portail, lancement, `:3000/health`) ✔ |
| 2 | Vérifier `data/machines.json` après le test | fichier **non modifié** par le changement ✔ |
| 3 | Coordinateur écrit sans `http://` ni `/` final | URL normalisée ✔ |
| 4 | Ligne en majuscules, espaces, commentaire en fin de ligne | lue correctement ✔ |
| 5 | `voltrush.port = 3100` | port appliqué à la machine ✔ |
| 6 | Machine sans ligne dans le fichier | ancienne adresse conservée + signalée « à compléter » ✔ |
| 7 | Création d'une machine sans ligne | refus avec message explicite ✔ |
| 8 | Création après ajout de la ligne | acceptée, IP prise dans le fichier ✔ |
| 9 | Deux lignes invalides | 2 erreurs listées, les autres lignes lues ✔ |
| 10 | Fichier supprimé | bandeau d'alerte, registre utilisable, coordinateur = ce PC ✔ |
| 11 | Modification d'une machine via l'administration (sans champ IP) | enregistrée, IP reprise du fichier ✔ |
| 12 | `PUT /api/registry.php` sans `ip` | accepté ✔ |
| 13 | `diagnostic.php` / `api/config-check.php` | nouveau contrôle présent, 0 échec ✔ |
| 14 | Pages portail, tableau de bord, statistiques, administration, liaison, diagnostic | HTTP 200 ✔ |
| 15 | Étape 11 (joueurs, remise à zéro par machine) après la modification | toujours fonctionnelle ✔ |

---

## 9. Revenir en arrière

Le retour est simple : remettre les fichiers d'origine (`admin.php`,
`api/lib/registry_model.php`, `api/lib/bootstrap.php`, `api/lib/diagnostics.php`,
`css/theme.css`) et supprimer `api/lib/addresses.php` + `config/adresses.txt`.
Les adresses redeviennent alors celles de `data/machines.json` et se règlent à
nouveau dans l'administration.
