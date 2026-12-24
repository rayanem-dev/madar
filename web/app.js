'use strict';
/* Interface : aucun innerHTML, tout le texte passe par des nœuds. */
const VERSION = '2026.12.24.1';
let LANGUE = 0, moi = null, jeton = null, page = '', jour = aujourdhui();

const t = (cle) => (TEXTES[cle] ? TEXTES[cle][LANGUE] : cle);
const $ = (id) => document.getElementById(id);
function aujourdhui() { const d = new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); }

function el(nom, attrs, ...enfants) {
  const e = document.createElement(nom);
  for (const [k, v] of Object.entries(attrs || {})) {
    if (k.startsWith('on')) e.addEventListener(k.slice(2), v);
    else if (v === true) e.setAttribute(k, '');
    else if (v !== false && v != null) e.setAttribute(k, v);
  }
  e.append(...enfants.flat().filter((x) => x != null && x !== false));
  return e;
}
const bouton = (texte, action, classe, type) => el('button', { type: type || 'button', class: classe, onclick: action }, texte);
function champ(nom, libelle, valeur, type = 'text') {
  return el('label', {}, libelle, el('input', { name: nom, type, value: valeur ?? '', autocomplete: 'off' }));
}
function choix(nom, libelle, options, valeur) {
  const s = el('select', { name: nom }, options.map(([v, n]) => el('option', { value: v }, n)));
  s.value = valeur ?? '';
  return el('label', {}, libelle, s);
}

async function api(a, corps) {
  let r, j;
  try {
    r = await fetch('api.php?a=' + encodeURIComponent(a), corps === undefined ? {} : {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Jeton': jeton || '' }, body: JSON.stringify(corps),
    });
    j = await r.json();
  } catch { throw new Error('reseau'); }
  if (!r.ok) {
    if (j.erreur === 'session') { moi = null; rendre(); }
    throw new Error(j.erreur || 'serveur');
  }
  return j.donnees ?? j;
}

const erreur = () => el('p', { class: 'erreur', role: 'alert' });
/* Formulaire : envoie, affiche l'erreur sur place, puis revient à la liste. */
function formulaire(contenu, envoyer, annuler) {
  const msg = erreur();
  const f = el('form', { class: 'carte' }, contenu, msg, el('div', { class: 'ligne' },
    bouton(t('enregistrer'), null, 'fort', 'submit'), annuler && bouton(t('annuler'), annuler)));
  f.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    try { await envoyer(Object.fromEntries(new FormData(f))); } catch (e) { msg.textContent = t(e.message); }
  });
  return f;
}
function montrer(...n) { $('vue').replaceChildren(...n.flat().filter(Boolean)); }
const titre = (texte, ...droite) => el('div', { class: 'ligne' }, el('h2', {}, texte), ...droite);
const vide = () => el('p', { class: 'note' }, t('vide'));

/* ---------- Fiches simples : clients, articles, véhicules, comptes ---------- */
const CHAMPS = {
  clients: ['code', 'nom', 'adresse', 'telephone', 'lat', 'lng', 'horaires', 'plafond'],
  articles: ['code', 'designation_fr', 'designation_en', 'designation_ar', 'unite', 'pieces_par_unite', 'code_barres', 'prix'],
  vehicules: ['immatriculation', 'libelle', 'capacite'],
  utilisateurs: ['identifiant', 'nom'],
};
const peutEcrire = () => ['gerant', 'planificateur'].includes(moi.role);
const nomFiche = (e, l) => e === 'articles' ? (l['designation_' + ['fr', 'en', 'ar'][LANGUE]] || l.designation_fr)
  : e === 'vehicules' ? l.immatriculation : l.nom;
const detailFiche = (e, l) => e === 'utilisateurs' ? `${l.identifiant} · ${t(l.role)}`
  : [l.code, l.unite, l.adresse, l.telephone, l.libelle].filter(Boolean).join(' · ');

async function fiches(e) {
  const liste = await api(e + '.liste', {});
  const ecrire = e === 'utilisateurs' || peutEcrire();
  montrer(titre(t(e), ecrire && bouton(t('ajouter'), () => fiche(e, { actif: 1 }), 'fort')),
    liste.length ? liste.map((l) => el('div', { class: 'carte ligne' + (+l.actif ? '' : ' inactif') },
      el('div', {}, el('b', { dir: 'auto' }, nomFiche(e, l)), el('div', { class: 'note' }, detailFiche(e, l), +l.actif ? '' : ' · ' + t('inactif'))),
      ecrire && bouton(t('modifier'), () => fiche(e, l)))) : vide());
}

