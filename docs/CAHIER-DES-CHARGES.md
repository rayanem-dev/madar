# Madar / مدار : cahier des charges (proposition à confirmer)

Distribution et tournées. Ce document est un cadrage : rien n'est développé avant l'accord du propriétaire.
Les points marqués **(à confirmer)** attendent sa réponse (liste au § 10).

## 1. Objet

Permettre à un distributeur d'organiser ses tournées récurrentes, de charger ses véhicules, de suivre les livraisons, d'encaisser et de tenir les créances de ses clients. Madar se vend seul ; la liaison avec Sila est une option.

## 2. Métiers visés (à confirmer)

- Grossistes et distributeurs : alimentation, boissons, produits d'hygiène et d'entretien.
- Distribution de produits frais avec passage quotidien (lait, pain).
- Livraison d'eau et de gaz, avec consignes d'emballages.
- Vente ambulante : le vendeur prend la commande et livre depuis son stock embarqué.

## 3. Profils

| Profil | Fait | Ne voit pas |
|---|---|---|
| Gérant | Tout : réglages, comptes, prix, créances, tableau de bord | |
| Planificateur | Clients, circuits, tournées, affectations, commandes | Réglages et comptes |
| Magasinier | Préparation, chargement, déchargement, retours | Créances |
| Chauffeur | Sa tournée du jour : livraisons, preuves, retours, encaissements | Autres tournées, marges |
| Vendeur ambulant | Comme le chauffeur, plus vente et commande sur place | Autres tournées, marges |
| Caissier | Remise de caisse des tournées, règlements, relevés | Réglages |

La console de l'éditeur est distincte de ces profils.

## 4. Écrans

**Bureau (ordinateur)**
1. Connexion, avec le seul lien « Pas encore client ? Essayer gratuitement ».
2. Tableau de bord du jour : tournées (prévues, en route, terminées), arrêts livrés ou en échec, montant à encaisser et encaissé, retours.
3. Clients : coordonnées, point GPS, jours et horaires de réception, conditions de paiement, plafond de crédit, solde.
4. Articles : référence, unités et conditionnements, prix saisi par le propriétaire, emballage consigné.
5. Commandes : saisie, validation, origine (Madar ou Sila).
6. Circuits : jours, fréquence, clients, ordre des arrêts.
7. Tournées : génération depuis les circuits, affectation chauffeur et véhicule, ajustement du jour.
8. Préparation et chargement : liste par tournée, quantités préparées, chargées, écarts.
9. Suivi des livraisons : statut par arrêt, preuve, motif d'échec.
10. Retour de tournée : marchandise rendue, caisse remise, écarts.
11. Créances : solde par client, ancienneté, règlements, relevé imprimable.
12. Véhicules, comptes et rôles, réglages, sauvegardes.

**Mobile (chauffeur, vendeur)**
1. Ma tournée : liste ordonnée des arrêts, appel et itinéraire.
2. Chargement : vérification au départ.
3. Arrêt : quantités livrées, retours, emballages, encaissement, preuve.
4. Vente sur place (vendeur ambulant).
5. Fin de tournée : récapitulatif de la caisse et du stock restant.
6. État de la synchronisation.

## 5. Règles métier

- **Statuts d'un arrêt** : prévu, en route, livré, livré partiellement, échec (motif obligatoire), reporté.
- **Preuve de livraison** (à confirmer) : nom du réceptionnaire et signature à l'écran ; photo en option ; position et heure enregistrées.
- **Créances** : une écriture par livraison et par règlement ; le solde est la somme des écritures. Aucune suppression : une erreur se corrige par une écriture inverse.
- **Plafond de crédit** : alerte au dépassement ; blocage en option (à confirmer).
- **Numéros de documents** (bon de livraison, reçu) : suite sans trou, attribuée par le serveur. Hors réseau, le mobile affiche un numéro provisoire.
- **Montants** en dinars algériens, stockés en décimal ; devise réglable (à confirmer).

## 6. Modèle de données multisite

Comme pour Mahd et Sijil : chaque client a ses propres tables (ou sa base). La table commune ne contient que les sites, leurs licences et l'administration de l'éditeur.

| Table (par site) | Contenu principal |
|---|---|
| `utilisateurs` | nom, rôle, langue, actif |
| `clients` | code, nom, adresse, GPS, horaires, plafond, `ref_externe` |
| `articles` | code, noms FR / EN / AR, unités, prix, consigne, `ref_externe` |
| `vehicules` | immatriculation, capacité |
| `circuits` | nom, jours, fréquence |
| `circuit_clients` | circuit, client, rang |
| `commandes`, `commande_lignes` | client, date, statut, origine, `id_externe` unique |
| `tournees` | date, circuit, chauffeur, véhicule, statut |
| `arrets` | tournée, client, commande, rang, statut, motif |
| `livraison_lignes` | arrêt, article, quantités prévue, chargée, livrée, rendue |
| `preuves` | arrêt, signataire, signature, photo, position, heure |
| `mouvements_stock` | article, emplacement (dépôt ou véhicule), quantité, cause |
| `mouvements_emballages` | client, article, quantité |
| `ecritures_client` | client, débit, crédit, mode de règlement, arrêt |
| `remises_caisse` | tournée, attendu, remis, écart |
| `journal` | qui, quoi, quand |
| `api_partenaires`, `api_file` | liaisons signées, messages à envoyer et reçus |

