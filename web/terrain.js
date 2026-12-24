'use strict';
/* Mode terrain : tournée gardée dans l'appareil, file d'envoi (IndexedDB), écrans du chauffeur. Utilise les aides de app.js. */

let base;
function bd() {
  base ??= new Promise((ok, ko) => {
    const r = indexedDB.open('madar', 2);
    r.onupgradeneeded = () => {
      for (const n of [...r.result.objectStoreNames]) r.result.deleteObjectStore(n);
      r.result.createObjectStore('cache'); r.result.createObjectStore('file', { keyPath: 'id' }); r.result.createObjectStore('cles');
    };
    r.onsuccess = () => ok(r.result);
    r.onerror = () => ko(r.error);
  });
  return base;
}
async function magasin(nom, mode, f) {
  const db = await bd();
  return new Promise((ok, ko) => {
    const tx = db.transaction(nom, mode), r = f(tx.objectStore(nom));
    tx.oncomplete = () => ok(r.result);
    tx.onerror = tx.onabort = () => ko(tx.error);
  });
}

/* Tout ce qui est gardé est chiffré (AES-GCM) avec une clé non exportable propre à l'appareil :
   une copie du stockage est illisible ; seul le code de l'application, dans ce navigateur, peut déchiffrer. */
let cle;
function cleAppareil() {
  cle ??= (async () => {
    const deja = await magasin('cles', 'readonly', (s) => s.get('cle'));
    if (deja) return deja;
    const neuve = await crypto.subtle.generateKey({ name: 'AES-GCM', length: 256 }, false, ['encrypt', 'decrypt']);
    try { await magasin('cles', 'readwrite', (s) => s.add(neuve, 'cle')); } catch { return magasin('cles', 'readonly', (s) => s.get('cle')); }
    return neuve;
  })();
  return cle;
}
async function chiffrer(v) {
  const iv = crypto.getRandomValues(new Uint8Array(12));
  return { iv, c: await crypto.subtle.encrypt({ name: 'AES-GCM', iv }, await cleAppareil(), new TextEncoder().encode(JSON.stringify(v))) };
}
const dechiffrer = async (x) => JSON.parse(new TextDecoder().decode(await crypto.subtle.decrypt({ name: 'AES-GCM', iv: x.iv }, await cleAppareil(), x.c)));
const lire = async (k) => { const x = await magasin('cache', 'readonly', (s) => s.get(k)); return x ? dechiffrer(x) : undefined; };
const ecrire = async (k, v) => { const x = await chiffrer(v); return magasin('cache', 'readwrite', (s) => s.put(x, k)); };
const oublier = () => magasin('cache', 'readwrite', (s) => s.clear());
/* Seul un compte de terrain laisse des données dans l'appareil ; un autre compte (ou aucun) efface celles du précédent. */
async function garderCompte() {
  const avant = await lire('moi');
  const terrain = moi && ['chauffeur', 'vendeur'].includes(moi.role);
  if (!terrain || (avant && (avant.id !== moi.id || avant.societe !== moi.societe))) await oublier();
  if (terrain) await ecrire('moi', moi);
}

/* File d'envoi : propre à chaque compte, envoyée dans l'ordre ; un refus du serveur est gardé et affiché. */
const cleCompte = () => `${moi.societe}:${moi.id}`;
async function enFile() {
  const compte = cleCompte();
  const l = (await magasin('file', 'readonly', (s) => s.getAll())).filter((x) => x.compte === compte).sort((a, b) => a.rang - b.rang);
  return Promise.all(l.map(async (x) => ({ id: x.id, compte: x.compte, rang: x.rang, refus: x.refus, ...(await dechiffrer(x.secret)) })));
}
const effacerFile = async (file) => { for (const x of file) await magasin('file', 'readwrite', (s) => s.delete(x.id)); };
async function mettreEnFile(action, corps) {
  const id = crypto.randomUUID(), secret = await chiffrer({ action, corps: { ...corps, action_id: id } });
  await magasin('file', 'readwrite', (s) => s.put({ id, compte: cleCompte(), rang: Date.now(), secret }));
}
const marquerRefus = async (id, refus) => {
  const x = await magasin('file', 'readonly', (s) => s.get(id));
  if (x) await magasin('file', 'readwrite', (s) => s.put({ ...x, refus }));
};

