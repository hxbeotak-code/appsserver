# Étape 12 — Les adresses du parc dans un seul fichier

**Date** : 11/12/2026 · **Demande** : « il faut que je puisse changer l'adresse IP du
serveur d'un jeu depuis un seul endroit dans le code ».

Guide pratique complet : [`ADRESSES-IP.md`](ADRESSES-IP.md).

---

## 1. Ce qui a été fait

Un fichier texte, `config/adresses.txt`, contient désormais **toutes** les adresses :

- l'adresse du **coordinateur** (serveur central) ;
- l'**IP de chaque PC de jeu**, une ligne par machine.

```txt
coordinateur = http://192.168.1.202/appsserver/
basket   = 192.168.1.202
connect4 = 192.168.1.200
voltrush = 192.168.1.205
```

Ce fichier est relu à chaque chargement de page et **s'applique par-dessus**
`data/machines.json`. Changer une adresse = modifier une ligne, enregistrer,
actualiser. Aucun redémarrage, aucun cache.

## 2. Décisions

| Point | Choix retenu | Pourquoi |
|---|---|---|
| Périmètre | IP des jeux **et** URL du coordinateur | une seule source pour tout le réseau |
| Format | fichier `.ini` commenté, modifiable au Bloc-notes | lisible par vous, sans outil |
| Saisie dans l'administration | **supprimée** (valeur affichée en lecture seule) | aucune double source possible |
| Priorité | le fichier gagne toujours sur `data/machines.json` | une seule vérité |
| Machine absente du fichier | ancienne adresse conservée + alerte « à compléter » | rien ne casse sur un parc existant |
| Création d'une machine | refusée tant que la ligne n'existe pas, message explicite | aucune machine sans adresse |

Décision tracée : **D30** dans `DECISIONS.md`.

## 3. Fichiers

| Fichier | Nature |
|---|---|
| `config/adresses.txt` | nouveau — le fichier unique |
| `api/lib/addresses.php` | nouveau — lecture, normalisation, application |
| `api/lib/bootstrap.php` | `AMZ_CONFIG` + chargement du module |
| `api/lib/registry_model.php` | application des adresses, suppression des IP en dur, IP plus saisissable |
| `admin.php` | champs « IP » et « Coordinateur » en lecture seule + carte « Adresses du parc » |
| `api/lib/diagnostics.php` | contrôle « Fichier d'adresses lisible » |
| `css/theme.css` | styles de la carte et des valeurs en lecture seule |
| `docs/ADRESSES-IP.md` | guide pratique |
| `LISEZ-MOI.txt` | résumé de l'étape 12 |

## 4. Écrans

- **Administration** : la carte « Adresses du parc » indique le fichier, le nombre
  d'adresses lues, la date de modification et le coordinateur. Les lignes à compléter,
  les lignes sans machine et les erreurs de lecture y sont signalées en clair.
- **Formulaire de machine** : « Adresse IP du PC de jeu » affiche la valeur lue et
  renvoie au fichier ; à la création, « à déclarer » tant que la ligne manque.
- **Réglages** : « Coordinateur (source de vérité) » affiche l'URL lue et rappelle la
  ligne à modifier.
- **Diagnostic** : nouveau contrôle au vert : *3 adresse(s) de jeu lue(s) ·
  coordinateur http://192.168.1.202/appsserver/*.

## 5. Vérifications

19 tests de bout en bout (19 OK / 0 échec) sur le dépôt `appsserver` et sur cette
version : changement d'IP, coordinateur sans `http://`, majuscules/espaces/commentaires,
port par machine, machine sans ligne, création refusée puis acceptée, lignes invalides,
fichier supprimé, enregistrement depuis l'administration sans champ IP, `PUT` d'API sans
`ip`, diagnostic, toutes les pages en HTTP 200.

Détail : `ADRESSES-IP.md` §8.

Contrôle de non-régression : étape 11 (joueurs par partie, remise à zéro par machine,
exports) toujours fonctionnelle.

## 6. Reste à faire

- Tarifs des parties (reporté, montants en FCFA).
- Recopier le dossier sur les autres postes quand le fichier change.
