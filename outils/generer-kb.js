// Génère web/naim-kb.json à partir de web/aide.js et web/version.json.
const fs = require('fs'), path = require('path');
const web = path.join(__dirname, '..', 'web');
const AIDE = new Function(fs.readFileSync(path.join(web, 'aide.js'), 'utf8').replace("'use strict';", '') + ';return AIDE;')();
const { version } = JSON.parse(fs.readFileSync(path.join(web, 'version.json'), 'utf8'));
const passages = AIDE.flatMap((x) => ['fr', 'en', 'ar'].map((langue) => ({ id: x.id, langue, titre: x[langue][0], texte: x[langue][1], url: '#aide/' + x.id, audience: x.audience })));
for (const p of passages) if (p.texte.length < 40 || p.texte.length > 1200 || p.titre.length > 120) throw new Error('longueur hors contrat : ' + p.id + ' ' + p.langue);
const sortie = JSON.stringify({ schema: 1, appli: 'madar', version, passages }, null, 1) + '\n';
if (process.argv.includes('--verifier')) {
  if (fs.readFileSync(path.join(web, 'naim-kb.json'), 'utf8') !== sortie) { console.error('naim-kb.json périmé : node outils/generer-kb.js'); process.exit(1); }
} else fs.writeFileSync(path.join(web, 'naim-kb.json'), sortie);