function fiche(e, l) {
  const contenu = CHAMPS[e].map((c) => champ(c, t(c), l[c]));
  if (e === 'utilisateurs') {
    contenu.push(choix('role', t('role'), ['gerant', 'planificateur', 'magasinier', 'chauffeur', 'vendeur', 'caissier'].map((r) => [r, t(r)]), l.role || 'chauffeur'),
      champ('mot_de_passe', t('nouveau_mdp'), '', 'password'));
  }
  const actif = el('input', { type: 'checkbox', name: 'actif', checked: !!+l.actif });
  contenu.push(el('div', { class: 'coches' }, el('label', {}, actif, ' ', t('actif'))));
  montrer(titre(t(e)), formulaire(contenu, async (d) => {
    await api(e + '.enregistrer', { ...d, id: l.id, actif: actif.checked });
    await fiches(e);
  }, () => fiches(e)));
}

/* ---------- Liste ordonnée de clients (circuit ou tournée) ---------- */
function ordre(ids, clients) {
  const boite = el('div', {});
  const nom = (id) => clients.find((c) => +c.id === id)?.nom ?? '#' + id;
  const dessiner = () => {
    const ajout = el('select', { 'aria-label': t('ajouter_client') }, el('option', { value: '' }, t('ajouter_client')),
      clients.filter((c) => !ids.includes(+c.id)).map((c) => el('option', { value: c.id }, c.nom)));
    ajout.addEventListener('change', () => { if (ajout.value) { ids.push(+ajout.value); dessiner(); } });
    const bouger = (i, pas) => { const j = i + pas; if (j >= 0 && j < ids.length) { [ids[i], ids[j]] = [ids[j], ids[i]]; dessiner(); } };
    const petit = (signe, cle, f) => el('button', { type: 'button', title: t(cle), 'aria-label': t(cle), onclick: f }, signe);
    boite.replaceChildren(el('div', {}, t('arrets')), el('ol', {}, ids.map((id, i) => el('li', {}, el('div', { class: 'ligne' },
      el('span', { dir: 'auto' }, nom(id)), el('span', {}, petit('▲', 'monter', () => bouger(i, -1)), ' ', petit('▼', 'descendre', () => bouger(i, 1)), ' ',
        petit('✕', 'retirer', () => { ids.splice(i, 1); dessiner(); }))))) ), ajout);
  };
  dessiner();
  return boite;
}
const affectations = (c, l) => [
  choix('chauffeur_id', t('chauffeur'), [['', t('aucun')], ...c.chauffeurs.map((x) => [x.id, x.nom])], l.chauffeur_id),
  choix('vehicule_id', t('vehicule'), [['', t('aucun')], ...c.vehicules.map((x) => [x.id, x.nom])], l.vehicule_id),
];

/* ---------- Circuits ---------- */
async function circuits() {
  const [liste, c] = [await api('circuits.liste', {}), await api('choix', {})];
  montrer(titre(t('circuits'), bouton(t('ajouter'), () => circuit({ actif: 1, clients: [], jours: '' }, c), 'fort')),
    liste.length ? liste.map((l) => el('div', { class: 'carte ligne' + (+l.actif ? '' : ' inactif') },
      el('div', {}, el('b', { dir: 'auto' }, l.nom), el('div', { class: 'note' },
        l.jours.split(',').map((j) => t('j' + j)).join(' · '), ' · ', t(+l.frequence === 2 ? 'une_sur_deux' : 'chaque_semaine'))),
      bouton(t('modifier'), () => circuit(l, c)))) : vide());
}

function circuit(l, c) {
  const ids = l.clients.map(Number), jours = l.jours.split(',');
  const cases = [0, 1, 2, 3, 4, 5, 6].map((j) => el('input', { type: 'checkbox', value: j, checked: jours.includes(String(j)) }));
  const actif = el('input', { type: 'checkbox', checked: !!+l.actif });
  montrer(titre(t('circuits')), formulaire([
    champ('nom', t('nom'), l.nom),
    el('div', {}, t('jours')), el('div', { class: 'coches' }, cases.map((x, j) => el('label', {}, x, ' ', t('j' + j)))),
    choix('frequence', t('frequence'), [[1, t('chaque_semaine')], [2, t('une_sur_deux')]], l.frequence || 1),
    champ('depart', t('depart'), l.depart, 'date'), ...affectations(c, l), ordre(ids, c.clients),
    el('div', { class: 'coches' }, el('label', {}, actif, ' ', t('actif'))),
  ], async (d) => {
    await api('circuits.enregistrer', { ...d, id: l.id, clients: ids, actif: actif.checked, jours: cases.filter((x) => x.checked).map((x) => x.value) });
    await circuits();
  }, circuits));
}