/* Après un démarrage sans réseau, le jeton manque : on le reprend avant tout envoi. */
async function reprendreSession() {
  if (jeton || !moi) return;
  let r;
  try { r = await api('moi'); } catch { return; } // toujours sans réseau
  if (r.moi && r.moi.id === moi.id && r.moi.societe === moi.societe) { jeton = r.jeton; return; }
  moi = r.moi; jeton = r.jeton; await garderCompte(); rendre(); // session expirée ou autre compte : seuls les envois non partis restent
}

let envoiEnCours = null;
function synchroniser() {
  envoiEnCours ??= (async () => {
    if (!jeton) return;
    const compte = cleCompte();
    for (const x of await enFile()) {
      if (!moi || cleCompte() !== compte) return;
      if (x.refus) continue;
      try { await api(x.action, x.corps); } catch (e) {
        if (['reseau', 'session', 'serveur'].includes(e.message)) return;
        await marquerRefus(x.id, e.message);
        continue;
      }
      await effacerFile([x]);
    }
  })().finally(() => { envoiEnCours = null; });
  return envoiEnCours;
}

/* Tournée du jour : serveur si possible, sinon copie de l'appareil ; les actions en attente y sont reportées. */
async function tourneesTerrain() {
  await reprendreSession();
  if (!moi) return { liste: [], file: [], horsReseau: false };
  await synchroniser();
  const cle = `${cleCompte()}:${jour}`;
  let liste, horsReseau = false;
  try {
    if (!jeton) throw new Error('reseau');
    liste = await api('tournees.liste', { date: jour });
    await ecrire(cle, liste);
  } catch (e) {
    if (e.message !== 'reseau') throw e;
    horsReseau = true;
    liste = (await lire(cle)) || [];
  }
  if (!moi) return { liste: [], file: [], horsReseau };
  const file = await enFile();
  for (const x of file) {
    if (x.refus) continue;
    for (const to of liste) {
      if (x.action === 'tournees.terminer' && +to.id === +x.corps.id) to.statut = 'terminee';
      for (const a of to.arrets) {
        if (x.action !== 'arrets.terminer' || +a.id !== +x.corps.arret_id) continue;
        a.statut = x.corps.echec ? 'echec' : x.corps.lignes.some((l) => +l.livree < +a.lignes.find((y) => +y.id === +l.id).prevue) ? 'partiel' : 'livre';
        a.montant = x.corps.montant; a.mode = x.corps.mode;
        for (const l of x.corps.lignes) Object.assign(a.lignes.find((y) => +y.id === +l.id), { livree: l.livree, rendue: l.rendue });
      }
    }
  }
  return { liste, file, horsReseau };
}

const designation = (l) => l['designation_' + ['fr', 'en', 'ar'][LANGUE]] || l.designation_fr;
const nombre = (v) => String(+(+v).toFixed(3));
/* Montant dû : connu seulement si toutes les lignes livrées ont un prix (aucun prix inventé). */
function montantDu(lignes, quantiteDe) {
  if (!lignes.length || lignes.some((l) => l.prix_unitaire == null)) return null;
  return lignes.reduce((s, l) => s + quantiteDe(l) * +l.prix_unitaire, 0).toFixed(2);
}

