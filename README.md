# Madar / مدار : distribution et tournées

Application de l'écosystème JawlaDev. Voir `CLAUDE.md` et `docs/`.

- `web/` : application publiée (PHP / MySQL). Configuration : copier `config.exemple.php` en `config.php` sur le serveur.
- `outils/creer-societe.php` : créer une société et son gérant.
- `web/jawla-admin.php` : API signée de l'éditeur (`/jawla-admin/v1`, voir `docs/API-ADMIN-APPS.md` du dépôt vitrine).
- `outils/generer-kb.js` : régénère `web/naim-kb.json` après toute modification de `web/aide.js` ou de la version.
- `kit/` : kit commercial (`kit/generer.js` le reconstruit à partir de la démonstration fictive).
- `android/` : application Android (voir `android/LISEZMOI.md`).
- `.github/workflows/` : publication FTPS et construction Android, **à lancer à la main**.
- `tests/lancer.sh` : essais de l'API puis de tous les écrans, sur une base MySQL **vide** (`MADAR_DSN`, `MADAR_DB_USER`, `MADAR_DB_PASSWORD`).

À chaque livraison : incrémenter la version (`web/version.json`, `VERSION` dans `web/app.js`) et ajouter l'entrée dans `web/nouveautes.json`.