/* ---------- Tournées ---------- */
async function tournees(message) {
  const liste = await api('tournees.liste', { date: jour });
  const date = el('input', { type: 'date', value: jour, 'aria-label': t('date'), onchange: (e) => { if (e.target.value) { jour = e.target.value; tournees().catch(panne); } } });
  const terrain = ['chauffeur', 'vendeur'].includes(moi.role);
  montrer(titre(t(terrain ? 'ma_tournee' : 'tournees'), date,
    peutEcrire() && bouton(t('generer'), async () => {
      try { const r = await api('tournees.generer', { date: jour }); await tournees(`${t('creees')} ${r.creees}`); } catch (e) { panne(e); }
    }, 'fort')),
    message && el('p', { role: 'status' }, message),
    liste.length ? liste.map((x) => el('div', { class: 'carte' },
      el('div', { class: 'ligne' }, el('b', { dir: 'auto' }, x.circuit), el('span', { class: 'note' }, t('statut_' + x.statut)),
        peutEcrire() && x.statut === 'prevue' && bouton(t('modifier'), () => tournee(x).catch(panne))),
      el('div', { class: 'note' }, [x.chauffeur, x.vehicule].filter(Boolean).join(' · ')),
      el('ol', {}, x.arrets.map((a) => el('li', {}, el('span', { dir: 'auto' }, a.nom),
        a.adresse && el('div', { class: 'note', dir: 'auto' }, a.adresse),
        terrain && el('div', {}, a.telephone && el('a', { href: 'tel:' + a.telephone.replace(/[^+\d]/g, '') }, t('appeler')), ' ',
          a.lat != null && a.lng != null && el('a', { href: `geo:${a.lat},${a.lng}?q=${a.lat},${a.lng}` }, t('itineraire')))))))) : vide());
}

async function tournee(x) {
  const c = await api('choix', {});
  const ids = x.arrets.map((a) => +a.client_id);
  montrer(titre(x.circuit), formulaire([...affectations(c, x), ordre(ids, c.clients)], async (d) => {
    await api('tournees.modifier', { ...d, id: x.id, clients: ids });
    await tournees();
  }, () => tournees().catch(panne)));
}

/* ---------- Navigation ---------- */
function pages() {
  const r = moi.role, p = ['tournees'];
  if (['gerant', 'planificateur'].includes(r)) p.push('circuits', 'clients', 'articles', 'vehicules');
  if (r === 'magasinier') p.push('clients', 'articles', 'vehicules');
  if (r === 'caissier') p.push('clients');
  if (r === 'gerant') p.push('utilisateurs');
  return p;
}
function panne(e) { if (moi) montrer(el('p', { class: 'erreur', role: 'alert' }, t(e.message))); }

function ecranConnexion() {
  $('menu').replaceChildren(); $('qui').replaceChildren();
  montrer(el('div', { class: 'connexion' }, el('h2', {}, t('connexion')), formulaire([
    champ('societe', t('code_societe')), champ('identifiant', t('identifiant')), champ('mot_de_passe', t('mot_de_passe'), '', 'password'),
  ], async (d) => { await api('connexion', d); await demarrer(); }),
    el('p', { class: 'note' }, el('a', { href: 'https://jawladev.com/#madar/essai' }, t('essayer')))));
  const b = document.querySelector('.connexion button[type=submit]');
  b.textContent = t('se_connecter');
}

function rendre() {
  if (!moi) { ecranConnexion(); return; }
  if (!pages().includes(page)) page = 'tournees';
  $('qui').replaceChildren(el('span', { class: 'note', dir: 'auto' }, `${moi.societe_nom} · ${moi.nom} `), bouton(t('deconnexion'), async () => {
    try { await api('deconnexion', {}); } catch { return; }
    moi = null; jeton = null; page = ''; rendre();
  }));
  const libelle = (p) => t(p === 'tournees' && ['chauffeur', 'vendeur'].includes(moi.role) ? 'ma_tournee' : p);
  $('menu').replaceChildren(...pages().map((p) => bouton(libelle(p), () => { page = p; rendre(); }, p === page ? 'actif' : '')));
  ({ tournees, circuits }[page] ? { tournees, circuits }[page]() : fiches(page)).catch(panne);
}

async function demarrer() {
  try { const r = await api('moi'); moi = r.moi; jeton = r.jeton; } catch { moi = null; }
  rendre();
}

function langue(code) {
  LANGUE = Math.max(0, ['fr', 'en', 'ar'].indexOf(code));
  if (window.BoutonInstaller) BoutonInstaller.maj({ langue: code });
  BasDePage.maj({ copyright: t('droits') });
  rendre();
}

LANGUE = Math.max(0, ['fr', 'en', 'ar'].indexOf(localStorage.getItem('madar-lang') || 'fr'));
BasDePage.monter({
  cible: '#pied', nom: 'Madar', version: VERSION, comparer: { urlSite: 'version.json' },
  copyright: t('droits'), t: (s) => (s === 'version' ? t('version') : s), copyrightLien: { texte: 'JawlaDev', href: 'https://jawladev.com' },
  langues: [['fr', 'Français'], ['ar', 'العربية'], ['en', 'English']], langue: 'fr', cle: 'madar',
  surLangue: (code) => { if (code !== ['fr', 'en', 'ar'][LANGUE]) langue(code); },
});
BoutonInstaller.monter({ cible: '#installer', icone: 'icon-192.png', langue: ['fr', 'en', 'ar'][LANGUE], serviceWorker: 'sw.js' });
demarrer();
