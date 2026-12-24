/* ThemeDynamique : thème saisonnier DISCRET pour les applications (guirlande, vœux, neige légère, étoiles).
   Brique de lib (themedynamique/), copiée telle quelle dans chaque application. Modèle : la vitrine JawlaDev (saison.js).
   - Dates grégoriennes fixes ; fêtes islamiques calculées avec le calendrier de l'Hégire du navigateur (Umm al-Qura, fuseau Africa/Algiers), avec décalage réglable.
   - Aucun innerHTML, aucune image, aucune ressource externe, aucun script inline, aucun appel à jawladev.com. Compatible CSP « script-src 'self' ».
   - Réglage par l'application : ThemeDynamique.monter({...}) ; interrupteur facultatif : fichier « themedynamique.json » à la racine (même origine).
   - Respecte « réduire les animations ». Voir README.md. */
(function (root) {
  "use strict";
  var TZ = "Africa/Algiers", VERSION = "1.1.0";
  var NAV = typeof document !== "undefined" && typeof window !== "undefined";
  var H = NAV ? document.documentElement : null;

  /* theme = jeu de couleurs (voir themedynamique.css) ; ico = petit signe ; v = vœux {y} année, {z} année amazighe, {h} année de l'Hégire */
  var FETES = [
    { id: "hegire", theme: "vert", type: "h", m: 1, d1: 1, d2: 2, ico: "☾", v: { fr: "Bonne année de l'Hégire {h}", en: "Happy Islamic New Year {h}", ar: "رأس السنة الهجرية {h} مباركة" } },
    { id: "achoura", theme: "vert", type: "h", m: 1, d1: 9, d2: 10, ico: "☾", v: { fr: "Achoura : que cette journée soit bénie", en: "Ashura: may this day be blessed", ar: "عاشوراء مباركة" } },
    { id: "mawlid", theme: "vert", type: "h", m: 3, d1: 11, d2: 12, ico: "☾", v: { fr: "Mawlid Ennabaoui : que cette journée soit bénie", en: "Mawlid an-Nabawi: may this day be blessed", ar: "مولد نبوي مبارك" } },
    { id: "ramadan", theme: "or", type: "h", m: 9, d1: 1, d2: 30, ico: "☾", etoiles: true, v: { fr: "Ramadan Karim", en: "Ramadan Kareem", ar: "رمضان كريم" } },
    { id: "fitr", theme: "or", type: "h", m: 10, d1: 1, d2: 3, ico: "✦", etoiles: true, v: { fr: "Aïd Moubarak : Aïd el-Fitr", en: "Eid Mubarak: Eid al-Fitr", ar: "عيد فطر مبارك سعيد" } },
    { id: "adha", theme: "or", type: "h", m: 12, d1: 9, d2: 13, ico: "✦", etoiles: true, v: { fr: "Aïd Moubarak : Aïd el-Adha", en: "Eid Mubarak: Eid al-Adha", ar: "عيد أضحى مبارك سعيد" } },
    { id: "nov1", theme: "dz", type: "g", a: [10, 31], b: [11, 1], ico: "✦", v: { fr: "1er Novembre 1954 : gloire à nos martyrs", en: "1 November 1954: glory to our martyrs", ar: "أول نوفمبر 1954 : المجد والخلود لشهدائنا الأبرار" } },
    { id: "juil5", theme: "dz", type: "g", a: [7, 4], b: [7, 5], ico: "✦", v: { fr: "5 Juillet : fête de l'Indépendance", en: "5 July: Independence Day", ar: "5 جويلية : عيد الاستقلال" } },
    { id: "nouvelan", theme: "hiver", type: "g", a: [12, 31], b: [1, 2], ico: "❄", etincelles: true, neige: true, v: { fr: "Bonne année {y}", en: "Happy New Year {y}", ar: "سنة {y} سعيدة" } },
    { id: "yennayer", theme: "amazigh", type: "g", a: [1, 11], b: [1, 13], ico: "✦", v: { fr: "Assegas ameggaz ! Bonne année amazighe {z}", en: "Assegas ameggaz! Happy Amazigh New Year {z}", ar: "أسغاس أمقاز ! سنة أمازيغية سعيدة {z}" } },
    { id: "hiver", theme: "hiver", type: "g", a: [12, 15], b: [12, 30], ico: "❄", neige: true, v: { fr: "Joyeuses fêtes de fin d'année", en: "Happy holidays", ar: "نتمنى لكم نهاية سنة سعيدة" } }
  ];
  var PAR_ID = {}; FETES.forEach(function (f) { PAR_ID[f.id] = f; });

  /* état : réglages de l'application (opt) + interrupteur du fichier (json) */
  var opt = null, json = { actif: true, decalage: 0, force: "" };
  var cur = null, els = [], cadres = [], hote = null, mo = null, timer = null, langueFixe = "", maintenant = null;

  function p2(n) { return (n < 10 ? "0" : "") + n; }
  function algerParts(date) {
    try {
      var o = {}; new Intl.DateTimeFormat("en-CA", { timeZone: TZ, year: "numeric", month: "2-digit", day: "2-digit" }).formatToParts(date).forEach(function (x) { o[x.type] = x.value; });
      return { y: +o.year, m: +o.month, d: +o.day };
    } catch (e) { return { y: date.getFullYear(), m: date.getMonth() + 1, d: date.getDate() }; }
  }
  function hijri(date) {
    try {
      var o = {}; new Intl.DateTimeFormat("en-u-ca-islamic-umalqura", { timeZone: TZ, year: "numeric", month: "numeric", day: "numeric" }).formatToParts(date).forEach(function (x) { o[x.type] = x.value; });
      var r = { y: parseInt(o.year, 10), m: parseInt(o.month, 10), d: parseInt(o.day, 10) };
      return r.m >= 1 && r.m <= 12 && r.d >= 1 ? r : null;
    } catch (e) { return null; }
  }
  function enGreg(g, a, b) {   // date g dans [a, b] (mois, jour) ; la fenêtre peut chevaucher le 1er janvier
    var v = g.m * 100 + g.d, x = a[0] * 100 + a[1], y = b[0] * 100 + b[1];
    return x <= y ? v >= x && v <= y : v >= x || v <= y;
  }
  function decalageDe(c) { var d = parseInt(c && c.decalage, 10); return isNaN(d) ? 0 : Math.max(-3, Math.min(3, d)); }
  function permises(c) { return c && c.fetes && c.fetes.length ? c.fetes : null; }

  /* Fête à afficher pour une date donnée (pure, testable) : choisir(new Date(...), { fetes:[...], decalage:0, force:'', actif:true, apercu:'' }) */
  function choisir(now, c) {
    c = c || {};
    var ok = permises(c), autorise = function (f) { return !ok || ok.indexOf(f.id) >= 0; };
    if (c.apercu && PAR_ID[c.apercu] && autorise(PAR_ID[c.apercu])) return PAR_ID[c.apercu];       // aperçu : ?decor=ramadan
    if (c.actif === false || c.force === "off") return null;
    if (c.force && PAR_ID[c.force] && autorise(PAR_ID[c.force])) return PAR_ID[c.force];
    var g = algerParts(now), h = hijri(new Date(now.getTime() - decalageDe(c) * 86400000));
    for (var i = 0; i < FETES.length; i++) {
      var f = FETES[i]; if (!autorise(f)) continue;
      if (f.type === "g" ? enGreg(g, f.a, f.b) : (h && h.m === f.m && h.d >= f.d1 && h.d <= f.d2)) return f;
    }
    return null;
  }
  function reglages() {   // réglages effectifs : l'application fixe les fêtes permises ; le fichier json peut couper ou corriger
    var o = opt || {}, s = "";
    try { s = new URLSearchParams(location.search).get("decor") || ""; } catch (e) {}
    return { fetes: o.fetes, actif: json.actif !== false && o.actif !== false, force: typeof json.force === "string" ? json.force : "", apercu: s,
      decalage: (json.decalage !== undefined && json.decalage !== 0) ? decalageDe(json) : decalageDe(o) };
  }

  function langue() { var l = langueFixe || (NAV ? H.lang : ""); l = String(l || "").slice(0, 2).toLowerCase(); return l === "ar" || l === "en" ? l : "fr"; }
  function texte(f, now) {
    var g = algerParts(now), h = hijri(new Date(now.getTime() - decalageDe(reglages()) * 86400000));
    var y = g.m === 12 ? g.y + 1 : g.y;   // « Bonne année » : l'année qui commence
    return (f.v[langue()] || f.v.fr).replace("{y}", String(y)).replace("{z}", String(g.y + 950)).replace("{h}", h ? String(h.y) : "");
  }

  function reduit() { try { return window.matchMedia("(prefers-reduced-motion: reduce)").matches; } catch (e) { return false; } }
  function creer(tag, cls) { var e = document.createElement(tag); if (cls) e.className = cls; return e; }
  function trouver(sel) { try { return sel ? document.querySelector(sel) : null; } catch (e) { return null; } }
  function trouverTous(sel) { try { return sel ? document.querySelectorAll(sel) : []; } catch (e) { return []; } }
  function ajouter(e) { els.push(e); return e; }

  function nettoyer() {
    H.removeAttribute("data-td"); H.removeAttribute("data-td-fete"); H.removeAttribute("data-td-mode");
    els.forEach(function (e) { if (e && e.parentNode) e.parentNode.removeChild(e); }); els = [];
    cadres.forEach(function (c) { c.classList.remove("td-cadre"); }); cadres = [];
    if (hote) { hote.classList.remove("td-hote"); hote = null; }
    ["--td-a", "--td-b", "--td-c", "--td-flocon", "--td-encre", "--td-z"].forEach(function (v) { H.style.removeProperty(v); });
  }

  function neige(n, leger) {
    var c = creer("div", "td-neige" + (leger ? " td-leger" : "")); c.setAttribute("aria-hidden", "true");
    for (var i = 0; i < n; i++) {
      var s = creer("i");
      s.style.left = (Math.random() * 100).toFixed(1) + "%";
      s.style.setProperty("--t", (9 + Math.random() * 9).toFixed(1) + "s");
      s.style.setProperty("--d", (-Math.random() * 18).toFixed(1) + "s");
      s.style.setProperty("--w", (Math.random() * 60 - 30).toFixed(0) + "px");
      s.style.setProperty("--s", (5 + Math.random() * 7).toFixed(1) + "px");
      s.style.setProperty("--o", (0.35 + Math.random() * 0.45).toFixed(2));
      c.appendChild(s);
    }
    document.body.appendChild(c); return ajouter(c);
  }
  function etoiles(n, leger) {
    var c = creer("div", "td-etoiles" + (leger ? " td-leger" : "")); c.setAttribute("aria-hidden", "true");
    for (var i = 0; i < n; i++) {
      var s = creer("i"); s.textContent = "✦";
      s.style.left = (Math.random() * 100).toFixed(1) + "%"; s.style.top = (Math.random() * 70).toFixed(1) + "%";
      s.style.setProperty("--t", (3 + Math.random() * 4).toFixed(1) + "s");
      s.style.setProperty("--d", (-Math.random() * 6).toFixed(1) + "s");
      s.style.setProperty("--s", (8 + Math.random() * 9).toFixed(0) + "px");
      c.appendChild(s);
    }
    document.body.appendChild(c); return ajouter(c);
  }
  function voeux(f, now, entete, compact, dans) {
    var p = creer("p", "td-voeux" + (compact ? " td-compact" : "") + (compact && dans && entete ? " td-dans" : "")); p.setAttribute("data-td-voeux", "1");
    var s = creer("span"); s.textContent = f.ico; s.setAttribute("aria-hidden", "true");
    var t = creer("b"); t.textContent = texte(f, now);
    var s2 = creer("span"); s2.textContent = f.ico; s2.setAttribute("aria-hidden", "true");
    p.appendChild(s); p.appendChild(t); p.appendChild(s2);
    if (compact && dans && entete) { if (getComputedStyle(entete).position === "static" && !hote) { entete.classList.add("td-hote"); hote = entete; } entete.appendChild(p); }
    else if (entete && entete.parentNode) entete.parentNode.insertBefore(p, entete.nextSibling); else document.body.insertBefore(p, document.body.firstChild);
    return ajouter(p);
  }
  function guirlande(entete, discret) {
    var g = creer("div", "td-guirlande" + (discret ? " td-discret" : "") + (entete ? "" : " td-fixe")); g.setAttribute("aria-hidden", "true");
    if (entete) {
      if (getComputedStyle(entete).position === "static") { entete.classList.add("td-hote"); hote = entete; }
      entete.appendChild(g);
    } else document.body.appendChild(g);
    return ajouter(g);
  }
  function signe(f, now, entete) {   // mode travail : petit signe sur la ligne de l'en-tête, aucun texte envahissant
    var s = creer("span", "td-signe"); s.setAttribute("role", "img"); s.setAttribute("data-td-signe", "1");
    s.textContent = f.ico; s.setAttribute("aria-label", texte(f, now)); s.title = texte(f, now);
    if (entete) entete.appendChild(s); else document.body.appendChild(s);
    return ajouter(s);
  }

  function appliquer() {
    if (!NAV || !document.body) return;
    var now = maintenant || new Date(), f = choisir(now, reglages()), o = opt || {};
    cur = f; nettoyer();
    if (!f) return;
    var travail = o.mode === "travail", entete = trouver(o.entete);
    H.setAttribute("data-td", f.theme); H.setAttribute("data-td-fete", f.id); H.setAttribute("data-td-mode", travail ? "travail" : "accueil");
    var th = o.theme || {};
    [["a", "--td-a"], ["b", "--td-b"], ["c", "--td-c"], ["flocon", "--td-flocon"], ["encre", "--td-encre"], ["z", "--td-z"]].forEach(function (k) { if (th[k[0]] !== undefined && th[k[0]] !== null && th[k[0]] !== "") H.style.setProperty(k[1], String(th[k[0]])); });
    var rm = reduit(), petit = window.innerWidth < 700, leg = o.intensite === "legere", astres = f.etoiles || f.etincelles || f.theme === "vert" || f.theme === "dz";
    if (o.guirlande !== false) {
      guirlande(entete, travail);
      Array.prototype.forEach.call(trouverTous(o.cadres), function (c) { c.classList.add("td-cadre"); cadres.push(c); });
    }
    if (travail) {   // effet intermédiaire : guirlande, signe, une ligne de vœux, neige et étoiles très légères
      signe(f, now, entete); voeux(f, now, entete, true, o.voeux === "dans");
      if (!rm && f.neige && o.neige !== false) neige(petit ? (leg ? 3 : 5) : (leg ? 4 : 8), true);
      if (!rm && astres && o.guirlande !== false) etoiles(petit ? (leg ? 2 : 3) : (leg ? 2 : 4), true);
      return;
    }
    voeux(f, now, entete);
    if (!rm && f.neige && o.neige !== false) neige((petit ? 14 : 28) / (leg ? 2 : 1));
    if (!rm && (f.etoiles || f.etincelles) && o.guirlande !== false) etoiles((petit ? 5 : 9) / (leg ? 2 : 1) | 0);
  }

  function surLangue() {
    if (!cur) return; var now = maintenant || new Date(), t = texte(cur, now);
    els.forEach(function (e) {
      if (e.getAttribute("data-td-voeux")) { var b = e.querySelector("b"); if (b) b.textContent = t; }
      if (e.getAttribute("data-td-signe")) { e.setAttribute("aria-label", t); e.title = t; }
    });
  }

  function lireJson(url) {   // interrupteur facultatif : absent, illisible ou non JSON = actif, décalage 0
    try {
      return fetch(url, { cache: "no-store", credentials: "same-origin" }).then(function (r) { return r.ok ? r.json() : null; }).then(function (j) {
        if (!j || typeof j !== "object") return;
        json = { actif: j.actif !== false, decalage: decalageDe(j), force: typeof j.force === "string" ? j.force : "" };
        appliquer();
      }).catch(function () {});
    } catch (e) { return Promise.resolve(); }
  }

  /* monter({ langue, fetes:[ids], decalage, guirlande, neige, mode:'accueil'|'travail', intensite:'normale'|'legere', voeux:'sous'|'dans', entete:'sélecteur', cadres:'sélecteurs', theme:{a,b,c,flocon,encre,z}, fichier:'themedynamique.json'|false }) */
  function monter(o) {
    if (!NAV) return Promise.resolve();
    demonter(); opt = o || {}; langueFixe = opt.langue || "";
    var go = function () {
      appliquer();
      if (!langueFixe) { try { mo = new MutationObserver(surLangue); mo.observe(H, { attributes: true, attributeFilter: ["lang"] }); } catch (e) {} }
      timer = setInterval(function () { var f = choisir(maintenant || new Date(), reglages()); if ((f && f.id) !== (cur && cur.id)) appliquer(); }, 600000);   // minuit passé, page ouverte
      return opt.fichier === false ? Promise.resolve() : lireJson(opt.fichier || "themedynamique.json");
    };
    if (document.readyState === "loading") return new Promise(function (ok) { document.addEventListener("DOMContentLoaded", function () { ok(go()); }); });
    return Promise.resolve(go());
  }
  /* maj({ langue }) : change la langue des vœux ; relit aussi les cadres (écrans construits après coup) */
  function maj(o) {
    if (!NAV || !opt) return;
    if (o && o.langue !== undefined) langueFixe = o.langue;
    if (cur) { surLangue(); var o2 = opt; if (o2.guirlande !== false) Array.prototype.forEach.call(trouverTous(o2.cadres), function (c) { if (cadres.indexOf(c) < 0) { c.classList.add("td-cadre"); cadres.push(c); } }); }
  }
  function demonter() {
    if (!NAV) return; if (mo) { mo.disconnect(); mo = null; } if (timer) { clearInterval(timer); timer = null; }
    nettoyer(); cur = null; json = { actif: true, decalage: 0, force: "" };
  }

  var API = { version: VERSION, monter: monter, maj: maj, demonter: demonter, choisir: choisir, FETES: FETES,
    courante: function () { return cur && cur.id; },
    _fixerDate: function (d) { maintenant = d || null; if (opt) appliquer(); } };   // essais seulement
  root.ThemeDynamique = API;
  if (typeof module !== "undefined" && module.exports) module.exports = API;
})(typeof window !== "undefined" ? window : globalThis);
