/* ==========================================================================
   AMZ GAME MANAGER — module « santé du jeu » pour application Electron
   Étape 5 : fait passer la machine du ORANGE au VERT dans le portail.

   Ce fichier s'ajoute à côté du serveur de votre jeu (celui qui écoute sur
   le port 3000 et reçoit /api/data). Il n'y a rien à installer : aucune
   dépendance, ce n'est que du Node standard.

   ---------------------------------------------------------------------------
   1) EXPRESS (cas de Crazyshoot)
   ---------------------------------------------------------------------------
   const express = require('express');
   const amz = require('./amz-health');          // <-- AJOUT 1

   function createServer(onDataReceived) {
     const app = express();
     app.use(cors());
     app.use(express.json());

     amz.attach(app, {                          // <-- AJOUT 2 (avant les routes)
       game: 'arcade basket',
       version: require('./package.json').version,
     });

     app.post('/api/data', (req, res) => {
       if (onDataReceived) onDataReceived(req.body);
       res.json({ success: true, received: req.body, config: 'ok' });
     });

     const serverInstance = app.listen(3000, '0.0.0.0', () => {   // <-- AJOUT 3
       console.log('Server running on port 3000');
     });
     amz.attachServer(serverInstance, { game: 'arcade basket' });
     return serverInstance;
   }

   ---------------------------------------------------------------------------
   2) NODE HTTP NATIF (si votre jeu n'utilise pas Express)
   ---------------------------------------------------------------------------
   const amz = require('./amz-health');
   const OPTIONS = { game: 'arcade connect4', version: '1.0.0' };

   http.createServer((req, res) => {
     if (amz.handle(req, res, OPTIONS)) return;   // /health est traité ici
     // ... vos routes habituelles
   }).listen(3000, '0.0.0.0');

   ---------------------------------------------------------------------------
   3) TEST IMMÉDIAT, SANS TOUCHER AU JEU
   ---------------------------------------------------------------------------
   Arrêtez le jeu, puis :
     node amz-health.js --port 3000 --game "arcade basket"
   Le portail doit passer au VERT en moins de 10 secondes. Ctrl+C pour arrêter.
   ========================================================================== */
'use strict';

const OS = require('os');

const AMZ_VERSION = '3.0.0';
const DEFAULT_LAUNCH_PATHS = ['/api/data', '/launch', '/api/launch'];

/* -------------------------------------------------------------------------- */
/* État partagé du jeu                                                        */
/* -------------------------------------------------------------------------- */
const state = {
  game: 'jeu inconnu',
  version: '0.0.0',
  startedAt: new Date(),
  lastGameAt: null,
  launchCount: 0,
  lastLaunch: null,
  attached: false,
  server: null,
};

function configure(options) {
  if (!options) return state;
  if (options.game) state.game = String(options.game);
  if (options.version) state.version = String(options.version);
  return state;
}

/** Enregistre une partie reçue (à appeler depuis le handler /api/data). */
function recordLaunch(payload) {
  const now = new Date();
  state.lastGameAt = now;
  state.launchCount += 1;
  state.lastLaunch = {
    at: now.toISOString(),
    players: countPlayers(payload),
    duration: Number((payload && (payload.duration || payload.gametime)) || 0),
  };
  return state.lastLaunch;
}

function countPlayers(payload) {
  if (!payload || typeof payload !== 'object') return 0;
  if (Array.isArray(payload.players)) return payload.players.filter(Boolean).length;
  let n = 0;
  ['pseudo1', 'pseudo2', 'pseudo3', 'pseudo4'].forEach(function (key) {
    if (payload[key]) n += 1;
  });
  return n || Number(payload.playersCount || payload.nbplayers || 0);
}

function uptimeSec() {
  return Math.round((Date.now() - state.startedAt.getTime()) / 1000);
}

/** Corps de la réponse /health — c'est ce que lit le portail. */
function healthPayload(extra) {
  return Object.assign({
    status: 'ok',
    app: 'AMZ GAME',
    amz: AMZ_VERSION,
    game: state.game,
    version: state.version,
    uptimeSec: uptimeSec(),
    startedAt: state.startedAt.toISOString(),
    lastGameAt: state.lastGameAt ? state.lastGameAt.toISOString() : null,
    launches: {
      session: state.launchCount,
      last: state.lastLaunch,
    },
    host: hostname(),
    time: new Date().toISOString(),
  }, extra || {});
}

function hostname() {
  try {
    const nets = OS.networkInterfaces();
    const out = [];
    Object.keys(nets).forEach(function (name) {
      (nets[name] || []).forEach(function (net) {
        if (net.family === 'IPv4' && !net.internal) out.push(net.address);
      });
    });
    return out.join(', ') || 'localhost';
  } catch (e) {
    return 'localhost';
  }
}

/* -------------------------------------------------------------------------- */
/* Express                                                                    */
/* -------------------------------------------------------------------------- */
/**
 * Ajoute GET /health au serveur du jeu.
 * À appeler AVANT la déclaration des routes (Express exécute les middlewares
 * dans leur ordre d'enregistrement).
 */
