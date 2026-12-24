# Choix par défaut du lot 1 (à corriger par le propriétaire)

Faits pour avancer sans les réponses aux questions du cahier (§ 10). Tous sont réversibles.

| Sujet | Choix retenu | Pour changer |
|---|---|---|
| Métier visé | Distribution alimentaire et boissons ; rien de spécifique dans le code | champs à ajouter par métier |
| Vente ambulante | Rôle « vendeur ambulant » créé, sans stock à bord | lot 3 |
| Preuve de livraison | Pas encore traitée | lot 2 |
| Encaissement et plafond | Plafond saisissable sur le client, aucun blocage | lot 2 / 3 |
| Consignes | Non suivies | lot 3 |
| Liaison Sila | Lot 5 ; `ref_externe` prévu sur clients et articles | ordre des lots |
| Ordre des arrêts | Réglé à la main, sans carte ni service payant | ajout ultérieur |
| Impression | Aucune | à définir |
| Téléphone du chauffeur | Indifférent (application web) | |
| Devise | Prix et plafonds en nombres, sans devise affichée (DZD prévu) | réglage à ajouter |
| Fréquence des circuits | Chaque semaine ou une semaine sur deux | autres rythmes à ajouter |
| Suppression | Aucune : on désactive | |
| Droits | Gérant : tout. Planificateur : clients, articles, véhicules, circuits, tournées. Magasinier : lecture. Caissier : clients en lecture, tournées. Chauffeur et vendeur : leurs tournées seulement | `DROITS` dans `web/src/api.php` |
| Multisite | Une base, tables préfixées par société (`s1_`, `s2_`…) | |
| Création d'une société | En ligne de commande (`outils/creer-societe.php`) | console éditeur, lot 4 |

## Écarts connus avec les formats communs
- `jard.inventaire` 1.0 : l'article a `unite`, `pieces_par_unite` et un seul `code_barres` (Jard en accepte une liste). Emplacements et mouvements viendront avec le chargement.
- `jawladev.echange/1` : rien n'est codé (lot 5).

## Pas encore fait
Commandes, statuts des arrêts, hors réseau, créances, console éditeur et route signée, sauvegardes, aide Naïm, décor de fêtes, déploiement FTPS. Le `.htaccess` n'a pas été essayé sur un vrai hébergement.
