// Génère le kit commercial (captures de la démonstration fictive, PDF, e-mails). MADAR_URL = application locale avec base de test.
const { chromium } = require('playwright'), fs = require('fs'), path = require('path'), { execSync } = require('child_process');
const kit = __dirname, web = path.join(kit, '..', 'web'), T = require('./textes.json'), base = process.env.MADAR_URL;
const AIDE = new Function(fs.readFileSync(path.join(web, 'aide.js'), 'utf8').replace("'use strict';", '') + ';return AIDE;')();
const img = (f) => `data:image/${f.endsWith('.png') ? 'png' : 'jpeg'};base64,` + fs.readFileSync(f).toString('base64');
const e = (s) => s.replace(/&/g, '&amp;').replace(/</g, '&lt;');
const URL_APP = 'https://madar.jawladev.com', ESSAI = 'https://jawladev.com/#madar/essai', CONTACT = 'madar@jawladev.com';
(async () => {
  execSync(`python3 -c "import qrcode; qrcode.make('${ESSAI}').save('${kit}/qr.png')"`);
  const b = await chromium.launch();
  // 1. Captures (données fictives de la démo).
  for (const l of ['fr', 'en', 'ar']) {
    for (const [compte, pages, largeur] of [['demo', ['tournees', 'commandes', 'circuits', 'creances', 'stock'], 1100], ['demo-chauffeur', ['tournees'], 390]]) {
      const ctx = await b.newContext({ viewport: { width: largeur, height: largeur > 500 ? 700 : 780 } });
      await ctx.addInitScript((x) => { localStorage.setItem('madar-lang', x); localStorage.setItem('madar-theme', 'light'); }, l);
      const p = await ctx.newPage();
      await p.goto(base);
      await p.fill('[name=societe]', 'DEMO'); await p.fill('[name=identifiant]', compte); await p.fill('[name=mot_de_passe]', 'demo');
      await p.click('.connexion [type=submit]'); await p.waitForSelector('#menu button');
      await p.addStyleTag({ content: '#installer,#naim,.td-neige,.td-voeux,.td-guirlande,[class^="td-"],[class^="naim"]{display:none!important}' });
      if (l === 'fr' && compte === 'demo') { // une livraison et un encaissement fictifs, pour des écrans parlants
        await p.evaluate(async () => {
          const d = { date: aujourdhui() }, to = (await api('tournees.liste', d))[0];
          await api('tournees.partir', { id: to.id });
          const a = (await api('tournees.liste', d))[0].arrets[0];
          await api('arrets.terminer', { action_id: crypto.randomUUID(), arret_id: a.id, lignes: a.lignes.map((x) => ({ id: x.id, livree: x.prevue, rendue: '0' })), signataire: 'Client fictif', signature: 'data:image/png;base64,iVBORw0KGgo=', montant: '1000', mode: 'especes' });
        });
      }
      for (const page of pages) {
        await p.evaluate((x) => { window.scrollTo(0, 0); page = x; rendre(); }, page);
        await p.waitForLoadState('networkidle'); await p.waitForTimeout(150);
        await p.screenshot({ path: `${kit}/captures/${l}-${largeur > 500 ? page : 'chauffeur'}.jpg`, type: 'jpeg', quality: 78 });
      }
      await ctx.close();
    }
  }
  // 2. Documents PDF et e-mails.
  const logo = img(path.join(web, 'icon-512.png')), qr = img(path.join(kit, 'qr.png'));
  const page = await b.newPage();
  const css = `*{box-sizing:border-box}body{margin:0;font-family:system-ui,Tahoma,sans-serif;color:#10243f}h1,h2{margin:.2em 0}h2{color:#a85a04}img.c{width:100%;border:1px solid #d9e0ea;border-radius:8px}li{margin:.35em 0}.bloc{break-inside:avoid;margin-bottom:14px}.pied{font-size:11px;color:#56667d}.bouton{background:#10243f;color:#fff;border-radius:8px;padding:8px 12px;display:inline-block;font-weight:700}`;
  const pdf = async (nom, l, corps, options, style = '') => {
    await page.setContent(`<!doctype html><html lang="${l}" dir="${T[l].dir}"><meta charset="utf-8"><style>${css}${style}</style><body>${corps}</body></html>`, { waitUntil: 'load' });
    await page.pdf({ path: path.join(kit, nom), printBackground: true, ...options });
  };
  const images = { commandes: 'commandes', circuits: 'circuits', tournees: 'tournees', livraison: 'chauffeur', creances: 'creances', stock: 'stock' };
  for (const l of ['fr', 'en', 'ar']) {
    const t = T[l], points = `<ul>${t.points.map((x) => `<li>${e(x)}</li>`).join('')}</ul>`, cap = (n, w = '') => `<img class="c" style="${w}" src="${img(`${kit}/captures/${l}-${n}.jpg`)}">`;
    await pdf(`manuel-${l}.pdf`, l, `<img src="${logo}" width="120"><h1>Madar · ${e(t.manuel)}</h1><p>${e(t.intro)}</p><p class="pied">${URL_APP} · ${CONTACT}</p>`
      + AIDE.map((x) => `<div class="bloc"><h2>${e(x[l][0])}</h2><p>${e(x[l][1])}</p>${images[x.id] ? cap(images[x.id], x.id === 'livraison' ? 'max-width:260px' : '') : ''}</div>`).join(''),
      { format: 'A4', margin: { top: '16mm', bottom: '16mm', left: '14mm', right: '14mm' } });
    const face = (contenu) => `<section>${contenu}</section>`;
    await pdf(`flyer-a5-${l}.pdf`, l, face(`<img src="${logo}" width="90"><h1>${e(t.slogan)}</h1><p>${e(t.intro)}</p>${cap('tournees')}`)
      + face(`<h2>Madar · مدار</h2>${points}<p class="bouton">${e(t.cta)}</p><p><img src="${qr}" width="120"></p><p class="pied">${ESSAI}<br>${URL_APP} · ${CONTACT}</p>`),
      { format: 'A5' }, 'section{padding:10mm;height:209mm;overflow:hidden;break-after:page}section:last-child{break-after:auto}h1{font-size:22px}');
    const volet = (c) => `<div>${c}</div>`;
    await pdf(`depliant-a4-${l}.pdf`, l, `<section>${volet(`<h2>${e(t.cta)}</h2><img src="${qr}" width="130"><p class="pied">${ESSAI}</p>`)}${volet(`<h2>Madar</h2><p class="pied">${URL_APP}<br>${CONTACT}</p>`)}${volet(`<img src="${logo}" width="120"><h1>${e(t.slogan)}</h1>`)}</section>`
      + `<section>${volet(`<p>${e(t.intro)}</p>${cap('circuits')}${cap('commandes')}`)}${volet(points)}${volet(`${cap('chauffeur', 'max-width:200px')}`)}</section>`,
      { format: 'A4', landscape: true }, 'section{display:grid;grid-template-columns:1fr 1fr 1fr;height:209mm;overflow:hidden;break-after:page}section:last-child{break-after:auto}section>div{padding:10mm 8mm}h1{font-size:20px}');
    for (const [n, objet, texte] of [['1-premier-contact', t.objet1, t.mail1], ['2-direction', t.objet2, t.mail2], ['3-relance', t.objet3, t.mail3]]) {
      fs.writeFileSync(`${kit}/email-${n}-${l}.html`, `<!doctype html>\n<html lang="${l}" dir="${t.dir}"><head><meta charset="utf-8"><title>${e(objet)}</title></head>\n<body style="font-family:Tahoma,Arial,sans-serif;color:#10243f;max-width:600px;margin:auto;padding:16px">\n<h2 style="color:#a85a04">${e(objet)}</h2>\n<p>${e(texte).replace(/\n/g, '<br>')}</p>\n<ul>${t.points.slice(0, 4).map((x) => `<li>${e(x)}</li>`).join('')}</ul>\n<p><a href="${ESSAI}" style="background:#10243f;color:#fff;padding:10px 14px;border-radius:8px;text-decoration:none">${e(t.cta)}</a></p>\n<p style="font-size:12px;color:#56667d">Madar · ${CONTACT} · ${URL_APP}</p>\n</body></html>\n`);
    }
    fs.writeFileSync(`${kit}/message-court-${l}.txt`, t.court + '\n');
  }
  await b.close();
  execSync(`python3 ${kit}/presentation.py`, { stdio: 'inherit' });
  console.log('kit généré');
})().catch((x) => { console.error(x); process.exit(1); });