async function maTournee(message) {
  const { liste, file, horsReseau } = await tourneesTerrain();
  if (!moi) return;
  const date = el('input', { type: 'date', value: jour, 'aria-label': t('date'), onchange: (e) => { if (e.target.value) { jour = e.target.value; maTournee().catch(panne); } } });
  const attente = file.filter((x) => !x.refus).length;
  montrer(titre(t('ma_tournee'), date),
    el('p', { class: 'note', role: 'status' }, horsReseau ? t('hors_reseau') + ' ' : '', `${t('a_envoyer')} ${attente} `,
      attente > 0 && bouton(t('envoyer'), () => maTournee().catch(panne))),
    file.filter((x) => x.refus).map((x) => el('p', { class: 'erreur' }, `${t('envoi_refuse')} ${t(x.refus)}`)),
    message && el('p', { class: 'erreur' }, message),
    liste.length ? liste.map((to) => carteTournee(to)) : vide());
}

function carteTournee(to) {
  const restants = to.arrets.filter((a) => a.statut === 'prevu').length;
  const encaisse = to.arrets.reduce((s, a) => s + (+a.montant || 0), 0);
  const retours = to.arrets.flatMap((a) => a.lignes).reduce((s, l) => s + (+l.rendue || 0), 0);
  return el('div', { class: 'carte' },
    el('div', { class: 'ligne' }, el('b', { dir: 'auto' }, to.circuit), el('span', { class: 'note' }, t('statut_' + to.statut))),
    to.statut === 'prevue' && bouton(t('partir'), async () => {
      try { await api('tournees.partir', { id: to.id }); await maTournee(); } catch (e) { maTournee(t(e.message)).catch(panne); }
    }, 'fort'),
    el('ol', {}, to.arrets.map((a) => el('li', {},
      el('div', { class: 'ligne' }, el('span', { dir: 'auto' }, a.nom), el('span', { class: 'puce s-' + a.statut }, t('arret_' + a.statut))),
      a.adresse && el('div', { class: 'note', dir: 'auto' }, a.adresse),
      a.lignes.map((l) => el('div', { class: 'note', dir: 'auto' }, `${nombre(l.livree ?? l.prevue)} ${l.unite} · ${designation(l)}`)),
      el('div', { class: 'ligne' }, el('span', {},
        a.telephone && el('a', { href: 'tel:' + a.telephone.replace(/[^+\d]/g, '') }, t('appeler')), ' ',
        a.lat != null && a.lng != null && el('a', { href: `geo:${a.lat},${a.lng}?q=${a.lat},${a.lng}` }, t('itineraire'))),
        to.statut === 'en_route' && a.statut === 'prevu' && bouton(t('livrer'), () => ecranArret(a), 'fort livrer'))))),
    to.statut !== 'prevue' && el('p', { class: 'note' }, `${t('encaisse')} ${encaisse.toFixed(2)} · ${t('retours')} ${nombre(retours)}`),
    to.statut === 'en_route' && restants === 0 && bouton(t('terminer_tournee'), async () => {
      await mettreEnFile('tournees.terminer', { id: to.id });
      await maTournee();
    }, 'fort'));
}

function zoneSignature() {
  const c = el('canvas', { width: 600, height: 220, class: 'signature', 'aria-label': t('signature') });
  const x = c.getContext('2d');
  let dessine = false, actif = false;
  const point = (e) => { const r = c.getBoundingClientRect(); return [(e.clientX - r.left) * c.width / r.width, (e.clientY - r.top) * c.height / r.height]; };
  const effacer = () => { x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); dessine = false; };
  effacer();
  c.addEventListener('pointerdown', (e) => { actif = true; c.setPointerCapture(e.pointerId); x.beginPath(); x.moveTo(...point(e)); });
  c.addEventListener('pointermove', (e) => { if (!actif) return; x.lineWidth = 3; x.lineCap = 'round'; x.strokeStyle = '#10243f'; x.lineTo(...point(e)); x.stroke(); dessine = true; });
  c.addEventListener('pointerup', () => { actif = false; });
  return { noeud: el('div', {}, el('div', {}, t('signature')), c, bouton(t('effacer'), effacer)), image: () => (dessine ? c.toDataURL('image/png') : '') };
}

/* Position relevée seulement au moment de valider ; son absence ne bloque pas. */
const position = () => new Promise((ok) => {
  if (!navigator.geolocation) { ok({}); return; }
  navigator.geolocation.getCurrentPosition((p) => ok({ lat: p.coords.latitude.toFixed(6), lng: p.coords.longitude.toFixed(6) }), () => ok({}), { timeout: 4000, maximumAge: 60000 });
});

