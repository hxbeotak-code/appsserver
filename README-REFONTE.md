# AMZ appsserver — Responsive refresh

## Installation sur XAMPP
1. Faites une copie de sauvegarde de votre dossier `C:\\xampp\\htdocs\\appsserver`.
2. Extrayez le dossier `appsserver` de cette archive dans `C:\\xampp\\htdocs\\`.
3. Ouvrez `http://192.168.1.202/appsserver/` depuis le PC ou un appareil connecté au même réseau local.

## Pages modernisées
- `index.html` : sélection des jeux
- `views/nbplayers.html` : sélection du nombre de joueurs
- `views/config.html` : durée et pseudonymes

## Logique conservée
Les scripts JavaScript existants (`code1.js`, `config.js`, `code.js`, `apiService.js`) et les données/images n'ont pas été modifiés. Les paramètres URL, `sessionStorage`, les noms des jeux et les appels API restent tels qu'ils étaient.

## Important — réseau local
`js/code.js` envoie toujours les données vers les adresses `192.168.1.202`, `192.168.1.200` et `192.168.1.205` sur le port `3000`, selon le jeu choisi. Le fait que le site XAMPP soit accessible en HTTP sur `192.168.1.202` ne garantit pas que ces services API soient actifs sur ces machines. Cette partie n'a volontairement pas été modifiée dans cette refonte visuelle.

## Test conseillé
Testez d'abord les trois pages et les transitions entre elles. Ensuite, testez le démarrage d'une partie pour vérifier la disponibilité des serveurs API de chaque jeu.
