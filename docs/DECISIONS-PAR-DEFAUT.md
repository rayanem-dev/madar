# Choix par défaut (lots 1 et 2) (à corriger par le propriétaire)

Faits pour avancer sans les réponses aux questions du cahier (§ 10). Tous sont réversibles.

| Sujet | Choix retenu | Pour changer |
|---|---|---|
| Métier visé | Distribution alimentaire et boissons ; rien de spécifique dans le code | champs à ajouter par métier |
| Vente ambulante | Rôle « vendeur ambulant » créé, sans stock à bord | lot 3 |
| Preuve de livraison | Voir lot 2 ci-dessous | |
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

## Choix du lot 2 (livraisons)

| Sujet | Choix retenu |
|---|---|
| Commandes | Saisies au bureau, validées dès l'enregistrement ; verrouillées quand la tournée du client est partie |
| Départ | Demande le réseau (au dépôt) : les quantités sont figées à ce moment |
| Preuve | Nom et signature obligatoires ; position relevée seulement à la validation, facultative ; pas de photo |
| Encaissement | Espèces, chèque ou virement ; aucun blocage sur le plafond |
| Retours | Quantité rendue par article de la commande ; consignes non suivies |
| Motif | Texte libre, obligatoire si livraison partielle ou en échec |
| Arrêt traité | Non modifiable depuis l'application (correction à définir) |
| Hors réseau | Envois en file, sans doublon ; déconnexion refusée tant qu'il en reste ; la tournée copiée dans l'appareil est effacée à la déconnexion |
| Service worker | **Écart avec la brique `boutoninstaller`** (service worker sans cache) : Madar garde une copie de l'interface pour démarrer sans réseau, réseau toujours essayé en premier |

## Écarts connus avec les formats communs
- `jard.inventaire` 1.0 : l'article a `unite`, `pieces_par_unite` et un seul `code_barres` (Jard en accepte une liste). Emplacements et mouvements viendront avec le chargement.
- `jawladev.echange/1` : rien n'est codé (lot 5).

## Données gardées sur le téléphone
- Seuls les comptes chauffeur et vendeur en gardent : leur compte, la tournée consultée et les envois en attente. Effacées à la déconnexion, à l'expiration de la session et au changement de compte.
- Exception : un envoi pas encore parti reste après une session expirée, pour ne pas perdre une livraison. Il n'est ni affiché ni envoyé sous un autre compte. Il n'est pas chiffré (lisible avec les outils de développement du navigateur).
- La déconnexion demande le réseau.

## Pas encore fait
Créances, stock et chargement, remise de caisse, vente ambulante, console éditeur et route signée, sauvegardes, aide Naïm, décor de fêtes, déploiement FTPS, application Android. Le `.htaccess` n'a pas été essayé sur un vrai hébergement, ni le mode hors réseau sur un vrai téléphone.

## Lots 3 et 4 (24/12) : choix par défaut à confirmer

- Créances : dette créée seulement si toutes les lignes livrées ont un prix ; ancienneté au plus ancien impayé ; une erreur se corrige par une écriture inverse (gérant, une seule fois) ; plafond signalé, sans blocage.
- Stock : départ = chargement depuis le dépôt, fin de tournée = retour du reste ; export `jard.inventaire` 1.0 (format encore en projet).
- Caisse : une seule remise par tournée terminée.
- Licence expirée : consultation seulement, mais les livraisons en cours restent enregistrables ; suspendue : connexion refusée.
- Démonstration `demo` / `demo` (code société `DEMO`) : refaite au premier accès de chaque jour, sans sauvegardes ni gestion des comptes.
- Téléphone : file d'envoi et copie locale chiffrées (AES-GCM, clé non exportable du navigateur). Cela protège une copie du stockage, pas un téléphone déverrouillé sur lequel l'application reste connectée.

## Ce qui n'est pas fait ou pas essayé

- Vente ambulante (vente directe depuis le véhicule) ; liaison avec Sila (format écrit, non codé).
- Jamais essayé : hébergement réel et `.htaccess`, envoi réel d'e-mail, téléphone réel, workflows GitHub. Android : construit et signé en session, pas installé sur un téléphone.
- Arabe à faire relire.
