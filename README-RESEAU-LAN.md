# AMZ appsserver — portail multi-machines LAN

## Architecture

Chaque ordinateur de jeu héberge la même application sous `/appsserver/` avec XAMPP.
La page `index.html` est le portail de sélection des machines. Le registre centralisé
`js/game-registry.js` indique, pour chaque jeu, son identifiant, son titre historique,
son adresse IP, son chemin d'application et son image.

Lorsqu'un utilisateur clique sur une carte, le navigateur ouvre l'instance XAMPP de
la machine cible avec `?launch=<id>`. Cette instance redirige ensuite vers son propre
flux `views/nbplayers.html` puis `views/config.html`.

Au moment de l'envoi de la configuration, `js/code.js` recherche l'adresse IP dans
le même registre et transmet les données au serveur de jeu via `js/apiService.js`
(port TCP 3000). La liste des IP n'est donc plus dupliquée dans une chaîne de if/else.

## Machines actuellement enregistrées

| Jeu | IP | URL de configuration |
|---|---|---|
| Arcade Connect4 | 192.168.1.200 | http://192.168.1.200/appsserver/ |
| Arcade Basket | 192.168.1.202 | http://192.168.1.202/appsserver/ |
| Arcade Loyinle | 192.168.1.205 | http://192.168.1.205/appsserver/ |

## Ajouter une machine

1. Copier le dossier `appsserver` sur le nouvel ordinateur XAMPP.
2. Ouvrir `js/game-registry.js`.
3. Ajouter un objet dans `AMZ_GAME_REGISTRY` avec un `id` unique, le `title` exact
   utilisé par le jeu, le nom affiché, l'IP LAN, `appPath`, l'image et le texte alternatif.
4. Placer l'image dans `assets/images/` et indiquer son chemin.
5. Déployer le même `js/game-registry.js` sur chacun des serveurs XAMPP du réseau.
6. Vérifier que le serveur Electron du jeu cible écoute sur le port 3000 et accepte
   les requêtes HTTP POST provenant du navigateur (CORS si nécessaire).

Exemple :

```js
{
  id: "nouveau-jeu",
  title: "arcade nouveaujeu",
  name: "ARCADE NOUVEAU JEU",
  description: "Description du jeu",
  ip: "192.168.1.210",
  appPath: "/appsserver/",
  image: "assets/images/nouveaujeu.jpg",
  alt: "Arcade Nouveau Jeu"
}
```

## Déploiement et tests

- Faire une sauvegarde du dossier `appsserver` sur chaque machine avant remplacement.
- Copier la version identique sur les trois machines actuelles.
- Depuis un navigateur d'un appareil du LAN, ouvrir `http://192.168.1.202/appsserver/`
  (ou l'adresse de n'importe quel serveur) : le même portail doit s'afficher.
- Cliquer Connect4 : le navigateur doit atteindre `192.168.1.200` puis afficher le choix
  du nombre de joueurs.
- Répéter pour Basket et Loyinle.
- Terminer une configuration et vérifier la réception par le serveur de jeu concerné
  sur `IP:3000/api/data`.

## Important — limites de la version actuelle

- Le registre est volontairement répliqué sur chaque serveur pour que le portail reste
  accessible même si une machine est arrêtée. Il faut donc déployer la même version du
  registre sur toutes les machines lors d'un ajout ou changement d'IP.
- Les adresses sont des IP LAN statiques/réservées par le routeur. Éviter qu'elles changent.
- Le statut en ligne/hors ligne n'est pas encore mesuré : les cartes affichent les
  machines enregistrées, pas une disponibilité vérifiée en temps réel.
- Les navigateurs peuvent bloquer les appels HTTP vers le port 3000 selon les règles
  CORS et les politiques de contenu mixte. Tester depuis chaque appareil et configurer
  le serveur Electron en conséquence.
- Aucun changement de logique de jeu ou de format du payload envoyé n'est prévu.