function attach(app, options) {
  configure(options);
  if (!app || typeof app.use !== 'function') {
    throw new Error('amz-health: passez l\'instance Express (app) en premier argument');
  }
  if (state.attached) return app;
  state.attached = true;

  const launchPaths = (options && options.launchPaths) || DEFAULT_LAUNCH_PATHS;

  // 1. Sonde de santé
  app.get('/health', function (req, res) {
    res.set('Cache-Control', 'no-store');
    res.json(healthPayload());
  });
  app.get('/api/health', function (req, res) {
    res.set('Cache-Control', 'no-store');
    res.json(healthPayload());
  });

  // 2. Comptage automatique : toute configuration acceptée (2xx) est notée.
  app.use(function (req, res, next) {
    if (req.method !== 'POST' || launchPaths.indexOf(req.path || req.url) === -1) {
      return next();
    }
    res.on('finish', function () {
      if (res.statusCode >= 200 && res.statusCode < 300) {
        recordLaunch(req.body);
      }
    });
    next();
  });

  return app;
}

/** Mémorise le serveur HTTP pour pouvoir le relire ou le fermer. */
function attachServer(server, options) {
  if (options) configure(options);
  state.server = server;
  return server;
}

/* -------------------------------------------------------------------------- */
/* Node http natif                                                            */
/* -------------------------------------------------------------------------- */
/**
 * Traite /health sur un serveur http natif.
 * @returns {boolean} true si la requête a été traitée (le jeu ne doit rien faire)
 */
function handle(req, res, options) {
  configure(options);
  const url = (req.url || '').split('?')[0];
  if (url !== '/health' && url !== '/api/health') return false;
  const body = JSON.stringify(healthPayload());
  res.writeHead(200, {
    'Content-Type': 'application/json; charset=utf-8',
    'Cache-Control': 'no-store',
    'Content-Length': Buffer.byteLength(body),
    'Access-Control-Allow-Origin': '*',
  });
  res.end(body);
  return true;
}

/* -------------------------------------------------------------------------- */
/* Mode autonome : node amz-health.js --port 3000 --game "arcade basket"      */
/* -------------------------------------------------------------------------- */
if (require.main === module) {
  const args = process.argv.slice(2);
  if (args.indexOf('--help') !== -1 || args.indexOf('-h') !== -1) {
    console.log([
      'AMZ — serveur de test de santé de jeu',
      '',
      '  node amz-health.js [options]',
      '',
      '  --port     3000              port d\'écoute (défaut 3000)',
      '  --game     "arcade basket"   nom du jeu renvoyé par /health',
      '  --version  1.0.0             version du jeu',
      '  --host     0.0.0.0           interface d\'écoute',
      '',
      '  Routes : GET /health, GET /api/health, POST /api/data',
    ].join('\n'));
    process.exit(0);
  }
  const get = function (name, fallback) {
    const i = args.indexOf('--' + name);
    return i !== -1 && args[i + 1] ? args[i + 1] : fallback;
  };
  const port = Number(get('port', 3000));
  const game = get('game', 'arcade test');
  const version = get('version', '1.0.0');
  const host = get('host', '0.0.0.0');

  configure({ game: game, version: version });

  const http = require('http');
  const server = http.createServer(function (req, res) {
    if (handle(req, res)) return;

    if (req.method === 'POST' && DEFAULT_LAUNCH_PATHS.indexOf((req.url || '').split('?')[0]) !== -1) {
      let raw = '';
      req.on('data', function (chunk) { raw += chunk; });
      req.on('end', function () {
        let payload = {};
        try { payload = raw ? JSON.parse(raw) : {}; } catch (e) { payload = { raw: raw }; }
        recordLaunch(payload);
        const body = JSON.stringify({ success: true, accepted: true, received: payload, config: 'ok' });
        res.writeHead(200, { 'Content-Type': 'application/json', 'Content-Length': Buffer.byteLength(body) });
        res.end(body);
      });
      return;
    }

    res.writeHead(404, { 'Content-Type': 'application/json' });
    res.end(JSON.stringify({ error: 'not found', path: req.url, health: '/health' }));
  });

  server.on('error', function (error) {
    if (error && error.code === 'EADDRINUSE') {
      console.error('Le port ' + port + ' est déjà utilisé.');
      console.error('  → arrêtez le jeu avant de lancer ce test, ou choisissez un autre port : --port 3100');
    } else if (error && error.code === 'EADDRNOTAVAIL') {
      console.error('L\'adresse ' + host + ' n\'existe pas sur ce PC. Utilisez --host 0.0.0.0');
    } else {
      console.error('Erreur serveur :', error && error.message);
    }
    process.exit(1);
  });

  server.listen(port, host, function () {
    console.log('AMZ test server — jeu : ' + game);
    console.log('  santé  : http://' + host + ':' + port + '/health');
    console.log('  lance  : POST http://' + host + ':' + port + '/api/data');
    console.log('Laissez cette fenêtre ouverte, Ctrl+C pour arrêter.');
  });
}

module.exports = {
  attach: attach,
  attachServer: attachServer,
  handle: handle,
  recordLaunch: recordLaunch,
  healthPayload: healthPayload,
  state: state,
  configure: configure,
};
