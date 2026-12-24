# « J'ai lancé le jeu, mais les statistiques ne bougent pas »

Ce document répond au cas signalé le 04/12 sur le PC Basket (portail + Electron sur la même machine).

---

## 1. Ce qui est normal dans votre situation

Vous voyez **PORTAIL SEUL 🟠** pour le Basket et **HORS SERVICE 🔴** pour les deux autres jeux.
C'est exactement le comportement attendu :

| Ce que vous voyez | Pourquoi |
|---|---|
| Basket 🟠 portail seul | Le portail répond, mais l'application basket n'expose pas encore `GET /health` (c'est l'étape 5). Orange = « portail allumé, jeu non confirmé ». |
| Connect 4 et Loyinle 🔴 hors service | Les PC `.200` et `.205` n'ont pas encore la v3 : rien ne répond. |

> 🟠 n'est **pas** une erreur : cela veut dire « je vois le portail, je ne vois pas le jeu ».
> L'indicateur passera au vert dès que l'application de jeu répondra `GET /health`
> (module fourni à l'étape 5).

---

## 2. Pourquoi le compteur ne bouge pas

Le compteur ne compte **que les parties lancées depuis le portail**, et seulement si le jeu
répond `200` ou `202`. Trois causes possibles, dans l'ordre de fréquence :

### Cause A — Le jeu a été démarré directement sur le PC
Ouvrir l'application Electron (double-clic, raccourci, démarrage automatique Windows)
**ne compte pas**. C'est volontaire :

- sinon un redémarrage du PC compterait une partie ;
- les tests techniques et l'entretien compteraient aussi ;
- le chiffre deviendrait inutilisable pour mesurer la fréquentation réelle.

👉 Une partie se lance ainsi : **Portail → carte Basket → ▶ Jouer → nombre de joueurs →
pseudos + durée → START**.

### Cause B — Le jeu n'a pas répondu 200 ou 202
Si `/api/data` répond `404` (route absente), `500` (erreur interne), `204`, ou ne répond pas,
la partie est **refusée**. Elle est enregistrée comme *tentative* (visible dans `liaison.php`),
mais n'entre pas dans le compteur.

### Cause C — Vous cherchez un écran de statistiques
L'écran complet (total, aujourd'hui, semaine, mois, par machine, réinitialisation) arrive à
**l'étape 8**. Les compteurs sont déjà enregistrés et consultables dès maintenant :

| Où | Quoi |
|---|---|
| Portail, carte machine | `· 12 parties` sous l'adresse IP |
| Portail, bandeau du haut | `X parties lancées aujourd'hui · Y au total` |
| `liaison.php` | compteur détaillé + derniers lancements + refus |
| `GET /api/launch.php` | JSON : `quick.total`, `quick.today`, `recent`, `attempts` |

---

## 3. La vérification en 3 minutes

### Étape 1 — Confirmer que la v3 est bien en place
```
http://192.168.1.202/appsserver/diagnostic.php
```
Vous devez lire **v3.0.0** et **3 machines déclarées**. Un « 13/14 » avec uniquement
« Coordinateur joignable » en orange est normal (ce PC **est** le coordinateur).

### Étape 2 — Vérifier ce que le jeu répond réellement
```
http://192.168.1.202/appsserver/liaison.php
```
Puis, sur la carte **ARCADE BASKET**, cliquez **« Tester l'envoi »**
*(à faire quand personne ne joue : cela peut démarrer une partie sur la borne)*.

Trois résultats possibles :

| Code reçu | Interprétation | Action |
|---|---|---|
| `200` / `202` | ✅ la liaison fonctionne, le comptage fonctionnera | jouez une vraie partie : le compteur montera |
| `404` | ❌ la route `/api/data` n'existe pas dans le serveur Electron | ajouter la route (module fourni à l'étape 5) ou corriger `launchPath` |
| rien (timeout) | ❌ le serveur Electron n'écoute pas sur le port 3000 | démarrer l'application, vérifier le pare-feu Windows |

### Étape 3 — Lancer une vraie partie et relire le compteur
Portail → **▶ Jouer** → nombre de joueurs → pseudos → **START**.
L'écran affiche « **PARTIE LANCÉE** » avec le code HTTP réel. Retour au portail après 8 s :
la carte doit afficher `· 1 partie`.

---

## 4. Vérifications techniques utiles

| Question | Où regarder |
|---|---|
| Le PC de jeu écoute-t-il sur 3000 ? | Sur ce PC : `netstat -an | findstr :3000` |
| Le pare-feu Windows bloque-t-il ? | Autoriser l'application Electron sur le réseau privé |
| Les événements sont-ils écrits ? | `data/games.json` (créé au premier lancement compté) |
| Une partie a-t-elle été refusée ? | `liaison.php` → ligne rouge « Refusé — HTTP … » avec la réponse du jeu |
| Le compteur a-t-il été remis à zéro ? | `data/games.json` → `resetAt` et `resets` |

---

## 5. Cas particulier : portail et jeu sur le même PC

Cela fonctionne, mais deux points méritent attention :

1. **Ne pas appeler `localhost`** pour le portail depuis une autre machine : le registre utilise
   l'IP LAN (`192.168.1.202`), y compris pour la machine qui héberge le portail.
2. Si le PC Basket est aussi le coordinateur, la sonde « Coordinateur joignable » peut rester
   orange : c'est normal, il se sonde lui-même à travers le réseau.
3. Pour tester tout le parcours **sur ce seul PC** sans dépendre des autres machines :
   `http://192.168.1.202/appsserver/?mode=local` — les cartes ouvrent alors le parcours local.
