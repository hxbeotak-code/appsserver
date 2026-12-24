# ÉTAPE 6 / 10 — Administration du parc

> **Statut : livré et testé — en attente de votre validation.**
> Étapes validées : 1 à 5. Décision : `/health` reste technique, **pas de score** (D17).

---

## 1. Ce que vous pouvez faire maintenant, depuis un navigateur

Ouvrir `http://<ip>/appsserver/admin.php` (mot de passe actuel : `amz2026`) :

| Action | Effet |
|---|---|
| **Ajouter une machine** | elle apparaît immédiatement sur le portail, supervisée au cycle suivant |
| **Modifier** | nom, IP, ports, chemins, visuel, couleur, ordre — sans toucher à un fichier |
| **Désactiver / Activer** | la carte reste visible mais grisée, et n'est plus sondée |
| **Supprimer** | retirée du parc ; une copie reste archivée dans `data/deleted-machines.json` |
| **Tester la disponibilité** | via le lien ⚡ Diagnostic de liaison |
| **Réglages** | cycle de supervision, délais, port par défaut, coordinateur |
| **Changer le mot de passe** | remplace le mot de passe par défaut |
| **Exporter le registre** | fichier JSON daté, pour sauvegarde avant modification |

Rien de tout cela ne demande d'ouvrir `machines.json` ni de modifier du JavaScript.

---

## 2. Le formulaire d'une machine

| Champ | Rôle |
|---|---|
| Nom affiché | `ARCADE BASKET` — ce que voit l'exploitant |
| Identifiant | technique (`basket`) ; généré depuis le nom s'il est vide |
| **Adresse IP** | celle du PC de jeu — **c'est le champ qui remplace vos `if / else if`** |
| Port web | 80 par défaut, 8080 si XAMPP y est configuré |
| Port du jeu | 3000 par défaut |
| Clé de jeu historique | `arcade basket` — celle qu'utilisent vos écrans de jeu |
| Chemin du portail | `/appsserver/` |
| Route de lancement | `/api/data` |
| Ordre | position dans la grille |
| Couleur d'accent | teinte de la carte |
| Description | une ligne sous le nom |
| **Visuel** | galerie cliquable des 6 images de `assets/images/web/`, ou chemin/URL libre |
| Machine active | visible et supervisée, ou non |

Champs obligatoires : nom et IP. L'IP est vérifiée : `999.1.1.1` est refusé, un nom de machine
(`pc-basket`) est accepté.

---

## 3. Choix de conception

- **Vrais formulaires HTML** : l'administration fonctionne sans JavaScript (seul le sélecteur
  d'images et la confirmation de suppression utilisent JS — le formulaire reste utilisable à la main).
- **POST → redirection → GET** : après un enregistrement, la page redirige. Un rafraîchissement
  ne rejoue jamais une modification, et un ajout ne peut pas être créé deux fois.
- **Cache invalidé automatiquement** : après chaque modification, l'état du parc est recalculé au
  prochain affichage (plus besoin d'attendre 5 s).
- **Suppression journalisée** : une machine supprimée par erreur est récupérable depuis
  `data/deleted-machines.json` (200 dernières), avec l'heure et l'IP de l'auteur.
- **Protection** : `admin.php` redirige vers la connexion si la session n'est pas ouverte.
  La consultation du portail, de la liaison et du diagnostic reste libre.

---

## 4. Tests exécutés

| # | Test | Attendu | Obtenu |
|---|---|---|---|
| 1 | `GET admin.php` sans session | redirection | ✅ `302 → login.php?redirect=admin.php` |
| 2 | `GET admin.php` avec session | formulaire complet | ✅ `200`, 3 machines listées, réglages et sécurité |
| 3 | Ajout d'une machine valide | ajout + message | ✅ `302`, parc à 4 machines |
| 4 | Ajout invalide (nom « A », port 99999) | erreurs par champ, pas de redirection | ✅ `200` + 2 messages affichés |
| 5 | Modification de l'IP `.210 → .211`, port `3000 → 3050` | URL recalculées | ✅ `launchEndpoint = http://192.168.1.211:3050/api/data` |
| 6 | Désactivation | plus sondée | ✅ `enabled = false`, état `disabled` |
| 7 | Réglages (cycle, délais, coordinateur) | persistés | ✅ relus depuis l'API |
| 8 | Suppression | retirée + archivée | ✅ parc à 3 machines, `deleted-machines.json` écrit |
| 9 | Changement de mot de passe | nouveau mdp actif | ✅ ancien refusé, nouveau accepté |
| 10 | Mot de passe actuel erroné | refus | ✅ message d'erreur, rien de modifié |
| 11 | IP `999.1.1.1` | refus | ✅ « Adresse IPv4 invalide » |
| 12 | IP `192.168.1.210` / nom `pc-basket` | acceptés | ✅ |
| 13 | Export du registre | fichier JSON | ✅ téléchargement `machines-AAAAMMJJ-HHMMSS.json` |

Le parc livré contient toujours exactement vos **3 machines**, avec le cycle remis à **10 000 ms**.

---

## 5. Ce qu'il reste à faire

| Étape | Contenu |
|---|---|
| 7 | API statistiques : périodes (aujourd'hui, semaine, mois, plage libre), par machine, série par jour et par heure |
| 8 | Page « Parties lancées » : indicateurs, filtres de dates, ACTUALISER, RÉINITIALISER (non destructif) |
| 9 | Tableau de bord général : états + compteurs + alertes sur un écran unique |
| 10 | Intégration Connect 4 et Loyinle, documentation d'installation finale, archive complète |

### Points à valider pour l'étape 7

1. Les statistiques doivent-elles être **consolidées par machine** (comme prévu) ou voulez-vous
   aussi un total **par salle** ? *(nécessiterait un champ « salle » sur la machine)*
2. La réinitialisation doit-elle demander **en plus** une confirmation par mot de passe, ou la
   double confirmation suffit-elle ?
3. Souhaitez-vous un **export CSV / Excel** en plus du JSON, pour les rapports mensuels ?
