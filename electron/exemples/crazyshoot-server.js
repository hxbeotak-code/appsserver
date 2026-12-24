/* ==========================================================================
   crazyshootUI/server.js — VERSION INTÉGRÉE AMZ (étape 5)
   --------------------------------------------------------------------------
   Reprend le fichier d'origine du dépôt hxbeotak-code/crazyshoot et ajoute
   exactement trois choses :
     AJOUT 1  require('./amz-health')
     AJOUT 2  amz.attach(app, {...})     -> expose GET /health
     AJOUT 3  app.listen(port, '0.0.0.0') -> joignable depuis le réseau

   À placer dans crazyshootUI/, avec amz-health.js à côté.
   Si votre fichier local a évolué depuis GitHub, reportez seulement les 3 ajouts.
   ========================================================================== */
const express = require('express');

const cors = require('cors');
const amz = require('./amz-health');          // AJOUT 1

function createServer(onDataReceived) {
  const app = express();
  const port = 3000;

    // Enable CORS
    app.use(cors());

  // Body parser for JSON
  app.use(express.json());

  amz.attach(app, {                            // AJOUT 2 — avant les routes
    game: 'arcade basket',
    version: require('./package.json').version,
  });

  // Example GET endpoint (test)
  app.get('/api/test', (req, res) => {
    res.json({ message: 'Server is running!' });
  });

  // POST endpoint to receive data from the external front-end
  app.post('/api/data', (req, res) => {
    const data = req.body; // { ... }

    // Do something with the data, e.g., store in a database or log it
    console.log('Received data from external front-end:', data);

        // Call the callback passed in from main.js
        if (onDataReceived) {
          onDataReceived(data);
        }

    // Respond with status or message
    res.json({ success: true, received: data , config: "ok"});
  });

  // AJOUT 3 : écoute sur toutes les interfaces (le portail sonde l'IP LAN)
  const serverInstance = app.listen(port, '0.0.0.0', () => {
    console.log(`Server running at http://0.0.0.0:${port}`);
  });
  amz.attachServer(serverInstance);

  return serverInstance;
}

module.exports = { createServer };