Chaque ligne créée sur le mobile porte un identifiant unique (UUID) généré par l'appareil.

Le stock suivra le format d'inventaire de Jard, `jard.inventaire` 1.0 (`docs/FORMAT-INVENTAIRE.md`, dépôt `rayanem-dev/jard`, branche `claude/dreamy-ritchie-32facy`) : `mouvements_stock` sera alignée dessus au moment du chargement.

## 7. Mode terrain (réseau faible ou absent)

- PWA, puis TWA Android (dossier `android/`, modèle Siraj).
- La tournée du jour est téléchargée au départ : arrêts, clients, articles, soldes utiles.
- Les actions sont enregistrées dans l'appareil (IndexedDB) puis envoyées dans l'ordre, à la reprise du réseau.
- Un envoi répété ne crée pas de doublon (UUID de l'action).
- Le mobile ne modifie pas les données de référence ; en cas de conflit (arrêt retiré par le bureau pendant la tournée), la livraison faite est conservée et signalée au bureau.
- Compteur visible des actions non envoyées ; déconnexion refusée tant qu'il n'est pas à zéro.
- Photos réduites avant envoi.
- Suivi GPS continu des véhicules : hors du premier lot (à confirmer).

## 8. Échange avec Sila (proposition, à valider avec la session de Sila)

**Principe** : deux applications autonomes. Chaque liaison est activée par le gérant des deux côtés, avec une clé propre à la paire, jamais dans le dépôt.

**Transport** : HTTPS, JSON, routes `/api/echange/v1/…`.

**Signature** (à aligner sur `docs/API-ADMIN-APPS.md` de la vitrine) : en-têtes `X-JD-Cle`, `X-JD-Heure` (tolérance 5 minutes), `X-JD-Idem`, `X-JD-Signature` = HMAC-SHA256 de la méthode, du chemin, de l'heure, de l'idempotence et de l'empreinte du corps.

| Sens | Message | Effet |
|---|---|---|
| Sila → Madar | `commande.validee` | crée la commande, puis un arrêt de tournée |
| Sila → Madar | `commande.annulee` | retire l'arrêt s'il n'est pas déjà livré |
| Madar → Sila | `livraison.planifiee` | date prévue |
| Madar → Sila | `livraison.faite` / `livraison.echec` | quantités livrées, retours, encaissement, preuve, motif |

**Format commun** (exemple fictif)

```json
{
  "format": "jawladev.echange/1",
  "type": "commande.validee",
  "id": "c0a8…",
  "emis_le": "2027-01-10T08:00:00Z",
  "commande": {
    "ref": "SILA-000123",
    "date_souhaitee": "2027-01-12",
    "client": { "ref": "CL-42", "nom": "Épicerie Exemple", "adresse": "…", "tel": "…", "gps": null },
    "lignes": [
      { "article": { "ref": "ART-7", "code_barres": null, "nom": "Article exemple" },
        "quantite": "12", "unite": "carton", "prix_unitaire": "0.00" }
    ],
    "devise": "DZD",
    "a_encaisser": true
  }
}
```

**Règles**
- Correspondance des clients et des articles par `ref_externe` ; un inconnu est mis en attente de rapprochement, jamais créé en double en silence.
- Arrêt placé dans la tournée du circuit du client ; sans circuit, il va dans « à planifier ».
- Échec d'envoi : nouvelles tentatives, puis alerte au gérant.
- Créance quand Sila et Madar sont liés : Sila tient le compte client, Madar remonte seulement l'encaissement (décision rapportée par la session Sila).

## 9. Lots proposés

1. **Socle** : multisite, comptes, langues, clients, articles, circuits, tournées, briques `lib`.
2. **Terrain** : application chauffeur hors réseau, preuve, retours, encaissement.
3. **Gestion** : chargement, stock embarqué, créances, tableau de bord.
4. **Vitrine** : contrat d'administration signé, démo, aide Naïm, kit commercial.
5. **Liaison Sila**, puis TWA Android.

## 10. Questions au propriétaire

1. Quels métiers servir en premier ?
2. Faut-il la vente ambulante (stock à bord, vente sans commande) dès la première version ?
3. Quelle preuve de livraison : signature, photo, code remis au client ?
4. Encaissement : quels modes (espèces, chèque, virement) et faut-il bloquer au plafond de crédit ?
5. Emballages consignés à suivre ?
6. La liaison Sila fait-elle partie du premier lot ?
7. Carte et optimisation automatique de l'ordre des arrêts, ou ordre réglé à la main pour commencer ? (un service de cartographie peut demander une clé payante)
8. Documents à imprimer, et faut-il une imprimante portable chez le chauffeur ?
9. Le chauffeur utilise-t-il un téléphone de l'entreprise ou le sien ?