function ecranArret(a) {
  const saisies = a.lignes.map((l) => ({ l,
    livree: el('input', { type: 'text', inputmode: 'decimal', name: 'livree', value: nombre(l.prevue) }),
    rendue: el('input', { type: 'text', inputmode: 'decimal', name: 'rendue', value: '0' }) }));
  const du = () => montantDu(a.lignes, (l) => +(saisies.find((s) => s.l === l).livree.value.replace(',', '.')) || 0);
  const info = el('p', { class: 'note' });
  const majDu = () => { info.textContent = du() === null ? '' : `${t('du')} ${du()}`; };
  saisies.forEach((s) => s.livree.addEventListener('input', majDu));
  majDu();
  const signature = zoneSignature();
  const msg = erreur();
  const f = el('form', { class: 'carte' },
    saisies.map((s) => el('fieldset', {}, el('legend', { dir: 'auto' }, `${designation(s.l)} (${nombre(s.l.prevue)} ${s.l.unite})`),
      el('label', {}, t('qte_livree'), s.livree), el('label', {}, t('qte_rendue'), s.rendue))),
    info, champ('montant', t('montant'), '', 'text'),
    choix('mode', t('mode'), [['', t('aucun')], ['especes', t('especes')], ['cheque', t('cheque')], ['virement', t('virement')]], ''),
    champ('signataire', t('signataire'), ''), signature.noeud, champ('motif', t('motif'), ''), msg,
    el('div', { class: 'ligne' }, bouton(t('valider'), () => valider(false), 'fort valider'), bouton(t('echec'), () => valider(true), 'rate'), bouton(t('annuler'), () => maTournee().catch(panne))));
  f.addEventListener('submit', (e) => e.preventDefault());

  async function valider(echec) {
    const d = Object.fromEntries(new FormData(f));
    const lignes = saisies.map((s) => ({ id: s.l.id, livree: echec ? '0' : s.livree.value.trim().replace(',', '.'), rendue: s.rendue.value.trim().replace(',', '.') || '0' }));
    const decimal = /^\d{1,9}(\.\d{1,3})?$/;
    const montant = d.montant.trim().replace(',', '.');
    const image = signature.image();
    // Mêmes contrôles que le serveur : hors réseau, une saisie fausse doit être refusée tout de suite.
    let faute = '';
    if (lignes.some((l) => !decimal.test(l.livree) || !decimal.test(l.rendue)) || (montant && !decimal.test(montant))) faute = 'champ_invalide';
    else if (lignes.some((l, i) => +l.livree > +a.lignes[i].prevue)) faute = 'quantite_trop_grande';
    else if ((echec || lignes.some((l, i) => +l.livree < +a.lignes[i].prevue)) && !d.motif.trim()) faute = 'motif_requis';
    else if (!echec && !d.signataire.trim()) faute = 'champ_requis';
    else if (!echec && !image) faute = 'signature_requise';
    else if (!echec && +montant > 0 && !d.mode) faute = 'mode_requis';
    if (faute) { msg.textContent = t(faute); return; }
    f.querySelectorAll('button').forEach((b) => { b.disabled = true; });
    try {
      await mettreEnFile('arrets.terminer', { arret_id: a.id, echec, lignes, motif: d.motif, ...(echec ? {} : { signataire: d.signataire, signature: image, montant, mode: d.mode }),
        ...(await position()), fait_le: new Date().toISOString() });
    } catch {
      msg.textContent = t('stockage_plein');
      f.querySelectorAll('button').forEach((b) => { b.disabled = false; });
      return;
    }
    await maTournee();
  }
  montrer(titre(a.nom), f);
}

window.addEventListener('online', () => { if (moi && ['chauffeur', 'vendeur'].includes(moi.role) && !document.querySelector('canvas.signature')) maTournee().catch(panne); });
