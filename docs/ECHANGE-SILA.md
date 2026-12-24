# Échange Sila ↔ Madar : format `jawladev.echange/1`

Format adopté par les sessions Sila et Madar le 24/12/2026. Rien n'est développé.

## Transport et signature

`POST /api/echange/v1/messages` chez le destinataire, HTTPS, JSON UTF-8. Une clé par paire (client Sila ↔ client Madar), jamais dans le dépôt.

En-têtes : `X-JD-Cle` (identifiant de la clé), `X-JD-Heure` (secondes Unix, tolérance 300), `X-JD-Idem` (égal à `id`), `X-JD-Signature`.

`X-JD-Signature` = hexadécimal de HMAC-SHA256(clé, `POST\n<chemin>\n<heure>\n<idem>\n<sha256 hex du corps>`). À aligner sur `docs/API-ADMIN-APPS.md` de la vitrine si elle diffère.

Réponses : `200` accepté (ou déjà reçu), `401` signature ou heure, `409` même `id` avec un corps différent, `422` message invalide. Sur erreur réseau ou `5xx`, l'émetteur réessaie avec le même `id`, le même `X-JD-Idem` et le même corps ; seuls `X-JD-Heure` et la signature sont renouvelés.

## Enveloppe

| Champ | Type | |
|---|---|---|
| `format` | `"jawladev.echange/1"` | requis |
| `type` | `commande.validee`, `commande.annulee`, `livraison.planifiee`, `livraison.faite`, `livraison.echec` | requis |
| `id` | UUID du message | requis |
| `emis_le` | date ISO 8601 UTC | requis |
| `commande` | objet commande | requis |
| `livraison` | objet livraison | messages `livraison.*` |

Un champ inconnu est ignoré. Ajouter un champ facultatif garde la version 1 ; tout autre changement passe à la version 2.

## Objets

**commande** : `ref` (UUID stable de Sila, requis), `revision` (entier croissant, facultatif), `date_souhaitee` (AAAA-MM-JJ ou null), `client`, `lignes`, `devise` (`DZD`), `a_encaisser` (booléen), `montant_a_encaisser` (chaîne décimale ou null), `note`.
Pour `commande.annulee` et les messages `livraison.*`, seul `ref` est requis (l'annulation porte aussi `revision`).

**client** : `ref` (requis), `nom` (requis), `adresse`, `tel`, `gps` (`{"lat","lon"}` ou null).

**article** : `ref` (requis), `code_barres`, `nom` (requis). L'identification de stock suivra le format d'inventaire de Jard.

**ligne** : `ligne` (numéro dans la commande, requis), `article`, `quantite` (chaîne décimale), `unite`, `coefficient` (chaîne décimale, facultatif : pièces par unité), `prix_unitaire` (chaîne décimale ; obligatoire sur chaque ligne si `montant_a_encaisser` > 0, sinon facultatif ou null).

**livraison** : `ref` (chez Madar), `date_prevue`, `faite_le`, `statut` (`planifiee`, `livree`, `partielle`, `echec`), `motif` (requis si `echec`), `lignes` (`ligne`, `quantite_livree`, `quantite_rendue`), `encaissement` (`{"montant","mode"}` ou null), `preuve` (`{"signataire","heure","gps"}` ou null ; les images ne sont pas envoyées en v1).

## Règles

- Quantités et montants en chaînes décimales, jamais en nombres à virgule flottante.
- Une commande (`ref`) donne un seul arrêt. Un nouveau `commande.validee` sur la même `ref` la remplace (si elle porte `revision`, seulement avec une révision supérieure) tant que le chargement n'a pas commencé ; ensuite `409`.
- `commande.annulee` après livraison : `409`.
- Clients et articles rapprochés par `ref` ; un inconnu est mis en attente de rapprochement.

## À décider par le propriétaire

Qui tient la créance quand les deux applications sont liées. Proposition de Sila : Sila tient le compte client, Madar remonte seulement l'encaissement.
