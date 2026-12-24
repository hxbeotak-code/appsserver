/* ==========================================================================
   voltrushdual / loyinleUI/server.js — VERSION INTÉGRÉE AMZ (étape 10)
   --------------------------------------------------------------------------
   Le dépôt https://github.com/hxbeotak-code/voltrushdual contient le fichier
   server.js VIDE : il faut donc le créer. Celui-ci reprend la structure du
   dépôt crazyshoot (express + POST /api/data) et ajoute ce qui manquait :

     AJOUT 1  GET /health            → sonde technique de supervision
     AJOUT 2  app.listen(0.0.0.0)    → joignable depuis le réseau local
     AJOUT 3  réponse JSON explicite → le portail sait si la configuration
                                        a été acceptée (HTTP 200 = partie comptée)
     AJOUT 4  REMPLACER la data reçue par votre logique de jeu
              (lancerVotrRush(data) ci-dessous)

   Contrat de la configuration reçue du portail (JSON) :
     {
       "pseudo1": "Dora",        // joueur 1 (toujours présent)
       "pseudo2": "Boots",       // joueur 2 (vide si 1 joueur)
       "pseudo3": "",            // toujours vide pour VoltRush
       "pseudo4": "",
       "duration": 5,            // 3, 5 ou 10 (réglé dans l'administration)
       "durationUnit": "min",    // signification de duration
       "nbPlayers": 2,
       "gameId": "voltrush"
     }

   À placer dans loyinleUI/, avec electron/amz-health.js à côté.
   ========================================================================== */
const express = require('express');
const cors = require('cors');

/** Démarre le serveur local du jeu. onDataReceived(data) = votre lancement de partie. */
function createServer(onDataReceived) {
  const app = express();
  const port = 3000;

  app.use(cors());
  app.use(express.json());

  /* ---------- AJOUT 1 : sonde technique (aucune donnée de jeu dedans) ---------- */
  const startedAt = new Date();
  app.get('/health', (req, res) => {
    res.set('Cache-Control', 'no-store');
    res.json({
      status: 'ok',
      app: 'VOLTRUSH',
      game: 'arcade voltrush',
      version: require('./package.json').version,
      uptimeSec: Math.round((Date.now() - startedAt.getTime()) / 1000),
      startedAt: startedAt.toISOString(),
    });
  });

  /* ---------- Route de lancement ---------- */
  app.post('/api/data', (req, res) => {
    const data = req.body || {};

    // Validation minimale : refuse proprement plutôt que de planter le jeu.
    const players = [data.pseudo1, data.pseudo2].filter((p) => typeof p === 'string' && p.trim() !== '');
    if (players.length === 0) {
      return res.status(422).json({ ok: false, error: 'aucun joueur' });
    }
    const duration = Number.parseInt(data.duration, 10) || 5;

    console.log('VoltRush — configuration reçue :', {
      players,
      duration,
      unit: data.durationUnit || 'min',
    });

    // AJOUT 4 — c'est ICI que votre jeu démarre réellement.
    if (typeof onDataReceived === 'function') {
      onDataReceived(data);
    }

    // HTTP 200 = configuration acceptée ⇒ le portail compte la partie.
    return res.json({ ok: true, started: true, players, duration });
  });

  /* ---------- AJOUT 2 : écoute sur toutes les interfaces ---------- */
  const serverInstance = app.listen(port, '0.0.0.0', () => {
    console.log('VoltRush server ready on http://0.0.0.0:' + port);
  });

  return serverInstance;
}

module.exports = { createServer };
