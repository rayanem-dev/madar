Lire d'abord docs/NOUVELLE-APPLICATION.md (règles du propriétaire, briques de `rayanem-dev/lib`, contrat avec la vitrine). Logo : `assets/logo-madar.webp` (orbites bleu nuit et orange, flèche et points d'étape).

# Madar / مدار : distribution et tournées (vague 2)

Répondre et écrire les commits en français. Interface FR (source) / EN / AR (RTL). PHP / MySQL multisite comme Mahd et Sijil. Dépôt privé ; la session « JawlaDev » (vitrine, session_01Gm8azKyuh7KwfEqA8TGYJD) coordonne et active la fiche à ton annonce « prête pour la vitrine ». Prix et offres : saisis par le propriétaire, jamais inventés ; aucune donnée réelle dans la démo ni les captures. Aucune clé dans le dépôt. Rien n'est publié sans l'accord du propriétaire. Android : PWA puis TWA (voir Siraj : dossier android/). Servie sur `https://madar.jawladev.com/` (sous-domaine, base, boîte `madar@` créés par le propriétaire).

## Mission
Gestion d'un distributeur : **circuits de tournées récurrents** (jours, clients, ordre des arrêts), **préparation et chargement**, **pilotage des livraisons** (statut par arrêt, preuve de livraison, retours, encaissement à la livraison), **chauffeurs / vendeurs ambulants** (application mobile, mode terrain tolérant au réseau faible), **clients et créances**, tableau de bord du jour. **Intégration prévue avec Sila** (gestion de dépôt, grossiste ↔ détaillant) : une commande validée dans Sila devient un arrêt de tournée dans Madar, sans ressaisie ; les deux applications restent autonomes et vendues seules. Prévois dès le départ un échange par API signée et un format commun (commande, client, article, livraison) ; le stock suit le format d'inventaire universel de Jard (en cours de définition).

## Première tâche (cadrage, sans lourd développement)
Écris `docs/CAHIER-DES-CHARGES.md` (métiers, profils, écrans, modèle de données multisite, mode terrain, format d'échange avec Sila, à confirmer), puis envoie-moi un résumé court avec tes questions au propriétaire. Rien de lourd avant son accord.

Fusion (accord du propriétaire, 25/12) : chaque livraison est fusionnée sur `main`, essais verts, sans redemander. La publication reste un lancement manuel.
