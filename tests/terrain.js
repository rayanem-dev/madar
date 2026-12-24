// Parcours du chauffeur : départ, coupure du réseau, livraisons, rechargement hors réseau, puis envoi.
const { chromium } = require('playwright');
const assert = require('node:assert');
const base = process.env.MADAR_URL;
(async () => {
  const b = await chromium.launch(), erreurs = [];
  async function ouvrir(compte, langue = 'fr') {
    const ctx = await b.newContext({ viewport: { width: 390, height: 800 } });
    await ctx.addInitScript((l) => localStorage.setItem('madar-lang', l), langue);
    const p = await ctx.newPage();
    p.on('pageerror', (e) => erreurs.push(e.message));
    await p.goto(base);
    await p.fill('[name=societe]', 'DEMOA'); await p.fill('[name=identifiant]', compte); await p.fill('[name=mot_de_passe]', 'essai-12345');
    await p.click('.connexion [type=submit]');
    await p.waitForSelector('#menu button');
    return { ctx, p };
  }
  const jour = async (p, d) => { await p.fill('#vue input[type=date]', d); await p.locator('#vue input[type=date]').dispatchEvent('change'); await p.waitForLoadState('networkidle'); };
  const signer = async (p) => {
    const c = p.locator('canvas.signature'); await c.scrollIntoViewIfNeeded();
    const r = await c.boundingBox();
    await p.mouse.move(r.x + 20, r.y + 20); await p.mouse.down(); await p.mouse.move(r.x + 120, r.y + 50); await p.mouse.up();
  };
  // Le gérant prépare la tournée du 31 janvier (compte chauffeur2).
  const g = await ouvrir('gerant');
  await g.p.evaluate(async () => {
    const c = await api('choix', {}), o = await api('commandes.choix', {});
    const ch = c.chauffeurs.find((x) => x.nom === 'chauffeur2');
    for (const x of c.clients) await api('commandes.enregistrer', { client_id: x.id, date_livraison: '2027-01-31', lignes: [{ article_id: o.articles[0].id, quantite: '5', prix_unitaire: '20' }] });
    await api('tournees.generer', { date: '2027-01-31' });
    const t = (await api('tournees.liste', { date: '2027-01-31' }))[0];
    await api('tournees.modifier', { id: t.id, chauffeur_id: ch.id, clients: c.clients.map((x) => x.id) });
  });

  const d = await ouvrir('chauffeur2');
  await d.p.evaluate(() => navigator.serviceWorker.ready);
  await jour(d.p, '2027-01-31');
  await d.p.getByRole('button', { name: 'Partir' }).click();
  await d.p.waitForSelector('button.livrer');
  await d.ctx.setOffline(true);

  await d.p.locator('button.livrer').first().click();
  await d.p.click('button.valider');
  assert.match(await d.p.textContent('#vue .erreur'), /réceptionnaire|obligatoire|vide/i, 'saisie incomplète refusée hors réseau');
  await d.p.fill('[name=signataire]', 'M. Exemple'); await signer(d.p);
  await d.p.fill('[name=montant]', '100'); await d.p.selectOption('[name=mode]', 'especes');
  await d.p.click('button.valider');
  await d.p.waitForSelector('.puce.s-livre');
  await d.p.locator('button.livrer').first().click();
  await d.p.fill('[name=motif]', 'Magasin fermé'); await d.p.click('button.rate');
  await d.p.waitForSelector('.puce.s-echec');
  await d.p.getByRole('button', { name: 'Terminer la tournée' }).click();
  await d.p.waitForFunction(() => /Hors réseau.*3/s.test(document.querySelector('#vue [role=status]').textContent), null, { timeout: 8000 })
    .catch(async () => { throw new Error('trois envois attendus : ' + await d.p.textContent('#vue')); });

  await d.p.getByRole('button', { name: 'Déconnexion' }).click();
  await d.p.waitForFunction(() => /Envoyez d’abord/.test(document.querySelector('#vue').textContent), null, { timeout: 8000 });

  const brut = await d.p.evaluate(async () => JSON.stringify([await magasin('cache', 'readonly', (s) => s.getAll()), await magasin('file', 'readonly', (s) => s.getAll())]));
  assert.ok(!/Exemple|M\. |data:image|chauffeur2/.test(brut), 'stockage chiffré');

  await d.p.reload(); // hors réseau : l'application et la tournée viennent de l'appareil
  await d.p.waitForSelector('#menu button');
  await jour(d.p, '2027-01-31').catch(() => {});
  await d.p.waitForSelector('.puce.s-livre');
  assert.match(await d.p.textContent('#vue'), /Terminée/);

  await d.ctx.setOffline(false);
  await d.p.evaluate(() => maTournee());
  await d.p.waitForFunction(() => /Envois en attente : 0/.test(document.querySelector('#vue').textContent));
  const t = await g.p.evaluate(async () => (await api('tournees.liste', { date: '2027-01-31' }))[0]);
  assert.strictEqual(t.statut, 'terminee');
  assert.deepStrictEqual(t.arrets.map((a) => a.statut).sort(), ['echec', 'livre']);

  // Bureau : suivi, preuve et formulaire de commande, sans débordement à 390 px, en arabe aussi.
  for (const langue of ['fr', 'ar']) {
    const o = await ouvrir('gerant', langue);
    await jour(o.p, '2027-01-31');
    await o.p.locator('#vue .note button').first().click();
    await o.p.waitForSelector('img.signature');
    const large = () => o.p.evaluate(() => document.documentElement.scrollWidth - innerWidth);
    assert.ok(await large() <= 0, 'suivi ' + langue);
    await o.p.screenshot({ path: `${process.env.CAPTURES || '/tmp'}/suivi-${langue}.png` });
    await o.p.locator('#menu button').nth(1).click(); await o.p.waitForLoadState('networkidle');
    await o.p.locator('#vue > .ligne button.fort').click();
    assert.ok(await large() <= 0, 'commande ' + langue);
  }
  // ---- Téléphone partagé et mise à jour ----
  const fs = require('node:fs'), lu = (f) => fs.readFileSync('web/' + f, 'utf8');
  const version = JSON.parse(lu('version.json')).version;
  assert.ok(lu('sw.js').includes(`'madar-${version}'`) && lu('app.js').includes(`VERSION = '${version}'`), 'versions alignées');
  const caches = await d.p.evaluate(async () => {
    const r = [];
    for (const n of await window.caches.keys()) r.push([n, (await (await window.caches.open(n)).keys()).map((q) => q.url)]);
    return r;
  });
  assert.deepStrictEqual(caches.map((c) => c[0]), ['madar-' + version]);
  assert.ok(caches[0][1].every((u) => !u.includes('.php')), 'aucune réponse d’API en cache');
  const appareil = () => d.p.evaluate(async () => ({ cache: await magasin('cache', 'readonly', (s) => s.getAllKeys()), file: (await magasin('file', 'readonly', (s) => s.getAll())).length }));
  const bouton = (nom) => d.p.getByRole('button', { name: nom });
  const entrer = async (societe, compte) => {
    await d.p.fill('[name=societe]', societe); await d.p.fill('[name=identifiant]', compte); await d.p.fill('[name=mot_de_passe]', 'essai-12345');
    await d.p.click('.connexion [type=submit]'); await d.p.waitForSelector('#menu button');
  };
  assert.ok((await appareil()).cache.length >= 2, 'la tournée du chauffeur est gardée');
  await bouton('Déconnexion').click();
  await d.p.waitForSelector('.connexion');
  assert.deepStrictEqual(await appareil(), { cache: [], file: 0 }, 'tout est effacé à la déconnexion');

  // Session expirée : plus rien de lisible hors réseau.
  await entrer('DEMOA', 'chauffeur2'); await jour(d.p, '2027-01-31');
  await d.ctx.clearCookies(); await d.p.reload(); await d.p.waitForSelector('.connexion');
  assert.deepStrictEqual((await appareil()).cache, []);
  await d.ctx.setOffline(true); await d.p.reload(); await d.p.waitForSelector('.connexion');
  assert.ok(!(await d.p.textContent('body')).includes('Exemple'), 'aucune donnée après expiration');
  await d.ctx.setOffline(false);

  // Envoi non parti d'un chauffeur : ni visible ni envoyé par le compte suivant (autre société).
  await entrer('DEMOA', 'chauffeur2'); await jour(d.p, '2027-01-31');
  await d.p.evaluate(() => mettreEnFile('tournees.terminer', { id: 999999 }));
  await d.ctx.clearCookies(); await d.p.reload(); await d.p.waitForSelector('.connexion');
  await d.p.evaluate(async () => { await api('connexion', { societe: 'DEMOA', identifiant: 'gerant', mot_de_passe: 'essai-12345' }); });
  await d.p.reload(); await d.p.waitForSelector('#menu button');
  assert.deepStrictEqual(await appareil(), { cache: [], file: 1 }, 'un compte de bureau ne garde rien ; l’envoi attend son chauffeur');
  assert.strictEqual(await d.p.evaluate(async () => (await enFile()).length), 0);

  await d.ctx.clearCookies(); await d.p.reload(); await d.p.waitForSelector('.connexion');
  await entrer('DEMOA', 'chauffeur2'); await jour(d.p, '2027-01-31');
  await d.ctx.clearCookies();
  await d.p.evaluate(async () => { await api('connexion', { societe: 'DEMOB', identifiant: 'livreur', mot_de_passe: 'essai-12345' }); });
  await d.p.reload(); await d.p.waitForSelector('#menu button');
  await d.p.waitForLoadState('networkidle');
  await d.ctx.setOffline(true); await d.p.reload(); await d.p.waitForSelector('#menu button');
  await jour(d.p, '2027-01-31').catch(() => {});
  assert.ok(!/Exemple|chauffeur2|Centre/.test(await d.p.textContent('body')), 'aucune donnée de la société précédente');
  assert.strictEqual(await d.p.evaluate(async () => (await enFile()).length), 0);
  await d.ctx.setOffline(false);

  await d.p.screenshot({ path: `${process.env.CAPTURES || '/tmp'}/chauffeur.png` });
  assert.deepStrictEqual(erreurs, []);
  console.log('parcours terrain : réussi');
  await b.close();
})().catch((e) => { console.error(e.message); process.exit(1); });
