# Fiche de départ d'une nouvelle application JawlaDev

À donner à la session d'une nouvelle application (un dépôt privé, une session par application). La vitrine (`rayanem-dev/JawlaDev`, session « vitrine ») coordonne et contrôle ; chaque application se règle dans sa propre session et son propre dépôt.

## Règles du propriétaire
- Répondre et écrire les commits en français. Interface en trois langues : français (source), anglais, arabe (de droite à gauche). Aucune traduction manquante.
- Dépôt **privé** (le propriétaire gère lui-même la visibilité). Aucune adresse `github.io` ni `raw.githubusercontent.com` nulle part (application, e-mails, kit).
- Seule la version **PHP / MySQL** est développée, publiée par FTPS depuis GitHub Actions sur `https://<nom>.jawladev.com/` (modèle : `rayanem-dev/lib` → `hebergement/`). Secrets GitHub : `FTP_USERNAME`, `FTP_PASSWORD`, `DB_*`, `INSTALL_KEY` ; variable `FTP_DIR`. Jamais de secret dans le dépôt ni dans une conversation.
- Un `CLAUDE.md` à la racine (langue, version, traductions, tests, règles ci-dessous).
- Prix, offres, identité de société : saisis par le propriétaire, jamais inventés. Aucune donnée réelle ni nom de client réel dans la démo, les captures ou le kit.

## Briques à copier telles quelles depuis `rayanem-dev/lib` (ne pas recoder)
- `basdepage` (pied de page, langue, thème clair / sombre ; le mot « JawlaDev » mène à `https://jawladev.com/`).
- `boutoninstaller` (bouton « Installer » toujours visible tant que l'application n'est pas installée) ; `manifest.json` complet, `sw.js` avec gestionnaire `fetch` à la racine, HTTPS.
- `naim` (assistant d'aide) : `Naim.monter({app:'<nom>'})`, après avoir publié `naim-kb.json` (contrat `docs/CONTRAT-NAIM-KB.md` du dépôt `rayanem-dev/naim` : passages en FR / EN / AR, mêmes identifiants).
- `themedynamique` (décor des fêtes), avec son interrupteur `themedynamique.json`.
- Sauvegardes multisites selon `docs/SAUVEGARDES-MULTISITES.md` (vitrine) ; appel de sauvegarde avant chaque déploiement.

## Boutons flottants : jamais de superposition (décision du propriétaire, 23/12)
Naïm, WhatsApp, « Installer », « Panier », « ? », langue / thème de `basdepage` ne se recouvrent **jamais**, sur ordinateur et téléphone (390 px), en français / arabe / anglais, clair / sombre, **connecté et non connecté**, sur toutes les pages. Contrôle par mesure des rectangles (aucun chevauchement entre éléments `fixed` / `sticky` visibles), à rejouer à chaque livraison. Règle de la vitrine : Naïm en bas à gauche, WhatsApp juste au-dessus ; pied de page en bas à droite.

## Contrat avec la vitrine (à respecter avant l'annonce « prête pour la vitrine »)
1. `https://<nom>.jawladev.com/` répond en HTTPS.
2. À la racine : `version.json` (`{"version":"AAAA.MM.JJ.n"}` = version courante), `icon-512.png`, `nouveautes.json` (`{"versions":[{"version","date","fr":[…],"en":[…],"ar":[…]}]}`, la plus récente d'abord, phrases simples sans détail technique), `naim-kb.json`.
3. `.htaccess` : HTTPS obligatoire, `Cache-Control: no-cache` sur `index.html`, `sw.js`, `version.json`, `manifest.json`, `Access-Control-Allow-Origin: https://jawladev.com` sur `version.json` et `icon-512.png`, en-têtes de sécurité du modèle de `lib`.
4. **Aucun accès démo public** : la page d'accueil de l'application ne montre que la connexion et un lien discret « Pas encore client ? Essayer gratuitement » vers `https://jawladev.com/#<nom>/essai`. La démo (`demo` / `demo`, société fictive, remise à zéro chaque nuit) n'est envoyée qu'après inscription sur la vitrine.
5. Multisite : un client = ses propres tables ou sa base ; console de l'éditeur distincte ; route d'administration signée `/jawla-admin/v1/…` selon `docs/API-ADMIN-APPS.md` (vitrine) : lecture des clients, évaluations et licences idempotentes (`X-JD-Idem`), aucune suppression, aucun mot de passe ni donnée métier dans les réponses. Une clé distincte par application.
6. Version unique `AAAA.MM.JJ.n` ; à chaque livraison : incrémenter, ajouter l'entrée en tête de `nouveautes.json`, mettre à jour `naim-kb.json`.
7. Parcours de test complet (tous les écrans de tous les profils, FR / AR / EN, clair / sombre, mobile 390 px, zéro erreur JavaScript, zéro appel refusé), à rejouer après chaque correction.

## Kit commercial (chaque application garde le sien)
Manuel, présentation, flyer, dépliant, e-mails de présentation FR / EN / AR, avec l'adresse définitive et un QR code ; pas de numéro personnel. La vitrine l'importe par « Actualiser » (onglet Kit commercial).

## Ce que la vitrine fait de son côté
Fiche de l'application (présentation par thèmes, captures sans donnée réelle, FAQ tirée du `naim-kb.json`, versions), pack et relances, liens suivis, devis, licences, paiements, sauvegardes. La fiche reste « Bientôt en ligne » jusqu'à l'annonce « prête pour la vitrine » (adresse, version, captures) et la vérification de l'adresse par la session vitrine.
