'use strict';
/* Interface : aucun innerHTML, tout le texte passe par des nœuds. */
const VERSION = '2026.12.25.1';
let LANGUE = 0, moi = null, jeton = null, page = '', jour = aujourdhui();
let invitation = /^#invitation=([a-f0-9]{64})$/.exec(location.hash)?.[1] ?? null;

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
  const depart = page;
  let r, j;
  try {
    r = await fetch('api.php?a=' + encodeURIComponent(a), corps === undefined ? {} : {
      method: 'POST', headers: { 'Content-Type': 'application/json', 'X-Jeton': jeton || '' }, body: JSON.stringify(corps),
    });
    j = await r.json();
  } catch { throw new Error('reseau'); }
  // Réponse d'un écran qu'on a déjà quitté : on l'abandonne, pour qu'elle ne remplace pas le nouvel écran.
  if (page !== depart && /\.(liste|releve)$/.test(a)) return new Promise(() => {});
  if (!r.ok) {
    if (j.erreur === 'session') { moi = null; jeton = null; await oublier(); rendre(); }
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

/* ---------- Commandes ---------- */
async function commandes() {
  const liste = await api('commandes.liste', { date: jour });
  const c = peutEcrire() ? await api('commandes.choix', {}) : null;
  const date = el('input', { type: 'date', value: jour, 'aria-label': t('date'), onchange: (e) => { if (e.target.value) { jour = e.target.value; commandes().catch(panne); } } });
  montrer(titre(t('commandes'), date, c && bouton(t('ajouter'), () => commande({ date_livraison: jour, lignes: [{}] }, c), 'fort')),
    liste.length ? liste.map((l) => el('div', { class: 'carte ligne' + (l.statut === 'annulee' ? ' inactif' : '') },
      el('div', {}, el('b', { dir: 'auto' }, l.client), el('div', { class: 'note' }, `${l.lignes.length} ${t('lignes')}`, l.statut === 'annulee' ? ' · ' + t('annulee') : '')),
      c && !l.partie && bouton(t('modifier'), () => commande(l, c)))) : vide());
}

function commande(l, c) {
  const boite = el('div', {}), saisies = [];
  const ajouter = (x) => {
    const art = el('select', {}, c.articles.map((a) => el('option', { value: a.id }, `${designation(a)} (${a.unite})`)));
    const qte = el('input', { type: 'text', inputmode: 'decimal', value: x.quantite ? nombre(x.quantite) : '' });
    const prix = el('input', { type: 'text', inputmode: 'decimal', value: x.prix_unitaire ?? '' });
    if (x.article_id) art.value = x.article_id; else prix.value = c.articles.find((a) => String(a.id) === art.value)?.prix ?? '';
    art.addEventListener('change', () => { prix.value = c.articles.find((a) => String(a.id) === art.value)?.prix ?? ''; });
    const s = { art, qte, prix };
    const bloc = el('fieldset', {}, el('label', {}, t('article'), art), el('label', {}, t('quantite'), qte), el('label', {}, t('prix'), prix),
      bouton(t('retirer'), () => { saisies.splice(saisies.indexOf(s), 1); bloc.remove(); }));
    saisies.push(s); boite.append(bloc);
  };
  l.lignes.forEach(ajouter);
  const annulee = el('input', { type: 'checkbox', checked: l.statut === 'annulee' });
  montrer(titre(t('commandes')), formulaire([
    choix('client_id', t('client'), c.clients.map((x) => [x.id, x.nom]), l.client_id ?? c.clients[0]?.id),
    champ('date_livraison', t('date'), l.date_livraison, 'date'), boite, el('p', {}, bouton(t('ajouter_ligne'), () => ajouter({}))),
    l.id && el('div', { class: 'coches' }, el('label', {}, annulee, ' ', t('annulee'))),
  ], async (d) => {
    await api('commandes.enregistrer', { ...d, id: l.id, annulee: annulee.checked, lignes: saisies.map((s) => ({ article_id: s.art.value, quantite: s.qte.value, prix_unitaire: s.prix.value })) });
    jour = d.date_livraison;
    await commandes();
  }, () => commandes().catch(panne)));
}

/* ---------- Tournées (bureau) ---------- */
async function tournees(message) {
  const liste = await api('tournees.liste', { date: jour });
  const hors = ['gerant', 'planificateur'].includes(moi.role) ? await api('tournees.hors', { date: jour }) : [];
  const date = el('input', { type: 'date', value: jour, 'aria-label': t('date'), onchange: (e) => { if (e.target.value) { jour = e.target.value; tournees().catch(panne); } } });
  const tous = liste.flatMap((x) => x.arrets), compte = (s) => tous.filter((a) => a.statut === s).length;
  montrer(titre(t('tournees'), date,
    peutEcrire() && bouton(t('generer'), async () => {
      try { const r = await api('tournees.generer', { date: jour }); await tournees(`${t('creees')} ${r.creees}`); } catch (e) { panne(e); }
    }, 'fort')),
    message && el('p', { role: 'status' }, message),
    hors.length > 0 && el('p', { class: 'erreur', dir: 'auto' }, `${t('hors_tournee')} ${hors.join(', ')}`),
    tous.length > 0 && el('p', { class: 'note' }, ['livre', 'partiel', 'echec', 'prevu'].map((s) => `${t('arret_' + s)} : ${compte(s)}`).join(' · '),
      ` · ${t('encaisse')} ${tous.reduce((s, a) => s + (+a.montant || 0), 0).toFixed(2)}`),
    liste.length ? liste.map((x) => el('div', { class: 'carte' },
      el('div', { class: 'ligne' }, el('b', { dir: 'auto' }, x.circuit), el('span', { class: 'note' }, t('statut_' + x.statut)),
        peutEcrire() && x.statut === 'prevue' && bouton(t('modifier'), () => tournee(x).catch(panne)),
        peutEcrire() && x.statut === 'prevue' && bouton(t('partir'), async () => {
          try { await api('tournees.partir', { id: x.id }); await tournees(); } catch (e) { panne(e); }
        })),
      el('div', { class: 'note' }, [x.chauffeur, x.vehicule].filter(Boolean).join(' · ')),
      el('ol', {}, x.arrets.map((a) => el('li', {},
        el('div', { class: 'ligne' }, el('span', { dir: 'auto' }, a.nom), el('span', { class: 'puce s-' + a.statut }, t('arret_' + a.statut))),
        a.lignes.map((l) => el('div', { class: 'note', dir: 'auto' }, `${l.livree != null ? nombre(l.livree) + ' / ' : ''}${nombre(l.prevue)} ${l.unite} · ${designation(l)}`
          + (+l.rendue ? ` · ${t('retours')} ${nombre(l.rendue)}` : ''))),
        a.motif && el('div', { class: 'note', dir: 'auto' }, `${t('motif_court')} : ${a.motif}`),
        a.montant && el('div', { class: 'note' }, `${t('encaisse')} ${a.montant} (${t(a.mode)})`),
        +a.signe > 0 && preuve(a)))))) : vide());
}

function preuve(a) {
  const boite = el('div', { class: 'note' });
  boite.append(bouton(t('preuve'), async () => {
    try {
      const r = await api('arrets.preuve', { id: a.id });
      boite.replaceChildren(el('div', { dir: 'auto' }, `${a.signataire} · ${new Date(a.fait_le.replace(' ', 'T') + 'Z').toLocaleString()}`),
        el('img', { src: r.signature, alt: t('signature'), class: 'signature' }));
    } catch (e) { panne(e); }
  }));
  return boite;
}

async function tournee(x) {
  const c = await api('choix', {});
  const ids = x.arrets.map((a) => +a.client_id);
  montrer(titre(x.circuit), formulaire([...affectations(c, x), ordre(ids, c.clients)], async (d) => {
    await api('tournees.modifier', { ...d, id: x.id, clients: ids });
    await tournees();
  }, () => tournees().catch(panne)));
}

/* ---------- Créances, caisse, stock, sauvegardes ---------- */
const table = (tetes, lignes) => el('div', { class: 'carte defile' }, el('table', {}, el('tr', {}, tetes.map((h) => el('th', {}, h))), lignes.map((l) => el('tr', {}, l.map((c) => el('td', { dir: 'auto' }, c))))));
const argent = (v) => (+v).toFixed(2);
const modes = () => ['especes', 'cheque', 'virement'].map((m) => [m, t(m)]);
const peutEncaisser = () => ['gerant', 'caissier'].includes(moi.role);
const quand = (s) => new Date(s.replace(' ', 'T') + 'Z').toLocaleDateString();

async function creances() {
  const l = await api('creances.liste', {});
  montrer(titre(t('creances'), peutEncaisser() && bouton(t('nouveau_reglement'), () => reglement().catch(panne), 'fort'), bouton(t('caisse'), () => caisse().catch(panne))),
    l.length ? table([t('client'), t('solde'), t('anciennete'), t('plafond'), ''], l.map((c) => [c.nom, argent(c.solde), c.jours == null ? '' : `${c.jours} ${t('jours_court')}`,
      c.plafond == null ? '' : el('span', { class: 'puce' + (c.solde > +c.plafond ? ' s-echec' : '') }, argent(c.plafond)),
      bouton(t('releve'), () => releve(c.id).catch(panne))])) : vide());
}

async function reglement() {
  const l = await api('creances.liste', {});
  montrer(titre(t('nouveau_reglement')), formulaire([choix('client_id', t('client'), l.map((c) => [c.id, `${c.nom} (${argent(c.solde)})`]), l[0]?.id),
    champ('montant', t('montant'), ''), choix('mode', t('mode'), modes(), 'especes')],
  async (d) => { await api('creances.regler', d); await creances(); }, () => creances().catch(panne)));
}

async function releve(id) {
  const r = await api('creances.releve', { client_id: id });
  let solde = 0;
  montrer(titre(`${t('releve')} : ${r.client}`, bouton(t('imprimer'), () => window.print(), 'fort'), bouton(t('retour'), () => creances().catch(panne))),
    table([t('date'), t('operation'), t('debit'), t('credit'), t('solde'), ''], r.lignes.map((e) => {
      solde += e.debit - e.credit;
      return [quand(e.le), t('cause_' + e.cause) + (e.mode ? ` (${t(e.mode)})` : ''), +e.debit ? argent(e.debit) : '', +e.credit ? argent(e.credit) : '', argent(solde),
        moi.role === 'gerant' && !e.annule_id && !+e.annulee && bouton(t('annuler_ecriture'), async () => {
          if (!window.confirm(t('confirmer_annulation'))) return;
          try { await api('creances.annuler', { id: e.id }); await releve(id); } catch (x) { panne(x); }
        })];
    })));
}

async function caisse() {
  const l = await api('caisse.liste', { date: jour });
  const date = el('input', { type: 'date', value: jour, 'aria-label': t('date'), onchange: (e) => { if (e.target.value) { jour = e.target.value; caisse().catch(panne); } } });
  montrer(titre(t('caisse'), date, bouton(t('retour'), () => creances().catch(panne))),
    l.length ? l.map((x) => el('div', { class: 'carte' }, el('b', { dir: 'auto' }, x.circuit), el('div', { class: 'note' }, `${x.chauffeur ?? ''} · ${t('statut_' + x.statut)}`),
      el('p', {}, `${t('attendu')} ${argent(x.attendu)}`, x.remis != null && ` · ${t('remis')} ${argent(x.remis)} · ${t('ecart')} ${argent(x.remis - x.attendu)}`),
      x.remis == null && x.statut === 'terminee' && peutEncaisser() && formulaire([champ('remis', t('remis'), argent(x.attendu))],
        async (d) => { await api('caisse.remettre', { id: x.id, ...d }); await caisse(); }))) : vide());
}

async function stock() {
  const l = await api('stock.liste', {});
  const ecrire = ['gerant', 'magasinier'].includes(moi.role);
  montrer(titre(t('stock'), ecrire && bouton(t('mouvement'), () => mouvement(l), 'fort'), bouton(t('exporter'), async () => {
    try { telecharger('madar-inventaire.json', new Blob([JSON.stringify(await api('stock.exporter', {}), null, 2)], { type: 'application/json' })); } catch (e) { panne(e); }
  })), l.length ? table([t('article'), t('depot'), t('embarque')], l.map((a) => [`${designation(a)} (${a.unite})`, nombre(a.depot), nombre(a.embarque)])) : vide());
}

function mouvement(l) {
  montrer(titre(t('mouvement')), formulaire([choix('article_id', t('article'), l.map((a) => [a.id, designation(a)]), l[0]?.id),
    choix('type', t('operation'), ['entree', 'sortie', 'ajout', 'retrait'].map((x) => [x, t('mvt_' + x)]), 'entree'), champ('quantite', t('quantite'), ''), champ('motif', t('motif_stock'), '')],
  async (d) => { await api('stock.mouvement', d); await stock(); }, () => stock().catch(panne)));
}

function telecharger(nom, blob) {
  const a = el('a', { href: URL.createObjectURL(blob), download: nom });
  a.click();
  setTimeout(() => URL.revokeObjectURL(a.href), 1000);
}

async function sauvegardes(message) {
  if (moi.demo) { montrer(titre(t('sauvegardes')), el('p', { class: 'note' }, t('demo_indisponible'))); return; }
  const l = await api('sauvegardes.liste', {});
  montrer(titre(t('sauvegardes'), bouton(t('sauvegarder'), async () => {
    try { await api('sauvegardes.creer', {}); await sauvegardes(); } catch (e) { panne(e); }
  }, 'fort')), message && el('p', { role: 'status' }, message),
  l.length ? l.map((s) => el('div', { class: 'carte ligne' }, el('span', {}, `${new Date(s.date).toLocaleString()} · ${t('sauv_' + s.type)}`),
    el('span', {}, bouton(t('telecharger'), async () => {
      try { const f = await api('sauvegardes.lien', { id: s.id }); telecharger(f.nom, new Blob([Uint8Array.from(atob(f.contenu), (c) => c.charCodeAt(0))])); } catch (e) { panne(e); }
    }), ' ', bouton(t('restaurer'), () => restauration(s))))) : vide());
}

function restauration(s) {
  montrer(titre(t('restaurer')), el('p', { class: 'erreur' }, t('avertir_restauration')),
    formulaire([champ('confirme', t('taper_code'), '')], async (d) => { await api('sauvegardes.restaurer', { id: s.id, ...d }); await sauvegardes(t('restauree')); }, () => sauvegardes().catch(panne)));
}

/* ---------- Aide (même source que naim-kb.json) ---------- */
async function aide() {
  const l = ['fr', 'en', 'ar'][LANGUE];
  montrer(titre(t('aide')), AIDE.filter((x) => moi.role === 'gerant' || x.audience === 'utilisateur')
    .map((x) => el('details', { class: 'carte', id: x.id }, el('summary', {}, x[l][0]), el('p', {}, x[l][1]))));
}

/* Lien d'invitation reçu par e-mail : choix du mot de passe. */
function ecranInvitation(valeur) {
  montrer(el('div', { class: 'connexion' }, el('h2', {}, t('choisir_mdp')), formulaire([champ('mot_de_passe', t('mot_de_passe'), '', 'password')], async (d) => {
    await api('invitation', { jeton: valeur, ...d });
    history.replaceState(null, '', location.pathname);
    invitation = null; rendre();
  })));
}

/* ---------- Navigation ---------- */
function pages() {
  const r = moi.role, p = ['tournees'];
  if (['gerant', 'planificateur', 'magasinier', 'caissier'].includes(r)) p.push('commandes');
  if (['gerant', 'planificateur'].includes(r)) p.push('circuits', 'clients', 'articles', 'vehicules');
  if (r === 'magasinier') p.push('clients', 'articles', 'vehicules');
  if (r === 'caissier') p.push('clients');
  if (['gerant', 'planificateur', 'caissier'].includes(r)) p.push('creances');
  if (['gerant', 'planificateur', 'magasinier'].includes(r)) p.push('stock');
  if (r === 'gerant') p.push('utilisateurs', 'sauvegardes');
  p.push('aide');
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
  if (invitation) { $('menu').replaceChildren(); ecranInvitation(invitation); return; }
  if (!moi) { ecranConnexion(); return; }
  if (location.hash.startsWith('#aide/')) page = 'aide';
  if (!pages().includes(page)) page = 'tournees';
  $('qui').replaceChildren(el('span', { class: 'note', dir: 'auto' }, `${moi.societe_nom} · ${moi.nom} `), bouton(t('deconnexion'), async () => {
    const file = await enFile();
    if (file.some((x) => !x.refus)) { panne(new Error('envois_en_attente')); return; }
    if (file.length && !window.confirm(t('effacer_refus'))) return;
    try { await api('deconnexion', {}); } catch (e) { panne(e); return; }
    await effacerFile(file);
    await oublier();
    moi = null; jeton = null; page = ''; rendre();
  }));
  const libelle = (p) => t(p === 'tournees' && ['chauffeur', 'vendeur'].includes(moi.role) ? 'ma_tournee' : p);
  $('menu').replaceChildren(...pages().map((p) => bouton(libelle(p), () => { page = p; rendre(); }, p === page ? 'actif' : '')));
  const ecrans = { tournees: ['chauffeur', 'vendeur'].includes(moi.role) ? maTournee : tournees, commandes, circuits, creances, stock, sauvegardes, aide };
  (ecrans[page] ? ecrans[page]() : fiches(page)).catch(panne);
  if (moi.licence === 'expire') $('qui').append(el('span', { class: 'erreur' }, ' ' + t('licence_expiree')));
}

async function demarrer() {
  try {
    const r = await api('moi'); moi = r.moi; jeton = r.jeton;
    await garderCompte();
  } catch { moi = (await lire('moi').catch(() => null)) || null; } // sans réseau : dernier chauffeur connecté sur cet appareil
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
if (navigator.serviceWorker?.controller) {
  navigator.serviceWorker.addEventListener('controllerchange', () => { if (!document.querySelector('#vue form')) location.reload(); });
}
BoutonInstaller.monter({ cible: '#installer', icone: 'icon-192.png', langue: ['fr', 'en', 'ar'][LANGUE], serviceWorker: 'sw.js' });
demarrer();
Naim.monter({ app: 'madar', nomApp: 'Madar' });
ThemeDynamique.monter({ mode: 'travail', intensite: 'legere', entete: '#barre' });
