/*!
 * Naïm (نعيم) — brique d'interface de l'assistant JawlaDev. Fichier autonome (style inclus), sans dépendance, à copier tel quel dans chaque projet.
 *  • bouton flottant + panneau de questions ; phase 1 : cartes « titre + extrait + Lire la suite » (texte publié, jamais généré) ;
 *  • deux modes du même assistant : « vitrine » (app: 'vitrine' : oriente, propose démo / évaluation / formulaire) et « application » (app: '<nom>' : aide de CETTE application) ;
 *  • langue et thème repris de basdepage (<html lang>, <html dir>, <html data-theme>) et suivis en direct ; arabe de droite à gauche ;
 *  • aucun innerHTML avec des données (tout passe par textContent) ; clavier : Entrée envoie, Échap ferme ; mention « assistant automatique » ;
 *  • aucune conversation conservée (mémoire de la page seulement) ; aucun cookie ni stockage.
 * Usage : Naim.monter({ app: 'vitrine' })   (voir README.md)
 */
(function (root, factory) { if (typeof module === 'object' && module.exports) module.exports = factory(); else root.Naim = factory(); })(typeof self !== 'undefined' ? self : this, function () {
  'use strict';
  var VERSION = '1.3.0';
  var QUESTION_MAX = 300;

  /* ---------- textes FR / EN / AR (un test vérifie qu'aucune traduction ne manque) ---------- */
  var TEXTES = {
    fr: {
      nom: 'Naïm', ouvrir: 'Poser une question à Naïm', fermer: 'Fermer', titre: 'Naïm · نعيم', sousTitre: 'Assistant automatique',
      champ: 'Votre question', placeholder: 'Écrivez votre question…', envoyer: 'Envoyer', cherche: 'Je cherche dans l\'aide…',
      introVitrine: 'Bonjour, je suis Naïm, l\'assistant automatique de JawlaDev. Décrivez votre activité ou posez une question sur nos applications.',
      introApp: 'Bonjour, je suis Naïm, l\'assistant automatique. Posez une question sur l\'utilisation de {app} : je réponds avec l\'aide publiée.',
      note: 'Assistant automatique : il ne cite que l\'aide publiée. N\'écrivez pas de données personnelles.',
      lire: 'Lire la suite', source: 'Source', vous: 'Vous', reponseDe: 'Réponse de Naïm',
      actEssai: 'Essayer gratuitement', actOuvrir: 'Ouvrir l\'application', actFormulaire: 'Contacter l\'équipe',
      ecrire: 'Écrire à {email}', formulaire: 'Ouvrir le formulaire',
      erreurReseau: 'Je n\'arrive pas à joindre le service pour le moment. Réessayez dans un instant.', erreurLimite: 'Trop de questions en peu de temps. Réessayez dans une minute.', erreurLongue: 'La question est trop longue (300 caractères au plus).',
      suggestions: 'Exemples de questions', s1: 'Je gère une station service', s2: 'J\'ai une crèche', s3: 'Comment vous contacter ?'
    },
    en: {
      nom: 'Naïm', ouvrir: 'Ask Naïm a question', fermer: 'Close', titre: 'Naïm · نعيم', sousTitre: 'Automatic assistant',
      champ: 'Your question', placeholder: 'Type your question…', envoyer: 'Send', cherche: 'Searching the help…',
      introVitrine: 'Hello, I\'m Naïm, JawlaDev\'s automatic assistant. Describe your activity or ask a question about our applications.',
      introApp: 'Hello, I\'m Naïm, the automatic assistant. Ask a question about using {app}: I answer with the published help.',
      note: 'Automatic assistant: it only quotes the published help. Do not enter personal data.',
      lire: 'Read more', source: 'Source', vous: 'You', reponseDe: 'Answer from Naïm',
      actEssai: 'Try for free', actOuvrir: 'Open the application', actFormulaire: 'Contact the team',
      ecrire: 'Write to {email}', formulaire: 'Open the form',
      erreurReseau: 'I can\'t reach the service right now. Please try again in a moment.', erreurLimite: 'Too many questions in a short time. Please try again in a minute.', erreurLongue: 'The question is too long (300 characters at most).',
      suggestions: 'Example questions', s1: 'I own a petrol station', s2: 'Which app can I use to run a nursery?', s3: 'How do I contact you?'
    },
    ar: {
      nom: 'نعيم', ouvrir: 'اطرح سؤالاً على نعيم', fermer: 'إغلاق', titre: 'نعيم · Naïm', sousTitre: 'مساعد آلي',
      champ: 'سؤالك', placeholder: 'اكتب سؤالك…', envoyer: 'إرسال', cherche: 'أبحث في المساعدة…',
      introVitrine: 'مرحبًا، أنا نعيم، المساعد الآلي لـ JawlaDev. صِف نشاطك أو اطرح سؤالًا عن تطبيقاتنا.',
      introApp: 'مرحبًا، أنا نعيم، المساعد الآلي. اطرح سؤالًا عن استعمال {app}: أجيب انطلاقًا من المساعدة المنشورة.',
      note: 'مساعد آلي: يقتبس فقط من المساعدة المنشورة. لا تكتب بيانات شخصية.',
      lire: 'اقرأ المزيد', source: 'المصدر', vous: 'أنت', reponseDe: 'جواب نعيم',
      actEssai: 'جرّب مجانًا', actOuvrir: 'افتح التطبيق', actFormulaire: 'تواصل مع الفريق',
      ecrire: 'راسل {email}', formulaire: 'افتح النموذج',
      erreurReseau: 'تعذّر الوصول إلى الخدمة حاليًا. أعد المحاولة بعد قليل.', erreurLimite: 'أسئلة كثيرة في وقت قصير. أعد المحاولة بعد دقيقة.', erreurLongue: 'السؤال طويل جدًا (300 حرف على الأكثر).',
      suggestions: 'أمثلة على الأسئلة', s1: 'عندي محطة وقود', s2: 'كيف أتواصل معكم؟', s3: 'أريد لعب الدومينو'
    }
  };

  /* ---------- style (palette Naïm : bleu et orange du logo ; reprend les variables --bdp-* de basdepage si elles existent) ---------- */
  var CSS = [
    '.naim-racine{--naim-accent:var(--bdp-accent,#1d4e89);--naim-on-accent:var(--bdp-on-accent,#fff);--naim-orange:#e8892b;--naim-bg:var(--bdp-card,#fff);--naim-ink:var(--bdp-ink,#1b2733);--naim-muted:var(--bdp-muted,#566676);--naim-line:var(--bdp-line,#d3dce6);--naim-carte:#f3f7fb;--naim-ombre:0 10px 30px rgba(15,35,60,.22);position:fixed;z-index:40;bottom:calc(14px + env(safe-area-inset-bottom,0px));inset-inline-start:auto;left:14px;font:15px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,"Noto Sans Arabic","Noto Naskh Arabic",Arial,sans-serif;color:var(--naim-ink);box-sizing:border-box}',
    'html[data-theme="dark"] .naim-racine{--naim-accent:var(--bdp-accent,#6fa8dc);--naim-on-accent:var(--bdp-on-accent,#0b1620);--naim-bg:var(--bdp-card,#16222f);--naim-ink:var(--bdp-ink,#e8eef4);--naim-muted:var(--bdp-muted,#a3b3c3);--naim-line:var(--bdp-line,#2c3d4f);--naim-carte:#1d2c3b;--naim-ombre:0 10px 30px rgba(0,0,0,.55)}',
    '.naim-racine.naim-droite{left:auto;right:14px}',
    '.naim-racine *,.naim-racine *::before,.naim-racine *::after{box-sizing:border-box}',
    '.naim-bouton{display:inline-flex;align-items:center;justify-content:center;width:54px;height:54px;padding:0;border:0;border-radius:50%;background:var(--naim-accent);color:var(--naim-on-accent);font:inherit;font-weight:600;cursor:pointer;box-shadow:var(--naim-ombre)}',
    '.naim-bouton svg{width:28px;height:28px;flex:none}',
    '.naim-bouton-texte{position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}',
    '.naim-bouton:hover{filter:brightness(1.08)}',
    '.naim-racine button:focus-visible,.naim-racine a:focus-visible,.naim-racine input:focus-visible{outline:3px solid var(--naim-orange);outline-offset:2px}',
    '.naim-panneau{position:absolute;bottom:64px;left:0;width:min(390px,calc(100vw - 28px));max-height:min(600px,calc(100vh - 100px));max-height:min(600px,calc(100dvh - 100px));display:flex;flex-direction:column;background:var(--naim-bg);border:1px solid var(--naim-line);border-radius:16px;box-shadow:var(--naim-ombre);overflow:hidden}',
    '.naim-droite .naim-panneau{left:auto;right:0}',
    '.naim-panneau[hidden]{display:none}',
    '.naim-tete{display:flex;align-items:center;gap:10px;padding:10px 12px;background:var(--naim-accent);color:var(--naim-on-accent)}',
    '.naim-tete-texte{flex:1;min-width:0}',
    '.naim-titre{margin:0;font-size:16px;font-weight:700;line-height:1.2}',
    '.naim-sous{margin:0;font-size:12px;opacity:.9}',
    '.naim-fermer{flex:none;width:36px;height:36px;border:0;border-radius:50%;background:transparent;color:inherit;font-size:22px;line-height:1;cursor:pointer}',
    '.naim-fermer:hover{background:rgba(255,255,255,.18)}',
    '.naim-journal{position:relative;flex:1;min-height:120px;overflow-y:auto;overflow-x:hidden;padding:12px;display:flex;flex-direction:column;gap:10px;overflow-wrap:anywhere}',
    '.naim-msg{max-width:100%;min-width:0}',
    '.naim-vous{align-self:flex-end;max-width:88%;background:var(--naim-accent);color:var(--naim-on-accent);padding:8px 12px;border-radius:14px;border-end-end-radius:4px}',
    '.naim-naim{align-self:stretch;display:grid;grid-template-columns:28px minmax(0,1fr);column-gap:8px;row-gap:8px}',
    '.naim-naim>*{grid-column:2}',
    '.naim-naim>.naim-avatar{grid-column:1;grid-row:1;align-self:start}',
    '.naim-avatar{display:inline-flex;width:28px;height:28px;flex:none}',
    '.naim-avatar svg{width:28px;height:28px;display:block}',
    '.naim-tete .naim-avatar{width:34px;height:34px;background:#fff;border-radius:50%;box-shadow:0 0 0 2px rgba(255,255,255,.55)}',
    '.naim-tete .naim-avatar svg{width:34px;height:34px}',
    '.naim-bulle{background:var(--naim-carte);border:1px solid var(--naim-line);padding:8px 12px;border-radius:14px;border-end-start-radius:4px;margin:0}',
    '.naim-carte{background:var(--naim-carte);border:1px solid var(--naim-line);border-inline-start:4px solid var(--naim-orange);border-radius:10px;padding:10px 12px;display:flex;flex-direction:column;gap:6px}',
    '.naim-carte h3{margin:0;font-size:15px;line-height:1.3;color:var(--naim-ink)}',
    '.naim-carte p{margin:0;color:var(--naim-ink)}',
    '.naim-lien{align-self:flex-start;color:var(--naim-accent);font-weight:600;text-decoration:underline;text-underline-offset:3px}',
    'html[data-theme="dark"] .naim-lien{color:var(--naim-accent)}',
    '.naim-actions{display:flex;flex-wrap:wrap;gap:6px;margin-top:2px}',
    '.naim-action{display:inline-flex;align-items:center;min-height:36px;padding:0 12px;border-radius:999px;border:1px solid var(--naim-accent);background:transparent;color:var(--naim-accent);font:inherit;font-size:14px;font-weight:600;text-decoration:none}',
    '.naim-action.naim-primaire{background:var(--naim-accent);color:var(--naim-on-accent)}',
    '.naim-action:hover{filter:brightness(1.1)}',
    '.naim-puces{display:flex;flex-wrap:wrap;gap:6px}',
    '.naim-puce{min-height:34px;padding:0 12px;border:1px solid var(--naim-line);border-radius:999px;background:var(--naim-bg);color:var(--naim-ink);font:inherit;font-size:14px;cursor:pointer;text-align:start}',
    '.naim-puce:hover{border-color:var(--naim-accent)}',
    '.naim-attente{color:var(--naim-muted);font-style:italic;margin:0}',
    '.naim-form{display:flex;gap:6px;padding:10px 12px 6px;border-top:1px solid var(--naim-line);background:var(--naim-bg)}',
    '.naim-champ{flex:1;min-width:0;min-height:42px;padding:0 12px;border:1px solid var(--naim-line);border-radius:10px;background:var(--naim-bg);color:var(--naim-ink);font:inherit}',
    '.naim-envoyer{flex:none;min-height:42px;padding:0 14px;border:0;border-radius:10px;background:var(--naim-accent);color:var(--naim-on-accent);font:inherit;font-weight:600;cursor:pointer}',
    '.naim-envoyer[disabled]{opacity:.55;cursor:default}',
    '.naim-note{margin:0;padding:0 12px 10px;font-size:12px;color:var(--naim-muted)}',
    '@media (max-width:520px){.naim-racine{left:10px;bottom:calc(10px + env(safe-area-inset-bottom,0px))}.naim-racine.naim-droite{left:auto;right:10px}.naim-panneau{position:fixed;left:8px;right:8px;width:auto;bottom:calc(72px + env(safe-area-inset-bottom,0px));max-height:calc(100vh - 92px);max-height:calc(100dvh - 92px)}.naim-droite .naim-panneau{left:8px;right:8px}}',
    '@media (prefers-reduced-motion:reduce){.naim-racine *{transition:none!important;animation:none!important}}'
  ].join('\n');

  // pastille de Naïm (réseau bleu et orange du logo) : icône fixe écrite ici, aucune donnée
  var AVATAR = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" aria-hidden="true"><circle cx="16" cy="16" r="16" fill="#1d4e89"/><g stroke="#fff" stroke-width="1.4" stroke-linecap="round" opacity=".85"><path d="M16 9.5 9.5 21M16 9.5 22.5 21M9.5 21h13M16 9.5V16M16 16 9.5 21M16 16l6.5 5"/></g><circle cx="16" cy="9.5" r="2.6" fill="#e8892b"/><circle cx="9.5" cy="21" r="2.3" fill="#fff"/><circle cx="22.5" cy="21" r="2.3" fill="#fff"/><circle cx="16" cy="16" r="2" fill="#e8892b"/></svg>';
  function avatar() {
    var a = el('span', 'naim-avatar', null, { 'aria-hidden': 'true' });
    a.appendChild(document.importNode(new DOMParser().parseFromString(AVATAR, 'image/svg+xml').documentElement, true));
    return a;
  }
  var ICONE = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5.5A2.5 2.5 0 0 1 6.5 3h11A2.5 2.5 0 0 1 20 5.5v8a2.5 2.5 0 0 1-2.5 2.5H11l-4.5 4v-4h0A2.5 2.5 0 0 1 4 13.5z"/><circle cx="9" cy="9.5" r=".9" fill="currentColor"/><circle cx="12" cy="9.5" r=".9" fill="currentColor"/><circle cx="15" cy="9.5" r=".9" fill="currentColor"/></svg>';

  var DEFAUT = {
    app: 'vitrine',             // 'vitrine' (conseiller) ou le nom de l'application : siraj, sijil, darsy, horeca, boutika, pompa, insaat, mahd, domino
    nomApp: '',                 // nom affiché dans le message d'accueil du mode application (défaut : le nom de l'application, majuscule initiale)
    api: 'https://naim.jawladev.com/api/ask',
    langue: '',                 // vide : reprend <html lang> (basdepage) et le suit
    cible: null,                // élément ou sélecteur (défaut : <body>)
    position: 'gauche',         // 'gauche' (défaut : le bas de droite est occupé par les sélecteurs de basdepage) ou 'droite'
    suggestions: null,          // liste de questions d'exemple ; null = exemples du mode vitrine, aucun en mode application ; [] = aucun
    ouvert: false,
    delai: 15000,
    surAction: null             // function (type, url) : appelée au clic sur « Essayer la démo », « Demander une évaluation »… (retourner false pour garder le comportement par défaut)
  };

  var etat = null;

  function fusion(a, b) { var o = {}, k; for (k in a) o[k] = a[k]; for (k in (b || {})) o[k] = b[k]; return o; }
  function langueActive() {
    var l = (etat && etat.opt.langue) || (document.documentElement.getAttribute('lang') || 'fr');
    l = String(l).slice(0, 2).toLowerCase();
    return TEXTES[l] ? l : 'fr';
  }
  function t(cle, vars) {
    var s = (TEXTES[langueActive()] || TEXTES.fr)[cle] || TEXTES.fr[cle] || cle;
    if (vars) Object.keys(vars).forEach(function (k) { s = s.split('{' + k + '}').join(vars[k]); });
    return s;
  }
  function el(tag, cls, texte, attrs) {
    var n = document.createElement(tag);
    if (cls) n.className = cls;
    if (texte !== undefined && texte !== null) n.textContent = String(texte);
    Object.keys(attrs || {}).forEach(function (k) { n.setAttribute(k, attrs[k]); });
    return n;
  }
  /* Adresse sûre : https vers *.jawladev.com seulement (ou mailto pour l'e-mail de l'équipe). Tout le reste est ignoré. */
  function urlSure(u, autoriserMail) {
    try {
      var x = new URL(String(u), 'https://jawladev.com/');
      if (autoriserMail && x.protocol === 'mailto:') return x.href;
      if (x.protocol === 'https:' && /(^|\.)jawladev\.com$/.test(x.hostname) && !x.username && !x.password) return x.href;
    } catch (e) { /* adresse illisible */ }
    return null;
  }
  function nomApp() {
    if (etat.opt.nomApp) return etat.opt.nomApp;
    var a = etat.opt.app || '';
    return a === 'darsy' ? 'Darsy+' : a.charAt(0).toUpperCase() + a.slice(1);
  }

  function lien(cls, texte, href, autoriserMail) {
    var h = urlSure(href, autoriserMail); if (!h) return null;
    var a = el('a', cls, texte, { href: h });
    if (h.indexOf('mailto:') !== 0) { a.target = '_blank'; a.rel = 'noopener noreferrer'; }
    return a;
  }
  function action(type, url) {
    var cles = { essai: 'actEssai', ouvrir: 'actOuvrir', formulaire: 'actFormulaire' };
    if (!cles[type]) return null;
    var a = lien('naim-action' + (type === 'essai' ? ' naim-primaire' : ''), t(cles[type]), url);
    if (a) a.addEventListener('click', function (ev) { if (typeof etat.opt.surAction === 'function' && etat.opt.surAction(type, a.href) === false) ev.preventDefault(); });
    return a;
  }

  /* ---------- affichage des résultats (aucun innerHTML) ---------- */
  function ajouter(n, debut) { etat.journal.appendChild(n); etat.journal.scrollTop = debut ? Math.max(0, n.offsetTop - 8) : etat.journal.scrollHeight; return n; }
  function messageVous(q) { var m = el('div', 'naim-msg naim-vous', q, { 'aria-label': t('vous') }); return ajouter(m); }
  function carte(r) {
    var c = el('article', 'naim-carte');
    c.appendChild(el('h3', '', r.titre));
    c.appendChild(el('p', '', r.extrait));
    var l = lien('naim-lien', t('lire'), r.url_source);
    if (l) c.appendChild(l);
    if (r.actions && r.actions.length) {
      var box = el('div', 'naim-actions');
      r.actions.forEach(function (a) { var x = action(a.type, a.url); if (x) box.appendChild(x); });
      if (box.childNodes.length) c.appendChild(box);
    }
    return c;
  }
  function contacts(ct) {
    var box = el('div', 'naim-actions');
    if (ct) {
      var m = lien('naim-action naim-primaire', t('ecrire', { email: ct.email }), ct.mailto, true); if (m) box.appendChild(m);
      var f = lien('naim-action', t('formulaire'), ct.formulaire); if (f) box.appendChild(f);
    }
    return box;
  }
  function afficher(r) {
    var m = el('div', 'naim-msg naim-naim', null, { 'aria-label': t('reponseDe') }); m.appendChild(avatar());
    if (r.statut === 'reponse') {
      if (r.reponse) m.appendChild(el('p', 'naim-bulle', r.reponse)); // phase 2 : réponse rédigée à partir des passages
      (r.reponses || []).forEach(function (x) { m.appendChild(carte(x)); });
    } else {
      m.appendChild(el('p', 'naim-bulle', r.message || ''));
      var c = contacts(r.contact); if (c.childNodes.length) m.appendChild(c);
    }
    return ajouter(m, true);
  }
  function messageSimple(texte) { var m = el('div', 'naim-msg naim-naim'); m.appendChild(avatar()); m.appendChild(el('p', 'naim-bulle', texte)); return ajouter(m); }

  /* ---------- appel du moteur ---------- */
  function demander(q) {
    q = String(q || '').replace(/\s+/g, ' ').trim();
    if (!q || etat.occupe) return Promise.resolve(null);
    if (q.length > QUESTION_MAX) { messageSimple(t('erreurLongue')); return Promise.resolve(null); }
    etat.occupe = true; etat.envoyer.disabled = true;
    if (etat.puces) { etat.puces.remove(); etat.puces = null; }
    messageVous(q);
    var attente = ajouter(el('p', 'naim-attente', t('cherche')));
    var ctrl = typeof AbortController === 'function' ? new AbortController() : null;
    var minuteur = setTimeout(function () { if (ctrl) ctrl.abort(); }, etat.opt.delai);
    var corps = JSON.stringify({ app: etat.opt.app, lang: langueActive(), question: q, historique: etat.historique.slice(-4) });
    etat.historique.push(q); if (etat.historique.length > 4) etat.historique.shift();
    return fetch(etat.opt.api, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: corps, signal: ctrl ? ctrl.signal : undefined, credentials: 'omit', referrerPolicy: 'no-referrer' })
      .then(function (rep) { return rep.json().then(function (j) { return { http: rep.status, j: j }; }); })
      .then(function (x) {
        attente.remove();
        if (x.http === 429) { messageSimple(t('erreurLimite')); return null; }
        if (!x.j || x.j.ok !== true) { messageSimple(x.j && x.j.message ? x.j.message : t('erreurReseau')); return null; }
        afficher(x.j); return x.j;
      })
      .catch(function () { attente.remove(); messageSimple(t('erreurReseau')); return null; })
      .then(function (r) { clearTimeout(minuteur); etat.occupe = false; etat.envoyer.disabled = false; return r; });
  }

  /* ---------- construction ---------- */
  function libelles() {
    if (!etat) return;
    var b = etat.bouton; b.setAttribute('aria-label', t('ouvrir')); b.querySelector('.naim-bouton-texte').textContent = t('nom');
    etat.panneau.setAttribute('aria-label', t('titre') + ' — ' + t('sousTitre'));
    etat.titre.textContent = t('titre'); etat.sous.textContent = t('sousTitre');
    etat.fermer.setAttribute('aria-label', t('fermer')); etat.fermer.setAttribute('title', t('fermer'));
    etat.champ.setAttribute('aria-label', t('champ')); etat.champ.setAttribute('placeholder', t('placeholder'));
    etat.envoyer.textContent = t('envoyer'); etat.note.textContent = t('note');
    if (etat.intro) etat.intro.textContent = etat.opt.app === 'vitrine' ? t('introVitrine') : t('introApp', { app: nomApp() });
    if (etat.puces) {
      etat.puces.setAttribute('aria-label', t('suggestions'));
      var l = etat.listePuces(); [].forEach.call(etat.puces.querySelectorAll('button'), function (p, i) { if (l[i] !== undefined) p.textContent = l[i]; });
    }
  }
  function ouvrir() { etat.panneau.hidden = false; etat.bouton.setAttribute('aria-expanded', 'true'); etat.champ.focus(); }
  function fermer(rendreFocus) { etat.panneau.hidden = true; etat.bouton.setAttribute('aria-expanded', 'false'); if (rendreFocus) etat.bouton.focus(); }

  function monter(options) {
    if (typeof document === 'undefined') return null;
    if (etat) detruire();
    var opt = fusion(DEFAUT, options);
    if (!/^[a-z0-9-]{2,20}$/.test(opt.app)) throw new Error('Naim : option app invalide');
    if (!document.getElementById('naim-style')) { var st = el('style', '', CSS, { id: 'naim-style' }); document.head.appendChild(st); }
    etat = { opt: opt, historique: [], occupe: false };
    var racine = el('div', 'naim-racine' + (opt.position === 'droite' ? ' naim-droite' : ''), null, { 'data-naim': opt.app });
    var bouton = el('button', 'naim-bouton', null, { type: 'button', id: 'naim-bouton', 'aria-expanded': 'false', 'aria-controls': 'naim-panneau', 'aria-haspopup': 'dialog' });
    var ic = el('span', ''); ic.style.display = 'inline-flex';
    var svg = new DOMParser().parseFromString(ICONE, 'image/svg+xml').documentElement; // icône fixe écrite ici, aucune donnée
    ic.appendChild(document.importNode(svg, true)); bouton.appendChild(ic); bouton.appendChild(el('span', 'naim-bouton-texte', ''));
    var panneau = el('section', 'naim-panneau', null, { id: 'naim-panneau', role: 'dialog', 'aria-modal': 'false' }); panneau.hidden = true;
    var tete = el('header', 'naim-tete'); tete.appendChild(avatar()); var tt = el('div', 'naim-tete-texte');
    var titre = el('p', 'naim-titre'); var sous = el('p', 'naim-sous'); tt.appendChild(titre); tt.appendChild(sous);
    var fermerB = el('button', 'naim-fermer', '×', { type: 'button' }); tete.appendChild(tt); tete.appendChild(fermerB);
    var journal = el('div', 'naim-journal', null, { id: 'naim-journal', role: 'log', 'aria-live': 'polite' });
    var form = el('form', 'naim-form', null, { autocomplete: 'off' });
    var champ = el('input', 'naim-champ', null, { type: 'text', id: 'naim-champ', maxlength: String(QUESTION_MAX), enterkeyhint: 'send', autocomplete: 'off' });
    var envoyer = el('button', 'naim-envoyer', '', { type: 'submit', id: 'naim-envoyer' });
    form.appendChild(champ); form.appendChild(envoyer);
    var note = el('p', 'naim-note'); note.id = 'naim-note';
    panneau.appendChild(tete); panneau.appendChild(journal); panneau.appendChild(form); panneau.appendChild(note);
    racine.appendChild(panneau); racine.appendChild(bouton);
    var cible = typeof opt.cible === 'string' ? document.querySelector(opt.cible) : opt.cible; (cible || document.body).appendChild(racine);
    Object.assign(etat, { racine: racine, bouton: bouton, panneau: panneau, titre: titre, sous: sous, fermer: fermerB, journal: journal, champ: champ, envoyer: envoyer, note: note });

    var intro = el('p', 'naim-bulle'); var mIntro = el('div', 'naim-msg naim-naim'); mIntro.appendChild(avatar()); mIntro.appendChild(intro); journal.appendChild(mIntro); etat.intro = intro;
    etat.listePuces = function () {
      var s = opt.suggestions === null ? (opt.app === 'vitrine' ? [t('s1'), t('s2'), t('s3')] : []) : opt.suggestions; return s;
    };
    var sg = etat.listePuces();
    if (sg.length) {
      var puces = el('div', 'naim-puces', null, { role: 'group' });
      sg.forEach(function (q) { var p = el('button', 'naim-puce', q, { type: 'button' }); p.addEventListener('click', function () { demander(p.textContent); }); puces.appendChild(p); });
      journal.appendChild(puces); etat.puces = puces;
    }
    bouton.addEventListener('click', function () { if (panneau.hidden) ouvrir(); else fermer(true); });
    fermerB.addEventListener('click', function () { fermer(true); });
    panneau.addEventListener('keydown', function (ev) { if (ev.key === 'Escape') { ev.stopPropagation(); fermer(true); } });
    form.addEventListener('submit', function (ev) { ev.preventDefault(); var q = champ.value; champ.value = ''; demander(q); champ.focus(); });
    // langue (<html lang>) et thème (<html data-theme>) de basdepage suivis en direct
    if (typeof MutationObserver === 'function') {
      etat.obs = new MutationObserver(function () { libelles(); });
      etat.obs.observe(document.documentElement, { attributes: true, attributeFilter: ['lang', 'dir', 'data-theme'] });
    }
    libelles();
    if (opt.ouvert) ouvrir();
    return api;
  }
  function detruire() { if (!etat) return; if (etat.obs) etat.obs.disconnect(); if (etat.racine.parentNode) etat.racine.parentNode.removeChild(etat.racine); etat = null; }
  function maj(o) { if (!etat) return; etat.opt = fusion(etat.opt, o); libelles(); }

  var api = { ouvrir: function () { if (etat) ouvrir(); }, fermer: function () { if (etat) fermer(false); }, demander: function (q) { return etat ? demander(q) : Promise.resolve(null); }, maj: maj, detruire: detruire };
  return { version: VERSION, monter: monter, maj: maj, ouvrir: api.ouvrir, fermer: api.fermer, demander: api.demander, detruire: detruire, _textes: TEXTES };
});
