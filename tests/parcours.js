// Tous les écrans de tous les profils, FR / EN / AR, clair / sombre, ordinateur et 390 px (après tests/api.php).
const { chromium } = require('playwright');
const base = process.env.MADAR_URL;
(async () => {
  const b = await chromium.launch(), erreurs = [];
  let ecrans = 0;
  async function controle(p, nom) {
    await p.waitForLoadState('networkidle');
    ecrans++;
    const r = await p.evaluate(() => {
      const fixes = [...document.querySelectorAll('body *')].filter((e) => ['fixed', 'sticky'].includes(getComputedStyle(e).position) && getComputedStyle(e).pointerEvents !== 'none') // le décor des fêtes est traversé par les clics
        .map((e) => [e.id || e.className, e.getBoundingClientRect(), e]).filter(([, r]) => r.width && r.height);
      const heurts = [];
      fixes.forEach(([a, x, ea], i) => fixes.slice(i + 1).forEach(([c, y, ec]) => {
        if (!ea.contains(ec) && !ec.contains(ea) && x.left < y.right && y.left < x.right && x.top < y.bottom && y.top < x.bottom) heurts.push(a + ' / ' + c);
      }));
      // Clé de traduction affichée telle quelle = texte manquant.
      const brutes = [...document.querySelectorAll('button,h2,label,option,p,span,b,li')].map((e) => e.textContent.trim()).filter((x) => /^[a-z]+(_[a-z]+)+$/.test(x));
      return { debord: document.documentElement.scrollWidth - innerWidth, heurts, brutes };
    });
    if (r.debord > 0) erreurs.push(`${nom} : débordement ${r.debord}px`);
    if (r.heurts.length) erreurs.push(`${nom} : chevauchement ${r.heurts}`);
    if (r.brutes.length) erreurs.push(`${nom} : texte manquant ${r.brutes}`);
  }
  for (const [largeur, hauteur] of [[1100, 800], [390, 800]]) {
    for (const langue of ['fr', 'en', 'ar']) {
      for (const theme of ['light', 'dark']) {
        for (const compte of [null, 'invitation', 'gerant', 'plan', 'mag', 'caisse', 'chauffeur2', 'vend']) {
          const ctx = await b.newContext({ viewport: { width: largeur, height: hauteur } });
          await ctx.addInitScript(([l, t]) => { localStorage.setItem('madar-lang', l); localStorage.setItem('madar-theme', t); }, [langue, theme]);
          const p = await ctx.newPage(), nom = `${largeur} ${langue} ${theme} ${compte || 'visiteur'}`;
          p.on('pageerror', (e) => erreurs.push(`${nom} : ${e.message}`));
          p.on('console', (m) => m.type() === 'error' && erreurs.push(`${nom} : ${m.text()}`));
          p.on('response', (r) => r.status() >= 400 && erreurs.push(`${nom} : ${r.status()} ${r.url()}`));
          await p.goto(compte === 'invitation' ? `${base}/#invitation=${'b'.repeat(64)}` : base);
          await p.waitForSelector('.connexion');
          if (compte && compte !== 'invitation') {
            await p.fill('[name=societe]', 'DEMOA');
            await p.fill('[name=identifiant]', compte);
            await p.fill('[name=mot_de_passe]', 'essai-12345');
            await p.click('.connexion [type=submit]');
            await p.waitForSelector('#menu button');
            for (let i = 0, n = await p.locator('#menu button').count(); i < n; i++) {
              // On vide la vue pour attendre le nouvel écran, pas l'ancien.
              await p.evaluate(() => document.getElementById('vue').replaceChildren());
              await p.locator('#menu button').nth(i).click();
              await p.waitForFunction(() => document.getElementById('vue').children.length > 0);
              await controle(p, `${nom} page ${i}`);
              const ouvrir = p.locator('#vue > .ligne button.fort, #vue > .carte button').first();
              if (i > 0 && await ouvrir.count()) {
                // Attendre que la fiche ait vraiment remplacé la liste avant de continuer.
                await p.evaluate(() => { document.getElementById('vue').firstElementChild.dataset.ancien = '1'; });
                await ouvrir.click();
                await p.waitForFunction(() => { const x = document.getElementById('vue').firstElementChild; return x && !x.dataset.ancien; });
                await controle(p, `${nom} fiche ${i}`);
              }
            }
          } else await controle(p, nom);
          const attendu = langue === 'ar' ? 'rtl' : 'ltr';
          if (await p.getAttribute('html', 'dir') !== attendu) erreurs.push(`${nom} : sens de lecture`);
          await ctx.close();
        }
      }
    }
  }
  console.log(`${ecrans} écrans, ${erreurs.length} problème(s)`);
  [...new Set(erreurs)].slice(0, 25).forEach((e) => console.log(' - ' + e));
  await b.close();
  process.exit(erreurs.length ? 1 : 0);
})();
